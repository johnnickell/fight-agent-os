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

Sign the compact JSON encoding of `["fight-checkout-link-console-v1", challenge, first_eight_fields,
hex_sha256_of_access_token]` with Ed25519. The private key stays on the native side; the access token and proof
are never arguments or a retained command payload. The private tooling configuration expects
`APP_CHECKOUT_LINK_EXECUTOR` as a JSON string encoding `[host_id, root_locator, grant_revision, public_key_hex]`.
It reads the mounted configuration, not an environment override. No installed enrollment or rotation procedure
provisions this record yet. Missing enrollment refuses; removal or revision change invalidates the old proof on
the next request. Configuration matching is not proof that the approved root still exists or is the same object.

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
Equal bytes do not establish object identity. Under the [approved authority split](../REPOSITORY_LINK_CONSISTENCY_PROPOSAL.md#task-00079-native-authority-amendment), native first linking no longer depends on that correspondence. The [native library](../../../scripts/native-checkout-link/README.md) can observe an absent-marker config preimage from pinned APFS objects without writing. That result is not an authenticated complete link observation. Keep publication and transaction B disabled until enrollment, active-grant admission, complete native evidence, HTTPS confirmation and the foreground exchange through acknowledged or proven-stopped B are qualified. Direct native Linux remains unqualified. Bounded pending discovery, linked availability and designation are also unfinished; designation still needs proof of FPM access to the correct linked Worktree.
