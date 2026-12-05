# Approve a local project root

No host project roots are exposed by default. **Approve only paths whose parent directories untrusted
users cannot modify, including through group permissions or access-control lists.** Startup validates
the canonical path and directory identity just before Compose. Docker reports the mounted path, not
whether it refers to the same directory object checked before startup.
Select the installation first: run these commands inside the
main checkout or the specific registered worktree. The operation affects only that installation. Do not
select an entire home, a shared parent, a directory containing private installation data, or any tree that
contains data the application should not see. Approval covers the whole selected tree, not just tracked Git
files. Read-only is the default; `--access rw` gives the application process physical write access to the tree.
No operation here writes to a project, grants Project or Agent authority, or provides a browser mount editor.

For the first checkout link, `--access native-marker` records an explicit grant for one root in the
selected installation. Use the same add/change preview and digest-confirmed apply as for other modes.
The root must be owned by, and writable to, the non-root installation operator. FPM mounts it **read-only**;
`--access rw` instead grants FPM write access and is not a native marker grant. Status reports
`native_marker_granted` separately from FPM `write_granted` and `writable`. Reapproval changes the grant
and mount identity even if the path is unchanged. Switch back to `--access ro` or remove the root to
withdraw the grant. The installed application does not yet consume the grant to write markers. It does
not authenticate a native executor, confirm a link, or permit any Git write by itself. The
[unwired macOS publisher](../../scripts/native-checkout-link/README.md) can only be checked on its disposable
fixtures; it does not establish that the native directory and the FPM mount refer to the same object.

## Preview, apply and verify

```sh
./bin/runtime roots status
./bin/runtime roots add example /absolute/canonical/project
./bin/runtime roots add example /absolute/canonical/project --apply PREVIEW_DIGEST
./bin/runtime roots status
```

Use the digest from the immediately preceding preview. `change NAME PATH [--access ro|rw|native-marker]` replaces that
approval. Repeat the desired access mode; omitting it selects `ro`. `remove NAME` withdraws exposure; it never
removes source. Both commands use the same preview-then-apply sequence. A stale preview or changed root is
refused. Approval stores configuration only. Apply the new binds with `./bin/up --worktree /absolute/registered/checkout`
for a linked checkout or `./bin/up` with the existing main ingress mode. Startup refuses detected drift or
unverified identity, streams the exact admitted root declarations to Compose, and checks the source,
destination and access mode Docker reports. If Docker cannot confirm the expected mounts, startup
withholds the snapshot and attempts to stop the affected FPM service, including after removal of the
last root. Startup reports the mount check failure and any stop failure. Check `status` and stop the
service if exposure remains or cannot be verified. A regular container restart is not reconfiguration.

A running service created by an earlier version keeps its old mounts until it stops or is recreated.
A nonzero `stale_mounts` count means that an unexpected or mismatched root or snapshot mount is still
present. To end existing exposure without recreating the runtime, run
`./bin/runtime docker compose stop https_php` in the selected checkout. Task `down` also stops FPM but disposes
its database and storage as documented in the [resource procedure](RESOURCE_LIFECYCLE.md).
To recreate the runtime without root exposure, preview and apply removal of all saved roots, then use
`./bin/up --worktree /absolute/registered/checkout` for a linked checkout or `./bin/up` with the existing
main ingress mode. Inspect status again. Reversing a settings change does not restore a bind. Restore
only a known private backup of corrupt settings while the installation is stopped. Never use `chmod` or `sudo`
to make a selected directory pass. If the service runs as a different owner, OS access can remain unavailable.

## Boundaries and observations

- Settings are versioned, owner-only and ignored: `var/runtime/approved-roots/roots.json` for main;
  `var/worktrees/<project>/approved-roots/roots.json` in the canonical checkout for a worktree. Startup does
  sends Compose an in-memory override, then publishes a separate FPM snapshot only after checking Docker's
  reported mounts. Root changes clear that snapshot until startup checks the mounts again; existing physical
  binds may still be present. No approved-root contents are mounted in the gateway, database, storage, mail,
  tooling or Runner. With a native marker grant, startup separately binds only the approved-root **settings**
  directory read-only into tooling. The [private Console](checkout-link/README.md#enroll-or-withdraw-the-executor)
  reads the public executor enrollment there. FPM's snapshot omits the enrollment. Do not copy private
  settings to tickets; they contain host paths, not private keys or access tokens.
- Only the selected local Unix Docker context is supported. Host policy admits fixed internal APFS on macOS
  and ext4/XFS on direct fixed PCI NVMe or ATA storage on Linux; Linux requires separate platform qualification. Network, removable,
  virtual/stacked Linux filesystems and roots with nested host mounts are rejected. Use canonical names made of
  ASCII letters, digits, spaces, `.`, `_` and `-`. Symlink components, aliases, traversal, complete homes,
  inaccessible directories, filesystem boundaries under a selected root and overlapping approvals are refused.
- Host status compares the desired roots with the selected FPM container's actual bind declarations and the
  application's mount and permission observations. A Docker-confirmed bind remains reported as mounted
  even if the PHP probe fails or returns an invalid report. Without a confirmed snapshot bind or a usable
  PHP observation, status does not claim read or write access. If host qualification fails or times out,
  status reports `host_root_unqualified` and withholds read and write claims for that root only. Saved
  approvals, confirmed mount and stale-mount facts, and the other roots' results remain visible. Check that
  the affected directory is still accessible on supported local storage, then run status again. Startup
  still refuses to proceed without a verified directory identity.
  If Docker's mount report is unavailable, status still shows saved approvals, with `null` for the observed
  mount, read and write facts and stale-mount count. A successful check with no running FPM service instead
  reports no observed mounts and a zero stale-mount count.
  The read-only application capability exposes only an
  operator-chosen `root:NAME`, configured/mounted/readable, write grant/writability and safe reasons. It does
  not enumerate a directory or prove arbitrary descendants are usable. A later checkout operation must still
  resolve and authorize its own contained path. The authenticated browser query and its permission belong to
  [TASK-00074](../../planning/tasks/00074-TASK.md); this task adds no browser route.

## Runtime flow

![Approved project roots runtime flow](approved-roots/runtime-flow.png)

[Editable diagram](approved-roots/runtime-flow.py). This view describes the implementation beside this image,
not later browser permissions, descendant access, or Runner isolation.

| Step | Source |
|---|---|
| 1. Preview and apply | [`ApprovedRoots::operate`](../../scripts/Runtime/ApprovedRoots.php) validates an explicit approval and saves settings |
| 2–3. Validate and apply | [`ApprovedRoots::reconfigure`](../../scripts/Runtime/ApprovedRoots.php) rechecks identity; [`Startup::up`](../../scripts/Runtime/Startup.php) streams the admitted override |
| 4. Check Docker binds | [`ApprovedRoots::reconfigure`](../../scripts/Runtime/ApprovedRoots.php) publishes the snapshot only after matching the reported mounts |
| 5. Observe access | [`ApprovedRootAccess::observe`](../../src/Adapter/Installation/ApprovedRootAccess.php) reports safe facts from the snapshot and runtime mount metadata |
| 6. Read current enrollment | [`CheckoutExecutorAdmission::require`](../../src/Adapter/Console/CheckoutExecutorAdmission.php) reads root settings on each private phase; this does not open a checkout or grant a writer |
