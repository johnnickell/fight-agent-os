# Custom Role definitions and Access Control adoption

Custom role mutations and permission delegation use package-owned commands. The browser uses those same
registered Actions; there is no browser editor for managed roles or permission definitions.

## API and Application authority

| Operation | Endpoint | Exact protected permission | JSON input | Success |
|---|---|---|---|---|
| Create | `POST /api/v1/roles` | `CREATE_ROLES` | `name` only | 201, generated `role_id` only |
| Rename | `PATCH /api/v1/roles/{roleId}` | `UPDATE_ROLES` | `name`, `expected_revision` | 200, safe Role result of this request |
| Remove | `DELETE /api/v1/roles/{roleId}` | `DELETE_ROLES` | `expected_revision`, `confirm: true` | 200, null data |

Send a Bearer credential and a closed JSON object. Actor, membership, managed ownership and grant fields are never
caller inputs. Creation also rejects a caller-supplied `role_id`: send, for example, `{"name":"ROLE_CUSTOM"}`.
Before constructing the matched Role or Permission Action or validating its input, the HTTP gate checks every
declared exact permission and then verifies the managed Super Admin requirement for each. Membership reads
still require both `READ_ROLES` and `READ_PERMISSIONS`. The mutation Actions dispatch the package commands with
the authenticated actor. Creation generates and supplies
`RoleId::generate()` before dispatch, then returns that same ID without a lookup. A caller with `READ_ROLES`
can read the current Role and its revision for rename/removal. Mutations do not themselves require catalog
permissions. The package bus is trusted internal infrastructure, not an authenticated entry point.

Names and identifiers use package value objects. Catalog detail/list and the rename response expose a required
`revision` alongside `role_id`, `name`, `managed`, never Permission membership or persistence internals. Carry the exact
displayed token to rename/removal. The package compares it and retains complete-state persistence fences through
commit. A stale same-name request also conflicts; a current same-name rename validates without writing, changing
timestamps/revision, auditing a mutation or publishing success. Role membership writers and managed reconciliation
advance real changes too. Retired incarnations remain reserved so a recreated ID cannot reuse old intent.

For an authorized rename or removal with valid input, a missing role returns `404 Not Found` with
`{"status":"fail","data":{"message":"Resource not found."}}`. A stale revision on an existing role returns
`409 Conflict`. Managed roles, reserved or duplicate names, referenced roles and concurrent changes can also
cause a conflict. Invalid sources, unknown fields, IDs, names, tokens or unconfirmed removal return sanitized
`400 Bad Request`. No operation silently retries a stale revision. Refresh state, display it and obtain fresh
confirmation. Every response is no-store JSend; current OpenAPI is exported from the Actions/Responders using
`./bin/openapi export`, then checked without rewriting.

The Access Control create, rename and remove handlers append required audit inside their mutation transaction.
The Role and audit repositories share the same PostgreSQL connection and generic DBAL transaction boundary.
An audit write failure rolls back the Role change; handlers publish success only after commit. New records use
`role.created`, `role.renamed` and `role.removed`, with typed actor and Role subject, before/after revisions and
message correlation. They contain no email, credential, Role name or serialized entity. Historical
`role.custom_*` rows remain in place with their original action and context; include both action families when
reading across the cutover. Only new typed records can be hydrated as package `AuditEvidence`. Publication failure or a lost response can occur after a durable commit;
a 500 is not proof of rollback. Reconcile current state under current authorization, never blindly replay. There is
no outbox or guaranteed replay. For create, rename and remove, `CustomRoleService` refreshes authority after
an attempted write, even on conflict or uncertainty, if the authentication context is still current. It preserves
the displayed revision without retry. Name-only create validates the returned UUID and expects no other data.
Rename reads the Role before dispatch and checks that its revision matches the submitted revision. After the
handler succeeds, the response returns the name and revision set by this request, even if another write has
already committed. A current same-name request still goes through the handler and returns the unchanged Role.
A lost creation response may leave a Role whose ID the caller has not received; reconcile the authorized catalog instead
of retrying creation.

