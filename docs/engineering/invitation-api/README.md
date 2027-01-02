# Invitation read ownership

![Registered invitation reads for email occupancy, target admission and mail routing](read-ownership.png)

[Editable Python source](read-ownership.py). Existing implementation at
`e729e0207f796c758f03a5f799048a05878b662a`. Package reads are from Access Control v0.12.0 at
`3802c3c34b94b5eb8ad74fe2140d2e35f65698c6`, as recorded in [the Composer lock](../../../composer.lock).

| Read | Source and responsibility |
| --- | --- |
| Canonical email occupancy (elevated issuance only since TASK-00899) | [`IssueInvitationAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Invitations/IssueInvitationAction.php) fetches `IsInvitationEmailInUse` before issuance. The [registered handler](../../../src/Application/Invitation/QueryHandler/IsInvitationEmailInUseHandler.php) calls `UserRepository::getByEmail` and returns only whether the address is in use. The package still owns write-time uniqueness. |
| Required User lookup | [Status](../../../src/Adapter/Http/Action/Api/V1/Invitations/ReadInvitationStatusAction.php), [retry](../../../src/Adapter/Http/Action/Api/V1/Invitations/RetryInvitationAction.php), [resend](../../../src/Adapter/Http/Action/Api/V1/Invitations/ResendInvitationAction.php) and [correction](../../../src/Adapter/Http/Action/Api/V1/Invitations/CorrectInvitationAction.php) fetch public package `GetUserById`. A missing User means 404 for status and 403 for mutations. The internal check returns no data to a mutation caller. |
| Exact-generation routing | [`InvitationMailProvider::deliver`](../../../src/Adapter/CredentialDelivery/InvitationMailProvider.php) fetches the package's `FindCredentialDeliveryStatus` by purpose and delivery ID. It consumes only the matching generation's User ID for the link. Missing, mismatched or unavailable routing is retryable. |

[Agent OS registrations](../../../config/application/invitation_api.php) and the [shared query pipeline](../../../config/common/query.php)
connect the indirect calls. This view omits command dispatch, transaction/audit boundaries and status-response
mapping; see the [invitation API](../INVITATION_API.md) and [credential recovery](../credential-recovery/README.md).
Mail routing is not activation authority. The view shows source dependencies at the named revision, not a
runtime observation or independent verdict.

## Ordinary HTTP issuance flow

![Ordinary invitation dispatch, atomic PostgreSQL commit and post-commit delivery dispatch](ordinary-issuance-flow.png)

[Editable Python source](ordinary-issuance-flow.py). Existing implementation: Agent OS
`08f53f9b2242fd26ddfd95ca4a4e70c160123671` (TASK-00899 base `10a451ee02d35efca2f3f6b0e335acc8af49ddb0`).
[Composer locks](../../../composer.lock) Access Control v0.14.0 at `675b87c41db1f826328d0a12390cf3fc5616b794`
and Fight Common at `2036a913ad246544b366dc68c697596e5ce71742`. DBAL is Doctrine's database abstraction layer.

| Step | Source at the revisions above | What happens |
| --- | --- | --- |
| 1. Action → bus | [Route](../../../config/routes/01-api-v1.php), [`IssueOrdinaryInvitationAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Invitations/IssueOrdinaryInvitationAction.php), [Action binding](../../../config/application/invitation_api.php) | The email-only route requires `INVITE_USERS`. The Action takes the actor from authentication, applies the rate limit, canonicalizes the email and executes one `InvitePendingUser` with a new User ID. No preflight or completion read. |
| 2. Bus → package handler | [Command pipeline](../../../config/common/command.php), [handler registration](../../../config/application/console_invitation.php), [`InvitePendingUserHandler::commandRegistration`](https://github.com/johnnickell/fight-access-control/blob/675b87c41db1f826328d0a12390cf3fc5616b794/src/Application/AccessControl/User/CommandHandler/InvitePendingUserHandler.php#L70-L73) | Agent OS binds `CommandBus` to Fight Common's `CommandPipeline` and routes `InvitePendingUser` to the registered Access Control handler. The Action does not call the handler directly. |
| 3. Handler → one host transaction | [`InvitePendingUserHandler::handle`](https://github.com/johnnickell/fight-access-control/blob/675b87c41db1f826328d0a12390cf3fc5616b794/src/Application/AccessControl/User/CommandHandler/InvitePendingUserHandler.php#L78-L136), [`DbalTransactionalUnitOfWork::commitTransactional`](https://github.com/johnnickell/fight-common/blob/2036a913ad246544b366dc68c697596e5ce71742/src/Adapter/Persistence/Doctrine/DbalTransactionalUnitOfWork.php), [persistence bindings](../../../config/common/persistence.php), [`PostgresUserRepository::addWithRoleAssignments`](../../../src/Adapter/Persistence/AccessControl/User/PostgresUserRepository.php), [`PostgresActivationGrantRepository::add`](../../../src/Adapter/Persistence/AccessControl/ActivationGrant/PostgresActivationGrantRepository.php), [`PostgresAuditEvidenceRepository::add`](../../../src/Adapter/Persistence/Repository/PostgresAuditEvidenceRepository.php) | The package resolves managed `ROLE_USER` inside `commitTransactional`; the User repository rechecks the expected Role under the reference fence. Pending User, membership, grant, queued delivery and `USER_INVITED` audit share the host connection and commit together. A write failure before commit prevents `UserInvited`. |
| 4. Handler → subscriber | [`InvitePendingUserHandler::handle`](https://github.com/johnnickell/fight-access-control/blob/675b87c41db1f826328d0a12390cf3fc5616b794/src/Application/AccessControl/User/CommandHandler/InvitePendingUserHandler.php#L136-L144), [event binding](../../../config/common/event.php), [`InvitationDeliverySubscriber::onUserInvited`](https://github.com/johnnickell/fight-access-control/blob/675b87c41db1f826328d0a12390cf3fc5616b794/src/Application/AccessControl/ActivationGrant/EventSubscriber/InvitationDeliverySubscriber.php#L96-L105), [delivery command binding](../../../config/common/command.php) | After the transaction returns, the handler triggers `UserInvited` through the configured `EventDispatcher`. The registered subscriber dispatches `DeliverUserInvitation` for the committed delivery ID. Neither the storage adapter nor the Action dispatches delivery. |

The [ordinary Action](../../../src/Adapter/Http/Action/Api/V1/Invitations/IssueOrdinaryInvitationAction.php) and
[responder](../../../src/Adapter/Http/Responder/Api/V1/Invitations/IssueOrdinaryInvitationResponder.php) return 201
`recorded` with that ID when dispatch returns successfully, not a delivery receipt. A typed duplicate-email conflict
maps to 409; other dispatch failures return 503 with the original ID and no readback. Uncertainty does not establish rollback.

Outside this flow, [confirmed elevation](../../../src/Application/Invitation/CommandHandler/IssueInvitationHandler.php)
retains `ROLE_USER` and separately adds `ROLE_SUPER_ADMIN` and its elevation evidence. The
[trusted console handler](../../../src/Application/Invitation/CommandHandler/InviteOrdinaryUserHandler.php) also uses
`InvitePendingUser`, then commits separate operator attribution (actor, User subject and invocation ID), not
another ordinary membership write or audit.

The pinned source still describes this HTTP flow. The audit adapter now projects trusted console attribution
separately, but its package `AuditEvidence` projection and shared connection are unchanged. Corrective
`user:role:add` readback is outside the diagram; no arrow, transaction boundary or delivery dispatch changed.
The diagram does not show admission middleware details, provider behavior or recovery. See the
[TASK Work notes](../../../planning/tasks/00899-TASK.md#completion-notes) for separate host observations and limits.

## Earlier issuance commit flow

The [editable issuance diagram](issuance-flow.py) shows the separate commit boundaries at
`84cccc11496000a355421265ccbe4af61203ec80`. Its view omits rate budgets, delivery reads, failures and recovery.
Current confirmed elevation still uses separate commits: it keeps the `ROLE_USER` membership committed by
`InvitePendingUser` and adds `ROLE_SUPER_ADMIN`. The [current ordinary flow](#ordinary-http-issuance-flow)
above replaces this historical view for ordinary issuance.

![Historical HTTP invitation issuance flow](issuance-flow.png)

| Step | Source | What happens |
| --- | --- | --- |
| 1 | [`IssueInvitationAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Invitations/IssueInvitationAction.php), [registration](../../../config/application/invitation_api.php) | The Action admits the operation, supplies a new ID and dispatches the owned intent to its registered handler. |
| 2 | [`IssueInvitationHandler::handle`](../../../src/Application/Invitation/CommandHandler/IssueInvitationHandler.php) | The handler dispatches `InvitePendingUser`; Access Control owns the origin commit and can start delivery afterward. |
| 3 | [`IssueInvitationHandler::handle`](../../../src/Application/Invitation/CommandHandler/IssueInvitationHandler.php) | The handler dispatches `AssignRoleToUser`; Access Control owns the assignment commit. |
| 4 | [`MembershipEvidenceRepository::add`](../../../src/Domain/Authorization/MembershipEvidenceRepository.php), [`IssueInvitationHandler::handle`](../../../src/Application/Invitation/CommandHandler/IssueInvitationHandler.php) | After a safe membership read, the handler commits its own evidence. The repository interface is in Domain; it does not commit. |
