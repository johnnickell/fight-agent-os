# ADR 0002: Define PostgreSQL consistency and durable effects

- **Status:** Accepted
- **Date:** 2026-09-24
- **Decision owners:** Fight Agent OS maintainers
- **Acceptance:** Explicitly reaccepted by the human maintainer after the package-owned delivery revision under TASK-00011 on 2026-09-24

## Maintainer audit ownership clarification

[ADR 0001's audit amendment](0001-application-ownership-and-orchestration.md#maintainer-accesscontrol-audit-amendment)
supersedes atomic Agent creation/Team/template/Permission composition and a package reviewed-source/no-op audit
requirement. Creation, owned Team assignment and Permission application commit separately; Agent OS owns truthful
partial completion, use exclusion and recovery. Agent OS owns template review/reconciliation evidence, while
AccessControl owns actual Permission changes and their audit. No cross-owner atomic review transaction is required.
This does not weaken required state/audit atomicity within an owner or required old-mailbox notice-intent atomicity.
Supported notice participation and exact request-ID cancellation are agreed but not implemented/released; actual
supplier release, Composer adoption, consumer persistence and runtime qualification remain required. Earlier
source observations below retain their historical subjects, not current absence claims.

## EPIC-00023 transaction and admission amendment — TASK-00564

Under the approved [EPIC-00023](../epics/archive/00023-EPIC.md),
[engineering standards](../../docs/engineering/STANDARDS.md#handler-owned-transactions-and-audit) own the shared
current transaction contract. The original acceptance and exact package/version evidence below remain history.
These are specific amendments, not removal of PostgreSQL, migration or credential-recovery guarantees:

- Replace the ORM-specific universal boundary with generic `TransactionalUnitOfWork`, invoked by the registered
  owning CommandHandler around aggregate persistence and required audit/justified intent. Qualified Common
  Doctrine and DBAL-only implementations are alternatives for actual needs. All participants use the same
  connection. The handler's unit of work alone commits or rolls back the transaction. Participants may use
  savepoints on that connection: releasing a savepoint does not commit, and the handler can still roll back all
  writes. A second unit of work, an independent commit, or an independent flush is not allowed.
  DBAL-only availability must be qualified in TASK-00572; it is not supplied by this amendment.
- Repositories remain collection-like aggregate persistence boundaries. Complete-state comparisons, uniqueness,
  coupled authority/session writes, reference integrity, grant succession and claim/outcome fences remain actual
  business consistency, not redundant locks to delete indiscriminately.
- Entry adapters own caller authentication and permission/scope admission. Remove any requirement solely to
  serialize ordinary permission revocation through a command's commit or repeat blanket admission in Application/
  bus filters. This does not remove intrinsic package consistency, one-time use, stale-generation fencing or
  required atomic audit. Stronger operation-specific guarantees need their own justification.
- Required audit belongs to explicit handler coordination, not inference from a transaction callback's returned
  event. The current consumer Role audit decorator is not the target; preserve its required atomicity until the
  qualified package-handler replacement in TASK-00573. A second consumer transaction or post-commit subscriber
  cannot fill that supplier gap.
- Ordinary creates use adapter-generated typed IDs in void commands and uniqueness/fresh-query reconciliation,
  not universal original-result replay. Credential delivery's stable generation, claims, encrypted material,
  leases, stale-outcome fencing and recoverable at-least-once attempts remain separately required.
- The secret-free serializable message rule does not prohibit the upstream synchronous non-serializable
  authentication/password/token operation exception. Keep those inputs invocation-scoped and never persist/log
  them as message, View, event or audit payloads. Provider materialization still follows its qualified package API.
- Successful events remain after commit; post-commit exceptions do not prove rollback. External effects remain
  outside business transactions, with their actual recovery guarantees, never exactly-once promises.

Original migration/schema/guard requirements still apply; qualify migrations and tooling directly with their
owning tools, not product tests of architecture, wiring or tooling. Historical release prerequisites and source
snapshots below describe their recorded subjects, not today's lock or an assertion of newly available APIs.

## Agent persistence and restoration supplement — TASK-00227

**Status: Accepted for implementation; live qualification remains open.** The maintainer explicitly accepted
proposal `3487b1f1df60f1735bae82d16c9cf36473d6f813` for [TICKET-00059](../tickets/archive/00059-TICKET.md), including
the in-place rename to `agent_permissions`. The maintainer directed:

> Use the existing controls for fresh admission if they can prove a late delivery or restarted old process can’t act on stale authority. If they fall short, show me the specific gap and propose the smallest fix. Keep any hold scoped to the affected operation. This accepts the design for implementation. Live qualification is still open.

This decision does not complete [TASK-00227](../tasks/archive/00227-TASK.md) or permit a migration, switch, restore or
Agent runtime admission. The maintainer later amended only the rule that a recovery history gap blocks all
restored Agent traffic; see [resuming existing HMAC authentication](#resume-existing-hmac-authentication).
The original acceptance, including `agent_permissions`, stands. ADR 0002's v0.2.0 baseline and Agent deferral,
[TASK-00126](../tasks/archive/00126-TASK.md)'s storage-only receipt, and [WF-033](../wayfinder/tickets/archive/WF-033-define-agent-operation-adoption-boundary.md)'s
v0.5.0 observations describe their original subjects, not the present lock or live operation readiness.

### Use the locked current contract

Agent OS source `3daf32a413aa70d9451fdd5295311319a0420ab8` already locks `johnnickell/fight-access-control`
**v0.12.0** (`3802c3c34b94b5eb8ad74fe2140d2e35f65698c6`) and `johnnickell/fight-common` **v1.5.1**
(`c73690164a9f112dbf14d774c56a7c01519b88aa`). In both cases the local release tag resolves to the same commit
as the source and dist references. Access Control v0.12.0 was the highest locally available tag, not a remote
freshness assertion. Its tag requires PHP `>=8.5`, Common `^1.5.1`, PSR HTTP Message `^2.0` and PSR HTTP Server
Middleware `^1.0`. Select those already locked versions for implementation; no dependency update is proposed.
Verify a clean locked `composer install`, platform requirements, exact installed references and existing foundation
behavior in the implementation checkout before qualifying adapters. If a needed seam fails qualification, stop:
select a separately approved tagged supplier change by capability, inspect its transitive changes, commit any
necessary manifest/lock changes together, and qualify the new composition. Do not patch vendor, move to an
unreleased branch, or select a second/legacy canonical reader.

The tagged `AgentRepository`, `AgentCredentialOperationRepository`, `AgentCredentialOperationReadRepository` and
`AgentOperationContractRepository` are the public persistence contracts. The compatible tuple is storage **1**,
canonical **2**, destination **1**, a positive generation reconciled for the exact live incarnation, and the
intersection of persisted and actual local capabilities (`operation-storage-v1`, `atomic-authority-v1`,
`bound-cipher-v1`, `ordered-sink-v1`, `material-maintenance-v1`). Both writer repositories must agree on that
cohort. Read-only status is not admission. No bootstrap defaults, legacy fallback, or cached readiness.

Use registered package provisioning, rotation, name and Permission handlers and supported public lifecycle,
delivery, recovery and maintenance operations. `ProvisionAgentHandler` and `RotateAgentCredentialHandler`
coordinate issuance and optional typed audit through `TransactionalUnitOfWork` with after-commit facts. Bind
real required audit, including attributable actors where required; optional injection is not enough. The
already wired Common `DbalTransactionalUnitOfWork` rejects nested transactions and distinguishes uncertain
outcomes. Use exactly the shared `Doctrine\DBAL\Connection` in
[`config/common/persistence.php`](../../config/common/persistence.php), including reference checks, operation
persistence and audit. Agent OS owns entry admission, real adapters and operational admission, not package
transitions. Keep provider calls outside business transactions; qualify any in-transaction crypto as local and
bounded. If the tagged authorization, cipher or transaction seams cannot honour this order and boundary, stop
for the supplier owner rather than wrapping the handler. Follow [ADR 0001's audit amendment](0001-application-ownership-and-orchestration.md#maintainer-accesscontrol-audit-amendment): package issuance, owned Team assignment and package
Permission application commit separately. Keep activation/use closed until truthful setup completion. An
unchanged Permission set creates no package mutation audit; owned template review evidence remains separate.

### Rename the assignment table in place

Keep `agents`. Name its direct Permission join table `agent_permissions`, matching `role_permissions`.
[Version20261011021031](../../database/migrations/Version20261011021031.php) created
`agent_permission_assignments` with a primary key on `(agent_id, permission_id)`, `ON DELETE RESTRICT`
foreign keys to both authorities, and the `idx_agent_permission_assignments_permission` lookup index.
[TASK-00229](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00229-TASK.md) adds a **new forward Doctrine migration** with PostgreSQL
`ALTER TABLE agent_permission_assignments RENAME TO agent_permissions`. The same relation keeps its rows,
keys, restrictions and index; existing constraint and index names can stay. Do not edit the applied migration,
copy rows, or add a compatibility view, second table or second reader. The old name in TASK-00126's receipt
and TASK-00496's recorded source snapshot describes those historical subjects.

| Verified current path | Switch with the migration |
|---|---|
| [`PostgresAgentRepository`](../../src/Adapter/Persistence/AccessControl/Agent/PostgresAgentRepository.php) | Assignment existence lookup, replacement delete/insert and ordered assignment hydration. |
| [`PostgresPermissionRepository`](../../src/Adapter/Persistence/AccessControl/Permission/PostgresPermissionRepository.php) | Agent reference lookup when restricting tier to `SUPER_ADMIN_ONLY`, and the `NOT EXISTS` guard on Permission removal. Preserve both guards. |
| [`AuthorityRepositoryTest`](../../tests/Integration/Postgres/AuthorityRepositoryTest.php), [`PostgresAgentRepositoryTest`](../../tests/Unit/Persistence/PostgresAgentRepositoryTest.php), [`PostgresPermissionRepositoryTest`](../../tests/Unit/Persistence/PostgresPermissionRepositoryTest.php) | Direct integration fixture insert and unit SQL expectations for those adapter behaviors. |

Switch schema and callers in one fenced deployment interval, not a rolling mix. Drain reads as well as writes
that can reach the relation (including Permission policy/removal paths and pooled/prepared queries), then run the
migration under separate migration authority with a bounded lock wait. Verify schema and matching binary set
before admitting those paths. After an interruption reconcile the committed migration ledger, catalog, preserved
rows/restrictions and deployed binaries under the same exclusion. If the change did not commit, continue from
the verified old state; if committed, finish forward with the matching binary, not a rollback to old callers.
Anything ambiguous stays held. The restored schema has the same compatibility requirement; neither an older
backup nor undoing a rename can reinstate superseded authority. A never-admitted foundation can resume affected
foundation paths on the verified new schema without admitting Agent operations.

### Persist exact state and original outcomes

- Use versioned PostgreSQL migrations and `Agent::reconstitute()` with exact timestamps, revisions, state,
  encrypted envelope and assignment IDs. Read compound snapshots coherently. `Agent::provision()` starts at
  credential revision 0 and Permission revision 1; a package `ACTIVE` row does not mean consumer activation
  or use is allowed.
- Add an operation relation keyed by the exact package scope and operation ID (or the package's unambiguous key
  encoding). Preserve canonical version and exact canonical request, original issuance, typed origin (including
  deliberate null), immutable destination ID/binding revision, unique global delivery ID, unique originating
  Agent/credential ID/revision, credential/delivery disposition, state revision, attempt/lease/admission,
  deadlines, receipt, failure and cleanup acknowledgement. Preserve predecessor/successor correlation and
  never reuse credential identities. Store the separately encrypted delivery copy and wrapping key version
  separately from authentication envelopes. Hydrate with `AgentCredentialOperation`'s validated public
  constructor and typed values; round-trip every disposition including material-free and terminal ones. Unknown
  versions are not absence. Enforce identities and references in PostgreSQL, with commit-time integrity for
  correlated inserts if needed: the package inserts the Agent before the operation in the same transaction.
- Keep one positive reservation counter per stable destination ID across Agents, scopes and rebindings. Keep
  immutable binding history and permanent scoped-key/delivery tombstones. The owning handler commits issuance,
  reservation, operation/material and required typed audit together. `PostgresAuditEvidenceRepository` already
  stores typed records including correlation in its bounded JSON context; qualify size, exact round trips and
  rollback, preserving original message, actor, subject, action, outcome and operation key where present. Never
  infer audit from a success event or add a fabricated audit on replay. For direct credential replacement,
  retire the exact predecessor operation/material on the same connection before the Agent successor write.
  A later failure undoes both. An uncertain result permits scoped original-key resolution, not fresh issuance.
- Supply separate secret-free projections from the same authoritative snapshot. Filter due work on exact
  scope/binding, current credential and current stable-slot order **before** limiting; order by due time then
  global delivery ID. Maintenance uses delivery-ID keyset order and can see obsolete copies. Count all references
  to a wrapping version, not a work page. Close new references before recount and wait for in-flight key use
  and authentication-envelope dependencies before destruction. Missing storage or unsupported data is not zero.

### Fence every writer before subordinate locks

Acquire the shared transaction-duration cohort fence first, including direct calls and no-ops. Control changes
use its exclusive side. On the same connection, take the applicable managed-policy apply fence, Permission
reference/tier fence, Role reference fence, then User/delegation/consumer-scope authority, Agent, stable slot
and original operation, then key-version fences. Predeclare the required set, use one deterministic ID order
within each tier, and never acquire an earlier tier after a later one. Resolve required identities under the
appropriate earlier fence before locking; restart the whole eligible operation if the lock set changed, not an
uncertain commit. Read authoritative state after acquisition; compare complete expected state (including the
no-op check), exact reference definitions and current destination/credential/claim/deadline. Update references,
revisions and relevant authority epochs in that transaction. Hold to commit/rollback. Use non-reusable epochs
for Permission/tier, delegation, scope, destination and key admission: revoke then regrant must not match an old
allow. Bind delivery and continuation to the cohort generation as well. This is for credential, delivery,
restoration and current-use consistency, not ordinary permission-revocation-through-commit.

| Participants at the inspected consumer revision | Required boundary |
|---|---|
| [`PostgresAgentRepository`](../../src/Adapter/Persistence/AccessControl/Agent/PostgresAgentRepository.php) supports add, rename, credential and direct Permission replacement; its reference fence and Agent-row locks do not check operation correlation. `getOperationContract()` throws `UNAVAILABLE`. No Agent operation repository or Agent credential handler binding was found in the shared config/routes. | Replace storage-only writes, including direct calls. Require exact current operation on names (including no-ops), lifecycle and Permission mutations; use the same Agent fence for operation/worker changes. |
| [HTTP](../../config/routes/01-api-v1.php) Role create/rename/remove and Permission grant/revoke, User Role add/remove and lifecycle/restore; invitation, activation, password and session paths change human authority. Permission HTTP routes are reads; definitions can change by policy or repository. `PostgresFeatureRepository` also writes Permission references. | Cover direct Permission/Role/User/Feature mutations and actual supporting grant/session writers when they change relevant authority. Retain full reference checks; don't treat a read preview or an ordinary-entry decision as worker delegation. |
| Managed catalog loading, [`ReconcileManagedPolicy`](../../config/common/command.php), its [adapter](../../src/Adapter/Persistence/PostgresManagedPolicyUnitOfWork.php), [managed-policy CLI](../../scripts/managed_policy.php), bootstrap reconciliation and Console invitation/Role assignment. | Take cohort before the existing policy apply lock even for empty/no-op apply; preserve one real transaction per owning command. Inventory effective catalog/config deployment writers as well as apply. |
| Existing human credential-delivery Console worker, [migration CLI](../../bin/database), separate [membership inspection](../../config/application/console_invitation.php) and [authentication-admission](../../config/application/authentication_requests.php) connections, storage/admin connections, and current or restarted HTTP/CLI/worker processes. | Keep independent inspection read-only and rate-limit writes isolated from business transactions. Drain all relevant writers, including jobs and raw SQL outside the graph. Schema changes and direct access need separate fenced operator authority, not possession of app credentials. |
| Agent delivery/maintenance, delegation and Team/Project/Harness scope/activation, ordered sink/destination reassignment and key enrollment/disable/destruction are future Agent participants; the package ports do not prove local bindings. | Enroll every real process and writer before opening the gate. Fence scope, receipt and current use alongside authority writes; holders and retired destinations must not regain authority from late staged effects. Refresh the inventory when any participant changes. |

### Keep the witness outside the restore target

Use one existing, qualified custody boundary if available: an inspectable control record and append-only safe
committed history, under a platform custody owner independent of app/restore roles, storage and backup
permissions. Use existing operator authority and supported native tools for changeover, not a new controller
service or per-switch approval layer. No platform is qualified here. An app backup or last-seen counter cannot
substitute: restoring the app can erase the latest issuance, accepted delivery or revocation while leaving a
plausible local tuple. Require custody that survives app rollback and rules out rollback of its own evidence
and allocation record before reuse.

| Authoritative owner | Minimum evidence |
|---|---|
| Platform custody and storage owners | Keep closure, allocation and attestation records against their expected predecessors and exact switch identity, including abandoned allocations. Record the highest generation, exact attachment/incarnation and DB endpoint/database/system/timeline identity, contract tuple, allowed binary/role and participant set, verified source/sink coverage boundaries and exclusion/reconciliation result. Bind a never-reused incarnation at every attach/restore to the actual attachment using trusted platform observations. A copied database ID, DSN, system ID or volume name alone does not prove identity. |
| Application PostgreSQL (source of committed facts); platform custody (independent capture) | Keep exact safe committed changes in transaction order from a consistent baseline: scoped original key, canonical request/marker and issuance, credential/Agent/revision/origin and predecessor/successor correlation, binding and delivery IDs, reservations/order, authority and revisions (including assignment, delegation, scope, key and destination epochs), dispositions, claim/admission revisions and deadlines, safe receipt/failure/cleanup records, permanent tombstones and correlated typed audit. Keep original facts, not just hashes, counts or the latest row. |
| Sink, key and protected-entry owners | The sink retains authoritative acceptance/order, receipts, cleanup and tombstones outside the app restore. The witness binds the exact coverage used and retains exact safe app-side acknowledgements. Reconcile against sink originals, including late effects. Key and protected-entry owners supply authoritative current key-version status and destination, activation and protected-use fences and high-water evidence wherever restoring the app could roll them back. |
| Protected app backup and key owners | Recover needed encrypted auth/delivery state from protected recovery sources and key material from its existing owner. Never copy credentials, ciphertext, bearer claims, keys, broad tables or raw WAL into the witness. Missing material needed for exact recovery is a hold, not permission to reconstruct or reissue. |

Candidate capture: tie a consistent baseline to the start of a PostgreSQL logical stream, with `pgoutput`
publications limited to reviewed safe columns and relations. Qualify actual settings, replica identities,
retention, transaction boundaries and schema changes (including the rename). Prove coverage of every relevant
writer and change, including retirement and deletion; DDL, truncation and source changes must not silently
break coverage. Append each complete committed batch with authenticated source identity and position before
acknowledging it; duplicate positions must match exactly. After affected writers drain, the database owner
establishes the end boundary (for example, a safe switch marker committed in the same captured stream under
exclusion). Custody must observe that exact marker and the continuous stream through it, not guess from the
latest position it received. Link any new baseline to the reconciled old one under exclusion. An empty table,
lagging capture, a lost slot/WAL interval, mismatched duplicates or missing sink coverage cannot prove
completeness. If the source is lost with an unprovable tail, keep protected effects closed. This capture is
evidence, not another business store or work queue; the capture tooling still needs qualification.

### Enforce admission and switch with native controls

The trusted deployment boundary must bind allowed binaries to non-owner database login roles and connection
routes that old binaries cannot reuse or reacquire on restart. Keep owner/migration/restore access separate.
Close affected ingress, revoke old logins and effective grants or memberships as needed, drain or terminate
sessions (including pools, direct connections and jobs), and resolve prepared transactions. Inspect effective
grants, ownership, bypasses and session/transaction state with authorized PostgreSQL tools. Prove restarted
binaries cannot reconnect with write authority. `NOLOGIN` does not drain existing sessions; a cohort lock cannot
constrain a nonparticipant or an owner. Current Compose's initialization login and volume prove none of this.

Each protected operation needs fresh, request-bound admission from that trusted boundary for the independently
attested live attachment, generation, tuple, history coverage and participant set. Obtain it outside the business
transaction, bind it to the qualified session, and require both repositories to check still-live local
admission and the current DB tuple under the cohort-first fence. No provider call in the transaction. Qualify
a revocable, drainable boundary: if custody is unavailable or uncertain, refuse new handles and deny further
protected checks, including after restart. No startup grant, restored token or time-only lease. Treat a write
already at commit as in flight until its actual outcome is known. At external handoff or use, the sink, key
and protected-entry owners must enforce the current generation and applicable binding/order, claim, key,
activation and use authority at their own boundaries. DB exclusion cannot stop an already-started provider
call or a credential already at the sink. Fence late arrivals, account for accepted work and drain in-flight
use before changing storage or readmitting authority. If a needed boundary cannot enforce this, keep the
operation unavailable rather than relying on a process label.

#### What the existing controls prove

At the accepted proposal revision, [`PostgresAgentRepository`](../../src/Adapter/Persistence/AccessControl/Agent/PostgresAgentRepository.php)
returns `UNAVAILABLE` for operation-contract lookup, but its direct writes do not consult that lookup.
The [reference locks](../../src/Adapter/Persistence/Locking/AuthorizationReferenceFences.php) and
[policy apply lock](../../src/Adapter/Persistence/PostgresManagedPolicyUnitOfWork.php) coordinate participating
transactions; neither verifies fresh admission for the live attachment. The shared [DBAL binding](../../config/common/persistence.php)
uses the configured database URL. The [Compose definition](../../compose.yaml) configures an initialization
role, not a binary-bound admission decision. This is a source-level gap, not evidence that an old process has
write access on any deployed target.

- **Protected database operations and cohort switch:** Reuse the existing deployment and PostgreSQL controls
  if they can separate the qualified binaries' non-owner connection route from retired binaries' routes.
  If they share write access, the smallest correction is to separate those roles/routes and remove the old
  sessions and effective write access at the database or trusted connection boundary. A new-code check alone
  cannot exclude old code. [TASK-00228](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00228-TASK.md) supplies the missing per-operation witness
  check at the shared repository boundary; [TASK-00231](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00231-TASK.md) brings every relevant writer
  under the fence. The affected switch and readmission wait for [TASK-00232](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00232-TASK.md) and
  deployment/DB owners to prove, on the authorized target, that retired binaries cannot recover write
  authority on restart, existing sessions and transactions are resolved, and qualified callers obtain fresh
  revocable admission bound to the actual attachment.
- **Late external effects and current use:** The local [delivery wiring](../../config/application/credential_delivery.php)
  is for human invitation and password-reset mail. No Agent sink, receipt lookup or cleanup binding was found
  in the inspected configuration. A fresh DB check cannot fence a call that has already left the app. Reuse
  the existing sink's controls if they suffice; otherwise enforce current generation and applicable
  binding/order at the sink's atomic stage or cleanup boundary. An old arrival may only be inert or resolve
  its original outcome; it cannot select current material, recreate a tombstoned entry or acknowledge stale
  authority in the app. Delivery/cleanup waits for the sink and worker owners in [TICKET-00060](../tickets/archive/00060-TICKET.md)
  to prove that behavior and preserve exact original outcomes through delay and restart. Materialization,
  activation and use that depend on unverified authority wait for the key and protected-entry owners to
  prove the current key and use checks where each effect occurs, including [TICKET-00061](../tickets/archive/00061-TICKET.md)'s
  independent activation and current-use controls. No separate admission service is assumed.

These holds do not stop independent foundation operations or component implementation. Restore remains a
separate hold for protected effects: custody, database/storage and boundary owners must supply complete
independent history and reconcile it against the actual isolated target and live external authorities in
TASK-00233 before protected readmission.

With affected entries closed, the operator uses the durable custody record and the exclusive cohort fence.
Each custody update must atomically compare the expected prior record and append the transition, so two operators
cannot reserve the same generation or publish against a superseded closure.

1. Confirm independent closure and verify DB/session and external exclusion. Establish complete history through
   the closed-source boundary before switching or readmitting protected effects. A supported restore can proceed
   in quarantine while that history is incomplete; this does not permit protected readmission.
2. For a protected switch or readmission, reserve a generation above every independent allocation, including
   abandoned ones, for this exact switch and attachment. While closed, reconcile, write and verify the matching
   local tuple. Publish the matching independent attestation with verified history and participants before
   permitting fresh protected admission.
3. After interruption, reread custody, attachment, DB tuple, catalog/ledger where applicable, and actual fences
   under exclusion. Compare with the recorded switch and expected predecessor. Resume only a proven missing
   step. If a reservation can no longer serve that exact switch, leave it spent; allocate a higher one only
   after resolving the evidence. No blind replay, generation decrement or inferred success from a matching DB
   tuple, successful backup or restarted process.

| Hold | What waits and what clears it |
|---|---|
| Unverified restore | Restored-target traffic stays quarantined until storage/DB and deployment owners verify integrity, attachment, recovery, schema and safe routing. Protected effects also need exact app, custody and live sink/key/use reconciliation and independent attestation of the newer incarnation/generation. |
| Incomplete independent history or unknown maximum | No generation publication, protected admission or claim of absence. Custody, source and external owners must prove complete baseline-to-end coverage and a non-rolled-back allocation maximum for protected admission. The history gap alone does not block the existing HMAC path described below. |
| Failed exclusion | No affected DDL, reassignment or reopening of either cohort. Deployment and affected boundary owners remove the bypass, confirm grants/routes and restart denial, and prove session/transaction and external-effect drain or fencing. |
| Uncertain switch or rename | No affected reads/writes against ambiguous schema and no protected readmission against an ambiguous cohort. Reconcile both durable records and the actual attachment, catalog/migration state, binaries and fences before the next step. |
| Unknown current authority for a protected effect | No delivery/materialization, key operation, activation or current use that depends on it. The owning boundary verifies exact current authority and accepted/outstanding outcome from authoritative evidence; do not retry under a new identity. |

### Restore offline and preserve the foundation

Candidate physical path: pinned PostgreSQL 17 `pg_basebackup` in plain format with streamed WAL and manifest,
`pg_verifybackup` with checksum and WAL validation, `pg_controldata` for cluster observations, and supported
same-major boot/recovery into a separate quarantined volume. The pinned local Compose image contains the 17.12
binaries and advertises those backup/verification options. No server or dataset was probed. Qualify actual
replication access, WAL retention and coverage, tablespaces, storage mounts, permissions and isolated boot with
the storage owner before use. A backup file or successful manifest check is not restore or business proof.
Preserve the original data and keep the old endpoint fenced throughout. Stop recovery if required WAL is missing
for a consistent recovery point, the image or attachment is wrong or uncertain, or a relevant writer cannot be
excluded. A bootable target alone is not safe to route traffic to. For protected readmission, compare actual
restored authority to independent records and the live sink, including late effects. Missing keys, incomplete
app/audit or sink/receipt/tombstone history, or ambiguous authority hold the affected protected effects. Recover
forward exactly; preserve original facts/deadlines and maximum orders/epochs without inventing data,
reconstructing secrets, or issuing again. Protected readmission requires complete reconciliation and a newer
matching witness.

Before any cutover, obtain a safe inventory from the installation, database, sink and key owners: exact deployed
binaries and roles/connections/jobs, migration and cluster/volume identities, aggregate row and correlation
counts, orphan/mismatch counts, and independent sink/history provenance and high-water coverage. The selected
design checkout had no Compose containers, networks or volumes; this is neither a count of real installation
rows nor proof of no previous effects. No main or production storage was inspected. Preserve foundation data,
audit, reference restrictions and unrelated behavior. A never-admitted installation can keep existing human
foundation writers with their reference restrictions and Agent effects disabled. An uncertain or closing active
cohort must hold its relevant writers instead of pretending it was never admitted. Introduce additive schema and
prechecks with Agent writes unavailable and make the rename in the fenced interval above; remove uncorrelated
Agent writers at cutover, never run both versions. Authorized read-only inspection can continue when it does not
interfere with the fence. Unrelated writes and services may continue only if they do not share affected roles,
tables, authority or conflicting locks; drain shared paths where they cannot actually be separated. No blanket
shutdown. Unknown or incompatible Agent rows, schema, key state or external history require an explicit owner
decision on preservation and supported resolution. No discard, reset, synthesized backfill, permissive legacy
reader or lossy protected readmission.

### Resume existing HMAC authentication

After supported recovery of an already qualified deployment, resume its existing ordinary stateless Agent HMAC
authentication by default. Replay available database recovery logs, document the remaining loss window, and
reconcile known credential changes. Before reopening affected traffic, ensure keys known to be revoked or
compromised cannot authenticate. If a known key cannot be blocked individually, hold the affected path or cohort
as narrowly as the deployed controls allow. Unrelated service can continue.

The maintainer accepts that an unknown revocation lost in that window can leave a key valid. The loss window
alone is not a global hold and does not require mass reissue. Each ordinary stateless HMAC request still looks
up the authoritative recovered credential; do not add a second recovery check per request or fall back to
stale binaries or attachments. Verify restore integrity, exact attachment identity, schema, matching qualified
binaries and safe routing first. Use qualified existing controls; do not introduce a service for this exception.

This exception does not enable a feature for the first time or authorize any restore or reopening. It does not
permit activation, protected current use, credential writes, delayed delivery/cleanup or replay. These keep their
existing checks and require exact reconciliation before protected readmission, including authoritative replay
state where required. If a route cannot separate ordinary HMAC verification from a held protected effect,
keep that route held rather than weakening the protected boundary.

### Implementation and evidence gates

| Slice | Deliver and prove |
|---|---|
| [TASK-00228](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00228-TASK.md) | Shared cohort resolver and fence on the one DBAL connection; both repositories agree or reject mismatched, stale, missing and uncertain independent evidence. Prove against real competing PostgreSQL connections; do not open the runtime gate. |
| [TASK-00229](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00229-TASK.md) | Own the forward `agent_permissions` rename, matching adapter/fixture changes, and exact original issuance/retirement and audit schema. Verify the preserving upgrade on existing rows with Doctrine/PostgreSQL directly. Exercise assignment existence, ordered hydration and atomic replacement; reject missing, stale or unsafe references, tier escalation and removal of assigned Permissions; verify unchanged Role/Feature safeguards and unreferenced removal. Retain same-key, slot order, audit rollback and commit-uncertainty checks. |
| [TASK-00230](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00230-TASK.md) | Exact delivery/maintenance snapshots and safe bounded reads, full-key reference accounting and permanent tombstones; prove races with stale claims and closed keys. |
| [TASK-00231](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00231-TASK.md) | Complete actual writer and participant inventory and fence adoption; prove direct/no-op/regrant races through real entries and independent connections. Incorporate the recorded Team and protected-use dependencies. |
| [TASK-00232](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00232-TASK.md) | Operate the protected stop/switch protocol, including the schema/binary boundary: prove old-binary restart exclusion, session/worker/effect drain, independent capture and crash-safe generation publication on the exact installed boundary. |
| [TASK-00233](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00233-TASK.md) | Authorized separate-target PostgreSQL backup/restore drill behind real sink history; witness, delayed effects, receipt/cleanup, activation and current-use denial, plus exact protected reconciliation and failure stops. Prove the separate existing-HMAC recovery rule above. |

[TICKET-00060](../tickets/archive/00060-TICKET.md) supplies real enrolled holder/destination/key and ordered sink,
worker delivery, receipt recovery and maintenance/cleanup controls; its [TASK-00241](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00241-TASK.md)
final composition follows restoration work. [TICKET-00061](../tickets/archive/00061-TICKET.md) supplies actual signed
request/replay protection, exact activation, current broker use and protected MCP entries; successful
cryptographic authentication alone grants no continuing use. Keep the runtime `UNAVAILABLE` until both sets,
all writers and the actual restore composition have independent evidence. No primitive depends on the final
composition to implement its own contract. The database/platform owners must provide the safe live inventory
and qualify exclusion, witness and backup mechanics on an explicitly approved target. Sink, key and
protected-entry owners must supply independent history and current-use proof. Neither design acceptance nor
a green repository check supplies those results.

## Context

Fight Agent OS must persist the foundation identity, authorization, session, grant, audit, and required-delivery
state owned by Fight Access Control without weakening that package's repository contracts. The locked dependency
baseline is Fight Access Control `v0.2.0` at `c986b488ef8490c16c7a69e4675b5348f8d6dbf5` and Fight Common `v1.2.0`
at `a2cd615d9b5064c9c30e994655536176249cd73b`.

The package contracts require more than ordinary create/read/update behavior. They include complete expected-state
comparisons, independently advancing revisions, transaction-duration reference fences, coupled user-authority and
session insertion, one-time grant succession, deterministic latest-generation resolution, historical credential
digest detection, and rollback with the caller's Unit of Work. Required email or other provider effects must also
survive a process failure after business commit but before immediate dispatch.

This decision specializes [EPIC-00003](../epics/archive/00003-EPIC.md), the closed
[WF-004 decision](../wayfinder/tickets/archive/WF-004-define-application-foundation-architecture.md),
[TICKET-00009](../tickets/archive/00009-TICKET.md), and the ownership boundary in
[ADR 0001](0001-application-ownership-and-orchestration.md). It gates schema and adapter work beginning with
[TASK-00012](../tasks/archive/00012-TASK.md).

The locked package does not yet expose a viable durable-intent integration. `InvitePendingUserHandler` owns and
commits the user, activation grant, encrypted delivery state, and audit transaction, then emits `UserInvited` only
after commit. The grant state survives a crash, but `v0.2.0` has no deterministic due-work discovery, committed
lease, stale-claim fence, or recovery runner contract. `DeliverUserInvitationHandler` claims delivery, invokes
`InvitationDeliveryInvoker`, and records success or failure inside one transaction, so binding that invoker to an
external provider violates the no-external-effect rule.

Fight Access Control's accepted `EPIC-00006`, `WF-009`, and `WF-010` planning on `develop` at
`182748eec05aeeeed1390b9d104f68ca219d2a0d` resolves the missing boundary for proposed `v0.3.0`: existing
package-owned grant delivery state, not a consumer outbox, is the authoritative durable queue for invitation,
password-reset, and email-change credentials. That plan is implementation-ready but is not yet a tagged dependency
available to Agent OS.

## Decision

### PostgreSQL and schema authority

PostgreSQL is the authoritative durable store for local development, integration tests, and production. Production
persistence, constraint, transaction, locking, and competing-write claims require PostgreSQL evidence. SQLite may
be used only by genuinely database-independent unit tests and never as evidence for these contracts.

Doctrine Migrations is the only schema-evolution path. Every table, column, index, constraint, trigger if one is
unavoidably selected, and data migration is versioned. Identifiers are `snake_case`. Runtime requests, repository
constructors, application boot, and tests must not create or update schema opportunistically. Deployment or an
explicit guarded development/test command applies migrations before application traffic.

Database constraints are authoritative for stable identifiers, canonical names, unique credential digests,
idempotency identities, membership uniqueness, and references. Repository checks improve errors but never replace
constraints. Migrations must give important constraints stable names so adapters can translate only known
violations into contract-safe conflicts; raw SQL, values, credentials, connection details, and internal identifiers
must not cross the Adapter boundary.

### One connection and one transaction boundary

One container-scoped Doctrine `EntityManagerInterface` owns one DBAL `Connection`. Every ORM mapping, targeted
DBAL repository operation, audit write, and durable-intent write participating in a use case receives that exact
connection. Opening an independent write connection inside a business operation is prohibited. Separate
connections are allowed only for explicit read-only operational work or controlled concurrency tests and never to
pretend that their writes belong to the caller's transaction.

`DoctrineTransactionalUnitOfWork::commitTransactional()` is the canonical transaction boundary. The Application
handler or justified orchestrator invokes it once around all required state, audit, and durable-intent writes. Its
`EntityManager::wrapInTransaction()` flushes and commits on success and rolls back on failure. See the
[amendment above](#epic-00023-transaction-and-admission-amendment--task-00564) for the current transaction contract.

Fight Access Control `v0.2.0` handlers type the deprecated Fight Common `UnitOfWork`, although inspected handlers
call only `commitTransactional()`. Until a tagged package release accepts `TransactionalUnitOfWork`, composition
must bind that exact package capability to a narrow Adapter compatibility implementation that delegates
`commitTransactional()` and `isClosed()` to the singleton `DoctrineTransactionalUnitOfWork`. Its deprecated
`commit()` operation must fail closed rather than flush outside the canonical boundary. This is required
compatibility, not an owned alias for the package contract, and is removed when the stable package signature is
upgraded. The deprecated `DoctrineUnitOfWork` must not become a second transaction authority.

Fight Access Control `v0.3.0` now requires `TransactionalUnitOfWork` directly. The temporary compatibility binding
is removed: composition binds Fight Common's `DoctrineTransactionalUnitOfWork` directly as the sole transactional
capability on the shared EntityManager/DBAL connection. The paragraph above records the original `v0.2.0` decision,
not a current requirement for a deprecated binding.

Events preserve their package or application ownership. Immediate in-process dispatch and any provider attempt
occur only after a successful commit. A post-commit callback is an optimization, not recovery authority. The
current package handlers cannot be surrounded by an Agent OS transaction, decorated through audit persistence,
or followed by an event subscriber to manufacture the missing atomicity; those approaches respectively create a
nested transaction, hide delivery policy in an unrelated repository, or retain the crash window.

### Mapping policy

Repositories implement the installed package interfaces directly and return exact package entities or declared
`ResultSet` values, never persistence records. ORM is preferred only where external mapping of the package entity
faithfully represents all state and transitions. Package source is not modified and persistence attributes are not
added to it. Adapter-private row models are allowed only behind an explicit mapper that reconstructs the public
entity through supported package APIs.

Reflection writes into package private state, PHP serialization, duplicated aggregate policy, and lossy shadow
state are prohibited. If the locked package cannot be reconstructed exactly through supported APIs or qualified
external ORM mapping, implementation stops for a separately authorized upstream package change and tagged release;
it does not guess. Join tables, claim tables, and durable-intent rows are Adapter persistence models and must not
leak into Domain, Application, HTTP, logs, or events.

Use ORM for faithful aggregate scalar hydration and ordinary identity lookups where it remains transparent. Use
DBAL on the shared connection for compare-and-swap statements, explicit lock acquisition, multi-row succession,
`FOR UPDATE SKIP LOCKED` claiming, constraint-sensitive inserts, and queries whose ordering or locking contract is
clearer in SQL. Choosing DBAL does not move Domain transition rules into SQL: adapters verify the package-produced
predecessor/replacement transition, then enforce authority and atomicity against stored state.

All paginated queries use an explicit deterministic order; no repository relies on physical row order. Unless a
contract later specifies a stronger user-visible order, permission, role, and user pages order by `created_at,
id`, active sessions by `created_at, id`, and managed subsets by the same keys. `getByIds()` removes repeated input
identifiers and preserves first-requested order while omitting missing identities. Latest grant lookup uses an
explicit per-user generation number, then stable ID as a defensive tie-breaker; uniqueness prevents two latest
generations.

### Contract inventory and persistence strategy

| Contract | Mapping and authoritative constraints | Comparison, locking, and ordering |
|---|---|---|
| `PermissionRepository` | Permission identity, canonical name, managed flag/tier, and timestamps are externally mapped; IDs and canonical names are unique, and managed tier/flag shape is checked | Adds and lookups may use ORM. Replacement is a DBAL conditional update comparing the complete expected tuple. Remove takes the shared permission-reference fence, compares the complete row, and succeeds only when no role membership references it |
| `RoleRepository` | Role scalar state is mapped separately from a unique role-permission join table with foreign keys to both authorities; role IDs and canonical names are unique | Add/replace/validate take the permission-reference fence and lock referenced permissions in stable ID order. Replacement compares the complete expected role and exact membership set. Remove takes the role-reference fence and rejects assigned roles. Containing/managed/page queries use explicit stable ordering |
| `UserRepository` | User scalar state, password hash, lifecycle, authentication/assignment/email revisions, role assignments, and canonical/live-reservation email claims are persisted. A normalized email-claim table gives one unique canonical value across canonical addresses and live reservations; assignments have unique pairs and foreign keys | Complete-state conditional operations update only the allowed field group and exact revision increments. A per-user authentication-authority transaction lock serializes authority replacement, reset scans, confirmation, and coupled session insertion. Role assignment uses the role-reference fence. `replaceAuthenticationAuthorityAndAddRefreshSession()` uses targeted DBAL on the shared connection so neither half can commit alone |
| `RefreshSessionRepository` | Session ownership, current one-way credential digest, historical used digests, expiry, authentication version, remembered/revoked state, and revision are persisted with unique IDs/digests and user references | Replacement is `UPDATE ... WHERE id = ? AND revision = ?` plus complete immutable-state checks and exact `+1` revision. Active scans evaluate both expiries and revocation at the supplied time. Current and used digest indexes support exact lookup without storing raw credentials |
| `ActivationGrantRepository` | Purpose-specific grant generations and owned delivery generations store only package-approved credential digests plus recoverable encrypted delivery ciphertext; IDs, delivery IDs, per-user generation numbers, and per-user historical digests are unique and user references are enforced | A per-user grant transaction lock plus latest-row `FOR UPDATE` serializes add, replace, `replaceWithSuccessor`, and `addSuccessor`. The adapter compares complete security-relevant predecessor state and exact next revision. Terminalization and successor insert are one transaction. The locked `v0.3.0` contract must additionally govern due discovery, committed leases, retry timing, and expected outcomes |
| `PasswordResetGrantRepository` | Separate purpose-specific tables use the same safe shape without sharing activation identity or credential namespaces accidentally; raw reset credentials are never stored | A per-user reset-grant transaction lock plus latest-row `FOR UPDATE` enforces complete-state replacement, terminal append, and atomic succession. Purpose, ownership, exact next revision, terminal state, and historical digest freshness are checked before mutation. The locked `v0.3.0` contract must add the same recoverable delivery lifecycle without merging purpose namespaces |
| `EmailChangeGrantRepository` | The qualified `v0.3.0` mapping persists package-owned email-change grant and delivery generations, encrypted material, reservation references, stable delivery identity, and terminal ciphertext destruction; email-change provider wiring remains deferred | Per-user email-change fences and complete-state conditional writes protect request, replacement, cancellation, expiry, claim, retry, and outcome transitions. Due-work behavior must match the package contract rather than an Agent OS variant |
| `AuditEvidenceRepository` | Append-only rows store actor ID, action, explicit `user` or `agent` subject type and ID, and bounded deterministic string context. Agent subjects intentionally have no Agent foreign key because Agent persistence is deferred | Inserts participate in the enclosing transaction. No update/delete repository operation is exposed. Context rejects secrets, unsupported values, and configured size excess before persistence; stable created-at/ID ordering supports later operations without implying an audit UI |

The authorization fences are PostgreSQL transaction-scoped advisory locks in separate fixed namespaces for
permission references and role references. All participants acquire the applicable global fence before row locks,
and multi-row locks use ascending stable IDs. Per-user authentication and purpose-specific grant fences use
transaction-scoped advisory locks derived from a collision-resistant stable key and separate namespaces. Schema
foreign keys and unique constraints remain the final authority. This fixed acquisition order prevents a permission
or role from disappearing between validation and mutation and avoids deadlocks caused by inconsistent lock order.

A normal stale predecessor, invalid transition, missing reference, duplicate identity, or known constraint race maps
to the repository's declared `false`, absence, or known safe Domain/Application conflict. It does not expose which
secret-bearing value collided. Unknown driver errors are internal failures, logged only through sanitized
correlation context, and are not reclassified broadly by SQLSTATE alone.

### Durable credential delivery intent

The authoritative durable queue for invitation, password-reset, and email-change credentials is the delivery state
owned by each Fight Access Control grant generation. Agent OS must not create a parallel credential outbox. The
originating package handler atomically commits aggregate state, encrypted delivery material, and required audit
evidence through the shared `commitTransactional()` boundary; that committed package state remains recoverable if
post-commit event dispatch never occurs.

Integration is blocked on separately authorized completion and qualification of Fight Access Control EPIC-00006, a
tagged stable `v0.3.0` release, and an Agent OS lock update. That release must provide the accepted package contract:

- secret-free deterministic bounded discovery across pending, due-retry, and expired-lease invitation, reset, and
  email-change generations;
- a short transaction that claims one exact generation with an opaque token, lease deadline, attempt metadata, and
  compare-and-set revision, and commits before provider invocation;
- package-controlled decryption only after that committed claim and only for the invocation lifetime;
- a provider-neutral consumer capability receiving the immutable delivery-generation ID as stable idempotency
  identity and returning typed delivered, retryable, or permanent outcomes;
- a separate expected-state transaction that accepts only the matching live claim token and revision, rejects stale
  claimants, records safe outcome/audit evidence, and destroys ciphertext on delivered or permanent outcomes;
- package-owned bounded increasing backoff for retryable outcomes until the owning grant expires, with expired claims
  becoming discoverable for safe recovery; and
- direct package command/handler ownership without an Agent OS alias, duplicated lifecycle policy, outer transaction,
  or post-commit event as recovery authority.

Raw credentials, hashes, ciphertext, access/refresh tokens, provider secrets, credential-bearing URLs, plaintext
mail bodies, and arbitrary provider messages are prohibited in Commands, Events, Queries, safe Views, audit context,
and ordinary diagnostics. Consumer provider adapters hold plaintext only during invocation and must honor the stable
idempotency identity. A crash after provider acceptance but before outcome commit may produce another attempt after
lease recovery, so the guarantee is durable at-least-once delivery, never exactly once.

Post-commit package events may request immediate processing, but a bounded Agent OS scheduler must use package due-
work discovery and dispatch the same direct package handlers after restart. Agent OS owns PostgreSQL repository
adapters on the shared connection, provider implementations, operational scheduling/capacity, and composition; the
package owns discovery semantics, claims, leases, retry timing, terminal policy, stale-outcome fencing, credential
materialization, and handler orchestration.

Fight Access Control includes all three credential families to avoid incompatible public delivery models. Agent OS
may defer email-change product/provider wiring, but its persistence mapping must not invent a different lifecycle.
The exact `v0.3.0` public types must be taken from the qualified tagged release, not guessed from planning or patched
in `vendor/`. Until that release is locked, TASK-00016 and TICKET-00011 remain `needs-info`; independent guarded
PostgreSQL and `v0.2.0` repository work may continue after this ADR is accepted.

Durable audit evidence committed through `AuditEvidenceRepository` is the authoritative audit effect for the current
foundation. No external audit-publication provider is demonstrated, so this ADR does not create a speculative second
outbox for it. A future external audit sink requires separately accepted requirements for durable publication,
idempotency, retention, and recovery rather than reusing credential delivery state.

Delivered, permanent, expired, replaced, revoked, and cancelled credential generations retain only package-approved
secret-free historical status and audit evidence; ciphertext is destroyed when the package contract makes work
terminal. This ADR selects no age-based purge of package grant history. Any later purge requires explicit retention
requirements and must never remove pending, retryable, or live claimed work.

### Guarded test databases

Integration tests use a dedicated PostgreSQL database and role, never development or production credentials. The
test role is granted ownership only of the test database and has no privilege on known development or production
databases. Secrets remain external to the repository and logs.

Before connecting for migration or reset, tooling requires explicit test mode and parses configuration to require
an allowlisted test host/service, dedicated test role, and database name ending `_test`; it refuses known local,
staging, and production names and roles. After connecting but before mutation, it verifies server-reported host,
`current_database()`, and `current_user` against the same allowlist. Any missing, ambiguous, or mismatched signal
fails closed.

A deterministic reset drops and recreates only the guarded test schema, reapplies every migration from zero, and
loads only explicitly requested fixtures. Tests may use transaction rollback where behavior permits, but
transaction/concurrency suites use isolated committed fixtures and deterministic cleanup. Destructive reset never
runs from application requests or ordinary boot. Controlled races use separate real PostgreSQL connections and
bounded synchronization, not sleeps.

## Alternatives considered

### SQLite for fast repository and concurrency evidence

Rejected. Its types, constraints, lock behavior, isolation, and SQL differ from PostgreSQL and cannot establish the
production contract. Database-independent unit tests may still use no database or an intentional in-memory fake.

### Request-time schema creation or ORM schema update

Rejected. It makes application traffic mutate infrastructure, bypasses reviewable migration history, and produces
non-deterministic environments.

### ORM-only generic repositories

Rejected. Generic identity persistence does not express complete expected-state comparison, reference fences,
coupled writes, grant succession, deterministic claiming, or safe conflict translation. ORM remains useful where
mapping is faithful; targeted DBAL is required for explicit atomic contracts.

### DBAL row arrays as Domain entities

Rejected. Persistence records would leak across the Adapter boundary and could bypass package invariants. Exact
reconstruction is mandatory; unsupported reconstruction requires an upstream release rather than reflection or
serialization tricks.

### One global optimistic version for every aggregate

Rejected. The package intentionally exposes independent authentication, role-assignment, email-reservation,
canonical-email, session, and grant revisions plus complete-state preconditions. A universal version would either
reject unrelated valid work or fail to enforce the actual authority being changed.

### External effects inside the database transaction

Rejected. PostgreSQL cannot roll back accepted email, HTTP, filesystem, or provider effects, while a slow provider
would hold locks and increase deadlocks. Provider work starts only after commit.

### In-memory post-commit events without durable discovery

Rejected. A process can fail after commit and before dispatch. Persisted package delivery state closes that window
only when deterministic discovery and claim/recovery contracts can find and process it after restart.

### Consumer-owned credential outbox

Rejected. It duplicates package-owned grant delivery state, creates two lifecycle authorities requiring
reconciliation, and makes recovery depend on consumer registration. The qualified package state is the sole
credential queue.

### Event sourcing or a general job platform

Rejected. The foundation needs authoritative current state and one bounded recoverable-delivery mechanism, not an
event store, projectors, or speculative background infrastructure.

### Exactly-once delivery

Rejected. The provider-success/record-success boundary cannot be made atomic with PostgreSQL. The honest guarantee
is durable at-least-once attempts with stable idempotency identity.

## Consequences

- Persistence and concurrency behavior are production-faithful and directly testable against PostgreSQL.
- Repository implementations are more explicit than generic CRUD and require disciplined SQL, lock ordering, and
  contract tests.
- Existing package delivery state remains the single credential-work authority; Agent OS does not reconcile a
  duplicate outbox.
- Once the required tagged package release is locked, aggregate state, encrypted delivery material, and audit evidence
  commit or roll back together, while provider invocation and outcome persistence use separate later phases.
- External credential delivery survives the commit/dispatch crash window after that integration, but provider
  effects may be attempted more than once.
- Fight Access Control `v0.2.0` is insufficient for recoverable provider integration; attempting to work around it
  in Agent OS is a stop condition rather than an implementation option.
- External audit publication is deferred rather than supported by a speculative generic outbox.
- Test setup is slower than SQLite but deterministic and structurally guarded against destructive target mistakes.
- Stable package reconstruction is a hard qualification gate; a missing supported path causes upstream work rather
  than a brittle local workaround.
- The temporary `UnitOfWork` compatibility binding is visible and removable instead of creating a second hidden
  transaction authority.

## Enforcement

| Rule | Enforcement owner |
|---|---|
| Guarded PostgreSQL lifecycle, migrations, shared connection, compatibility binding, permission/role mappings and reference fences | [TASK-00012](../tasks/archive/00012-TASK.md) |
| User, email-claim, assignment, refresh-session, authentication-authority, and coupled session contracts | [TASK-00013](../tasks/archive/00013-TASK.md) |
| Activation-grant generations, encrypted delivery state, complete-state comparison, and succession races | [TASK-00014](../tasks/archive/00014-TASK.md) |
| Purpose-separated password-reset generations, terminal append, comparison, and succession races | [TASK-00015](../tasks/archive/00015-TASK.md) |
| Audit evidence plus qualified `v0.3.0` cross-family due-work/claim/outcome persistence integration after the tagged package prerequisite is locked | [TASK-00016](../tasks/archive/00016-TASK.md) |
| Provider adapters, direct package-handler composition, scheduled discovery, recovery operation, observability, and redaction after the same prerequisite | [TICKET-00011](../tickets/archive/00011-TICKET.md) |
| PostgreSQL suite and complete quality-gate enforcement | [TICKET-00013](../tickets/archive/00013-TICKET.md) |

Every implementing TASK must test migrations from zero, exact round trips and absence behavior, known constraint
translation, rollback, and each selected competing-write strategy. Concurrency tests use controlled independent
connections and assert final authoritative state. Direct review must verify no request-time schema path, no
external effect inside transactions, no raw secret in intent/audit/logging, and no SQLite concurrency claim.

## Deferred concerns

`AgentRepository` and Agent credential/nonces are deferred because the approved foundation does not yet persist
Agent authorities. Audit evidence still accepts Agent subjects without requiring an Agent row. Email-change product
routes and provider wiring remain deferred, but the qualified `v0.3.0` `EmailChangeGrantRepository` persistence
contract is included so Agent OS does not invent an incompatible credential lifecycle. `UserRepository` email
reservation and confirmation state also remains required for exact round-trip persistence.

Exact migration names, PostgreSQL server version, Doctrine Migrations version, table/column dimensions, operational
trigger, worker cadence/capacity, and provider enrollment are implementation details for their owning
TASKs so long as they preserve package-owned retry timing and this decision. Package APIs needed for exact
reconstitution or recoverable credential delivery require separately authorized upstream work, a tagged stable
release, and an updated lock; they must not be patched in `vendor/`. External audit publication and its retention
policy remain deferred until a provider requirement demonstrates a separate durable-publication boundary.

## Evidence reviewed

- [EPIC-00003](../epics/archive/00003-EPIC.md), [WF-004](../wayfinder/tickets/archive/WF-004-define-application-foundation-architecture.md),
  [TICKET-00009](../tickets/archive/00009-TICKET.md), and [ADR 0001](0001-application-ownership-and-orchestration.md).
- Locked Fight Access Control `v0.2.0` repository contracts and entities for permissions, roles, users, refresh
  sessions, activation grants, password-reset grants, and audit evidence, including package in-memory contract
  fixtures used to clarify complete-state, fence, rollback, and latest-generation behavior.
- Locked invitation, password-reset, and email-change originating/delivery handlers and subscribers, whose
  transaction ownership, event timing, missing due-work discovery, and in-transaction invokers prove that `v0.2.0`
  lacks the required recovery contract.
- Fight Access Control `develop` at `182748eec05aeeeed1390b9d104f68ca219d2a0d`: accepted EPIC-00006, WF-009,
  WF-010, TICKET-00007, and TASK-00037 through TASK-00039 planning for package-owned `v0.3.0` credential delivery.
- Locked Fight Common `v1.2.0` `TransactionalUnitOfWork`, compatibility `UnitOfWork`,
  `DoctrineTransactionalUnitOfWork`, and deprecated `DoctrineUnitOfWork`.
- Current `config/common/persistence.php`, which already constructs one DBAL connection and EntityManager but uses
  SQLite and has no production repository mappings; TASK-00012 owns replacing that scaffold under this decision.
- [TASK-00012](../tasks/archive/00012-TASK.md) through [TASK-00016](../tasks/archive/00016-TASK.md) and
  [TICKET-00011](../tickets/archive/00011-TICKET.md), used to assign implementation and verification ownership.

## Acceptance

The human maintainer explicitly reaccepted ADR 0002 on 2026-09-24 after reviewing the package-owned durable queue,
its Fight Access Control `v0.3.0` release prerequisite, and the corrected downstream ownership. Acceptance covers
the PostgreSQL/persistence decisions and permits independent schema/repository work beginning with TASK-00012. It
does not claim that upstream EPIC-00006, a tagged package release, the dependency update, schemas, adapters,
providers, workers, or operational tooling are implemented; TASK-00016 and TICKET-00011 remain `needs-info` until
the package prerequisite is satisfied.
