# Project registration diagrams

## HTTP admission flow

**Existing implementation source:** `544623ba69919b36596cf590312a786866f664d2` (TASK-00702).

![Operation permission precedes shared Workspace admission. Registered handlers read Workspace, role and user; Wayfinder also queries for an active Project. Rejected requests do not reach the operation or reference quota.](admission-flow.png)

[Editable Python](admission-flow.py) · [Project and exceptional-reference runbook](../REPOSITORY_REGISTRATION.md) ·
[Wayfinder API](../wayfinder-authority/README.md)

The HTTP adapter decides whether the request can continue. The registered handlers perform the reads used
in that decision. Wayfinder adds an active Project check only after Workspace admission. Dotted arrows show
calls or continuation in numbered order; each query returns to its caller before the next step.

| Step | Source at the named revision | What happens |
| --- | --- | --- |
| 1 | [API v1 routes](../../../config/routes/01-api-v1.php); [ApiActionSecurity](../../../src/Adapter/Http/Middleware/Api/Auth/ApiActionSecurity.php), `process()` | Authenticating and enforcing the matched Action's declared operation permission precede `handle()`. For example, registration, reference generation and Wayfinder reads require `REGISTER_PROJECTS`, `GENERATE_REFERENCE_IDS` and `READ_WAYFINDER` respectively. Rejection stops before the Action. |
| 2 | [RegisterProjectAction](../../../src/Adapter/Http/Action/Api/V1/Projects/RegisterProjectAction.php), [GetProjectAction](../../../src/Adapter/Http/Action/Api/V1/Projects/GetProjectAction.php), [GenerateExceptionalReferenceAction](../../../src/Adapter/Http/Action/Api/V1/References/GenerateExceptionalReferenceAction.php) and [ListWayfinderMapsAction](../../../src/Adapter/Http/Action/Api/V1/Wayfinder/ListWayfinderMapsAction.php), `handle()`; [WayfinderAdmission](../../../src/Adapter/Http/Api/V1/Wayfinder/WayfinderAdmission.php), `require()` | Project and reference Actions call `ProjectWorkspaceAdmission::require()` directly; Wayfinder calls it through `WayfinderAdmission`. The [Project](../../../config/application/project.php), [reference](../../../config/application/exceptional_references.php) and [Wayfinder](../../../config/application/wayfinder.php) bindings wire the same helper. |
| 2a | [ProjectWorkspaceAdmission](../../../src/Adapter/Http/Api/V1/Projects/ProjectWorkspaceAdmission.php), `require()`; [Workspace registration](../../../config/application/workspace.php); [FindInitialWorkspaceHandler](../../../src/Application/Workspace/Workspace/QueryHandler/FindInitialWorkspaceHandler.php), `handle()` | `FindInitialWorkspace` goes through the configured [QueryBus, pipeline and router](../../../config/common/query.php), not a direct handler call. The registered handler calls `WorkspaceRepository::findInitial()` and returns a `WorkspaceView` or null. |
| 2b–c | Same `require()`; [role registration](../../../config/application/authority_catalogs.php); [user registration](../../../config/common/query.php); package [GetRoleByIdHandler](https://github.com/johnnickell/fight-access-control/blob/6258682512e2c8d76a3fa655dd633167bd8f55b6/src/Application/AccessControl/Role/QueryHandler/GetRoleByIdHandler.php) and [GetUserByIdHandler](https://github.com/johnnickell/fight-access-control/blob/6258682512e2c8d76a3fa655dd633167bd8f55b6/src/Application/AccessControl/User/QueryHandler/GetUserByIdHandler.php), `handle()` | Through the same bus, `GetRoleById` reads the configured administrator role, then `GetUserById` reads the authenticated actor. Each registered handler reads its own repository and returns a typed View or raises `ResourceNotFound`. [Composer locks](../../../composer.lock) Fight Access Control v0.11.0 to the linked revision. |
| 2d | `ProjectWorkspaceAdmission::require()`; the Actions in step 2; [ExceptionalReferences](../../../src/Adapter/Reference/ExceptionalReferences.php), `generate()` | Requires an initial Workspace match, managed `ROLE_SUPER_ADMIN` and the user's exact role ID membership. Missing role or user becomes the same generic denial as a scope or membership mismatch; unrelated faults are not caught here. On admission, Project dispatches its existing command or query, references enter generation (which applies the quota), and Wayfinder proceeds to step 3. Denial reaches none of these. |
| 3a | `WayfinderAdmission::require()`; [Project registration](../../../config/application/project.php); [FindActiveProjectByIdHandler](../../../src/Application/Workspace/Project/QueryHandler/FindActiveProjectByIdHandler.php), `queryRegistration()` and `handle()` | `FindActiveProjectById` goes through the same bus. Its handler owns the scoped `ProjectRepository::getById()` read and returns a `ProjectView` only for an active Project. It returns null for absent or archived Projects and does not read archived claims. |
| 3b | `WayfinderAdmission::require()`; `ListWayfinderMapsAction::handle()` in step 2 | Null becomes `ResourceNotFound` before any Wayfinder operation dispatch. Otherwise the Action receives admitted Project and actor facts and dispatches its operation. |

Local links locate the files; use `git show 544623ba69919b36596cf590312a786866f664d2:PATH` for the exact
Agent OS source behind this view. The trace follows the admission reads and guards in source, not observed
requests. It leaves out authentication and permission-catalog internals, input validation, query returns,
quota internals, and downstream transaction/audit/event flow. It is not an acceptance result or evidence of
a deployed route. The historical creation view below remains unchanged.

## Project creation ownership

**Existing implementation source:** `2cab5746d4ba9567dee675d45860e1cf927ef2ff` (TASK-00575).
The diagram/documentation commit may follow this source revision. Relevant PHP/configuration/test source must
remain unchanged for this picture to apply. Retrieve the cited source with `git show FULL_SHA:PATH`.

![Existing Project creation ownership](project-ownership.png)

[Editable Python](project-ownership.py) · [operational runbook](../REPOSITORY_REGISTRATION.md)

This is a retained historical ownership view. TASK-00572 subsequently replaces only S5's concrete transaction
composition with Common v1.5.0 `DbalTransactionalUnitOfWork` on the same shared Connection, removing the unused
EntityManager. The depicted generic ports, handler coordination and event ordering remain unchanged;
[the current transaction runbook](../TRANSACTIONS.md) owns that implementation/failure contract. The image does
not claim to depict current concrete transaction internals.

## Question and scope

Who owns Project creation, state/source claims, required audit and publication after replacing the registration
Store? This is a selected **class/layer ownership view**, not the whole class graph or a measured sequence.
Solid directed edges are static references; dashed open arrows implement a port; dotted arrows describe runtime
interactions. R1 deliberately compresses the configured bus pipeline/router, not a direct Action-to-handler call.
S3/S4 labels name calls visible in the handler; S5 encloses both before R2. Static arrows alone establish no order.

## Source and arrow traces

The full implementation revision above is the source authority for every row. Links locate files in this checkout;
they do not imply that every later revision has already been inspected.

| Trace | Source and method | Meaning |
|---|---|---|
| S1 | [RegisterProjectAction](../../../src/Adapter/Http/Action/Api/V1/Projects/RegisterProjectAction.php), `handle()`; [RegisterProject](../../../src/Domain/Workspace/Project/Command/RegisterProject.php) | Validates/maps transport, derives trusted actor/Workspace scope and generates typed ProjectId before void dispatch; no mutable command result |
| S2 | [RegisterProjectHandler](../../../src/Application/Workspace/CommandHandler/Project/RegisterProjectHandler.php), `handle()` | Checks message type and coordinates the supplied intent, without a second transport permission gate |
| S3 | Same handler; [Project](../../../src/Domain/Workspace/Project/Project.php), `register()`; [ProjectRepository](../../../src/Domain/Workspace/Project/ProjectRepository.php), `add()` | Builds the root using the supplied ID/values and adds state/source claims, not an HTTP result |
| S4 | Same handler; [ProjectRegistrationAudit](../../../src/Application/Workspace/Project/ProjectRegistrationAudit.php), `record()` | Explicit required audit collaborator; no inference from callback return, repository interception or success subscriber |
| S5 | Same handler, `commitTransactional()`; [shared persistence composition](../../../config/common/persistence.php) | Common Doctrine UoW and EntityManager use the exact Connection also injected into Project persistence and required audit |
| S6 | [PostgresProjectRepository](../../../src/Adapter/Persistence/Workspace/Project/PostgresProjectRepository.php) | Implements aggregate collection persistence, bounded reads and canonical claim membership; recognized named constraints arbitrate creation; no independent commit/flush |
| S7 | [PostgresProjectRegistrationAudit](../../../src/Adapter/Persistence/Workspace/Project/PostgresProjectRegistrationAudit.php) | Appends safe audit to the same active transaction/connection; required failure rolls creation back |
| S8 | Handler; [ProjectRegistered](../../../src/Domain/Workspace/Project/Event/ProjectRegistered.php) | Constructs only identity/scope facts after successful transaction completion |
| R1 | Action → configured CommandBus → handler; [Project composition](../../../config/application/project.php), [command composition](../../../config/common/command.php) | Registered indirect pipeline/router dispatch, not a private handler call or separate service graph |
| R2 | Handler → injected Common EventDispatcher, `trigger()` | Post-commit in-process publication; failure may follow committed success and proves neither rollback nor durable delivery |

## Current reads and HTTP boundary outside the picture

[GetProjectAction](../../../src/Adapter/Http/Action/Api/V1/Projects/GetProjectAction.php),
[ListProjectsAction](../../../src/Adapter/Http/Action/Api/V1/Projects/ListProjectsAction.php) and
[PreviewProjectConflictsAction](../../../src/Adapter/Http/Action/Api/V1/Projects/PreviewProjectConflictsAction.php)
receive fresh central READ_PROJECTS admission. [ProjectWorkspaceAdmission](../../../src/Adapter/Http/Api/V1/Projects/ProjectWorkspaceAdmission.php)
then checks initial Workspace and current managed administrator membership. Creation uses independent REGISTER_PROJECTS.
There is no permission-revocation/commit serialization; an admitted request may finish after revocation.

All three queries traverse the configured QueryBus into registered
[query handlers](../../../src/Application/Workspace/Project/QueryHandler/). Repository lookups return aggregates
or null; handlers project [ProjectView, ProjectPage and ProjectConflicts](../../../src/Application/Workspace/Project/View/).
Required absence uses qualified Common ResourceNotFound; infrastructure failure is not absence. Reads do not
bootstrap, mutate state, audit success or publish events. Safe immutable Git-source values are evidence, not
checkout availability. [HTTP Data/Responders](../../../src/Adapter/Http/Responder/Api/V1/Projects/) own serialization,
status and headers, including the creation-only response containing the entry-known project_id.

## Omissions and limits

- The picture omits admission middleware/helper, root/value/ID nodes, read handlers/Views, Responders, clocks,
  concrete bus/Doctrine internals, database tables/locks, schema migration and error boundary. Source traces name
  the relevant omitted owners without claiming full graph completeness or runtime observation.
- State, source claims and required audit share a transaction. Canonical source/slug uniqueness remains database
  authority; advisory reads reserve nothing. Unknown infrastructure/commit failure is not a safe business conflict.
- Lost response or post-commit dispatch failure reconciles through fresh independently authorized list/detail reads.
  A new create may conflict. There is no original-response replay, automatic physical effect or exactly-once event.
- Historical identities, source facts, grants, audit attribution/correlation and distinct initial facts are retained
  through the generated migration. The runbook owns the deliberate breaking HTTP/permission/schema contract.
- This picture and static source traces establish selected ownership/references only, not correctness, security,
  behavioral acceptance, independent Review/QA, publication or deployment. The owning TASK and canonical Work
  handoff identify actual commands, source subjects, migration evidence, gate results, warnings and browser holds.
