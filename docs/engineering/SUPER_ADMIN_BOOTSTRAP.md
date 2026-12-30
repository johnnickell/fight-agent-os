# Trusted Super Admin bootstrap

Use this procedure to prepare the first Super Admin on the selected PostgreSQL installation. Restrict
shell, checkout, Docker and database access to trusted operators. Verify the intended database privately
and apply approved migrations with `./bin/database migrate`.

Before running bootstrap, verify from the provisioning record that this is the newly created database
and no prior installation was restored into it. For a restored database, verify from the source
installation's records that it had never bootstrapped and that the restore preserved its state. An
empty table or an absent Super Admin is insufficient evidence. Leave bootstrap disabled if you cannot
verify that history.

Pass your attestation to this Console process only. Keep it out of `.env`, Compose settings and backup
artifacts so it cannot carry over to a later restore.

```sh
printf 'First Super Admin email: '
read -r ADMIN_EMAIL
./bin/runtime docker compose exec -T -e APP_BOOTSTRAP_PROVENANCE=verified-unbootstrapped \
  web php scripts/console.php access:bootstrap:admin --internal --confirm-bootstrap --email="$ADMIN_EMAIL"
```

The command requires both flags and uses the installation's configured System actor. Save the printed
User ID before proceeding. “Pending Super Admin prepared” means PostgreSQL committed the eligible
managed catalog entries, pending User, both `ROLE_USER` and `ROLE_SUPER_ADMIN` assignments, seven-day
activation grant and permanent bootstrap record together. The user completes normal activation before
signing in.

The command refuses bootstrap without the attestation. It also refuses when the installation has a
permanent bootstrap record, a marked bootstrap grant, an existing Super Admin or a managed-catalog conflict.
Use the [managed policy runbook](MANAGED_POLICY.md) to inspect catalog drift separately. Keep the permanent record with the installation when backing up or restoring. If a restore
cannot establish whether it retained that record, keep bootstrap disabled and reconcile the installation
before resuming writes.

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
./bin/console access:bootstrap:invitation "$BOOTSTRAP_USER_ID" status --internal
```

Status reports the original delivery ID from permanent evidence and any verified current generation.
A missing result or a read failure does not prove rollback. Escalate if you cannot verify the attempt.
Only an authoritative confirmation of rollback permits a fresh bootstrap.

Recover only a pending User's exact current bootstrap generation. Compare the displayed delivery ID
with the one you intend to recover. If a successor is current, explicitly select it before dispatching.

```sh
./bin/console access:bootstrap:invitation "$BOOTSTRAP_USER_ID" deliver "$DELIVERY_ID" --internal --confirm
```

| Operation | When to use it |
| --- | --- |
| `deliver` | The exact pending delivery is due. |
| `retry` | The exact unexpired delivery has a recorded retryable failure. The operation makes the same generation due again. |
| `resend` | The exact unexpired delivery has a recorded permanent failure. The operation replaces it with a new seven-day generation for the same User and email. |

Use the same command with the appropriate operation. Retry and resend can start delivery after commit.
Reinspect the current generation before dispatching again. At or after expiry, escalate. Bootstrap recovery cannot change the address or reopen
first-account setup.

## Package and storage contract

The [AccessControl host contract](https://github.com/johnnickell/fight-access-control/blob/af3d08573fd7f1e3c6347c667d1df8c0023b729f/docs/super-admin-bootstrap.md)
defines admission, delivery and recovery. The [Console flow](console-invitations/README.md) traces Agent
OS wiring. Bootstrap and its recovery are available only through the trusted local Console. Historical
staged-bootstrap records remain available for inspection.

Keep the application revision and Composer lock together when rolling back dependencies. After a
bootstrap commit, keep an application that honors its permanent record and marked activation grant.
Escalate data or delivery reconciliation before restarting an older host.
