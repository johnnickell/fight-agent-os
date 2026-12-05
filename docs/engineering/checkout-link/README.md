# Private checkout-link phases

![Installed Console observation and HTTPS confirmation feed the proposal journal. Publish remains held.](intent-flow.png)

[Editable diagram](intent-flow.py). Dotted arrows show calls or data, not network access. The diagram traces the
installed confirmation path, not the internal physical steps in the table below. Neither preparation nor consent
means a later step ran.

| Step | Source | What happens |
|---|---|---|
| 1 | [Preparation](../../../src/Application/Workspace/Checkout/CommandHandler/PrepareCheckoutLinkHandler.php) and [inspection](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php) | Observe before opening the database transaction. Lock the scope and store a proposal without reserving paths or IDs. |
| 2 | [Intent admission](../../../src/Application/Workspace/Checkout/CommandHandler/LinkCheckoutHandler.php) and [journal](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutLinkJournal.php) | Re-observe and verify the exact proposal, then commit the pending operation, reservations and intent audit together. An exact admitted retry does not repeat this transaction. |
| 3 | [Finalization](../../../src/Application/Workspace/Checkout/CommandHandler/FinalizeCheckoutLinkHandler.php), [writer boundary](../../../src/Application/Workspace/Checkout/CheckoutLinkWriterBoundary.php) and [linked persistence](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutLinks.php) | Accept readback only under current admission and Host exclusion. Recheck exact evidence and reservation under the database fence; commit both links, original result and initial locator history before emitting events. |
| 4 | [Status query](../../../src/Application/Workspace/Checkout/QueryHandler/GetCheckoutLinkResultHandler.php) | On a separately admitted read, recover the original typed result or pending state without reopening Git. |

PostgreSQL tests exercise the internal physical path using injected writer evidence. Public preview is still
read-only. See the
[registration runbook](../REPOSITORY_REGISTRATION.md#private-first-link-preparation-intent-and-finalization).

## Private Console exchange

The foreground `./bin/console checkout-link:phase` returns a random `challenge` and a server-generated
`observation_operation_id` in its opening JSON line. It reads one newline-terminated JSON array, up to 32,768
bytes including the newline, from protected stdin. It refuses a frame received 60 seconds or more after opening:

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

### Submit and confirm native observations

For `observe`, use the opening `observation_operation_id` as `operation_id`, use generation `1`, and add an
11th field for the private facts below. Append the hex SHA-256 of their compact PHP JSON encoding to the
first eight fields **in the signed subject**, not at the end of the stdin frame. The `observe` proof attests
an absent common marker and no worktree-local marker override. Do not submit such a proof if either exists.

```text
[grant_revision, executor_revision, canonical_root, [device, inode, birth], canonical_worktree,
 canonical_common_directory, canonical_git_admin_directory, object_and_git_facts_sha256,
 config_preimage_sha256, head_kind, contained_linked_paths, unavailable_registered_paths,
 [[remote_name, url_or_pushurl, safe_locator], ...]]
```

The [Mac observation client](../../../scripts/native-checkout-link/README.md#prepare-a-proposal-on-macos) signs
facts from pinned native objects for the supported primary-checkout profile. It refuses linked worktrees and
repositories with registered linked worktrees, rather than presenting an incomplete proposal. The server
compares the signed root facts to the active grant and rejects malformed paths and unsupported remotes. A
client that collects only path strings or inode metadata is not a qualified native observer.

`prepared` means the journal retained the exact private proposal for ten minutes, with no reservations or intent.
To inspect it, the original human uses a separate authenticated HTTPS request:

1. `GET /api/v1/workspaces/{workspace_id}/projects/{project_id}/checkout-confirmations/{operation_id}` shows
   safe root-relative evidence, the source match, expiry, confirmation state and exact `fingerprint`.
2. `POST` to that same path with `{"fingerprint":"<from the GET response>"}` explicitly confirms the displayed
   evidence. A `204` records consent only. A fresh authorized `GET` recovers that consent before expiry if the
   reply is lost. The original operation ID from the opening Console frame lets the human look up a lost
   preparation reply without issuing a new operation. There is no linked result or reserved path before A.

### Physical phases remain held

Every Console phase checks the signature, current access token/session, `READ_PROJECTS`, and initial Workspace
administrator scope. `observe`, `publish` and `finalize` also check `LINK_PROJECT_CHECKOUTS`. Signed `publish`
checks the original human, grant, enrollment and current retained consent. HTTP does not read operator settings
or re-observe a checkout: recorded consent alone cannot authorize an effect when the grant or Git facts drift.
Before confirmation, `publish` reports `human_confirmation_required`; after confirmation it still reports
`physical_boundary_unqualified`. Neither phase admits intent. Separately authorized `status` reads a pending or
completed physical operation's existing result without reopening Git. Preparation and consent are not physical
results. Invalid or unauthorized input refuses without echoing it. EOF does not prove a phase stopped.

The installed Console is not connected to the native publisher. It runs in the tooling container, not the
FPM container that observes the read-only bind. The FPM observer binds its common-config identity and the
SHA-256 digest of the exact bytes into the private evidence. An in-place edit now changes that evidence even
when Git reports the same fields. No config contents or digest are added to the public preview.

In the scoped macOS/OrbStack probe, the native descriptors and the live FPM mount agreed on common-config
bytes, but reported different device and inode numbers for the root, checkout, common directory and config.
Equal bytes do not establish object identity. Under the [approved authority split](../REPOSITORY_LINK_CONSISTENCY_PROPOSAL.md#task-00079-native-authority-amendment), native first linking no longer depends on that correspondence. The [native library](../../../scripts/native-checkout-link/README.md) supplies pinned facts to the preparation client, but has no connection to the confirmed operation's physical phases. Keep publication disabled until the native client re-observes under writer exclusion, consumes the exact confirmation in transaction A, then keeps the lock through acknowledged or proven-stopped B. Direct native Linux remains unqualified. Bounded pending discovery, linked availability and designation are also unfinished; designation still needs proof of FPM access to the correct linked Worktree.
