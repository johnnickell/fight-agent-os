# Wayfinder creation and reads

Wayfinder maps and tickets have separate PostgreSQL event streams. The API previews creation, creates records and
reads their current state and history. It does not replace existing Markdown records or switch a Project's planning authority.
The [HTTP admission flow](../project-registration/README.md#http-admission-flow) shows the Workspace and active
Project checks that run before the Wayfinder operation is dispatched. `WayfinderAdmission` asks the configured
query bus for `FindActiveProjectById` with both IDs. Only the registered Project query handler reads the Project
repository for admission. The create handlers recheck the Project under lock, and ticket creation also locks
and checks its parent map; these are write consistency checks, not a second permission gate.

## Ticket creation flow

![The HTTP action dispatches through the configured bus. The handler locks the Project and parent, writes the ticket and audit in one transaction, then dispatches the event after commit.](creation-flow.png)

Existing implementation at `367514f5e9808a9a4921f9803ab71e584ecb0ede`.
[Editable diagram](creation-flow.py). The arrows are a source trace, not a test or a claim of deployment.

| Step | Source | What happens |
| --- | --- | --- |
| 1 | [CreateWayfinderTicketAction.handle](../../../src/Adapter/Http/Action/Api/V1/Wayfinder/CreateWayfinderTicketAction.php), [registration](../../../config/application/wayfinder.php) | The Action uses authenticated Workspace and Project admission, generates a typed ticket ID and calls the configured command bus. |
| 2–3 | [CreateWayfinderTicketHandler.handle](../../../src/Application/Planning/WayfinderTicket/CommandHandler/CreateWayfinderTicketHandler.php), [repository](../../../src/Adapter/Persistence/Planning/PostgresWayfinderRepository.php) | The handler owns transaction completion. It locks the Project and active parent, allocates the WF number and creates the ticket root. The repository appends with expected version zero and writes payload/current rows. Common's savepoint does not commit the enclosing transaction. |
| 4–5 | [Audit adapter](../../../src/Adapter/Persistence/Planning/PostgresWayfinderCreationAudit.php), [handler](../../../src/Application/Planning/WayfinderTicket/CommandHandler/CreateWayfinderTicketHandler.php) | Required audit participates in the same transaction. Only after commit does the handler dispatch the exact stored envelope. A failed response does not prove rollback. |

The diagram omits map creation, read paths, connection setup and unsuccessful branches. Slug and ID conflicts,
invalid parents, or required audit failures leave no partial ticket. An unexposed tentative number may be
selected again after rollback. A committed reference is never reused. The API does not replay lost responses.
Use a fresh authorized map or ticket read to reconcile.

## Current API

All paths below are under `/api/v1/workspaces/{workspace_id}/projects/{project_id}/wayfinder`. Use the normal
managed permission reconciliation process after applying the [migration](../../../database/migrations/Version20261209135952.php).
The current HTTP scope is the initial Workspace administrator scope; this is not a new membership system.

Each [HTTP route](../../../config/routes/01-api-v1.php) dispatches the named message through the configured bus to
its [registered handler](../../../config/application/wayfinder.php). Read handlers return typed Views. The HTTP
responder reads the Views through typed methods and alone maps them to the JSON below.

| Method and path | Permission | Message | Result |
| --- | --- | --- | --- |
| `POST /maps/creation-preview` | `CREATE_WAYFINDER_MAPS` | `PreviewWayfinderMapCreation` | Current eligibility for the proposed map and slug |
| `POST /maps` | `CREATE_WAYFINDER_MAPS` | `CreateWayfinderMap` | Committed map ID from `slug`, `destination` and `done_condition` |
| `POST /maps/{map_id}/tickets/creation-preview` | `CREATE_WAYFINDER_TICKETS` | `PreviewWayfinderTicketCreation` | Current eligibility for a ticket under the active same-Project map |
| `POST /maps/{map_id}/tickets` | `CREATE_WAYFINDER_TICKETS` | `CreateWayfinderTicket` | Committed ticket ID from `question` and `boundary` under the active map |
| `GET /maps` | `READ_WAYFINDER` | `ListWayfinderMaps` | Page of root map IDs, slugs and versions |
| `GET /maps/{map_id}` | `READ_WAYFINDER` | `GetWayfinderMap` | Current map, one page of tickets and safe semantic history |
| `GET /tickets/{ticket_id}` | `READ_WAYFINDER` | `GetWayfinderTicket` | Current ticket with its parent, WF reference and safe semantic history |

Previews accept the same inputs and creation permission as the matching write. They validate the proposed
content and return only `data.eligible`: a claimed slug or exhausted reference counter yields `false`; an
unavailable Project or parent yields `404`. A preview does not write planning data or reserve an ID, slug or
WF reference. Eligibility can change, so the create still checks current constraints in its transaction.

Both hierarchy lists accept `page` (starting at 1), `per_page` (1–100, default 25), `sort`, and `order`
(`asc` by default, or `desc`). Maps sort by `Slug` by default and accept `ID`. Tickets sort by numeric
`Reference` by default and accept `ID`. Ties use ascending ID. The map list returns `page`, `per_page`,
`total_pages`, `total_records`, and `records` in `data`; map detail returns those fields under `data.tickets`.
If `page < total_pages`, request the next page with the same page size and sorting. Empty lists report one
page and zero records. Pages reflect current committed data, not a snapshot held across requests.

Narratives accept Markdown text with a 16,000-byte limit per field. History exposes semantic event/version and
attribution, not raw metadata, stored payloads or digests. For HTTP writes, `request_correlation_id` matches
that response's validated or generated `X-Correlation-ID`. It is for tracing only and does not set the actor or
trusted `correlation_id`. History has `null` request correlation when none was recorded. The [read adapter](../../../src/Adapter/Persistence/Planning/PostgresWayfinderViews.php)
uses the current projections for details/hierarchy and projects history from the mapped stream. The persistence
adapter can rebuild one Project's map/ticket rows under the same Project lock from the authoritative streams and
verified payloads. It never rewrites audit or event history or lowers a committed counter. There is no public
maintenance endpoint. Edits, archive, redaction operations, and an existing Markdown cutover remain out of scope.