See the [protected entry and rename flow](custom-roles/README.md) for the middleware order, predecessor read,
handler-owned transaction and exact response.

## Permission delegation

`PUT` and `DELETE /api/v1/roles/{roleId}/permissions/{permissionId}` require a Bearer credential,
exact protected installation `MANAGE_ROLE_PERMISSIONS`, and closed JSON with `confirm: true` and a canonical
`expected_revision`. Use the exact opaque revision from the authorized membership view. Actor identity comes
only from current authentication; both IDs come from the matched path. The write does not grant or require
catalog-read permissions. Success is no-store JSend with `data: {"revision":"…"}`. It returns this request's
revision, never a newer snapshot. Invalid input returns safe 400; missing targets return 404; stale intent,
ineligible targets, or conflicting state return 409.

The registered Access Control v0.12.0 handlers check the caller's revision within the same transaction as
membership and required audit, including for no-ops. The Actions use the registered `GetRoleById` query first
for one coherent membership/revision view. After synchronous command success, they return the original token
for a no-op or its package-defined successor for a change. A current no-op writes no mutation audit and emits
no success event. A stale request has no mutation effects. Ship matching API and browser assets together:
old confirm-only payloads and null membership success data are not supported. There is no Console or Agent delegation entry;
future entries must authenticate and admit their own caller/operation/installation scope before bus dispatch.
The raw bus remains trusted internal composition, not an exposed authenticated API.

## Browser operation

Open **Roles** (`/admin/roles`) or **Permissions** (`/admin/permissions`) in Administration. Each route
requires its own read permission. The shared table sends ID or creation ordering to the server before
pagination. Free-text search and catalog filters are not supported by these APIs. Browser history stores
only table options, not form values or authority.

Roles offers create, rename and remove separately under the matching permissions. The permission panel reads
current assignments from the dedicated membership endpoint. Managed roles are read-only. Editing a custom role
requires both read permissions and delegation authority, and only managed `ADMIN_SAFE` permissions are selectable.
If membership cannot be verified, neither operation is available. Use **Load more permissions** to see more
Available choices, six eligible choices at a time. A failed or inconsistent catalog page adds no choices and
stops further loading; previously verified choices and verified removals remain usable.

Stage changes with the transfer controls, then confirm them with **Apply changes**. Closing the panel before
Apply discards the draft without a write. The batch is not atomic: before each write, the browser checks the
originating Roles visit, table query and current authority. The first request uses the membership view's
revision; each later request uses only the revision returned for the preceding confirmed write. The server
admits and commits each request separately. A conflict, denial, lost or malformed response, retired visit,
or changed query or authority stops later writes. Review fresh state and confirm a new draft to try again.
An in-flight write can still commit; the browser neither rolls it back nor replays it. After attempted writes,
the browser refreshes authority and reports partial results. A lost response does not suppress the request for
other tabs to refresh their authority if an earlier write was confirmed and the authentication context is still
current. Authentication rejection still follows session recovery. Agent OS clears the protected screen while
it checks authority. Even if Roles returns before the write finishes, the same visit cannot start a second
Apply until the first result has been handled. The host keeps no staged edits or old assignments. When the
same session can still read Roles and Permissions on that visit, an incomplete Apply names which additions
and removals were confirmed, rejected or could not be confirmed, and which were not sent. It reopens the panel
for a fresh membership read only if the original table query was not retired. Leaving Roles retires that
visit, so its result cannot appear on a later visit. A confirmation means the request succeeded, not that
a new audit event exists.

### Staged permission changes

![The first write uses the displayed revision; later writes use only confirmed response revisions](authority-catalogs/role-permission-apply.png)

