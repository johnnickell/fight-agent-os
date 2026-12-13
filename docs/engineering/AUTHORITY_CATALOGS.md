# Guarded authority catalogs

The authority catalogs use read-only, JWT-by-default API Actions:

| GET path | Exact current protected permission | Safe record fields |
|---|---|---|
| `/api/v1/roles` | `READ_ROLES` | `role_id`, `name`, `managed`, `revision` |
| `/api/v1/roles/{roleId}` | `READ_ROLES` | Same role fields |
| `/api/v1/roles/{roleId}/permissions` | `READ_ROLES` and `READ_PERMISSIONS` | `role_id`, `revision`, and assigned `permissions` with the catalog fields below |
| `/api/v1/permissions` | `READ_PERMISSIONS` | `permission_id`, `name`, `tier`, `managed` |
| `/api/v1/permissions/{permissionId}` | `READ_PERMISSIONS` | Same permission fields |

[Matched-Action security](../../src/Adapter/Http/Middleware/Api/Auth/ApiActionSecurity.php) authenticates
and checks that the actor holds every exact permission listed for the route. It then checks the protected
installation assignment for each of those permissions, including both permissions on the membership read.
Both checks run before input validation or Action construction. The admitted Action dispatches its package
queries through the configured query bus. Role names or JWT role claims alone confer no authority. The raw
package bus remains trusted in-process infrastructure, not an authenticated forwarding API.

Lists accept `page` (1–1000, default 1), `per_page` (1–100, default 25), `sort` and `order`.
The API defaults to ascending creation time and supports `ID` and `Created` in either direction.
The Roles and Permissions lists also support `Name`, applied to the entire catalog before selecting the page.
Their browser tables start in name order. Explicit `Created` links still use creation order.
Non-ID ordering breaks ties by ascending ID. Search and filters remain unavailable.
Package `ListRoles`/`ListPermissions` return strict pages of safe Views through the configured query bus;
`GetRoleById`/`GetPermissionById` return required safe Views or report absence.
IDs must parse as package UUID identifiers. Invalid inputs fail safely without catalog dispatch.

Successful JSend `data` is the record above or a page with exactly `page`, `per_page`, `total_pages`,
`total_records`, `records`. An empty catalog reports one total page; an in-bounds page beyond the end is empty.
Pages are deterministic for a committed state, not snapshots across requests or concurrent writes.
Authorization is freshly checked before dispatch, not held as a lock throughout response serialization.
Revocations after the final authorization check are not retroactive cancellation of an in-flight read.

Role list and single-role catalog reads still omit membership. Only the separate membership read
returns the role's current permission assignments, including those of managed roles. It uses the package's
role View and looks up the assigned definitions through the configured query bus. It does not infer membership
from the full catalog or a failed read. User/agent memberships, timestamps, sessions, credentials and raw
entities are not serialized. TASK-00125 adds the opaque authoritative Role `revision` to detail/list Views so callers
can retain exact displayed intent for [custom-role mutations](CUSTOM_ROLES.md). `managed` truthfully describes version-controlled policy ownership: managed roles
are not custom-role mutation targets. Permission tiers and managed markers never confer CRUD authority.
TASK-00124 added no mutations; TASK-00125 supplies separately authorized definition mutations, not a Role UI.
The Roles table's Manage permissions panel shows grantable, unassigned permissions beside the role's
assignments, six per page. Available choices come from verified catalog pages: the panel initially requests
one 25-record page and only requests another when the operator chooses **Load more permissions**. It shows
how many catalog pages have loaded and does not report an empty catalog when more pages remain. A failed,
short, or inconsistent page stops loading without adding unverified rows or disabling already verified choices.
The server accepts page numbers up to 1,000; the panel reports when that prevents reading the whole catalog.
Eligible removals can still be staged from verified membership, even if no catalog page loads. Managed roles
can be inspected, not edited.

Operators stage changes locally and confirm once. The client sends existing, individually authorized writes
in order and stops on the first unconfirmed result, when authorization changes, or when the originating Roles
visit ends. This is not an atomic batch: a dispatched write may still commit. The client reports confirmed and
unattempted changes and rereads membership in the current visit where authorized. It never rolls back or
replays a dispatched write. The [current Apply flow](CUSTOM_ROLES.md#staged-permission-changes)
shows the staged batch. The [historical role membership flow](authority-catalogs/README.md) traces the
underlying read and successful single-write continuation at its recorded revision.

Responses use `application/json`, JSend and `Cache-Control: no-store`, with safe correlation headers.
Anonymous/stale authentication is refused, forbidden callers cannot probe target existence, and only an
authorized absent target becomes safe 404. Unavailable permission declarations fail closed as configuration
errors through the existing API gate. OpenAPI attributes on the real Actions and responder own the private
export; no public specification or policy-dump route is added.

`packages/react/src/features/authority/CatalogService.ts` exposes typed role/permission page and get reads via
`ApiClient`, requiring the current memory-only Bearer credential each time. It maps only exact safe fields,
checks returned get identity, tiers and page metadata, freezes results, and retains no catalog cache or
authority. The shared GET transport supports only a closed numeric pagination option, never raw query URLs.
Future protected outlets must own result lifetime and honor their authority scope fences; this service does
not mount a UI, restore authentication or retry failed reads.

Focused checks (prepared, exclusively owned runtime):

```sh
./bin/database test-reset
./bin/runtime docker compose run --rm -e APP_ENV=test web php vendor/bin/phpunit tests/Integration/Postgres/AuthorityCatalogApiTest.php
./bin/client test
./bin/openapi export
./bin/openapi check
./bin/planning-check
./bin/build
```

The full gate cleans its guarded test schema; reset it before later focused PostgreSQL checks. Do not run
resets/tests concurrently against the same test database. Review and QA remain independent of these checks.
