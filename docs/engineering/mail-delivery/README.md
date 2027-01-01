# When does credential mail go out?

![HTTP boot and worker preflight resolve one registration without sending. After a claim commits, invitation or password-reset delivery can send by private SMTP or hosted HTTPS.](runtime-flow.png)

**Existing implementation**, source revision `4364363d1fbe3f50903355459b29916d6a7c1bee`.
[Editable Python](runtime-flow.py) · [Mail configuration and recovery](../MAIL_DELIVERY.md)

## Source trace

The dotted arrows show ordered runtime steps inferred from these bindings and methods, not observed traffic.
Retrieve each Agent OS source file with `git show 4364363d1fbe3f50903355459b29916d6a7c1bee:PATH`.
SMTP is the private mail protocol to Mailpit; HTTPS is the external API request to Resend.

| Step | Source and meaning |
| --- | --- |
| R1a–b: resolve only | [HTTP boot](../../../bootstrap/app.php) resolves `CredentialDeliveryProvider` before serving routes. [`CredentialDeliveryCommand::execute()`](../../../src/Adapter/Console/CredentialDeliveryCommand.php) invokes the preflight closure for `run` before expiry or recovery. Both use the [same registration](../../../config/application/credential_delivery.php): `APP_CREDENTIAL_DELIVERY_ADAPTER` selects; `APP_ENV` only restricts. Local, development and test allow `catcher`, `null` and `memory` (unset defaults to `null`); hosted requires explicit `resend`. The sending branches validate settings, key and links while constructing the provider graph; neither sends at resolution. Invalid configuration stops boot or `run`, without fallback. |
| D1: offer due work | After preflight and non-stalled expiry, [`CredentialRecoveryRunner::run()`](../../../src/Application/CredentialDelivery/CredentialRecoveryRunner.php) finds due work and sends `DeliverUserInvitation` or `DeliverPasswordReset` to `CommandBus::execute()`. The [command bindings](../../../config/common/command.php) map each to its Access Control handler and inject the same provider registration. The arrow is indirect, not a call from Console to a handler. |
| D2: invoke after commit | [`composer.lock`](../../../composer.lock) pins Access Control v0.13.0 at `af3d08573fd7f1e3c6347c667d1df8c0023b729f`. The installed [`DeliverUserInvitationHandler`](https://github.com/johnnickell/fight-access-control/blob/af3d08573fd7f1e3c6347c667d1df8c0023b729f/src/Application/AccessControl/ActivationGrant/CommandHandler/DeliverUserInvitationHandler.php) and [`DeliverPasswordResetHandler`](https://github.com/johnnickell/fight-access-control/blob/af3d08573fd7f1e3c6347c667d1df8c0023b729f/src/Application/AccessControl/PasswordResetGrant/CommandHandler/DeliverPasswordResetHandler.php) commit in `claim()` before invoking the provider outside that transaction. The package records the outcome separately. See [`testDirectHandlersCommitClaimsBeforeProviderAndRecordOutcomes()`](../../../tests/Integration/Postgres/DirectCredentialDeliveryTest.php) for the committed-claim check with a test provider. |
| D3a–b: use the selected transport | [`CredentialMailProvider::deliver()`](../../../src/Adapter/CredentialDelivery/CredentialMailProvider.php) delegates by purpose to [`InvitationMailProvider::deliver()`](../../../src/Adapter/CredentialDelivery/InvitationMailProvider.php) or [`PasswordResetMailProvider::deliver()`](../../../src/Adapter/CredentialDelivery/PasswordResetMailProvider.php). Those providers render the message and call the `MailDelivery` already chosen by the registration. They do not select a transport at send time. |
| D4a–b: attempt the send | [`CatcherMailDelivery::deliver()`](../../../src/Adapter/Mail/CatcherMailDelivery.php) calls Symfony's SMTP transport for the configured private Mailpit endpoint. [`ResendMailDelivery::deliver()`](../../../src/Adapter/Mail/ResendMailDelivery.php) posts to `https://api.resend.com/emails`. Provider acceptance does not prove inbox receipt. |

**Scope and limits.** The view covers the worker send path, not grant issuance, immediate post-commit event dispatch,
key-free CLI operations, no-send `null`/`memory` paths, result and audit writes, retry/recovery, or downstream inbox routing.
The [TASK evidence](../../../planning/tasks/00284-TASK.md#verification-and-evidence) separates real private Mailpit receipt
from hosted configuration probes with no offers and network-free Resend adapter tests. The earlier authorized direct CLI
probe reached a controlled inbox but bypassed Agent OS. This view does not establish live application-to-Resend delivery,
production deployment, or exactly-once delivery.
