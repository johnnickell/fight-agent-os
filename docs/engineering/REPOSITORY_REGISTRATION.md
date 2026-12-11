# Workspace bootstrap and Project registration

TASK-00575 cuts creation, inspection and conflict preview over together to Project-owned CQRS. This runbook
keeps its existing documentation URL; no legacy HTTP route, PHP facade or replay endpoint remains. Independent
Review/QA are separate from implementation. Follow [the architecture contract](STANDARDS.md#architecture)
and [ADR 0005's amendments](../../planning/adr/0005-repository-identity-and-link-consistency.md).
The maintained [Project creation ownership view](project-registration/README.md#project-creation-ownership) and
[HTTP admission flow](project-registration/README.md#http-admission-flow) provide revision-linked source and
arrow traces; they are not independent acceptance.

## Explicit installation setup

Apply migrations explicitly with `./bin/database migrate`, then an authorized local installation operator runs:

```sh
./bin/console workspace:bootstrap --internal --confirm-bootstrap --operator="$OPERATOR_ID"
```

`OPERATOR_ID` is a canonical non-nil UUID for trusted attribution, not browser authentication. Machine/process
access is the Console trust boundary; never expose this command to an untrusted shell or Agent. Console uses
registered Workspace queries and an ID-bearing void bootstrap command. One generic handler transaction adds
Workspace state and required audit on the shared connection. Repeated explicit invocation reads current state;
competing absent reads may conflict. Unknown execution/presentation failure is uncertainty, not proof of rollback.
Queries and application startup never bootstrap identities, grant access or enroll a Host.

To enroll the installation's initial Host after Workspace bootstrap, an authorized local operator runs:

```sh
./bin/console host:initial --internal --enroll --operator="$OPERATOR_ID"
```

Enrollment generates the Host ID before dispatch. One transaction commits the initial Host and its audit.
The operator UUID is attribution at the trusted Console boundary, not a login or a credential. A second
attempt cannot replace the first Host. If the result is uncertain or the slot is taken, inspect current state:

```sh
./bin/console host:initial --internal
```

This read returns `{"host":null}` when enrollment is absent. A recorded Host does not authorize an executor,
prove a mount, or link a checkout. The command takes no path or machine name and never writes Git config.

Apply generated `Version20261108052913` **before deploying the Project code**. Back up normally. The migration:

- Renames `repository_registrations` to `projects`, `repository_sources` to `project_sources`, and their related
  `repository_id` columns to `project_id`; identities, source bytes, revisions, authorship and timestamps remain.
  Existing same-Workspace relationships and active slug/source/primary uniqueness remain authoritative.
- Keeps every `workspace_audit` identity, attribution, action, revision, time and Project reference. Historical
  `repository_registered` actions retain their original meaning; new audit records use `project_registered`.
- Converts `workspace_operations` to historical-only `workspace_history`: record/event identities, attribution,
  correlation with audit IDs and times survive. Initial display name, slug and canonical primary/equivalent source
  facts are preserved separately from current Project facts, including when they differ. Only obsolete ordinary
  replay keys, digests and original HTTP-response snapshots are removed. No live path reads or writes replay data.
- Renames the two installation-owned permission identities in place to `READ_PROJECTS` and `REGISTER_PROJECTS`.
  Existing role/user relationships continue referring to the same IDs. No new membership or access is assigned.
  A conflicting unexpected permission name fails migration transactionally; resolve the actual data conflict,
  never dispose grants or overwrite identities to make adoption pass.

The migration is irreversible: replay responses cannot be reconstructed honestly. Older applied migrations are
unchanged. Current source provides no downgrade/dual mode. The task's populated, disposable PostgreSQL proof
compares current state, distinct historical facts, source claims, audit correlation and a custom-role grant.
Main data was inspected read-only, not migrated or reset by this Work stage.

## Admission and authority

Every request receives fresh bearer authentication and central `ApiActionSecurity` operation permission
admission. The HTTP adapter additionally checks the exact explicitly bootstrapped initial Workspace and
managed Super Admin identity/membership. A matching Role name or operation permission alone is insufficient.
Unknown Workspace, missing bootstrap, stale authentication and missing authority fail closed. No second
Application gate or permission-revocation lock exists. An already admitted ordinary request may finish after
revocation; the next request checks fresh authority and refuses. Business claim uniqueness is not weakened.

| Permission | Tier | Interaction |
|---|---|---|
| `READ_PROJECTS` | `ADMIN_SAFE` | Detail, bounded list and advisory conflict preview |
| `REGISTER_PROJECTS` | `ADMIN_SAFE` | Ordinary creation, independently of read permission |
| `GENERATE_REFERENCE_IDS` | `ADMIN_SAFE` | Exceptional non-reserving technical reference generation |

The [JSON managed catalog](MANAGED_POLICY.md#policy-ownership) defines/references these permissions. The approved
complete-catalog Super Admin default includes them upon reconciliation; User/custom/Agent memberships do not
expand implicitly. Other grants require existing authorized assignment operations. Endpoints still enforce their
exact operation and target admission; membership is not an authorization bypass. TASK-00498 still owns future Workspace Admin and explicit User/Agent Project access/filtering.
Registration grants no Project access, checkout, Planning, Agent, Runner or publication authority.

## Versioned HTTP API

Prefix each path with `/api/v1/workspaces/{workspace_id}` using the exact bootstrapped ID. JSend responses are
JSON, snake_case, no-store and safely correlated. Existing bearer input has a 16 KiB body bound. No client
field asserts the aggregate identity, actor, timestamp, lifecycle, revision or authority. There is no product UI.
Private Swagger consumes the attribute-owned contract: explicitly run `./bin/openapi export` after changes.

| Method/path | Input | Success |
|---|---|---|
| `POST /projects` | JSON display name, slug and optional sources; no idempotency key | `201` with only `project_id` |
| `GET /projects/{project_id}` | No body, Content-Type or query | `200` current safe Project facts; intentional `404` absence |
| `GET /projects` | Optional offset 0–100000, limit 1–100; defaults 0/25 | `200` items, has_more, offset, limit |
| `POST /projects/conflict-preview` | Same metadata/source shape as creation | `200` advisory `slug`/`source` kinds only |
| `POST /projects/{project_id}/checkout-preview` | Enrolled `host_id`, approved `root_locator`, optional `relative_path` | `200` advisory checkout evidence or safe refusal reason |
| `POST /references` | No body, Content-Type or query | `200` COMB UUID reference, reserved: false |

```json
{
  "display_name": "Project Alpha",
  "slug": "project-alpha",
  "primary_source": {"type": "git_network_v1", "locator": "https://example.test/Team/Alpha.git"},
  "equivalent_sources": [{"type": "git_network_v1", "locator": "git@mirror.example.test:Team/Alpha"}]
}
```

The adapter generates `ProjectId` with its owning factory **before** void `RegisterProject` bus dispatch and
returns that known ID on success, without a mutable command result or post-command identity fetch. Detail/list
queries return typed `ProjectView`/`ProjectPage`; HTTP Data/Responders own the complete transport representation.
Pages order by `created_at, id`: deterministic for a committed state, not a cross-request immutable snapshot.
Reads never mutate business state, append success audit/events or implicitly bootstrap a Workspace.

Display names use 1–120 Unicode code points, at most 480 bytes, with no control/format/line separators or boundary
whitespace. Slugs remain exact lowercase ASCII, 1–80 bytes, single-hyphen-separated alphanumeric segments. Reserved
slugs remain `admin`, `api`, `app`, `auth`, `new`, `null`, `repositories`, `system`, `workspace`, `workspaces`.
Unknown top-level/nested fields and duplicate JSON keys are refused, not echoed.

## Preview an existing checkout

Send the enrolled Host ID, an operator-approved `root:NAME` locator and a path relative to that root.
Omit `relative_path` to inspect the root itself. Absolute paths, traversal and unavailable evidence are refused.
The request body does not accept a confirmation or any field that claims authority.

The endpoint authenticates the current human, requires `READ_PROJECTS` and `PREVIEW_PROJECT_CHECKOUTS`,
and admits only the initial Workspace administrator scope. `PREVIEW_PROJECT_CHECKOUTS` is protected because
filesystem observation reveals more than registration metadata. Installation operators reconcile it explicitly
using the [managed policy runbook](MANAGED_POLICY.md); it does not expand ordinary User, custom Role or Agent
access. The selected Project must exist in that Workspace and the enrolled Host must match before observation.

Preview returns the approved root locator, root-relative paths, linked-worktree counts and whether HEAD is on a
branch or detached. It does not return raw remotes, config, marker bytes, branch names, other Project IDs or
paths outside the root. When Project source and the verified mount and directory observations are usable,
preview also returns an opaque ten-minute `confirmation`. This creates no link and does not authorize anything
by itself. Missing or unverified observations do not produce a confirmation.

The runtime needs an [actually mounted, readable, read-only approved root](APPROVED_ROOTS.md). The FPM image
copies only the verified Git executable from the tooling build. The observer decodes bounded local config
bytes on stdin with a cleared environment and without includes, hooks, helpers or repository execution. It
makes no Git, Project or audit writes. A legacy marker is refusal evidence, never identity or authority, and
is not changed by the observer.

## Confirm, list and designate physical links

The [checkout confirmation flow](repository-registration/README.md) shows the admitted HTTP entries, fresh
observation and shared PostgreSQL transaction.

Reconcile the new protected Permissions explicitly using the [managed policy runbook](MANAGED_POLICY.md).
These paths are relative to `/api/v1/workspaces/{workspace_id}/projects/{project_id}`. All require initial
Workspace administrator scope and current bearer authentication. Project detail links to the collection
without disclosing whether links exist or granting permission to read them.

- `POST /checkouts` requires `LINK_PROJECT_CHECKOUTS`. Send the exact preview inputs, `confirmation` and
  `confirm: true`. The server rechecks actor, expiry, current revisions and observations before committing the
  Checkout, selected Worktree and history together. To link a sibling, preview and confirm that Worktree
  separately; a verified sibling shares the existing Checkout ID. An uncertain reply calls for a fresh list,
  not a retry expecting replay.
- `GET /checkouts` requires `READ_PROJECTS` and `READ_PROJECT_CHECKOUTS`. It returns the current physical-link
  revision, root-relative location, Host/Checkout/Worktree IDs, availability and designation. An available
  Worktree has a `head_kind` and, for an observed named branch, a bounded `branch` label. Detached Worktrees
  have no branch label; unavailable Worktrees return null for both fields. An unavailable designated Worktree
  is still the explicit selection; there is no fallback to another path.
- `PUT /designated-worktree` requires `DESIGNATE_PROJECT_WORKTREES`. Send `worktree_id` and `expected_revision`
  from the list. The server rechecks current access before changing the one ordinary Dashboard selection.
  A stale proposal, stale revision or unproved availability returns `409`.

[Amended ADR 0005](../../planning/adr/0005-repository-identity-and-link-consistency.md#approved-mount-drift-guard-amendment--task-00079)
uses PostgreSQL only, with no native writer, marker changes or recovery journal. Availability compares the
recorded mount activation and the Worktree, Git admin and Git common-directory device, inode, owner, group
and mode, along with the current locator, containment and source checks. It does not require an unchanged
branch or config digest after linking. Recreated or reapproved mounts and observed drift make the link
unavailable; matching paths, sources or bytes cannot override that result. PostgreSQL claims use private,
canonical Host locations, not the root name or the container mount path. Reapproving the same location under
another name cannot create a second link. If the same verified activation observes an already linked Git common
directory at a new Host location, fresh confirmation still returns `409`, even for another Project. The original
link remains unavailable at its saved location; its IDs, history and designation do not change. This check does
not compare across activations. Reused filesystem IDs can evade observation of replacement. To reconfirm an
unavailable link explicitly, see [reconcile a checkout](#reconcile-a-checkout-or-change-a-registration).

Apply `Version20261206020424` before running this code. If pre-existing duplicate observations prevent migration,
stop and preserve both records and their history; the migration does not choose a winner or delete anything.

## Reconcile a checkout or change a registration

These versioned operations are relative to `/api/v1/workspaces/{workspace_id}/projects/{project_id}`.
They require current initial Workspace administrator scope as well as the named operation permission.
Apply the managed permission policy for the new operations; earlier permissions do not imply them.
See the [checkout reconciliation flow](repository-registration/README.md#checkout-reconciliation-flow) for the preview, confirmation and
PostgreSQL transaction boundaries.

| Operation | Permission | Result |
|---|---|---|
| `POST /checkout-match` | `EXPLAIN_CHECKOUT_MATCH` | Read-only outcome and next action for an approved Host/root/path; optionally select a retained `worktree_id` to preview a relink |
| `POST /checkout-relinks` | `RELINK_PROJECT_CHECKOUTS` | Reconfirms a retained link using the same location fields, its `worktree_id`, `expected_revision`, opaque `confirmation` and explicit `confirm: true` |
| `POST /source-preview` | `CHANGE_PROJECT_SOURCE` | Normalizes proposed sources and reports whether another active Project claims any primary or equivalent source |
| `GET /history` | `READ_PROJECTS` | Lists audited source changes, archives and restores with safe before/after facts, actor and revisions |
| `PUT /source` | `CHANGE_PROJECT_SOURCE` | Replaces source descriptors with `expected_revision` (source), `expected_lifecycle_revision`, explicit `primary_source` (null to clear) and `reason` |
| `POST /archives` | `ARCHIVE_PROJECTS` | Archives the registration at `expected_revision` (lifecycle), retaining its physical links, designation and history |
| `POST /restores` | `RESTORE_PROJECTS` | Restores the exact claims at `expected_revision` (lifecycle) and `expected_source_revision`, or fails without reactivation |

The matcher first checks the approved read-only root and current Git evidence. It never uses a directory,
Project name, slug or branch label for authority:

| Evidence | Result |
|---|---|
| Existing link and matching live evidence | Resolve existing IDs; no write |
| Same qualified common directory, different unclaimed working tree | Resolve its Checkout; linking the new Worktree still requires confirmation |
| Unique selected source, including an approved equivalent | Propose a new link; another clone needs new physical IDs |
| Selected source-free Project and no remote evidence | Require explicit link confirmation; no source match was inferred |
| Missing, changed, competing or upstream evidence | Hold the link or require explicit source review; never transfer it |
| Retained Worktree and qualified move/remount | Show old and proposed approved relative paths; require an expiring confirmation for that exact change |
| Separate Git objects at the retained primary locator in the same verified activation | With the old Worktree explicitly selected, offer `confirm_replacement` only if no Checkout on the Host holds the candidate common-directory observation. Confirmation creates a new Checkout and Worktree while keeping all former links as unavailable history. |
| Selected relink targets a Git common directory claimed by another Checkout or a working directory claimed by another Worktree, even under the same Project | Report `physical_claim_conflict` without a confirmation, proposed changes or claimant details. Recheck both claims on confirmation. The selected link can keep its own claims; released historical claims do not block it. |
| A proposed link conflicts with a retained path or recorded Git observation | Withhold consent, even for an unavailable Worktree. Releasing a historical location frees the path, not its recorded Git observation. A move or remount can reuse its own observations, but not another link's. |
| A Git common-directory observation is already recorded on this Host, or the Worktree observation is already recorded under the shared Checkout | Withhold first-link consent even at a different path. Match directs an observed move for the same Project to reconciliation and refuses another Project's observation without naming the holder. Confirmation rechecks both locations and the relevant recorded observations; PostgreSQL still guards concurrent writes. |
| Existing marker, unqualified root, or another Project's physical claim | Refuse without exposing marker bytes, raw Git errors, private paths or another Project's identity |

Reconciliation updates only PostgreSQL. A move or remount preserves Checkout/Worktree IDs and the saved
designation, appends locator history, and does not repair Git paths. The `relink_impact` lists the selected
Worktree at its proposed locator and each sibling at its retained locator, including which Worktree remains
designated. Only the selected link is reconfirmed. A sibling on an old activation of the same root is
`unavailable`; `unverified` means the proposal did not establish sibling access. Neither status authorizes use
or fallback to the selected Worktree. A replacement proposal shows `replacement_impact`: every Worktree of
that Checkout, its ID and approved relative locator, retained designation, and unavailable state after
replacement. Confirmation binds the exact impact list and proposal revision. A confirmed replacement releases the
old location claims but retains all old rows, locators, audit and designation. The list marks those rows
`superseded: true`. Designation does not move to the replacement: select an available Worktree separately if needed.
`GET /checkouts` includes the latest 25 link, designation and reconciliation changes, newest first.
Older records that predate safe locator storage return null locator fields, not raw Host paths.

A new activation never automatically restores use. An unchanged locator on a new activation can only be
manually reconfirmed when the Worktree and Git admin observations also match. For a linked Worktree, the admin
and common directories are separate: the recorded and fresh common-directory object observations must also
match across the activation change. If either observation is missing or they differ, that proposal is refused.
The primary Worktree already observes the common directory as its admin directory. A move still needs the same
qualified common directory, an independently matching working-directory observation and no qualified observation
at the former location. Older links are not backfilled by assumption. A legitimately reconfirmed link can record
fresh evidence. These checks detect observed changes;
they are not durable object identity or proof against filesystem ID reuse. Never reuse a
Checkout ID for a known replacement clone. Git metadata alone cannot distinguish a marker-free byte copy
from a separate new checkout; either requires explicit consent and new identities, never adoption of the old ID.

`equivalent_sources` are additional active claims. `upstream_source` records the source from which this Project
is a fork; it never grants equivalence or consumes the upstream's claim. Source changes retain before/after
facts, actor and a bounded reason (`locator_changed`, `equivalence_changed`, `upstream_changed`, `correction`).
The source preview accepts the same source fields as the change, including explicit `primary_source: null`
when clearing sources. It returns current lifecycle and revisions; it excludes the selected Project's own claims
and never identifies another claimant. A preview does not reserve a claim. For an archived Project, a reported
claim affects future restore even though the Project can still revise its inactive source evidence.

`GET /history` returns source and lifecycle transitions, newest first, for active and archived Projects.
Use `offset` and `limit` to read further pages; the default page size is 25, with a maximum of 100.
New changes can shift page boundaries. Historical checkout changes are read separately under `/checkouts`.
The API acknowledges mutations without returning protected detail. Use a fresh authorized detail, history or
checkout read after an uncertain response rather than repeating a command blindly.

Archived Projects remain inspectable. Link, relink and designation cannot create new authority while archived;
existing physical claims remain held. Archived Project detail reports `restore_conflicts.slug` and
`restore_conflicts.source` without identifying any claimant. Restore competes for the original active slug
and source claims in one transaction; an advisory preview is not a reservation. The Project row lock and `Project::isActive()` are the contract for future Planning and Execution
reference creation, including TICKET-00025, TICKET-00026, TICKET-00028 and TICKET-00029. Reference owners must
lock that same Project row, check active state and commit the new association on the same transaction. They must
also register their nonterminal reference checks with `ProjectArchiveReferences`. No such owner is installed yet.

## Source facts, claims and recovery

Missing/null primary and empty equivalents are valid. Equivalents require a primary; at most seven equivalents
and eight total members are accepted. Duplicate canonical claims are rejected. Supported closed `{type, locator}`
inputs are `git_network_v1` and `github_repository_v1`; credential-bearing, local and provider-native authority
are refused. Locator/path/host/label/SSH-user byte bounds remain 2048/1024/253/63/64. No network, provider or Git
operation occurs. Canonical responses contain validated safe fields, never the original submitted locator.

GitHub HTTPS/SSH/scp aliases always use the most specific supported GitHub profile, even under generic input:
owner/repository are lowercase and exactly one terminal `.git` is removed. Generic profiles retain transport,
path case, suffix and SSH absolute/home-relative distinctions. Explicit equivalence claims the same intended
collaboration; forks/upstreams remain distinct and are not inferred or fetched. Metadata proves neither remote
existence/ownership nor a linked/available physical checkout. Host, Checkout and Worktree stay separate identities.

`RegisterProjectHandler` owns one generic transaction: add the Project and all source claims, then explicitly
record required audit, all through the same shared connection. Repositories never commit or flush. Authoritative
partial unique indexes `uq_workspace_project_active_slug` and `uq_workspace_project_active_source` arbitrate
competing creation; only those recognized constraint violations become safe conflicts. Unknown identity/driver/
commit failures remain internal failures. Advisory preview reserves nothing and reveals no other Project ID.

`ProjectRegistered` dispatch occurs only **after commit**, in process. Dispatch failure may return `500` after
successful creation; it cannot roll back committed state and provides no durable/exactly-once notification promise.
After response loss, do not blindly retry expecting replay: a new create may safely return `409`. A fresh,
independently authorized list/detail read reveals authoritative Project state and its ID. Creation-only permission
does not grant recovery reads. No idempotency input, immutable original response, result journal or replay exists.

Transport shape errors are sanitized `400`; Domain metadata/source/identity refusal is `422`; missing/stale bearer
is `401`; authority/scope denial is `403`; required absence is `404`; recognized claim conflict is generic `409`.
Unknown infrastructure faults are sanitized `500`. The existing Common safe error owner performs redaction and
reporting; no second classifier/framework is introduced. Common v1.4.1 and Access Control v0.8.0 remain locked.

Exceptional references retain their separate atomic technical limiter: ten per UTC 60-second window, at most
10000 current actor buckets. An existing actor can use remaining budget at capacity; new buckets are refused.
`429` includes Retry-After 1–60. Only actor/window/count metadata persists; UUIDs are not reserved or recorded.

## Verification and exclusions

Use `./bin/database test-reset` only for the guarded dedicated test database, then
`./bin/phpunit tests/Unit/Workspace tests/Integration/Postgres/ProjectRegistrationTest.php`. Direct migration proof
uses Doctrine/PostgreSQL rather than product tests of schema/tooling. Use `./bin/architecture`, generated-contract
checks and normal `./bin/build`. Passing tests are not independent Review/QA or deployment acceptance.

Checkout linking and designation do not change branches, remotes, Git files or working files, manage Project
access, import Planning or grant Agent/Runner/Workflow execution or Git publication. Manual relink is separate.
Markdown remains authoritative.
