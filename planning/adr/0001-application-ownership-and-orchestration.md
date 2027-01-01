# ADR 0001: Define application ownership and orchestration boundaries

- **Status:** Accepted
- **Date:** 2026-09-23
- **Decision owners:** Fight Agent OS maintainers
- **Acceptance:** Explicitly accepted by the human maintainer under TASK-00009 on 2026-09-23

## Maintainer AccessControl audit amendment

The maintainer explicitly approved the ownership below after the audit of AccessControl
`14b009627a0052fece8a4409b77b35c4b4196e78` and Agent OS
`4796ca0bedf7eb0c0f8768f0f9fb0728565de737`. Those revisions are historical audit references, not permanent
supplier facts. This amendment supersedes conflicting creation/reconciliation requirements in TASK-00253,
TASK-00258, TASK-00303 and their parents; earlier approvals and verification receipts remain history.

- **Creation:** Agent OS owns Team assignment and template Permission application. Package Agent creation,
  owned Team assignment and package Permission application use separate transactions. AccessControl need not
  commit all three atomically or ensure exactly one Team at Agent commit. Teams and templates stay in Agent OS.
  Agent OS records partial completion, blocks activation/use while setup is incomplete and recovers the same
  retained intent without duplicate issuance or a false rollback/completion claim. Completed setup has one Team;
  deliberate unassignment of an established Agent is still forbidden.
- **Reconciliation:** Agent OS owns template review history and reconciliation evidence, including reviewed
  no-change outcomes. AccessControl owns complete Permission replacement and audit of actual Permission changes.
  Its audit need not contain Team/template/Project review facts; a no-op must not fabricate a mutation. Qualify
  each owner's actual consistency boundary and report incomplete evidence/uncertain attribution truthfully,
  rather than requiring one cross-owner transaction or inferring success from matching current state.
- **Agreed supplier work, not implemented or released:** remove redundant invitation and registration-recovery
  authorization checks under AccessControl ADR 0010. Permission is checked at entry; an admitted ordinary request
  may finish after concurrent revocation, while later requests check afresh. Supply supported participation for
  consumers to save required old-mailbox notification intent atomically with email-change request/confirmation;
  Agent OS retains notice storage, sending and recovery. Make `CancelEmailChange` identify the exact email-change
  request ID so stale cancellation cannot cancel a newer request. These are approved supplier changes, not APIs
  consumers may assume already exist. Real business consistency and required audit/notice atomicity remain.

### Current source check and remaining qualification

Rechecked clean checkouts at AccessControl `c2971971c271ecf7020bb9025b3a7e470d75b9a4` and Agent OS
`2ca8f636541bb26b98c59ca9720ba1212068bf9c`. At final recheck AccessControl had advanced to
`c760244fcdc740cfc315081b6ecb8713218fe71c` with no committed tree difference from the inspected revision.
Concurrent supplier planning edits were present and left untouched; the inspected source findings are unchanged.
AccessControl paths below are relative to that supplier:

| Current source evidence | Planning consequence |
|---|---|
| `src/Adapter/Mcp/Tool/Agent/AgentToolPermissionCatalog.php` accepts external bindings; `AgentDetailScope`, `AgentTaskReadScope` and `AgentNoticeReadPolicy` expose scoped-read ports | TASK-00245 no longer waits for source implementation of these ports; tagged contract and real host/client admission still need qualification |
| `EmailChangeGrant/CommandHandler/RequestEmailChangeHandler` and `CancelEmailChangeHandler` record self-service audit when audit storage is enabled | TASK-00273/00280/00281 must enable and qualify real required storage, not describe self-audit as absent |
| `Application/AccessControl/EmailChangeGrant/EmailChangeConfirmation.php` calls `matchesReservation()` with the current reservation revision | TASK-00289 retains tagged/consumer race qualification, not a claim that this comparison is absent |
| `Domain/AccessControl/Agent/Agent.php::provision()` starts Permission-assignment revision at 1; `ReplaceAgentPermissionsHandler` owns transaction/audit and delegates staging to an internal coordinator | TASK-00303 uses positive assignment revisions and the public handler; credential revision 0 is a different contract |
| Role create/rename/remove handlers support typed Role audit; managed-policy preview, required detail reads, strict bounded pages, synchronous authentication/session/password operations and explicit credential status/discovery contracts exist | TASK-00573 and TASK-00576–00581 still need actual tagged-contract adoption and consumer proof, not blanket source-absence claims |

