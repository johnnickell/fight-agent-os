# Private checkout-link phases

![Internal checkout-link phases: prepare, admit, finalize under a writer boundary, and read the original result.](intent-flow.png)

[Editable diagram](intent-flow.py). Dotted arrows show calls or data, not network access. The trace extends the
intent flow introduced at `d6122822cde2488e631079224416e1ae1408b983`; finalization is the TASK-00079 Work change
based on `78b8c0ece0097548f793aca4059d64d5bacce455`. The numbers separate interactions: no earlier step implies a
later one ran.

| Step | Source | What happens |
|---|---|---|
| 1 | [Preparation](../../../src/Application/Workspace/Checkout/CommandHandler/PrepareCheckoutLinkHandler.php) and [inspection](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php) | Observe before opening the database transaction. Lock the scope and store a proposal without reserving paths or IDs. |
| 2 | [Intent admission](../../../src/Application/Workspace/Checkout/CommandHandler/LinkCheckoutHandler.php) and [journal](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutLinkJournal.php) | Re-observe and verify the exact proposal, then commit the pending operation, reservations and intent audit together. An exact admitted retry does not repeat this transaction. |
| 3 | [Finalization](../../../src/Application/Workspace/Checkout/CommandHandler/FinalizeCheckoutLinkHandler.php), [writer boundary](../../../src/Application/Workspace/Checkout/CheckoutLinkWriterBoundary.php) and [linked persistence](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutLinks.php) | Accept readback only under current admission and Host exclusion. Recheck exact evidence and reservation under the database fence; commit both links, original result and initial locator history before emitting events. |
| 4 | [Status query](../../../src/Application/Workspace/Checkout/QueryHandler/GetCheckoutLinkResultHandler.php) | On a separately admitted read, recover the original typed result or pending state without reopening Git. |

The diagram shows only the database interactions; the Console entry below is separate. PostgreSQL tests inject
qualified observations. Public preview is read-only. See the
[registration runbook](../REPOSITORY_REGISTRATION.md#private-first-link-preparation-intent-and-finalization).

## Private Console exchange

The foreground `./bin/console checkout-link:phase` writes one random challenge as a JSON line. It reads one
newline-terminated JSON array, up to 8,192 bytes including the newline, from protected stdin:

```text
[phase, workspace_id, project_id, host_id, operation_id, generation, root_locator, grant_revision, access_token, signature_hex]
```

Sign the compact JSON encoding of `["fight-checkout-link-console-v2", challenge, first_eight_fields,
hex_sha256_of_access_token, executor_revision]` with Ed25519. The private key stays on the native side; the
access token and proof are never arguments or a retained command payload. `roots status` reports the two
revisions to the operator. The Console reads the selected installation's current grant and public enrollment
through a read-only directory bind. It does not read the former tooling secret setting or an environment
override. Withdrawal, root reapproval and same-key re-enrollment invalidate an old proof on the next request.
Configuration matching is not proof that the approved root still exists or is the same object.

### Enroll or withdraw the executor

Use the existing non-root installation operator on the native Host. Bootstrap the initial Workspace and
explicitly enroll the database Host first. Prepare exactly one `native-marker` root using the
[approved-root runbook](../APPROVED_ROOTS.md). Generate an Ed25519 key under the operator's control, outside
any approved root and container mount. Only the raw 32-byte public key encoded as 64 lowercase hexadecimal
characters belongs in these commands; do not pass a private key or an access token.

```sh
./bin/console host:initial --internal
./bin/runtime roots enroll-executor NAME HOST_ID PUBLIC_KEY_HEX
./bin/runtime roots enroll-executor NAME HOST_ID PUBLIC_KEY_HEX --apply PREVIEW_DIGEST
./bin/runtime roots status
./bin/runtime roots withdraw-executor NAME
./bin/runtime roots withdraw-executor NAME --apply PREVIEW_DIGEST
```

Use the digest from the exact preceding preview. Enrollment verifies the current initial Host and requalifies
the approved native root. An existing key is never replaced in place. Withdraw it explicitly, then enroll
with a fresh preview. Changing or removing the root also removes the enrollment; a fresh root grant does not
pick up an old key. Withdrawal needs neither a running database nor a surviving root directory. It does not
cancel an admitted operation or prove a process stopped. If the grant was just added, run the selected
installation's explicit `up` to mount settings. Enrollment changes need no service restart once that directory
is mounted. No Git or database link mutation occurs during enrollment or withdrawal.

### Admitted phases

Every phase checks the signature, current access token/session, `READ_PROJECTS`, initial Workspace administrator
scope, original human and exact retained operation. `publish` and `finalize` also require the separate
`LINK_PROJECT_CHECKOUTS` permission. `status` reads `pending` or the original `complete` result through the query
bus without opening Git. Both physical phases always return `held` after admission. Invalid, interrupted or
unauthorized requests refuse without exposing details or reaching a writer. A lost response is not proof of
rollback or of another process stopping.

The installed Console is not connected to the native publisher. It runs in the tooling container, not the
FPM container that observes the read-only bind. The FPM observer binds its common-config identity and the
SHA-256 digest of the exact bytes into the private evidence. An in-place edit now changes that evidence even
when Git reports the same fields. No config contents or digest are added to the public preview.

In the scoped macOS/OrbStack probe, the native descriptors and the live FPM mount agreed on common-config
bytes, but reported different device and inode numbers for the root, checkout, common directory and config.
Equal bytes do not establish object identity. Under the [approved authority split](../REPOSITORY_LINK_CONSISTENCY_PROPOSAL.md#task-00079-native-authority-amendment), native first linking no longer depends on that correspondence. The [native library](../../../scripts/native-checkout-link/README.md) can observe an absent-marker config preimage from pinned APFS objects without writing. That result is not an authenticated complete link observation. Keep publication and transaction B disabled until complete signed native evidence proves current grant/root and checkout objects, an authenticated HTTPS confirmation can be consumed, and the foreground exchange holds the lock through acknowledged or proven-stopped B. Direct native Linux remains unqualified. Bounded pending discovery, linked availability and designation are also unfinished; designation still needs proof of FPM access to the correct linked Worktree.
