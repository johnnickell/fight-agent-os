# Managed installation authority

Use this operation when preparing an installation or reconciling managed authority after an approved policy
change. It does not create users, invite anyone, bootstrap a Super Admin, expose Swagger, or enable live Agents.
The required protected-tier and PostgreSQL contracts were qualified in
[TASK-00126](../../planning/tasks/archive/00126-TASK.md), historically with Fight Access Control **v0.5.0** at
`46ffcf75f1e14dbc5b58a5049e05a600ce5cf8a0`. TASK-00078 inspects the current lock/installation at **v0.6.0**,
`dc4621d13851dd08cdf85ed9715ead24b1051e80`, and exercises its current authority and reference-fence contracts.
TASK-00462 exercises this additive catalog on the unchanged current lock: Fight Access Control **v0.8.0**,
`319738255e682d587642b67856039f882b9588d6`, and Fight Common **v1.5.0**,
`06fb5cd3720af9cf8295198f74040d95b64c5155`. Agent storage/reference observations do not qualify credential delivery.

## Planned shared AccessControl catalog

[AccessControl TASK-00263](https://github.com/johnnickell/fight-access-control/blob/develop/planning/tasks/00263-TASK.md)
records the target shared Permission names and fixed Role and Permission IDs. Agent OS adoption retires
`VIEW_DASHBOARD` and `REMOVE_SUPER_ADMIN` without aliases, adds the shared self-profile defaults, aligns session
revocation names, and adopts the shared `ADMIN_SAFE` definition of `READ_SWAGGER`. Preserve Agent OS–specific
project and log Permissions. Do not use sync to silently replace installed IDs or grants; handle those references
explicitly in the adoption work. The catalog and IDs below describe the existing policy, not the adoption target.

## Policy ownership

[`permissions.json`](../../database/seeds/permissions.json) and
[`roles.json`](../../database/seeds/roles.json) are the single desired definition/membership catalog.
[`JsonManagedPolicy`](../../src/Adapter/Authorization/JsonManagedPolicy.php) reads both required files and
[`InstallationManagedPolicy`](../../src/Domain/Authorization/InstallationManagedPolicy.php) validates the
installation defaults and independent live application references into the supported package `ManagedPolicy`.
Console assignment and bootstrap use the canonical `PreviewManagedPolicy` query and compare the typed plan
with the desired installation policy. HTTP catalog and Role entries check protected scope with
[`InstallationPermissionAdmission`](../../src/Adapter/Authorization/InstallationPermissionAdmission.php);
the package cross-user session handlers keep their separate read and revocation authorization callbacks.
No PHP definition or expanded Super Admin membership catalog remains. The original foundation catalog was
[TICKET-00015](../../planning/tickets/archive/00015-TICKET.md)'s 22 permissions; TASK-00591 preserves identities and
ordinary defaults while applying EPIC-00025's complete-Super-Admin amendment:

- Managed `ROLE_USER` (`01a132ed-a1d6-4d5a-ba84-55c8cafc8f43`) receives only `VIEW_DASHBOARD`,
  `READ_OWN_SESSIONS` and `DELETE_OWN_SESSIONS`; these definitions are `ADMIN_SAFE`.
- Managed `ROLE_SUPER_ADMIN` (`01a132ed-a1d6-48d4-8ab3-ee366b77ee3c`) uses `"permissions": "*"`, expanded to
  every current/future managed Permission during validation and applied by the existing reconciler. The current
  catalog has 34 definitions; 28 are `SUPER_ADMIN_ONLY`, including `READ_SWAGGER`,
  `READ_INSTALLATION_INFORMATION`, the four checkout capabilities and the four log capabilities.
  Package/repository invariants reject custom Role membership and direct Agent grants of protected definitions.
- Role lists otherwise contain exact Permission names. The wildcard is accepted only for Super Admin, and its
  manually expanded list is rejected. User membership must remain exactly the approved three; both stable managed
  Role identities are required. Additional managed Roles need explicit lists, never inferred tier-based membership.
- The 30 current live application checks remain independent required references. Omitting a referenced definition
  fails admission, rather than permitting removal. Future unreferenced definitions do not fabricate application
  references. No role-name authorization or new entry path is implied by membership.

Both files must be nonempty JSON lists. Permission objects contain exactly string `id`, `name`, `tier`; Role
objects contain exactly string `id`, `name` and `permissions`. Missing/unreadable/malformed inputs, wrong shapes,
untyped fields, duplicate names/identities/members, unresolved references and invalid protected/default policies
fail before dispatch. There is no empty-policy fallback, startup reconciliation, User backfill or reset. Changes
must preserve stable identities; a rename also requires updating live name-based callers/references.

The IDs were generated once with the owning package's UUID factory, then committed; they are not regenerated
on startup or reconciliation. The initial canonical representation is `ManagedPolicy::toArray()` encoded with
PHP `json_encode(..., JSON_THROW_ON_ERROR)`; its SHA-256 is
`bcf091f15a00e0611174a14344242bff0e448a8b2e3dde2300cc3c64a0129e8b`.
This historical hash identifies the original desired policy, **not** a database snapshot, signed approval or
concurrency token. Project registration uses 25 definitions/references with `READ_PROJECTS`,
`REGISTER_PROJECTS` and `GENERATE_REFERENCE_IDS`, all `ADMIN_SAFE`. TASK-00575 renames the two existing Project
permission identities in place; migrate before running the changed catalog. TASK-00591 now adds all three to
Super Admin through the approved continuing rule; User/custom/Agent memberships do not expand. The former
25-definition policy hash `36c258416583b448910c72ff2c588b7c63e4d3e742e146cdf2152f90dfe4c252` is historical.
The pre-log complete typed policy SHA-256 was
`6ca2bfcf0eb36dd5f089153df489a1e4af480802f34010ba78fa4a0a1369681d`.
TASK-00462 adds four protected definitions without changing those 25 identities or either Role identity.
The post-log typed policy SHA-256 `9265a3f7f27293968e58b781b2aaa0c2632218c84a9e83992b6b7f1a87c3d021`
is historical. TASK-00074 adds the protected, referenced `READ_INSTALLATION_INFORMATION` definition for the
[installation diagnostics API](../api/INSTALLATION_CAPABILITIES.md). TASK-00079 adds the protected,
referenced `PREVIEW_PROJECT_CHECKOUTS`, `READ_PROJECT_CHECKOUTS`, `LINK_PROJECT_CHECKOUTS` and
`DESIGNATE_PROJECT_WORKTREES` definitions. Preview does not grant link authority, and neither TASK expands
ordinary User authority. The current complete typed policy SHA-256 is
`6ef1b5b94fce54fe8574fe4b44a58b472c9145d8203a9ca93b0ae9c9fe6e5eb3`.
See [registration setup and access limits](REPOSITORY_REGISTRATION.md) before attempting these operations.
Preserve existing identities when extending the complete catalog. Before removing a definition or reference,
inspect every consumer check and persisted assignment; do not submit a one-permission replacement policy.

## Protected log intent contract

The four additive definitions are all `SUPER_ADMIN_ONLY`; explicit reconciliation includes them in managed
Super Admin authority, never ordinary User, custom Role or direct Agent grants. No User is promoted and no
permission is created at application boot. Existing current-authority resolution fails closed when an exact
permission is missing or unreconciled. Live references remain independent; no log endpoint
exists yet, so these definitions do not invent live application references or certify operation enforcement.

| Intended operation | Exact capabilities and scope |
|---|---|
| Live reads, search, tail, context, detail and coverage | `READ_LOGS` |
| Archive restore/status and restored reads | `READ_LOGS` + `RESTORE_LOG_ARCHIVES`; requester-owned ready/unexpired scope |
| Live extraction | `READ_LOGS` + `EXPORT_LOGS` |
| Restored extraction | `READ_LOGS` + `EXPORT_LOGS` + `RESTORE_LOG_ARCHIVES`; valid requester-owned scope |
| Verified archive download and necessary bounded catalog/status reads | `READ_LOGS` + `DOWNLOAD_LOG_ARCHIVES`; no restore power required |

Later consuming TASKs must enforce current capability/session/policy and target checks, including private-release
and bounded-output revalidation. Never use Role-name shortcuts. These separate intent checks do not promise
separately grantable audiences under the initial managed Role or prevent copying already disclosed bytes.
Hold, purge, policy, storage, Docker and execution authority remain separate. Catalog delivery is not log-operation
implementation, production enrollment or permission assignment to a User/Agent. Preview first; only an explicitly
authorized operator may apply to a real installation. Controlled test-target reconciliation is not live activation.

## Permission eligibility is not assignment

**The ability to grant a Permission never grants it automatically.** Keep these decisions independent:

- The Permission definition and tier determine the capability and which assignments are permitted.
- Explicit managed Role membership determines installation-approved defaults.
- Authorized Role assignments to Users and direct Permission assignments to Agents determine their grants.

`ADMIN_SAFE` is delegation eligibility, not membership in `ROLE_USER` or a grant to every Agent. Likewise,
`SUPER_ADMIN_ONLY` is a restriction on assignment, not an instruction to add a Permission to a Role. Defining a
Permission, changing its tier or including it in application references must not infer any new membership or
grant to ordinary Users, custom Roles or Agents. Default membership changes need approval. The explicit
EPIC-00025/TICKET-00139 amendment approves a continuing exception: Super Admin includes all current and future
managed Permissions upon reconciliation, independently of tier. It supersedes the former separate approval of
each Super Admin default, not operation/target admission or protected delegation restrictions. It never assigns
that Role to a User. Existing User/Agent assignment operations and Project access remain distinct.

The initial three User defaults remain fixed. TASK-00078's separation of tiers, defaults and live references
is retained; only the independently approved Super Admin default now expands the complete managed catalog.
Do not infer User/custom/Agent grants from definitions or tiers. No invitation atomicity is added: invitation,
Role assignment and completion audit retain their disclosed independent commits and partial/uncertain outcomes.

## Trusted local operation

Only an operator already authorized to access this installation's source, Docker runtime and database should
run these commands. `--internal` is an explicit acknowledgement, not an authentication mechanism. Do not expose
these scripts through HTTP, a public job runner, or automatic startup. There is no end-user permission check or
interactive prompt. Application authorization for later user-facing operations remains separate.

Confirm the intended Compose project and database configuration through trusted local configuration management.
Do not print connection strings or credentials. Install locked dependencies and apply the installation's approved
migrations explicitly before running policy operations. The command itself never migrates or resets a database.

```sh
./bin/managed-policy preview --internal
./bin/managed-policy apply --internal
./bin/managed-policy preview --internal
```

Preview dispatches package `PreviewManagedPolicy`; it performs reads only and emits one JSON line with
`operation`, `policy_sha256`, and `plan`. The plan has `permissions` and `roles`, sorted by canonical name, with
stable IDs, desired names/tiers/memberships and `CREATE`, `RECONCILE`, `REMOVE` or `UNCHANGED` actions.
A fresh installation shows 31 Permission creates and two Role creates. An installation with the prior complete
25-definition catalog shows exactly six Permission creates and Super Admin membership reconciliation; User
membership and prior identities remain unchanged. After apply, preview should show all 31 definitions unchanged.
Inspect this plan before authorizing apply; the preview is advisory and is **not** saved as an executable plan.

Apply synchronously dispatches package `ReconcileManagedPolicy`. Its planner re-reads state inside the canonical
Doctrine transaction and owned PostgreSQL reference/optimistic fences protect writes. The original 22-definition policy's historical successful output was:

```json
{"operation":"apply","policy_sha256":"bcf091f15a00e0611174a14344242bff0e448a8b2e3dde2300cc3c64a0129e8b","status":"applied"}
```

Access Control v0.12.0 binds apply to a PostgreSQL transaction that takes an installation-wide advisory lock
before the first inventory read, including on an empty installation. An overlapping apply rolls back with a
conflict; the lock releases at commit or rollback. Repeat apply leaves definitions, memberships and timestamps
unchanged. The tagged package emits
`ManagedPolicyReconciled` **after commit even for a no-op**; this is an in-process event, not a durable audit/outbox
receipt. There is no managed-policy subscriber installed. The console does not print raw events or serialize
`CommandFailedEvent`, whose package payload can contain private failure details. Future subscribers must not
log that payload unredacted.

| Exit | Meaning |
|---|---|
| `0` | Preview succeeded (whether drift exists or not), or apply completed |
| `1` | Operation/setup failed; only a fixed diagnostic is emitted |
| `2` | Invalid arguments; safe usage text is emitted, without dispatch |

Arguments must be exactly `preview --internal` or `apply --internal`; extra, repeated or unknown options are
rejected. stdout contains only successful JSON; stderr contains fixed application errors or usage. PHP runtime
warnings and exception details are not printed or logged by this entry point. Docker itself can emit operational
status/errors outside the PHP boundary; do not enable verbose secret-bearing Compose diagnostics for receipts.

## Conflict and recovery

Custom/unmanaged definitions are never silently claimed. Name/ID conflicts, malformed stored definitions,
protected promotions with incompatible membership, obsolete assigned Roles, and obsolete Permissions still
referenced by code, Roles, Features or Agents fail safely. The planner may preview an Agent-referenced removal,
but the repository rejects its application atomically. Identity collisions require an explicit authority/data
reconciliation decision; changing stable IDs or deleting assignments merely to make apply pass is not recovery.

On failure, preserve the intended policy and investigate through trusted, redacted operational access. Do not
retry in a loop or bypass package/repository fences. A competing write may require a fresh preview and an
explicit retry. Write failures roll back partial authority. A failure **after commit** (event delivery, output,
process or transport loss) cannot undo the committed policy; treat an uncertain result as unknown until a new
preview establishes current state. Apply is idempotent, but a zero exit is not deployment, bootstrap, or independent
security acceptance.

## Verification boundary

`tests/Unit/Authorization/InstallationManagedPolicyTest.php` protects typed identity/default contracts;
`ManagedCatalogTest.php` exercises invalid desired inputs and future-Permission policy expansion. `ManagedPolicyConsoleTest.php` covers dispatch selection, argument rejection, deterministic output
and redaction. `tests/Integration/Postgres/ManagedPolicyTest.php` crosses real package buses/handlers and owned
repositories: database-enforced read-only preview, exact creation, repeat stability, name/tier/membership drift,
removal/reference fences, unmanaged collisions, malformed data, Swagger delegation rejection, injected rollback,
stale preview and three controlled two-connection interleavings. The log extension also exercises read-only
upgrade preview from the frozen prior policy, unchanged prior rows/ordinary User assignment, and rejection of
each protected log capability through the package custom-Role grant bus, custom Role persistence and actual
direct Agent writes. Protected log name/tier drift is repaired under the same reference fences. The Agent fixtures
are storage-only test data, not enrolled live credentials. No product tests of container wiring, scripts, migrations or tools are added.

Run `./bin/database test-reset` before focused PostgreSQL tests after a gate cleans the test schema. Use
`./bin/phpunit --filter ManagedPolicy` for this boundary and `./bin/build` for the complete gate. Actual counts,
warnings and local operational receipts belong in [TASK-00036](../../planning/tasks/archive/00036-TASK.md).