Unqualified method names in this table are under `src/Application/AccessControl/` unless a full path is given.
Current correction/recovery handlers still invoke `InvitationAdministrationAuthorization` and
`RegistrationRecoveryAuthorization`; no supported old-mailbox notification participant was found in the email-change
operations; `CancelEmailChange` still carries only actor/User IDs. The three agreed amendments above remain gaps.

Local supplier tags end at v0.8.0 and the changes are under `Unreleased`; no v0.9.0 tag was found locally.
This is not remote release verification. A planned v0.9.0 is not release evidence. The Agent OS Composer lock
and consumer code are unchanged by this planning update. Keep every existing status, dependency and qualification
hold until the owning work records exact qualifying tag/source/transitive requirements, deliberate Composer
adoption, consumer implementation, real PostgreSQL/runtime evidence and independent acceptance as applicable.
Optional supplier audit injection alone is not durable required audit. No workflow or upstream work is started here.

Planning-only verification: `./bin/planning-check --write` refreshed the Board; `./bin/planning-check` passed
with 775 records, 507 active and current generated views; `git diff --check` passed. No product build, runtime
qualification, dependency adoption, independent acceptance or release verification was performed by this update.

## EPIC-00023 architecture amendment — TASK-00564

John's approved [EPIC-00023](../epics/archive/00023-EPIC.md) changes the following requirements of this ADR.
[Engineering standards](../../docs/engineering/STANDARDS.md#architecture) own the current shared contract;
this amendment records which earlier decisions changed, not implementation acceptance.

- **Ownership/names:** use aggregate-first Domain and matching Application homes, collection-like repositories,
  registered coordinating handlers and capability-first adapters. Project replaces the business Repository term;
  canonical Fight contracts remain direct, without forwarding aliases. Application may use supported PSR contracts.
- **Admission:** every entry adapter owns authentication, operation permission and target/scope admission before
  trusted bus dispatch. The original exclusion of permission decisions from Actions, and any blanket second
  Application/bus authentication/permission gate, are superseded across entries, not only safe reads/invitations.
  Keep genuine Domain/package invariants and reusable business policy with their owner. Ordinary admitted requests
  may finish after concurrent revocation; do not serialize that race through commit. Real business locks remain.
- **Coordination/transactions:** registered CommandHandlers coordinate aggregates, repositories and required audit
  through canonical generic `TransactionalUnitOfWork` on one shared connection. No combined Store/UoW, audit-by-
  callback-result decorator or repository interception substitutes for explicit coordination. Qualified Doctrine
  and DBAL implementations are alternatives, not two authorities or a requirement to replace ORM. Success events
  remain after commit; external-effect recovery and post-commit uncertainty remain explicit.
- **Creation/results:** entry adapters generate typed creation IDs in void commands. Ordinary lost responses use
  uniqueness and fresh authorized queries, not immutable original-result journals. Required audit and separately
  justified filesystem/Git/publication recovery are not removed.
- **Dispatch exception/failures:** ordinary messages use configured buses. Preserve public synchronous,
  non-serializable sensitive-input operations; never put raw passwords/tokens in messages for uniformity.
  Safe typed Views, direct qualified Common failures and one safe reporting owner follow standards; Domain
  exceptions stay Domain-owned and transports retain deliberate mappings. This is not today's error-format cutover.
- **Compatibility:** Agent OS may deliberately break application contracts at any stage, updating owned consumers
  and removing superseded paths after verification. Preserve/migrate needed durable data or obtain explicit disposal
  authority. Upstream packages keep their own compatibility obligations.

The original acceptance, scoped TASK-00118/TASK-00060 decisions, package ownership, non-disclosure and genuine
business/external-effect guarantees remain recorded below. Their original text is historical wherever the exact
requirements above supersede it. In particular, neither the original HTTP prohibition nor scoped-only admission
exceptions restrict the new all-entry rule. Current source and unavailable supplier APIs remain correction/
qualification work under TICKET-00133 through TICKET-00136; prose does not prove conformity.

## TASK-00119 lifecycle precheck amendment — 2026-11-09

The operator explicitly permits an authoritative last-administrator query before package disable dispatch,
without count/check/mutation atomicity or serialization across concurrent requests. Concurrent prechecks may
both pass; no final-administrator guarantee follows. Owned Application policy retains self-target rejection
and that precheck, not duplicate entry permission admission or a lifecycle forwarding service. HTTP declares
DISABLE_USERS or ENABLE_USERS once on its respective Action. Package commands still traverse configured buses
and own lifecycle/session/required audit atomicity and post-commit events. No displayed whole-account revision
is required; concurrent unrelated email changes must not reject disabling or be lost. Preserve the supported
complete-state repository contract using the shared per-user fence before transactional snapshot loading,
not a narrowed CAS, stale authentication-version overwrite or nested transaction. This scoped amendment does
not change delete/restore, role removal or any sibling TASK. See [TASK-00119](../tasks/archive/00119-TASK.md).

## TASK-00060 invitation admission amendment — 2026-11-03

The maintainer explicitly separated mutation from reading and rejected redundant admission/forwarding in this
existing PR. For invitation status and retry/resend/pending-email correction, entry adapters establish trusted
actor, exact operation permission, validated input, installation target scope and independent rate admission.
HTTP uses one permission declaration per Action, enforced by `ApiActionSecurity`; READ_USERS governs every
user/status/page read, while mutation APIs require only MANAGE_USER_INVITATIONS and acknowledge with no data.
The page's management controls need both. Every new nontrusted entry must implement its own admission before
dispatch; a caller-supplied actor is not authority. The configured in-process bus is trusted, not a public API.

Ordinary admitted work may finish after concurrent revocation. No second Application permission lookup or
revocation-through-commit serialization is required for this scoped path. The historical package correction callback
binding trusts adapter-admitted dispatch; its redundant authorization contract is superseded by the maintainer audit
amendment above, but remains installed behavior until the agreed supplier change is released and adopted. It carries
no ambient permission flag or transaction wrapper.
Package handlers still own lifecycle, uniqueness, generation comparison, atomic user/grant/audit writes and
post-commit events. Actual business locks and bounded throttle transactions remain necessary.

Use existing package commands/queries/Views directly. Delete the union forwarding service and redundant
composite projection/read service; the page deliberately reads the merged safe user-detail API and nullable
package delivery status separately. These reads are not a cross-request snapshot. Void command return means
completed configured dispatch, not proof of a particular observed repository effect, provider receipt or winner.
Do not peek after commands to fabricate a result; read outcomes separately with READ_USERS. Expected rejection
and post-commit uncertainty retain intentional safe mappings; internal LogicException must not be broadly masked
as conflict. No package upgrade or whole-application refactor is authorized by this amendment.

This supersedes conflicting original admission/orchestration wording below only for the named invitation path.
Original approvals and TASK-00118's separate read correction remain historical and applicable in their scopes.
See [TASK-00060](../tasks/archive/00060-TASK.md) and [current API contracts](../../docs/engineering/INVITATION_API.md).

## TASK-00118 single permission declaration — 2026-11-03

The owner's **“Fix it in both actions”** correction makes `#[RequiresPermission('READ_USERS')]` on each
safe user detail/directory Action the single permission declaration. Existing `ApiActionSecurity` enforces
that metadata against authoritative current request state before Action execution, validation and package
query dispatch. Do not repeat `AuthenticatedPermissions` or installation-permission enforcement in either
Action or relocate those duplicate checks into a helper. A second lookup does not establish atomic
authorization; no atomic authorization-and-read snapshot is promised. Each new request resolves authority anew.
Package/Domain invariants, mutation and non-HTTP authorization contracts remain unchanged.

## TASK-00118 owner clarification — 2026-11-02

Historical boundary decision, refined by the single-declaration correction above: the owner said
**“the permission check is explicitly supposed to be in the HTTP action”.** The first repair interpreted this
as a fresh explicit Action recheck in addition to the early route gate. That duplicate-enforcement interpretation
is superseded, not a requirement to preserve it. Actions still dispatch public package queries through injected
QueryBus and pass safe Views to Responders. Do not retain consumer read wrappers just to relocate permission
enforcement or forward queries. The original rejection of authorization in Actions below is superseded for
these HTTP permission declarations, not for Domain invariants, ownership policy or transactions.

Installed public user/role queries and Views suffice for these reads. Actions may compose required reference
queries; Responders map complete Views into the endpoint allowlist without repository access or fetching.
Generic identity behavior remains package-owned. Any surviving owned Application use case must pass the
orchestration test below and identify context, aggregate/capability and responsibility (for example
`App\Application\AccessControl\User\Service` or `...\QueryHandler` for an actual handler). Removing the three
unnecessary `Application/Users` types leaves no new owned use case to classify. This bounded correction does
not authorize moving unrelated Application inventory or weakening mutation and non-HTTP authorization.
The original acceptance and alternatives remain historical decisions; this explicit clarification governs the
affected reads. See [TASK-00118](../tasks/archive/00118-TASK.md) for implementation and renewed acceptance status.

## Context

Fight Access Control is the authoritative, framework-neutral identity and authorization package. Its public
`Fight\AccessControl\Domain` and `Fight\AccessControl\Application` namespaces already provide identity and
agent entities, value objects, repositories, commands, queries, safe Views, events, policies, handlers, and
capability contracts. Fight Common provides the command, query, event, and transaction capabilities used to
compose those contracts.

Fight Agent OS must integrate that behavior into Slim, PostgreSQL, external providers, and HTTP delivery without
copying package policy, hiding package contracts behind aliases, or moving business decisions into framework
code. It also needs a narrow place for behavior that genuinely belongs to this application or coordinates more
than one ownership boundary.

This decision specializes [EPIC-00003](../epics/archive/00003-EPIC.md) and the closed
[WF-004 decision](../wayfinder/tickets/archive/WF-004-define-application-foundation-architecture.md). It retains the
source and dependency conventions accepted by [WF-001](../wayfinder/tickets/archive/WF-001-recover-source-conventions.md)
and [WF-003](../wayfinder/tickets/archive/WF-003-qualify-dependency-baseline.md).

## Decision

Original accepted decision, read with the targeted EPIC-00023 amendment above. Historical installed-version
observations and compatibility bindings below are not current dependency-selection instructions.

### Package and application ownership

Fight Access Control owns identity and authorization Domain and Application behavior. Agent OS uses its public
commands, queries, entities, value objects, repositories, policies, safe Views, events, handlers, and capability
contracts directly when that package already expresses the use case. Agent OS must not copy those types into the
`App` namespace or add wrappers whose only purpose is renaming, forwarding, reshaping a constructor, or hiding a
package namespace.

Fight Agent OS owns:

- Slim and runtime integration, configuration, and composition;
- PostgreSQL mappings, migrations, and repository implementations of package capabilities;
- HTTP transport, validation integration, authentication-context integration, endpoint presentation, and safe
  error mapping;
- provider adapters and recoverable external-effect delivery;
- Agent OS-specific Domain behavior; and
- Application orchestration only where an Agent OS policy or a use case crossing ownership boundaries requires it.

Fight Common continues to own its generic messaging and transaction contracts and adapters. Agent OS owns their
selection and wiring, not replacement aliases for them.

For example, a future user-list interaction dispatches the package `ListUsers` query and consumes its package
`UserView`; it does not introduce `App\Application\ListUsers` or `App\Domain\UserView` aliases. An Agent OS
Responder may map that safe View into the endpoint's documented representation. Likewise, an Agent OS persistence
adapter implements the package `UserRepository` contract directly rather than defining an identical owned
repository interface.

### Test for owned Application orchestration

An `App\Application` use case is justified only when all of these statements are true:

1. Fight Access Control or another owning package does not already provide the behavior.
2. The behavior enforces an Agent OS application policy or coordinates two or more ownership boundaries, such as
   package behavior plus an Agent OS-owned durable capability.
3. It has its own observable input, result or event, failures, and behavior tests; its responsibility can be stated
   without reference to a transport or framework.
4. It depends on injected inward contracts and capabilities rather than concrete adapters or a service container.

A type that merely forwards to one package command, query, handler, or View fails this test. Cross-boundary work
must not be invented in anticipation of a future use case; omit the orchestrator until a requirement demonstrates
it.

### Dependency direction and composition

Dependencies point inward with the following rules:

- `App\Domain` owns Agent OS business concepts and policy. It may use stable public Domain types that are part of
  its business language, but it must not import Application, Adapter, service-container, persistence, HTTP,
  framework, filesystem, mail, network, or provider implementations.
- `App\Application` may depend on `App\Domain`, public Fight Access Control Domain/Application contracts, and
  capability abstractions. It must not depend on `App\Adapter`, Slim, Doctrine implementations, provider SDKs, or
  other framework implementations.
- `App\Adapter` implements inward capabilities and may depend on Application, Domain, frameworks, persistence,
  transport, and providers. Adapter organization is capability-first and subdivided semantically only when needed.
- `config/`, runtime bootstrapping, and route registration form the composition root. They may know concrete inner
  and outer types to construct the graph and register routing. This exception does not permit business code to
  retrieve dependencies from the service container.

Constructors receive dependencies explicitly. A capability is named for the behavior it supplies and has no
`Interface` suffix. New abstractions require a demonstrated boundary; speculative context, service, manager,
repository, or provider wrappers are prohibited.

The existing service-aware routers may use the container because they are Adapter/composition machinery. Commands,
queries, handlers, Domain services, and owned orchestrators may not.

### CQRS ownership and dispatch

Commands express intent and may change state. Queries retrieve information without business mutation. Events state
facts that have happened. The owner of the behavior owns its message and handler:

- dispatch package commands and queries through the Fight Common `CommandBus` and `QueryBus` without translating
  them into owned aliases;
- register the package handler against the package message in the composition root and inject its package-declared
  capabilities there;
- preserve package events as package events, and do not translate or re-emit them merely to change their names;
- add an Agent OS command, query, event, or handler only for behavior that passes the owned-orchestration test; and
- dispatch an owned event only for an Agent OS-owned fact, after the state change establishing that fact succeeds.

CQRS does not imply a transaction, asynchronous execution, durable delivery, retry, ordering, idempotency, or
exactly-once behavior. Each such guarantee must come from the owning use case and adapter contract.

### HTTP interaction and presentation

Each HTTP interaction has one final Action. The Action maps already validated transport input and authenticated
context into exactly one package/owned command, one package/owned query, or one explicitly justified orchestrator,
then delegates successful presentation. The safe-user-read clarification above permits the required public
user/role query composition and declares HTTP permission on the Action for central enforcement. Actions contain
no Domain policy, persistence logic, transaction control or external-provider logic.

An endpoint-specific Responder owns successful status, headers, JSend envelope, and transport mapping. A package
safe View may cross into the Responder, but package entities, password hashes, credentials, grants, secret-bearing
values, and persistence models must not become transport models. Transport fields are explicitly mapped to
`snake_case`; PHP properties remain camelCase. Validation and centralized safe error mapping remain transport
concerns and must not expose arbitrary exception messages or internals.

Authentication middleware may establish trusted principal context, but authorization remains a server-side
decision for every protected command and query. For the safe user reads, central enforcement of the Action's
permission metadata satisfies that boundary; package/Domain owners retain intrinsic invariants. Other justified Application
policies and non-HTTP consumers retain their explicit authorization contracts. Enforcement uses explicit permission and
ownership policy against authoritative state. An Action, middleware, or handler must not grant access because of a
role name, UI visibility, route reachability, or client-provided authority. The transport supplies actor/target
context to the owning package policy or justified owned use case and does not reproduce that policy itself.

### Transactions and external effects

The Application handler or explicit orchestrator that owns a state-changing use case owns its transaction boundary
through an injected transaction capability. Persistence adapters participate on the same connection. The
transaction includes authoritative business state, required audit evidence, and any required durable delivery
intent that must survive a process failure.

Email, HTTP calls, filesystem publication, provider calls, and other external effects must not execute inside that
business transaction. Immediate event dispatch and delivery attempts occur only after commit. Required effects are
recoverable from durable intent, with later requirements defining retry, leasing, idempotency, and at-least-once
behavior. No component may claim exactly-once external delivery.

The installed Fight Access Control handlers currently declare the Fight Common compatibility `UnitOfWork`, which
extends `TransactionalUnitOfWork`, while the preferred new consumer contract is `TransactionalUnitOfWork`. Agent OS
must honor the exact installed public handler contract directly and must not add a consumer-owned alias to conceal
it. The persistence decision under TICKET-00009 must reconcile the concrete binding and upgrade path with the
canonical Doctrine transaction adapter before production persistence is accepted.

## Prohibited designs

The following are explicitly prohibited:

- owned aliases or renaming wrappers around Fight Access Control commands, queries, handlers, entities, Views,
  events, policies, repositories, or capabilities;
- service location from Domain or Application code;
- framework, HTTP, persistence, or provider imports into Domain, or concrete Adapter/framework imports into
  Application;
- Domain business/ownership, persistence, transaction or external-effect policy in Actions or Responders,
  or permission decisions in Responders (safe-user-read Action metadata is centrally enforced as required above);
- authorization based on role names or client/UI decisions;
- exposing entities, hashes, credentials, grants, secret-bearing values, or persistence models at transport
  boundaries;
- direct external effects inside business transactions;
- translating package events merely to rename them; and
- speculative contexts, abstractions, message types, handlers, or adapters without a demonstrated use case.

## Enforcement

| Rule | Enforcement owner |
|---|---|
| Direct package-type composition and inward dependency direction | [TASK-00010](../tasks/archive/00010-TASK.md) introduces the representative composition and Deptrac checks; semantic ownership and injection concerns remain review responsibilities |
| Exact transaction capability, PostgreSQL adapter contracts, shared connection, and atomic state/durable-intent behavior | [TICKET-00009](../tickets/archive/00009-TICKET.md) and its persistence ADR/tests |
| One-Action/one-interaction, endpoint Responders, explicit safe representations, transport validation, and centralized safe errors | [TICKET-00010](../tickets/archive/00010-TICKET.md) with functional HTTP evidence |
| Post-commit external delivery, recovery, retry, leasing, idempotency, and secret-safe provider adapters | [TICKET-00011](../tickets/archive/00011-TICKET.md) with behavior and PostgreSQL concurrency evidence |
| PHP syntax, the bundled Fight Common 1.2 PHPCS standard, PHPStan, Deptrac, Rector dry-run, backend tests/coverage, bounded frontend checks, and final gate integration | [TICKET-00013](../tickets/archive/00013-TICKET.md) extends the early checks into `./bin/build` |

The final pre-submit gate uses a thin `bin/build` entrypoint to invoke a PHP phase orchestrator such as
`scripts/build.php` inside the already-running Docker Compose PHP service. It does not rebuild a one-off image on
every invocation. The orchestrator runs named, fail-fast phases and does not introduce Python quality-gate
orchestration. Existing planning validation remains an input rather than a reason to duplicate it in PHP.

The backend phases include PHP syntax linting, PHPCS configured from Fight Common 1.2's shipped standard, PHPStan,
Deptrac, Rector in dry-run mode, and one coherent PHPUnit/coverage execution. Every configured Unit, Integration,
Functional, and PostgreSQL-backed suite runs exactly once in the canonical gate; a coverage policy reads that same
run's report rather than rerunning tests. Focused wrappers remain iteration tools and are not additional canonical
passes. Frontend phases remain bounded to formatting/lint/type checks, Vitest behavior and coverage, production
build, and justified Storybook/component checks. Dependency installation, updates, and audits remain explicit
maintenance operations rather than pre-submit tests.

The gate does not test its wrappers, orchestration, configuration, static-analysis tools, test infrastructure, or
seed deliberately invalid source merely to prove tool behavior. Semantic rules such as “genuine orchestration,”
one interaction per Action, correct authorization placement, event ownership, package ownership, and absence of
speculative abstractions require direct review where Deptrac cannot represent them. Later TICKETs add behavior
evidence only when their real boundaries exist rather than manufacturing placeholder source or tests.

## Maintainer amendment — Unit-only coverage (TASK-00612)

The maintainer replaced the original single unfiltered PHPUnit coverage run described above. The canonical
PHP phase now follows the Fight Common pattern: invoke each of Unit, Integration, Functional and Postgres
once, with disjoint test membership, and collect coverage from Unit alone. Enforce exact 100% line coverage
of owned unit-testable PHP behavior, including unexecuted source, with narrowly justified exclusions.
Retire the combined coverage reports and percentage gate. The other suites keep their behavior checks and
failure criteria without coverage quotas. There is no second execution to produce another report. The
running-service gate, guarded database setup and cleanup, and other original decisions remain in force.

## Alternatives considered

### Recreate package behavior under `App` namespaces

Rejected. It creates competing identity and authorization authorities, obscures upstream behavior, and makes
security fixes and package upgrades diverge.

### Wrap every package contract behind an Agent OS interface

Rejected. A wrapper that only aliases or forwards adds no capability boundary and makes ownership less visible.
Agent OS introduces an abstraction only for demonstrated Agent OS-owned behavior.

### Put all coordination in package handlers

Rejected. Fight Access Control must remain framework-neutral and cannot own Agent OS-specific cross-boundary policy
or provider integration. Genuine Agent OS orchestration belongs in `App\Application` under the narrow test above.

### Put workflow and authorization in Slim Actions

Historical decision; the TASK-00118 clarification above supersedes its exclusion of the affected HTTP permission
checks, not its rejection of Domain/workflow policy in transport code. Originally rejected. Transport code is difficult to reuse and test as business policy, reverses dependency direction, and
risks inconsistent authorization across transports.

### Perform provider effects inside the state transaction

Rejected. Database rollback cannot undo an external effect, and a process failure around commit cannot be recovered
reliably without durable intent.

## Consequences

- Package ownership remains visible in imports, composition, tests, and events.
- Agent OS source stays small until an application-specific boundary is demonstrated.
- Adapters can change without changing Domain/Application policy, and HTTP representations can evolve without
  exposing package entities or secrets.
- Composition must register more explicit package handlers and capabilities, but that wiring remains outside
  business code.
- Some semantic boundaries remain review-enforced until representative persistence, HTTP, authorization, and
  delivery code exists.
- The installed `UnitOfWork` compatibility contract requires explicit persistence follow-up rather than a hidden
  alias or an unapproved upstream change.

## Deferred decisions

This ADR does not choose schemas, mappings, lock strategies, durable-intent storage, endpoint representations,
exception-to-status mappings, browser token/cookie controls, provider enrollment, or an architecture-tool version.
Those decisions remain with TICKET-00009 through TICKET-00011 and TICKET-00013. Feature-specific identity and
session journeys retain their own planning authority. Any required upstream Fight package change needs separate
package authorization, release evidence, and an updated stable dependency baseline.

## Evidence reviewed

- [EPIC-00003](../epics/archive/00003-EPIC.md) and the closed
  [WF-004 decision](../wayfinder/tickets/archive/WF-004-define-application-foundation-architecture.md).
- [Architecture](../../ARCHITECTURE.md), [engineering standards](../../docs/engineering/STANDARDS.md), and the
  current `src/Adapter`, `config/common/{command,query,event,persistence}.php`, and composition files.
- Locked Fight Access Control `v0.2.0` public namespaces and representative contracts: `InvitePendingUser`,
  `InvitePendingUserHandler`, `ListUsers`, `ListUsersHandler`, `UserView`, `UserRepository`, authorization
  capabilities, and package-owned events.
- Locked Fight Common `v1.2.0` public `CommandBus`, `QueryBus`, `EventDispatcher`, `TransactionalUnitOfWork`,
  compatibility `UnitOfWork`, service-aware routers, Doctrine transaction adapters, and shipped PHPCS standard.
- The Fight Common quality-phase order and the Agent OS Compose `web` service/current `bin/build`, used as evidence
  for the accepted PHP-orchestrated, running-container gate direction without importing source-project scripts.
- [TASK-00010](../tasks/archive/00010-TASK.md) and downstream persistence, HTTP, delivery, and quality-gate TICKETs used to
  assign enforcement rather than claiming rules are already automated.

## Acceptance

The human maintainer explicitly accepted ADR 0001 on 2026-09-23 after reviewing the ownership boundary and
requesting the recorded pre-submit gate refinements. Acceptance includes the Fight Common 1.2 PHPCS standard,
PHP-orchestrated running-Compose-service gate, non-duplicated all-suite PHPUnit coverage execution, bounded
frontend checks, and no new Python quality-gate orchestration. It does not assert implementation of deferred
production boundaries or gate tooling.
