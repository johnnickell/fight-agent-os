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

## Earlier issuance commit flow

The [editable issuance diagram](issuance-flow.py) shows the separate commit boundaries at
`84cccc11496000a355421265ccbe4af61203ec80`. Its view omits rate budgets, delivery reads, failures and recovery.
This flow now applies only to confirmed elevation, which keeps the `ROLE_USER` membership committed by
`InvitePendingUser` and adds `ROLE_SUPER_ADMIN`. Ordinary issuance now dispatches the package command once,
with no preflight or completion read; see the [current API](../INVITATION_API.md).

![Historical HTTP invitation issuance flow](issuance-flow.png)

| Step | Source | What happens |
| --- | --- | --- |
| 1 | [`IssueInvitationAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Invitations/IssueInvitationAction.php), [registration](../../../config/application/invitation_api.php) | The Action admits the operation, supplies a new ID and dispatches the owned intent to its registered handler. |
| 2 | [`IssueInvitationHandler::handle`](../../../src/Application/Invitation/CommandHandler/IssueInvitationHandler.php) | The handler dispatches `InvitePendingUser`; Access Control owns the origin commit and can start delivery afterward. |
| 3 | [`IssueInvitationHandler::handle`](../../../src/Application/Invitation/CommandHandler/IssueInvitationHandler.php) | The handler dispatches `AssignRoleToUser`; Access Control owns the assignment commit. |
| 4 | [`MembershipEvidenceRepository::add`](../../../src/Domain/Authorization/MembershipEvidenceRepository.php), [`IssueInvitationHandler::handle`](../../../src/Application/Invitation/CommandHandler/IssueInvitationHandler.php) | After a safe membership read, the handler commits its own evidence. The repository interface is in Domain; it does not commit. |
