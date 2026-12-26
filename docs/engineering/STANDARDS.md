# Engineering Standards

This is the shared normative architecture contract for Agent OS, including the approved
[EPIC-00023 amendments](../../planning/epics/00023-EPIC.md). ADRs retain decision rationale, history and
non-conflicting use-case guarantees; [ARCHITECTURE](../../ARCHITECTURE.md) describes implementation and direction.
Nearby code is evidence, not an alternative authority. A source mismatch belongs to its scoped correction TASK;
a missing supplier capability holds that slice. Neither permits silently weakening this contract.

Review owns the detailed [quality checks](QUALITY.md) for changed code, tests and documentation. Work follows
applicable standards and consults relevant detail when making an implementation decision; it need not load every
checklist or duplicate review's assessment. Audit and architecture apply the checks within their declared scope.
Use the instruction/documentation sections when maintaining AGENTS.md, README or CHANGELOG.

## Shared use case conventions

Use these defaults for new and refactored PHP and React use cases in Agent OS and the starters.
They carry forward the [AccessControl standards](https://github.com/johnnickell/fight-access-control/blob/develop/docs/engineering/STANDARDS.md)
and [starter adapter decisions](https://github.com/johnnickell/fight-access-control/blob/develop/planning/starter-api-and-adapters.md).
Apply them to the behavior being changed. Preserve each host's native wiring and agreed public contract.
Raise any conflict with an explicit local decision before changing it. The detailed Agent OS rules below
belong to this product.

### PHP use cases

Treat the application as a black box. An HTTP Action, MCP tool or Console command validates and maps
input, checks caller and target access, builds a typed Command or Query and dispatches it directly
through the injected `CommandBus` or `QueryBus`. Pass the safe result or known outcome to the Responder
or transport output. Surface failures with a useful, safe message. Keep the package's
[synchronous contract for sensitive inputs](#sensitive-synchronous-operations-and-supplier-qualification).

**AccessControl decides what must commit together. The starter implements the transaction.**
A starter owns no AccessControl business rules, even when it is the only consumer.

- Check caller permission and target scope before dispatch. An ordinary admitted request may finish
  after revocation. Check each new request or worker action afresh. Do not recheck or lock caller
  permissions inside the transaction.
- AccessControl owns eligibility, write ordering, required audit and recovery. For an ordinary
  invitation resend, the use case must check the invitation origin and current delivery ID at write
  time. Keep those decisions out of starter callbacks, middleware and entry points.
- The host wires configuration, middleware, service adapters and repositories. Persistence adapters
  implement the locks and conditional writes the use case requires.

Remove duplicate checks and forwarding services. Existing code and tests alone do not establish a
requirement. If the package falls short, identify the approved behavior and owning AccessControl
use case. Do not add a compatibility layer. Flag any public contract change for a decision.

Follow [request-time admission](#entry-admission-and-authorization-timing). Wire package Commands,
Queries and handlers through configuration. Report missing integrations to the adapter owner and
missing rules to the application or domain owner. Use complete Views and write outcomes. A Role
permissions Query should return assignments and revision together. Never predict a new revision
or infer success from audit rows. A Console use case such as `BootstrapSuperAdmin` needs no HTTP
route, form or screen.

- For owned behavior, group by bounded context and aggregate. Aggregates enforce invariants.
  Register one handler per command or query from its payload declaration. Command handlers coordinate
  writes and transactions. Queries return typed results without business writes. Name events for past
  facts and let subscribers dispatch follow-up commands when needed. Keep SQL in persistence adapters.
- Use intent and role in names, such as `RegisterUser`, `RegisterUserHandler`, `UserRegistered`,
  `GetUserById`, `UserView` and `$userRepository`. Reserve plurals for collections. Follow
  [PHP and naming](#php-and-naming) and the target's formatter.
- Give each HTTP interaction one Action. Group Actions and Responders by surface, route version and URL
  group where the framework allows. The Responder maps safe results to status, headers and body.

### React components

Prefer functional React with TypeScript. Keep renders pure, call Hooks at the top level and derive
values during render. Handle user actions in event handlers. Reserve Effects for synchronizing with
external systems. Give each state value one owner.

| Owner | Responsibility |
| --- | --- |
| Route | Match the URL, apply navigation guards and select the layout and page. |
| Layout | Render the shared shell, navigation and page outlet. |
| Page | Coordinate loading, empty and error states, submit callbacks, refresh and navigation. Keep shareable filters, sorting and pagination in the URL. |
| Form | Use Formik for local edits, field feedback and submission. Preserve useful input on failure. |
| Table or specialized control | Render accessible interaction from typed props and callbacks. Leave fetching and business decisions to the caller. |
| Feature API service | Map HTTP `snake_case` to plain `camelCase` TypeScript data and back. Reuse the shared client for transport and authentication. |

For example, a Users route selects `AccountLayout` and `UsersPage`. The page supplies rows to
`UsersTable` and a submit callback to `InviteUserForm`. Keep local components in the page's
`_components` directory. Promote repeated interactions to shared components. Prefer existing
React Foundation controls. Keep navigation, permissions and fetching with the host.
Create only the parts the interaction needs.

### From PHP Action to Formik

For a form submitted to PHP, declare input rules once on the receiving Action with
`#[Validation(formName: ..., rules: ...)]`. Keep UI-only interactions local.
Use a unique, stable form name. Omit it for server-only validation such as pagination.
Generate browser-safe rules at build time. Keep unsupported rules server-side and enforce all rules
and permissions on the server. Do not hand-edit generated output or maintain a second schema in React.

For example, [LoginAction](../../src/Adapter/Http/Action/Api/V1/Auth/LoginAction.php) names `login`.
[LoginPage](../../packages/react/src/pages/LoginPage.tsx) loads that schema and its form passes it to
[usePublicForm](../../packages/react/src/features/validation/usePublicForm.ts), the Formik adapter.
Map safe server validation errors back to the fields and show other failures on the form.
In Agent OS, follow the [validation guide](../api/VALIDATIONS.md) for current registration,
`./bin/validations export` and `./bin/validations check`. The shared target discovers named declarations directly. Check which
exporter and adapter the host has before assuming that path exists.

### Bootstrap and Sass

Prefer Bootstrap's grid, utilities and React-Bootstrap controls. Let React own interaction.
Compile Bootstrap once in the style owner. Put build-time overrides in `_settings.scss` or the existing
settings partial. Feed them into [Bootstrap's Sass build](https://getbootstrap.com/docs/5.3/customize/sass/)
before variable defaults, loading functions first when needed. Extend maps after their defaults and
before dependent styles. Use `@use` and `@forward` for project partials, keeping legacy imports inside
the Bootstrap integration.

Use semantic CSS custom properties for runtime themes, including color modes. Load foundation styles
before host styles. [Agent OS](../../client/README.md#frontend-conventions) compiles Bootstrap in
[React Foundation](../../packages/react/styles/settings/_bootstrap.scss). Hosts consuming its CSS
override tokens and add product styles without recompiling Bootstrap.

## Architecture

Design architecture, domain language and capability interfaces for human readers first. Ordinary feature work
need not follow TDD: settle ownership and interfaces, implement testable behavior, then prove it with meaningful
tests. Test convenience must not dictate public APIs or fragment cohesive concepts.

Use the [source-verified diagram standard](DIAGRAMS.md) when a feature benefits from an ownership, dependency
or interaction view. Keep editable Python source, rendered image, revision and traces with the owning feature
documentation; a diagram illustrates evidence, not architectural conformity or runtime correctness.

### Aggregate ownership and naming

Keep `App\` mapped directly to `src/`. Domain uses `Domain/{BoundedContext}/{Aggregate}`: the aggregate root,
its typed ID, collection-like repository interface, owned values and optional nested entities live together.
Put its verb-first Commands and Queries in `Command/` and `Query/`, and past-fact Events in `Event/` below that
aggregate. For example, `Domain/Workspace/Project/` owns `Project`, `ProjectId`, `ProjectRepository`,
`Command/RegisterProject` and `Event/ProjectRegistered`. A nested entity is not automatically another root.
Additional Domain services, DTOs or other building blocks need a demonstrated Domain responsibility; folders
and test convenience do not justify them.

Application mirrors that ownership: `Application/Workspace/Project/CommandHandler/RegisterProjectHandler`,
matching `QueryHandler` homes, policy-named `EventSubscriber` types and cohesive semantic capabilities.
Registered handlers own coordination. `Service` is a fallback for a genuine cohesive responsibility, not a
miscellaneous bucket, broad lifecycle forwarder or unregistered dispatcher hidden behind a command-shaped name.
Domain owns business state, invariants and policy; handlers coordinate them rather than reconstructing policy
from getters. A repository-backed decision may need an injected capability with its actual business owner.

Adapters are capability-first, then aggregate/transport-specific where useful: aggregate persistence,
HTTP Actions/Data/Responders, Symfony Console Commands, MCP Tools and provider bindings belong outside Domain.
`Middleware` holds actual pipeline middleware, not arbitrary HTTP values, failures or representations.
Avoid speculative `Manager`, `Helper`, `Value` or protocol-neutral buckets. Class count is a cohesion signal,
not a threshold; meaningful ownership matters more than folder depth. Apply these PHP rules to PHP, not as a
mandate to reorganize React, Pi or tooling. Source moves belong to their approved slice, not incidental cleanup.

**Project** is the business collaboration/publication target in a Workspace, initially one intended target,
not a new multi-repository umbrella. Use `Project`, `ProjectId`, `ProjectRepository`, `RegisterProject`,
`RegisterProjectHandler` and `ProjectRegistered`; registration is an operation, not a replacement aggregate or
Store. The primary table should normally be `projects`; related names express actual relationships. Qualified
**Git repository** still means source control. A source descriptor is mutable evidence; forks/upstreams remain
distinct targets, not equivalences. Host, Checkout (one Git common directory on a Host) and Worktree retain
separate identities and links. Source metadata never proves physical availability or grants authority.
[TASK-00575](../../planning/tasks/00575-TASK.md) owns the actual registration cutover: this naming contract does
not rename today's commands, routes, permissions, markers or tables. Preserve the exact physical/source
contracts in [ADR 0005](../../planning/adr/0005-repository-identity-and-link-consistency.md) as amended.

The four Project CommandHandlers under `Application/Workspace/CommandHandler/Project` are the scoped
placement pilot owned by [TASK-00692](../../planning/tasks/00692-TASK.md). The pilot does not move Domain,
query handlers, Views, audit ports or other contexts.

### Owned state and data

Keep Agent OS-owned PHP state and data fields private, including those on aggregates, values, Commands,
Queries, Events and Views. Use `readonly` when the owner does not change the value after construction.
Expose typed reads only when a caller needs the fact. If the caller needs a decision, name that decision on
its domain owner instead of asking callers to reconstruct it from fields. Preserve constructor contracts and
explicit message arrays. Do not serialize a message by inspecting the object or its property layout.

Enum cases, inherited framework contracts and upstream package fields are not Agent OS-owned fields. For an
unavoidable compatibility exception in owned code, name the contract, its owner, and the evidence that requires
the exception. Existing public properties alone do not establish a compatibility contract.

### Inward dependencies and canonical contracts

Dependencies point `Adapter → Application → Domain`. Domain may use pure PHP and supported upstream Domain
contracts. Application may use owned Domain, supported upstream Domain/Application contracts and PSR contracts,
not concrete framework/provider/persistence implementations. Adapter and the composition root own those
implementations. A PSR dependency in Application is not, by itself, a forbidden outward dependency.

Inject fully descriptive collaborators: `$projectRepository`, `$queryBus`, `$commandBus`,
`$transactionalUnitOfWork`, `$eventDispatcher`. Natural plurals remain appropriate for actual collections.
Use capability-named interfaces without an `Interface` suffix at demonstrated boundaries. Do not manufacture
getters, aliases, parallel value/identity bases or extra layers just to satisfy a naming example.

[Fight package ownership](../../planning/adr/0001-application-ownership-and-orchestration.md) remains direct:
reuse canonical identities, messages, repositories, capabilities, events and safe Views, without renaming or
forwarding aliases. Dispatch public package commands/queries through configured buses, never private handler
calls. Owned orchestration needs missing Agent OS behavior or real cross-owner coordination, observable
input/outcome/failures and injected inward capabilities; do not invent a boundary to justify a wrapper.
Only registered CommandHandlers and QueryHandlers call aggregate repository interfaces in owned runtime code,
including when the interface belongs to a package. Keep interfaces with their owners; adapter implementations,
composition bindings and test doubles remain valid. Genuine audit, transaction, event-stream and runtime
capability ports are not aggregate repositories. Do not rename a repository read as a forwarding service.

Use registered queries for caller and target admission. The existing Agent OS user and role reference
lookups may stay in their Actions as agreed in [ADR 0001](../../planning/adr/0001-application-ownership-and-orchestration.md).
For new reads, request a complete View through the [owning use case](#php-use-cases).
Responders present that View without fetching.

### Handler-owned transactions and audit

A registered CommandHandler coordinates aggregate behavior, collection-like repository persistence and required
audit through the generic injected `TransactionalUnitOfWork`. Repositories do not own transaction completion,
unrelated admission, response construction or recovery orchestration. Do not combine Store and UoW contracts
or hide business/audit policy in transaction decorators, repository interception or post-commit subscribers.

Use one transaction authority and the exact shared connection for all participating aggregate, required audit
and justified durable-intent writes. Qualified Common Doctrine and DBAL-only implementations are alternatives
for real persistence needs, not two authorities in an operation or a requirement to replace ORM. Preserve
uniqueness, complete expected-state comparisons, aggregate invariants and locks needed for actual business
consistency. No independent repository commit/flush, nested consumer transaction around package handlers or
second write connection can manufacture atomicity.

Success events dispatch only after commit. Dispatch failure can follow a successful commit; do not report
rollback from an exception. An event does not make email, filesystem, Git or remote publication rollback-safe,
durable or exactly once. Required external effects retain their justified intent/reconciliation contracts;
state actual attempt/delivery and post-commit uncertainty guarantees, not guarantees inferred from CQRS.

Cross-use-case automation may use policy subscribers to submit secondary Commands through configured buses, each
with its own handler-owned transaction. Optional observability/derived state may lag or remain missing without
changing the original business result or retrying its work. Use stable source identities, idempotent consumers,
explicit incomplete coverage and justified bounded reconciliation; post-commit events alone promise neither durable
delivery nor convergence. This does not move required audit, safety restrictions, required reference/hold writes
or durable external-effect intent out of their owning guarantees. Do not infer rollback from a post-commit failure.

Qualify the concrete transaction and required-audit contracts together. A DBAL boundary alone does not supply
Role audit; the Access Control handler must receive real audit persistence on the same connection. See
[TICKET-00133](../../planning/tickets/00133-TICKET.md) for supplier and adoption ownership.

### Agent setup and template review ownership

Under the [maintainer audit amendment](../../planning/adr/0001-application-ownership-and-orchestration.md#maintainer-accesscontrol-audit-amendment),
Agent OS owns Team assignment and template Permission application. Package Agent creation, owned Team assignment
and package Permission application use separate transactions; do not require one Team at package Agent commit or
an all-three atomic supplier seam. Completed setup has one Team. Agent OS records partial/uncertain completion,
excludes activation/use until setup is complete and recovers the same retained intent without duplicate issuance.
Teams and templates do not move into AccessControl.

Agent OS owns template review history and reconciliation evidence, including reviewed no-change outcomes.
AccessControl owns Permission replacement and audit of actual changes, not Team/template/Project review facts.
Do not fabricate changes for no-ops or require a combined package review/assignment transaction. Preserve each
owner's real reference, expected-state, required-audit and recovery guarantees; incomplete evidence and uncertain
attribution must remain visible. Tagged-release adoption and consumer/runtime qualification are separate work.

The same amendment records three approved but unimplemented/unreleased supplier changes: remove redundant
invitation/registration-recovery authorization under AccessControl ADR 0010; support atomic owned old-mailbox
intent participation with email request/confirmation; and cancel by exact email-change request ID. Do not assume
these capabilities exist or clear holds from approval or a planned tag. Agent OS retains notice storage/sending/recovery.

### Shared services and bus dispatch

Use the existing container's shared registrations for stateless services, command/query handlers, buses and
framework command instances. Construct each registered service in a composition-root factory from references to
other registered services in that same container. Do not construct unregistered parallel service graphs in an
adapter, handler or factory, and do not use a container as an Application/Domain service locator. Shared means
one instance per container, not PHP static globals. Fresh messages, values and results remain appropriate;
request/invocation-scoped stateful infrastructure must have explicit isolation and cleanup on success and failure.

Every command/query dispatch, including nested package work inside owned orchestration, traverses its configured
bus pipeline. Inject buses, not handlers, for dispatch. An empty filter list is not permission to bypass it.
Preserve use-case transaction, authorization, audit and recovery guarantees when composing package handlers;
if the installed transaction contract cannot support them, report the concrete blocker rather than call handlers
privately or weaken the contract. Void command dispatch alone does not prove a filter allowed all required effects.

`config/services.php` loads sorted `config/{parameters,common,application}/*.php` globs. Every matched file returns
one `callable(Container): void` registration module. Load all modules exactly once; keep metadata helpers outside
these globs or convert them to that contract. Do not add a file manifest, filename exceptions, argv-selected
profiles or nested module loads. Common `command.php`, `query.php` and `event.php` own their respective shared
pipelines, routers, handlers and aliases. Application modules add lazy services and registrations, never replace
the bus. HTTP and Console load the same graph; `scripts/console.php` only boots and runs the registered Console
application. Register all commands together, without resolving invocation-only delivery keys or principals on
unrelated boot/list/help. Service registration is neither execution nor access control.

The raw bus is trusted in-process composition infrastructure, not an authenticated public API. Every entry
owns [admission](#entry-admission-and-authorization-timing) before dispatch. Trusted operators use the same bus
without pretending to authenticate as browser users. Never forward untrusted raw messages, authorize by service
presence, install ambient trust flags/intent scopes or create an alternate bus to grant Console authority.
The authenticated HTTP User Role assignment/removal entries are traced in the
[User Role flow](user-role-assignments/README.md). Any future entry must establish its own current
actor, operation and target admission. [Console](CONSOLE_INVITATIONS.md) and [bootstrap](SUPER_ADMIN_BOOTSTRAP.md) runbooks
retain their current executable procedures and partial-result limits. Machine/process access is today's Console
trust boundary; managed Agent shell/CLI exclusion is not implemented by container registration.

For new or revised console entry points, use an Adapter Symfony Console Command registered with the existing
container and exposed through generic `bin/console`. The command validates/maps transport input, dispatches a
package or justified owned use case through injected buses, and presents safe output/exit status. Business and
transaction orchestration stay with their Domain/Application owners. Sanitize parsing/unknown-option errors,
interactive suggestions and verbose rendering as well as handler failures; never echo private input or exceptions.
This does not authorize migrating unrelated entry points or replacing the application's framework.

### Module depth and interface simplicity

Choose the smallest readable solution that meets the contract. Delete what's no longer needed; prefer existing
code, the standard library, native features and installed dependencies to new code. Skip speculative abstractions,
forwarding helpers, boilerplate, unneeded dependencies and duplicate checks. Preserve correctness, security,
useful errors, ownership and meaningful tests. Remove validation only if every supported caller already has the
guarantee or the downstream failure meets the contract.

Use a nearby `shortcut:` comment only for a deliberate tradeoff with a concrete limit. Name the limit, when it
matters and how to upgrade. Ordinary simple code needs no comment, and a comment cannot excuse an unmet requirement.
Keep a justified shortcut while its limit does not matter. Remove stale comments and address a reached limit
within scope; flag work outside the assignment.

```text
// shortcut: Sorts up to 100 items in one batch. If results span pages, sort in the query before paging.
```

Prefer a small, coherent domain-facing interface that hides substantial implementation complexity. A module's
depth is how much useful work it encapsulates relative to what callers must understand; it is not namespace
depth, class size or method count. An interface includes inputs, outputs, errors, configuration and required call
ordering, not only method signatures. Keep necessary domain choices, failure contracts and effect guarantees
explicit while hiding internal coordination and mechanisms.

Challenge wide interfaces, mode flags, implementation-shaped parameters, caller-managed setup sequences and
forwarding layers that leave callers carrying the complexity. Compare actual caller code before and after a
proposal. Prefer fewer concepts and decisions for the same use case; one generic method with an opaque options
bag is not simpler. Do not preserve an unwieldy interface merely because it already exists: propose a smaller
contract with affected consumers and a deliberate cutover/data-migration decision under
[application compatibility](#application-compatibility-and-data).

Reuse existing commands that own the operation. When inputs, authority and expected effects are stable, put
repeatable work in the owning software and remove the caller instructions and coordinator decisions it replaces.
Keep the target, allowed effects and response to unknown state explicit. Leave ambiguous intent and real
tradeoffs to people and models; repetition alone is not a reason to automate.

Deepening must preserve DDD ownership, domain language, aggregate invariants and bounded-context/package
boundaries, alongside inward dependencies and CQRS command/query/event semantics. Consolidate only cohesive
responsibilities with the same owner and reason to change. Do not merge unrelated use cases into a broad service,
move Domain policy into Application/Adapter, blur reads with mutations, or hide authorization, transaction and
external-effect obligations. Honor accepted package contracts directly under ADR 0001; improvements to an owned
interface or an upstream proposal do not authorize consumer aliases or speculative wrappers.

## CQRS and HTTP

Commands express intent and may change state; execution is `void`. Queries return data without business
mutation. Events report past facts. Messages carry use-case context, not HTTP credentials or protocol policy.

### Handler and subscriber entry

Begin each handler with the actual payload type and one extraction, for example
`/** @var RegisterProject $command */` followed by `$command = $commandMessage->payload();`. Use `$query`
with `$queryMessage` for queries. Keep existing rejection of mismatched messages. A named subscriber method
such as `onProjectRegistered(EventMessage $eventMessage): void` uses the same pattern with `$event`; it
preserves the registered event, ordering and effects.

Read the values a command needs through typed accessors before its `try`. Keep business coordination and the
transaction inside the `try`. If the command fails, attempt one `CommandFailedEvent` through the configured
`EventDispatcher` and rethrow the original exception, even when failure reporting throws. Report only safe
payload data and a fixed public-safe description; use a redacted attempt when the original payload includes
private data. Never put raw exception details in the event. Keep required audit inside the transaction and
success publication after commit. A failure after commit must not imply rollback or repeat the effects.
Queries return their typed result and keep catches only for an existing recovery or translation contract.

### Entry admission and authorization timing

Every HTTP, Console, MCP or other entry adapter authenticates its actual caller, validates/maps input, checks
operation permission and target/scope admission, dispatches through injected configured buses and presents the
outcome. A claimed actor field is not authentication. HTTP may declare permission once on an Action for central
`ApiActionSecurity` enforcement; other entries need their own appropriate checks, not assumptions about HTTP.
Prospective MCP HMAC verification belongs to that adapter, not business handlers.

Do not impose a second blanket authentication/permission gate in Application or bus filters. The bus is trusted
internal infrastructure. Domain/package ownership and intrinsic business invariants remain with their owner;
adapter admission is not permission to duplicate or move those rules. Genuine cohesive Application business
policy remains reusable across entries without becoming transport authentication.

For ordinary requests, admission-time authorization is sufficient: an admitted request may finish after a
concurrent revocation; the next request checks fresh authority and refuses. Do not require locks or tests solely
to serialize permission revocation through ordinary commit. Preserve locks for real business consistency.
Stronger operation-specific requirements need separate justification. Database-only checkout linking requires exact confirmation and fresh entry admission under [amended ADR 0005](../../planning/adr/0005-repository-identity-and-link-consistency.md#approved-database-only-linking-amendment--task-00079), not an external writer lock or revocation-through-commit serialization.

TASK-00060's [invitation amendment](../../planning/adr/0001-application-ownership-and-orchestration.md#task-00060-invitation-admission-amendment--2026-11-03)
remains a concrete example: READ_USERS for user/status/page reads; MANAGE_USER_INVITATIONS alone for mutation
APIs with no data response; both for page management. Preserve independent throttling, package generation
comparisons and atomic correction/audit. No post-command repository peeking to fabricate a void-command result.

### Creation identity and recovery

The creation entry adapter generates the typed aggregate ID with its owning factory and puts it in the command;
the aggregate accepts it. After successful void dispatch the adapter can return that known ID without a mutable
message result, extra identity-result DTO or identity-recovery fetch. This is adapter-generated, not arbitrary
untrusted client selection. Controlled preserved-ID import remains a separate validated operation.

Ordinary database creation promises neither transparent replay nor an immutable original response. After a
commit with lost response, a new create attempt may conflict on unique fields. Refresh or a fresh authorized
list/detail query reveals authoritative state and the created ID. Remove original-response snapshots, result
journals and generic replay machinery used only for the superseded ordinary-create guarantee; retain required
audit independently. A post-commit failure is uncertainty, not proof of rollback or permission for blind replay.

Filesystem creation, Git initialization and remote publication can require durable intent, generations,
partial-outcome records, fencing and reconciliation. Retain separately justified multi-resource contracts when
an operation actually mutates resources outside PostgreSQL. The database-only checkout link does not; it uses
ordinary creation with current-state reads after an uncertain response. Do not generalize that recovery to
physical effects or build a generic operation engine.

### Safe typed reads and intentional failures

Return explicit safe typed Views such as `ProjectView`, not persistence rows or raw entities. Include appropriate
Project/Git-source facts without exposing credentials or implying checkout availability. PHP properties are
descriptive camelCase; HTTP Data/Responders own snake_case JSON, formatting, status and headers. Console and
MCP own their respective representations.

Use qualified Common Application failure categories directly where their meaning fits, including
`ResourceNotFound` for a required missing-resource query. Repository lookups return aggregate-or-null; optional
discovery returns explicit absent/unavailable/ambiguous states, not an invented required-resource failure.
Domain exceptions stay Domain-owned and do not extend Application categories. Local subtypes need a useful
additional contract. Internal faults must not become expected not-found/conflict merely because a catch is broad.

Adopt Common's safe HTTP boundary only after qualification: deliberate public projections, non-disclosure and
one redaction-aware reporting owner, not stacked competing classifiers/reporters. Reconcile status, headers,
validation, JSend shapes, OpenAPI and frontend consumers together. Common expected failures use `fail`, which
is not automatically today's Agent OS wire contract. Protocol-specific metadata and mappings remain explicit;
MCP/Console do not inherit HTTP status/envelopes. [TICKET-00136](../../planning/tickets/00136-TICKET.md) owns this
cutover; existing safe errors stay executable until replaced, not silently reformatted by this document.

### Sensitive synchronous operations and supplier qualification

Preserve upstream synchronous non-serializable operations for sensitive authentication/password/token inputs
where their public contract requires them. Do not put raw passwords or tokens into Commands/Queries/Events for
superficial bus uniformity; do not persist/log secrets, hashes, ciphertext or credential URLs as message/audit/View
payloads. This actual exception is not permission to bypass buses for ordinary message dispatch. Keep sensitive
material scoped to the synchronous invocation and the package's qualified secret-handling capabilities.

Package ownership is not API availability. Inspect supported tagged signatures, behavior, exact source/release
identity and real consumer composition before adoption; deliberately update manifest/lock in the owning TASK.
Inspected plans/local tags are not remotely verified distribution or Agent OS qualification. Do not guess future
versions/imports, patch vendor, use development snapshots as stable dependencies or add imitation/forwarding
layers. A missing supplier holds its consumers only. Current lock facts and historical receipts remain evidence,
not a guarantee that every target API is available.

### Application compatibility and data

Agent OS is an application, not a library. Deliberate breaking changes are allowed at any stage, including
production: update owned PHP/HTTP/permission/schema consumers and tests/current plans together, verify the
replacement and remove superseded paths. There is no standing application facade, alias, legacy/dual mode or
deprecation obligation solely to preserve abandoned design. Upstream packages retain their own compatibility
obligations; this policy does not waive them.

Apply this rule to the harness, skills and local tools too. Before adding or keeping a compatibility
path, name the continuing consumer and the contract it needs. When we control all callers, update
them together and delete the superseded path. Existing operations can finish on their original
installation. A rollback plan alone does not require two executors in the current release.

Breaking changes do not authorize data loss. Determine whether real durable data needs preservation, schema/data
migration or explicit authorized disposal. Preserve needed identities/history and required reconstruction/recovery
contracts, and document observable changes and operator/consumer obligations. An unrelated TASK cannot perform
that disposal or a whole-application cutover merely because compatibility is not mandatory.

### HTTP interactions and presentation

Use Action–Domain–Responder for HTTP interactions. Actions expose `handle()` as their sole entry point;
Responders present through `respond()`. Register API Actions with Slim's `Class:handle` callable so
post-routing validation examines the executed method; web routes call the injected Action's `handle()`.

- One Action handles one interaction, maps validated transport input and authenticated actor/target context, dispatches package queries or one justified owned use case, and delegates presentation. For safe user detail/directory reads, `#[RequiresPermission('READ_USERS')]` on each Action is the single permission declaration, enforced by existing `ApiActionSecurity` against authoritative current request state before execution or user/role dispatch. Do not repeat permission or installation-policy checks in the Actions or relocate duplication into a wrapper; repeated lookups do not establish atomic authorization. Do not put Domain business policy or transaction control in an Action.
- Package/Domain owners retain intrinsic ownership and business invariants; entry adapters own caller permission/target-scope admission under the shared rule above. Genuinely owned Application business policy remains reusable. Do not infer authority from role names, UI reachability, request claims or service presence, or duplicate package-owned invariants in handlers/adapters.
- A Responder owns status, headers, response shape, and boundary mapping; it neither fetches missing business data nor decides policy. JSend is scoped to the documented API, not every HTTP path or other transport; an arbitrary lookup failure does not become a public 404 without explicit use-case context.
- Cross presentation boundaries with explicit safe Views, not raw entities. Keep PHP properties camelCase and map HTTP JSON and database fields to snake_case.
- Enforce authorization on the server. Sanitize public errors and keep secrets out of diagnostics.
- Permission eligibility never implies assignment. Keep tiers, approved managed Role defaults and human/Agent grants independent. The explicitly approved Super Admin default includes every current/future managed Permission upon reconciliation; definition/tier grants nothing to other Roles, Users or Agents. Follow [the managed authority assignment contract](MANAGED_POLICY.md#permission-eligibility-is-not-assignment); the continuing default does not waive operation/target admission.

For API Action and Responder class/method declarations, group applicable attributes in source order:
**OpenAPI → input source → Validation → access requirements → other applicable metadata**. Keep each
attribute in its own block and on its supported target; Responders normally own only OpenAPI response
metadata. Preserve deliberate order within repeatable groups. This is presentation, not middleware or
permission execution order. See [API input sources and limits](../api/README.md#explicit-input-sources-task-00155).

## Frontend conventions

For frontend changes, follow the [client conventions](../../client/README.md#frontend-conventions): mirrored
tests in their owning application or library, application-root imports in the host, semantic/import lint, and
explicit formatting. Shared style defaults live under `packages/react/styles/`; host fonts and product styles
live under `client/styles/`. The client guide owns composition order, theme-extension limits, supported tooling
and read-only check versus explicit fix/install commands. Preserve runtime behavior and accessibility when
changing organization or tooling; verify the production shell and catalog through their actual builds/browsers.

## Pi and TypeScript module naming

Name Pi modules for the capability they own, using kebab-case filenames. Reserve `-extension.ts` for entry
points loaded by the Pi package manifest, such as `workflow-extension.ts` and
`tool-policy-extension.ts`. Use `-integration.ts` only for an internal SDK registration boundary when the
suffix clarifies its role. Reusable logic keeps capability names such as `workflow/access.mjs`.

Use camelCase functions, PascalCase exported classes/types, and `install<Capability>` registration functions
(`installWorkflow`, `installToolPolicy`). Keep a provider name only when the module actually
adapts that provider. Avoid generic `extension`, `manager`, `utils`
or `service` names that hide responsibility. Apply capability ownership without importing PHP namespaces or
class boilerplate; do not add wrappers or directories solely for uniformity.

When renaming, inventory package and explicit-path loading plus exported callers first. Migrate owned imports,
declarations, tests/probes, typecheck inputs, package contents and runnable documentation together. Document
removed paths and full-process restart instructions; retain a compatibility export only for a demonstrated
supported caller with an explicitly justified transition, outside the manifest and with duplicate-registration qualification;
do not assume a standing compatibility obligation. Preserve public command/tool
IDs, operator state and historical evidence. See the [package migration instructions](../../harness/pi/README.md#module-path-migration).

## PHP and naming

Prefer `final` classes and readonly properties, with Doctrine entity exceptions; make value objects readonly. Use constructor injection, strict types, guard clauses, and Fight helpers where they improve clarity. Name commands, queries, and events with intent or fact (`RegisterUser`, `GetUserById`, `UserRegistered`) and name their handlers with `Handler`.

Use descriptive PHP local, parameter and collaborator names, including in scripts, configuration and tests.
Prefer constructor promotion for direct assignments. Import classes, functions and constants in the
target's standard order. Use Common helpers when they preserve types and behavior. Use PHPDoc for
information the native type omits, such as a collection's element type.
Keep established terms such as `$id` and `$url`, and names required by an external contract. Check named
arguments and other callers before renaming a parameter.

Use multiline docblocks with capitalized active-verb summaries and no terminal period. Document constructors as `Constructs ClassName`; inherited behavior uses multiline `@inheritDoc`.

## Tests

Write testable behavior, then tests at the narrowest boundary that proves it. Prefer Domain/Application unit tests, Adapter integration tests, and functional HTTP tests as their contracts require. Cover meaningful success, rejection and failure outcomes, state changes and external effects where applicable; document why a category does not apply. Test the actual owned policy or important package integration contract, not just a mock's call sequence. An explicit mapper contract can be proven directly; end-to-end claims require a real interaction that reaches it. Do not add a test-only production route, a gratuitous whole-app harness or non-API presentation just to exercise a scoped failure. Keep existing smoke behavior intact.

Product suites test owned application behavior and important integration contracts. They do not test architecture or dependency rules, container/configuration wiring, migrations, generated files, repository wrappers, build/planning/static-analysis mechanisms, test infrastructure, or upstream package behavior. Validate those concerns directly with their owning tools. Do not write product tests proving that Deptrac, PHPStan or other quality tools detect seeded failures. Focused mutation analysis of application behavior is allowed under [test quality guidance](QUALITY.md#tests-that-protect-contracts).

Require 100% Unit line coverage of owned unit-testable production behavior, including Adapter behavior.
The [backend phase](BACKEND_TESTS.md) runs each suite once in the [canonical gate](BUILD.md), collects coverage
only from Unit, and reports its denominator, exact count and any gaps. The other suites retain meaningful
checks of contracts that need real application services or external systems, without coverage quotas.
Follow [test shape and suite balance](QUALITY.md#test-shape-and-suite-balance).
Coverage remains a completeness aid, including Adapter behavior where practical. Report actual configured coverage and omissions without claiming that a percentage establishes correctness or protocol conformance. A covered line does not justify a test by itself: tests must assert an observable contract, outcome, or side effect. Exclude non-behavioral composition and generated code rather than manufacturing tests for percentages.

Unit-test each owned Command, Query and Event. Exercise each accessor and meaningful default, validation or
value conversion. For a serializable message, encode a representative envelope to JSON, independently assert
its expected payload fields and values, and restore it using the supported message decoder. Check that the
restored payload has equivalent values, including meaningful optional or nested data. Do not use reflection
or PHP object serialization. The [sensitive synchronous exception](#sensitive-synchronous-operations-and-supplier-qualification)
remains non-serializable.

For a bug, reproduce the behavior and make one regression test fail before repair when technically possible. Record why when it is not possible. Focused checks shorten the loop; only the repository canonical gate establishes complete local verification.