Existing implementation at `e70b5fa6df49f4491158e94b65d1a3d4d4b56e21`. The image and its
[editable Python](authority-catalogs/role-permission-apply.py) show one write in the shared Apply flow and the
Agent OS host's recovery path. See also the [historical single-write view](authority-catalogs/README.md).

| Step | Source and meaning |
|---|---|
| 1 | [`RolePermissions`](../../packages/react/src/pages/AuthorityCatalogPages.tsx) stages eligible selections locally and submits the displayed membership revision, not the Role table row's revision. The membership read is independent of the Available catalog. |
| 2 | [`ApplicationView`](../../client/src/routes/ApplicationJourney.tsx) admits one outstanding Apply per Roles visit, even if an access check removes `RolesPage` and mounts it again. |
| 3 | [`RolesPage`](../../packages/react/src/pages/AuthorityCatalogPages.tsx) and [`CustomRoleService.applyPermissions`](../../packages/react/src/features/authority/CustomRoleService.ts) check the page, query and authority before each PUT or DELETE. The request carries `confirm: true` and `expected_revision`. |
| 4 | [The API gate](../../src/Adapter/Http/Middleware/Api/Auth/ApiActionSecurity.php) admits each request before the [grant](../../src/Adapter/Http/Action/Api/V1/Authority/GrantRolePermissionAction.php) or [revoke](../../src/Adapter/Http/Action/Api/V1/Authority/RevokeRolePermissionAction.php) Action runs. [`RolePermissionOutcome.execute`](../../src/Adapter/Http/Api/V1/Authority/RolePermissionOutcome.php) reads via the [registered `GetRoleById`](../../config/application/authority_catalogs.php). [`PostgresRoleRepository.one`](../../src/Adapter/Persistence/AccessControl/Role/PostgresRoleRepository.php) reads the revision and membership in one statement. A mismatch stops before command dispatch. |
| 5 | The matching command reaches its [registered handler](../../config/application/custom_roles.php) through the [synchronous command bus](../../config/common/command.php). Access Control [v0.12.0](https://github.com/johnnickell/fight-access-control/blob/3802c3c34b94b5eb8ad74fe2140d2e35f65698c6/docs/role-revisions.md) checks the caller's revision inside the transaction, even for a no-op. A change advances the revision once and saves membership and required audit together. |
| 6–7 | After successful dispatch, `RolePermissionOutcome.execute` returns the expected revision for a no-op or its successor for a change, without rereading the Role. [`RoleMutationResponder.respond`](../../src/Adapter/Http/Responder/Api/V1/Authority/RoleMutationResponder.php) sends it as `data.revision`. `CustomRoleService` uses only that confirmed token for the next request. |
| 8–9 | `CustomRoleService` stops on a failed response or retired guard and refreshes authority after attempted writes. `RolesPage` hands off the outcome; `ApplicationView` checks the originating visit, authentication and fresh read permissions before showing it. The browser discards the draft and does not replay or undo a dispatched write. |
| 10 | If the original query is still current, `RolesPage` reopens the panel with a fresh [`CatalogService.membership`](../../packages/react/src/features/authority/CatalogService.ts) read. That read is for reinspection, not for resuming the previous Apply. |

This source view compresses session refresh, bus routing, repository fences and event delivery. It does not
show failure responses in full or constitute live browser or Symfony evidence.

## v0.11.0 source cutover

TASK-00573 selects Access Control **v0.11.0** (`6258682512e2c8d76a3fa655dd633167bd8f55b6`) and Common
**v1.5.1** (`c73690164a9f112dbf14d774c56a7c01519b88aa`), with manifest constraints `0.11.*` and `1.5.*`.
This release of Access Control requires Common `^1.5.1`. See TASK-00573 for consumer verification status.

### Email-change grant upgrade

`Version20261119155505` discards legacy email-change grants, pending and terminal, on upgrade from the previous
Agent OS schema. Their original requester and old mailbox cannot be recovered from current User state. The data
owner approved discarding those grants only. Old links stop working; User rows, existing reservation claims,
current mailboxes, other credential grants and audit history are not changed. A retained reservation must not be
treated as confirmation authority. This release does not expose a confirmation route.

For an authorized installation upgrade, stop the old HTTP and worker writers, back up, and rehearse
`./bin/database migrate` on a private restored copy. This cutover does not override historical preflights on older
schemas. The migration runs in a transaction, refuses unexpected inbound foreign keys and an existing origin schema,
and makes both origin fields mandatory before commit. A database that already recorded this version does not rerun
it or delete new-format grants. After a committed cutover, there is no downgrade: recovery requires an authorized
restore or forward correction. Local Work verification does not authorize a live installation upgrade.

## Historical v0.8.0 adoption

TASK-00125's baseline selected Access Control **v0.8.0**, source/dist
`319738255e682d587642b67856039f882b9588d6`, and Common v1.3.0. Tagged availability alone is not adapter or deployment
qualification. The installed package provides caller Role revisions, immutable reset `RecoveryAuthority`, current
activation origin, shared User recovery validation and coarse failure notifications. The old v0.6.0 revision hold
remains historical in TASK-00125; qualification results belong to its current completion notes and handoff.

`Version20261021182244` was generated with Doctrine's owning tool. Adoption is an explicit maintenance operation:

1. Stop this installation's HTTP/worker writers; inventory and back up its database and retain the old application,
   lock and external delivery keys together. Test this migration on a private restored copy first. Neither Work's
   guarded test reset nor `./bin/build` migrates an existing development/production installation.
2. Inspect reset history privately: `SELECT count(*) FROM password_reset_grants`. **Any retained row blocks this
   migration**, including terminal rows: the issuing authentication version/email revision cannot be proven from a
   current User. Do not delete history, reset the database, infer values, or bypass the guard. Preserve old binaries
   and data; obtain an explicit installation-specific historical-authority reconciliation decision before proceeding.
3. With a compatible dataset and separate migration authority, install the committed lock and run
   `./bin/database migrate`. The all-or-nothing migration locks affected tables and aborts without partial adoption
   when history is incompatible. No downgrade discards the new persisted authority; recovery requires an authorized
   application/database restore or forward correction.
4. Verify Role IDs, names, ownership, membership and timestamps are preserved, with one newly stored random v4
   incarnation at sequence one per existing Role. Existing activation grants are explicitly classified as private:
   this consumer had no registration issuance path before adoption. Do not use this migration for a database
   modified by unsupported out-of-band registration. Restart only the matching new application/workers after checks.

Reset generations now persist both immutable issuing integers, including terminal history; hydration never consults
the latest User to manufacture authority. All User and reset writers share User-before-grant transaction fences on
one PostgreSQL connection at READ COMMITTED. Direct User authority changes atomically cancel outstanding reset
material; normal package operations retain their required atomic audit/session effects. Delivery validates current
eligible User authority in both claim and outcome transactions. A provider call already admitted outside a transaction
may arrive late, but cannot restore cancelled work or acknowledge a successor. Enable/restore does not reissue reset
authority. The shared reset worker and lifecycle handlers use the current constructor dependencies.

Registration remains unavailable. Required repository contracts are implemented for compatibility and fenced
registration-reference conformance, not registered as a public journey. Invitation mail accepts only stored private
invitation origin; unsupported registration-origin delivery fails closed rather than using the wrong template.

## Verification boundary

Use actual PostgreSQL for Role/recovery conformance, complete-state CAS, reopening, rollback and both writer orders.
The consumer binds the released Role and recovery conformance assertions unchanged; package in-memory evidence is
not substituted. Focused commands shorten iteration; `./bin/build` remains mandatory. Record failed attempts,
coverage gaps, warnings and any unexecuted physical-process/provider/production checks. Independent Review/QA and
installation deployment remain separate from local implementation evidence.
