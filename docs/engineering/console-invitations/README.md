# Trusted Console command flow

![Trusted Console command flow and PostgreSQL commit boundaries](command-flow.png)

[Editable diagram](command-flow.py). This historical view describes the implementation at
`8582ddb056eb3ce8c14c4768e6027ff2599c9e71`. It shows dispatch and commit boundaries. The
arrows trace calls and data visibility in source. Bus filters, failure output, ordinary progress
inspection, delivery claims and exact-invitation recovery are outside the diagram. Since TASK-00899,
ordinary console issuance no longer performs a separate Role assignment or progress read; the
[current runbook](../CONSOLE_INVITATIONS.md) describes its atomic package and separate attribution writes.

| Step | Source trace |
|---|---|
| First Super Admin 1 | [`BootstrapSuperAdminCommand::execute()`](../../../src/Adapter/Console/BootstrapSuperAdminCommand.php) confirms local intent, prints the original User ID, and dispatches once. [Bootstrap composition](../../../config/application/bootstrap_super_admin.php) registers the package handler on the shared synchronous bus. |
| First Super Admin 2 | The [AccessControl handler](https://github.com/johnnickell/fight-access-control/blob/af3d08573fd7f1e3c6347c667d1df8c0023b729f/src/Application/AccessControl/Bootstrap/CommandHandler/BootstrapSuperAdminHandler.php) writes inside one transaction. [`PostgresBootstrapEvidenceRepository`](../../../src/Adapter/Persistence/Bootstrap/PostgresBootstrapEvidenceRepository.php) holds the eligibility guard and stores the required record. [`PostgresActivationGrantRepository`](../../../src/Adapter/Persistence/AccessControl/ActivationGrant/PostgresActivationGrantRepository.php) stores the marked grant and delivery work. |
| First Super Admin 3 | [`CredentialRecoveryRunner`](../../../src/Application/CredentialDelivery/CredentialRecoveryRunner.php) reads committed due deliveries and dispatches work for the discovered generation. The bootstrap handler does not call the provider. |
| Ordinary invitation and assignment 1–2 | [`InviteUserCommand`](../../../src/Adapter/Console/InviteUserCommand.php) and [`AddUserRoleCommand`](../../../src/Adapter/Console/AddUserRoleCommand.php) dispatch through the bus. [`InviteOrdinaryUserHandler`](../../../src/Application/Invitation/CommandHandler/InviteOrdinaryUserHandler.php) and [`AddUserRoleHandler`](../../../src/Application/Authorization/CommandHandler/AddUserRoleHandler.php) send the package commands in independent steps. |
| Ordinary invitation and assignment 3 | The ordinary handlers record operator evidence in a separate transaction through [`PostgresAuditEvidenceRepository`](../../../src/Adapter/Persistence/Repository/PostgresAuditEvidenceRepository.php). The CLI checks durable progress before success. |

See [Console invitation and correction](../CONSOLE_INVITATIONS.md) and [Super Admin bootstrap](../SUPER_ADMIN_BOOTSTRAP.md)
for operator steps. Runtime verification is recorded in [TASK-00794](../../../planning/tasks/archive/00794-TASK.md).
