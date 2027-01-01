# Trusted Super Admin bootstrap

Use this procedure to prepare the first Super Admin on the selected PostgreSQL installation. Restrict
shell, checkout, Docker and database access to trusted operators. Verify the intended database privately
and apply approved migrations with `./bin/database migrate`.

On a newly provisioned installation, run this with the intended address:

```sh
./bin/console access:bootstrap:admin admin@example.com --confirm
```

The command uses the installation's configured System actor. Save the printed
User ID before proceeding. “Pending Super Admin prepared” means PostgreSQL committed the eligible
managed catalog entries, pending User, both `ROLE_USER` and `ROLE_SUPER_ADMIN` assignments, seven-day
activation grant and permanent bootstrap record together. The user completes normal activation before
signing in.

Any existing User closes setup, regardless of email, Role or state. Bootstrap also refuses a permanent
bootstrap record (even after User deletion), a marked bootstrap grant, unknown installation state, a
managed-catalog conflict or a database fenced by the [restore procedure](PLANNING_RUNTIME.md#backup-and-recovery).
Keep the permanent record with the backup. If the restored history is uncertain, reconcile the installation
before resuming writes. Use the [managed policy runbook](MANAGED_POLICY.md) to inspect catalog drift separately.

## Deliver after commit

Run the existing [credential delivery worker](CREDENTIAL_RECOVERY.md) in the same installation after
bootstrap succeeds. It finds the committed invitation and commits its claim before calling the provider.

```sh
./bin/credential-delivery run --internal --page-size=100 --capacity=10
```

Delivery depends on the configured provider. Local null and memory providers send no email. Use the
[local invitation catcher](INVITATION_EMAIL.md) for a disposable inbox. Worker completion does not
confirm mailbox arrival.

## Inspect an uncertain attempt

Exit 2 means missing confirmation or invalid input. Exit 1 can mean refusal or an uncertain result.
If the command says it may have committed, inspect the saved User ID before trying another operation.

```sh
./bin/console access:bootstrap:invitation "$BOOTSTRAP_USER_ID"
```

Inspection reports the original delivery ID from permanent evidence and any verified current generation.
A missing result or a read failure does not prove rollback. Escalate if you cannot verify the attempt.
Only an authoritative confirmation of rollback permits a fresh bootstrap.

Recover only a pending User's exact current bootstrap generation. Compare the displayed delivery ID
with the one you intend to recover. If a successor is current, explicitly select it before dispatching.

```sh
./bin/console access:bootstrap:invitation "$BOOTSTRAP_USER_ID" retry "$DELIVERY_ID" --confirm
./bin/console access:bootstrap:invitation "$BOOTSTRAP_USER_ID" resend "$DELIVERY_ID" --confirm
```

| Operation | When to use it |
| --- | --- |
| `retry` | The exact unexpired delivery has a recorded retryable failure. The operation makes the same generation due again. |
| `resend` | The exact unexpired delivery has a recorded permanent failure. The operation replaces it with a new seven-day generation for the same User and email. |

Use the worker for a pending delivery that is already due. A successful retry or resend means the
recovery write committed; a delivery attempt can follow, but success does not prove arrival or activation.
Reinspect before repeating recovery. At or after expiry, escalate. Recovery cannot change the address
or reopen first-account setup.

## Package and storage contract

The [AccessControl host contract](https://github.com/johnnickell/fight-access-control/blob/develop/docs/super-admin-bootstrap.md)
defines admission, delivery and recovery. The [Console flow](console-invitations/README.md) traces Agent
OS wiring. Bootstrap and its recovery are available only through the trusted local Console. Historical
staged-bootstrap records remain available for inspection.

Keep the application revision and Composer lock together when rolling back dependencies. After a
bootstrap commit, keep an application that honors its permanent record and marked activation grant.
Escalate data or delivery reconciliation before restarting an older host.
