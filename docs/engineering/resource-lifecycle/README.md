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

## Worktree path and runtime selection

![Worktree selection, runtime mappings, refusal, and guarded retirement](worktree-paths.png)

**Existing implementation at `bff1295b9fa951af4e6d8d3852d74c953b94902b`.** The diagram above this section records
an earlier implementation. This view traces only how the host chooses the paths for an existing worktree.
[Editable Python](worktree-paths.py) · [Layout contract](../LOCAL_TOOLING.md#worktree-layout-support).

| Step | Source trace at `bff1295b9fa951af4e6d8d3852d74c953b94902b` |
|---|---|
| 1 | [`Installation::resolve/project`](../../../scripts/Runtime/Installation.php) checks the Git common directory, selects the exact registered path and derives the branch-independent Compose project. A removed-source retry selects the original path or a validated locator; a live registration takes precedence over the locator's recorded ref. |
| 2a–2b | [`WorktreeLayout::state/check`](../../../scripts/Runtime/WorktreeLayout.php) checks both roots and the legacy cache. Existing legacy state or cache stays in place. An exact sibling source slot with neither uses its sibling runtime. Competing state, aliases, or a sibling runtime without the corresponding source slot are refused. |
| 3–4 | [`Installation::locator/writeLocator/prepare/cache`](../../../scripts/Runtime/Installation.php) validates the saved path and project and, for a pinned locator, the canonical main, runtime path and directory identity. Preparation preserves a valid existing locator, including legacy bytes. Compose binds the selected `output/` and cache, not the other layout. |
| 5 | [`WorktreeRemoval::remove`](../../../scripts/Runtime/WorktreeRemoval.php) runs teardown before independent source/ref qualification. The locator does not waive exact revision, publication or fixture proof, effective-hook checks, or the native consumer guards. |

This is a source trace, not a runtime observation. It omits main startup, QA selector handling, certificate
planning, actual consumer checks, detailed finish-ref recovery and the supplier's HTTPS routing. Step 5 still
applies to [finish-ref recovery](../RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task): a surviving
locator can identify the runtime without proving which ref was qualified for removal. The allocation shown
is historical; see the [current default](../LOCAL_TOOLING.md#worktree-layout-support).

## Fresh isolated allocation

![Fresh allocation reads the target declaration and keeps coordination in canonical main](worktree-allocation.png)

**Current allocation flow.** The original source trace used `15f83ccd822069c0a6c96e145ccc8e4e1b1172de`,
where QA could read the declaration too early. The repaired QA order below matches the unchanged image.
[Editable Python](worktree-allocation.py) · [Layout contract and command](../LOCAL_TOOLING.md#worktree-layout-support).

| Step | Source or instruction trace |
|---|---|
| 1 | The [Build skill](../../../.pi/skills/build/SKILL.md) keeps explicit choices, registered checkouts and saved run context. [Sync](../../../.pi/skills/sync/SKILL.md) uses the same rule for a fresh recreation, not for a retry. [`Command::environments`](../../../scripts/HumanQa/Command.php) discovers QA registrations and locators without reading the declaration; `Command::up` reads it only to select a fresh checkout. |
| 2–3 | The [target declaration](../../../.config/fight-worktree-layout) selects the sibling source root for a new registration. [`WorktreeLayout::allocationRoot`](../../../scripts/Runtime/WorktreeLayout.php) reads it for QA. Native Build and Work share [`selectTaskCheckout`](../../../harness/pi/src/workflow/task-checkout.mjs); it reads the declaration only when allocating a new checkout. [`replacementCheckout`](../../../harness/pi/src/build/repair-owner.mjs) selects a fresh reopened Build path, but retains a path already in its checkpoint. |
| 4 | [`Installation::prepare`](../../../scripts/Runtime/Installation.php) keeps the path-derived Compose identity and pins the matching runtime. The path selection trace above explains how older state remains usable. |

This shows allocation and ownership, not ingress, container startup order, process visibility or proof of retirement.

## Automatic retirement of delivered task dependencies

![Checks before and during automatic dependency retirement](empty-dependency-retirement.png)

**Implementation at `2551dc3078f3f84ebd3e5275226dd6cdb2535fec`.** See [TASK-00632](../../../planning/tasks/00632-TASK.md) for the dependency retirement rules.
[Editable Python](empty-dependency-retirement.py).

| Step | Source trace at `2551dc3078f3f84ebd3e5275226dd6cdb2535fec` |
|---|---|
| 1 | [`WorktreeRemoval::remove`](../../../scripts/Runtime/WorktreeRemoval.php) selects automatic install retirement for an explicitly selected, published feature worktree after task down and exact publication, source and effective-hook checks. |
| 2 | [`DependencyRetirement::retire`](../../../scripts/Runtime/DependencyRetirement.php) selects only the four Git-ignored install roots. It checks stored spelling through each root and rejects index paths that match the root on disk, even if spelled differently. For each present install it holds on nested Git metadata above or inside that install, excluding the registered checkout itself. It lets the filesystem resolve `.git` spelling without following the metadata entry. It also rejects symlinked roots or ancestors and foreign filesystems, including Linux mounts that cross or fall inside a selected root. [`SourceProtection::checkDependencyEntries`](../../../scripts/Runtime/SourceProtection.php) checks native protections on the present installs and their checkout-local ancestors before deletion, using batches on macOS. |
| 3 | `DependencyRetirement::retire` rechecks consumers, source, inventory and those protections before removing each directory. It invokes native recursive removal once for the exact root, without crossing filesystems, and verifies absence. A failure stops further removals and reports complete and possibly partial effects. |
| 4 | `WorktreeRemoval::remove` reports other ignored paths as a separate hold. If the final source and hook guards pass, it can release eligible reserved mount ACLs and invoke non-force Worktrunk. |

This view omits Docker teardown details, other worktree types and Worktrunk postconditions. Checks and
removals are not atomic. Source tracing does not prove live retirement.
