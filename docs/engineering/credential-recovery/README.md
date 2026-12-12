# Credential recovery worker ownership

![Credential recovery entry, package buses and mail provider](worker-ownership.png)

[Editable Python source](worker-ownership.py). Implementation at
`e729e0207f796c758f03a5f799048a05878b662a`; Access Control v0.12.0 is locked at
`3802c3c34b94b5eb8ad74fe2140d2e35f65698c6`.

| Runtime call | Source and responsibility |
| --- | --- |
| Admit the operation and report safe results | [CredentialDeliveryCommand](../../../src/Adapter/Console/CredentialDeliveryCommand.php), `execute`: selects status, expiry, or expiry followed by recovery. |
| Discover work | [CredentialExpiryRunner](../../../src/Application/CredentialDelivery/CredentialExpiryRunner.php) and [CredentialRecoveryRunner](../../../src/Application/CredentialDelivery/CredentialRecoveryRunner.php), `run`: send bounded package queries through the configured QueryBus. |
| Offer work | [Command registrations](../../../config/common/command.php) route delivery and expiry through the configured bus. The package handlers own transactions, state changes, and audit. |
| Invoke mail | [CredentialMailProvider](../../../src/Adapter/CredentialDelivery/CredentialMailProvider.php), `deliver`: routes invitation or reset after the package claim commit. The package commits the expected outcome separately. |

This source trace omits storage internals, provider selection, immediate event dispatch, and retry details. It
does not prove a successful provider call or an acceptance verdict. See the [recovery runbook](../CREDENTIAL_RECOVERY.md)
for operational limits and recovery guarantees.
