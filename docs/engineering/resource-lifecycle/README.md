# Linked-worktree host runtime

![Host settings, startup, teardown and source retirement](host-runtime.png)

**Existing implementation at `d8da0f8b269c22a69305e753420de2a1ec401bdb`.**
[Editable Python](host-runtime.py) · [Resource procedure](../RESOURCE_LIFECYCLE.md).

| Step | Source trace at that revision |
|---|---|
| 1 | [`bin/env`](../../../bin/env) and [`bin/runtime`](../../../bin/runtime) invoke [`scripts/runtime-php`](../../../scripts/runtime-php); [`bin/up`](../../../bin/up) and [`bin/down`](../../../bin/down) go through `bin/runtime`. The bootstrap selects the host CLI by platform and verifies the archive SHA-256 before installing it in the Git common directory cache. |
| 2a | [`scripts/host-setting.php`](../../../scripts/host-setting.php) calls [`HostSetting::run`](../../../scripts/Runtime/HostSetting.php). This branch strips ambient Git routing when resolving the invoking checkout, reads only the permitted setting, and does not call Docker. |
| 2b | [`scripts/runtime.php`](../../../scripts/runtime.php) calls [`RuntimeCommand::run`](../../../scripts/Runtime/RuntimeCommand.php). [`Installation::resolve`](../../../scripts/Runtime/Installation.php) uses native Git registration or, for teardown, a qualified exact locator/path. |
| 3a–4a | [`Startup::up`](../../../scripts/Runtime/Startup.php) calls [`ApprovedRoots::reconfigure`](../../../scripts/Runtime/ApprovedRoots.php), applies the admitted Compose model and checks reported file binds before publishing the runtime snapshot. |
| 3b–4b | `RuntimeCommand` dispatches ordinary down to [`Teardown::down`](../../../scripts/Runtime/Teardown.php); finish reaches it through [`WorktreeRemoval::finish/remove`](../../../scripts/Runtime/WorktreeRemoval.php). A refused saved teardown model yields a hold, never Compose input; the empty fallback model and native project-label sweep still permit separately qualified Docker cleanup. |
| 5–6 | After complete Docker teardown, the finish orchestrator resumes source qualification and invokes native Worktrunk non-force removal only after its guards pass. Ordinary down does not select this branch. An incomplete teardown retains source. |

The arrows show ordered effects and continuations, not necessarily direct calls. This view was traced against
host tooling source; it is not a runtime observation. It omits the application request path, shared ingress
supply, main runtime, runtime-free fixtures, and detailed filesystem, publication and consumer guards.

## Automatic retirement of delivered task dependencies

![Checks before and during automatic dependency retirement](empty-dependency-retirement.png)

**Existing implementation at `22d0efd0c848cdfb353d59bdf5ce500e5fb834e9`.** See [TASK-00632](../../../planning/tasks/00632-TASK.md) for the original dependency retirement rules.
[Editable Python](empty-dependency-retirement.py).

| Step | Source trace at `22d0efd0c848cdfb353d59bdf5ce500e5fb834e9` |
|---|---|
| 1 | [`WorktreeRemoval::remove`](../../../scripts/Runtime/WorktreeRemoval.php) selects automatic install retirement for an explicitly selected, published feature worktree after task down and exact publication, source and effective-hook checks. |
| 2 | [`DependencyRetirement::retire`](../../../scripts/Runtime/DependencyRetirement.php) selects only the four Git-ignored install roots. It checks stored spelling through each root and rejects index paths that match the root on disk, even if spelled differently. For each present install it holds on nested Git metadata above or inside that install, excluding the registered checkout itself. It lets the filesystem resolve `.git` spelling without following the metadata entry. It also rejects symlinked roots or ancestors and foreign filesystems, including Linux mounts that cross or fall inside a selected root. [`SourceProtection::check`](../../../scripts/Runtime/SourceProtection.php) checks consumers and filesystem protections without making changes. |
| 3 | `DependencyRetirement::retire` repeats Git and whole-inventory checks without reading file contents. It checks native protections before deletion, then rechecks consumers before the first deletion and at the next entry after five seconds. Before unlinking or removing a directory, it rechecks each entry and its parents, including stored spelling along the path to the root and nested Git metadata below the registered checkout. A failed check stops removal without restoring earlier deletions. |
| 4 | `WorktreeRemoval::remove` reports other ignored paths as a separate hold. If the final source and hook guards pass, it can release eligible reserved mount ACLs and invoke non-force Worktrunk. |

This view omits Docker teardown details, other worktree types and Worktrunk postconditions. Checks and
removals are not atomic. Source tracing does not prove live retirement.
