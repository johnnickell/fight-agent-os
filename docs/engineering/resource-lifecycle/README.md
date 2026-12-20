# Linked-worktree host runtime

## Local integration flow

![Git admission, API maintenance and readiness for the selected local checkout](integration-flow.png)

**Existing implementation at `1a75e1e14b58277c1407563aee1c40ab071ea29a`.**
[Editable Python](integration-flow.py) · [Resource procedure](../RESOURCE_LIFECYCLE.md).

| Step | Source trace at that revision |
|---|---|
| 1 | [`bin/integrate`](../../../bin/integrate) launches [`LocalIntegration::run`](../../../scripts/integrate.php) on the host. It checks the selected Git branch and ownership, fetches and integrates `origin/develop`, and compares the launcher's `bin/` and `scripts/` trees with the updated checkout. A mismatch stops before runtime startup and asks the operator to rerun from the updated checkout. |
| 2 | [`Startup::up`](../../../scripts/Runtime/Startup.php) prepares the selected stack. `LocalIntegration::prepareOutputs` checks that Composer can load a migration dependency using one-off, read-only `web` tooling. It uses the existing [Composer](../../../bin/composer) wrapper for a locked repair and the [client](../../../bin/client) wrapper for missing or stale client outputs, including shared React package files and the browser bundle. Failed preparation stops before API maintenance or ready URLs. Before maintenance, `Startup::up` applies and observes the approved API mount model. |
| 3 | `LocalIntegration::maintainApi` compares the selected API's three mounted files with the host. On mismatch, startup recreates only `https_php` with the same approved model and rechecks. The PHP command-line interface checks the script hash and `integrateDatabase` applies only pending migrations in the selected development database. [`compose.yaml`](../../../compose.yaml) mounts the maintenance files read-only. On maintenance failure startup attempts to stop the API; it never prints ready URLs for that run. |
| 4 | `Startup::up` completes gateway startup and checks the configured routes through [`Ingress`](../../../scripts/Runtime/Ingress.php) before printing ready URLs. A failed probe prevents that summary; it does not imply all services stopped. |

The arrows show ordered effects, not necessarily direct calls. This is a source trace, not live readiness
proof. It omits checkout registration details, the shared HTTPS supplier, and the application request path.

## Ordinary startup and retirement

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

## Standalone Harness build admission

![Admission, refusal and exact image ownership for standalone Harness setup](harness-admission.png)

**Existing implementation at `587415c423804aaa9e319042d3a34189808f8348`.**
[Editable Python](harness-admission.py) · [Recovery procedure](../LOCAL_TOOLING.md#resume-interrupted-agent-os-cleanup).

| Steps | Source trace |
|---|---|
| 1 | [`bin/harness-check setup`](../../../bin/harness-check) sends the selected project's Harness tag to [`RuntimeCommand::docker`](../../../scripts/Runtime/RuntimeCommand.php). Only that single stock tag opts into standalone registration. |
| 2a–2c | [`Recovery::change/canRegister`](../../../scripts/Runtime/Recovery.php) reads the record under the recovery lock. Without a record, surviving output, unproven native resources or retained application configuration stop admission. Eligible tooling-only state uses [`Installation::writeLocator`](../../../scripts/Runtime/Installation.php) and the existing recovery identity. An existing record must pass reconciliation and cannot be preparing or cleaning up. |
| 3–4 | `Recovery::change` saves the exact normalized tag and pending build identity before Docker runs. `Recovery::reconcile` matches the allocation and either the previously observed image identity or the exact pending tag and build label. A matching name alone does not qualify. |
| 5 | Later application setup calls `Recovery::register`; [`Teardown::down`](../../../scripts/Runtime/Teardown.php) retires observed resources through `Recovery::cleanup`. Neither path needs a second allocation for the standalone image. |

This is an ordered source trace, not live verification. It omits main checkout dispatch, application
preparation, and legacy and interrupted cleanup details.

## Registered cleanup after interruption

![Private recovery intent, observed Docker resources, and independent output retirement](cleanup-recovery.png)

**Existing implementation at `db1310a1cbceed716b1eddf858d2e4a76568356a`.**
[Editable Python](cleanup-recovery.py) · [Recovery procedure](../LOCAL_TOOLING.md#resume-interrupted-agent-os-cleanup).

| Steps | Source trace |
|---|---|
| 1–2 | [`Installation::resolve/recoveryIdentity`](../../../scripts/Runtime/Installation.php) verifies the exact Git and runtime paths. [`Recovery::reconcile`](../../../scripts/Runtime/Recovery.php) matches the daemon, allocation and native Docker identities. A container with a new ID must carry the input recorded for the pending Compose command. |
| 3–4 | `Recovery::cleanup` saves or reuses the original cleanup intent and output identity or absence under a checked lock. It does not use the generated Compose model for deletion. |
| 5a–5b | [`Teardown::registered`](../../../scripts/Runtime/Teardown.php) removes observed Docker objects and verifies their absence. It retires only the recorded output directory, and only after checking consumers. A replacement, a live peer or a read-only output parent holds that effect independently. |
| 6 | `Recovery::cleanup` closes the record only after verified Docker and output cleanup. A later process rereads the saved intent if an effect remains. |

This source trace covers registered down, not legacy Compose cleanup, source/ref removal, or qualification of
live backing mounts whose configured paths have changed.

## Host readers at the removal boundary

![Exact-directory and exact-file calls into the shared host reader check](host-reader-removal.png)

**Existing implementation at `015e40baa89ca1df0cb088734b96d7e64eaa9f3f`.**
[Editable Python](host-reader-removal.py) · [Discovery and rollback](../LOCAL_TOOLING.md#check-host-readers-immediately-before-removal).

| Call | Source trace at that revision |
|---|---|
| D1 | [`SourceProtection::checkRoots`](../../../scripts/Runtime/SourceProtection.php) selects exact directories. It requires `host-readers` and passes those roots to [`MountGuard::check`](../../../scripts/Tooling/MountGuard.php). |
| D2 | `MountGuard::check` checks configured Docker mounts, calls the supplied function, then checks the mounts again. The function applies Agent OS mount policy and calls `MountGuard::requireIdleHost` for each root. Agent OS checks selected Docker absence separately where required and rechecks removal proof. |
| F1 | [`Recovery::cleanup` / `guardCleanupFile`](../../../scripts/Runtime/Recovery.php) require Docker absence and retired output, then check the exact pending Compose input if present and the recovery record separately through `requireIdleHost` before deletion. This is not another directory scan. |

`MountGuard::hostReaders` interprets the native observation and returns idle, open or unknown. Only idle
lets the caller continue. A filesystem warning needs both exact-target visibility and proof it concerns a
separate mount. Agent OS owns deletion and recovery; completed effects remain complete when a later path
is held. This source trace omits detailed alias, permission, Git and Worktrunk checks and platform-specific
warning details. It is not proof of a live scan or of which filesystem warned in the Symfony runs.

## Shared tooling at the removal boundary (historical image)

![Agent OS recovery and Git authority, shared Docker retirement and final consumer checks](shared-tooling-removal.png)

**Diagram drawn at `fe0249565840db109856c6c564455d38543db93c`; the trace below includes the later removal checks in [TASK-00771](../../../planning/tasks/00771-TASK.md#completion-notes).**
[Editable Python](shared-tooling-removal.py) · [Provider interface](../LOCAL_TOOLING.md#shared-php-tooling-api-1).

| Step | Source trace |
|---|---|
| 1 | [`WorktreeRemoval::remove` and `Teardown::down`](../../../scripts/Runtime/WorktreeRemoval.php) select the exact Agent OS allocation and retain recovery intent through [`Recovery::cleanup`](../../../scripts/Runtime/Recovery.php). [`Teardown::registered`](../../../scripts/Runtime/Teardown.php) calls [`DockerRetirement::remove`](../../../scripts/Tooling/DockerRetirement.php) with admitted object identities. Docker cleanup does not require source removal to be eligible. |
| 2 | Agent OS checks actual absence, handles output holds in `Teardown::registered`, and retains the distinct publication and QA checks in `WorktreeRemoval`. |
| 3 | [`SourceProtection::checkRoots`](../../../scripts/Runtime/SourceProtection.php) supplies the exact paths and the project’s mount policy. [`MountGuard::check` and `requireIdleHost`](../../../scripts/Tooling/MountGuard.php) share host observation and interpretation between native Docker mount snapshots. The scan must see a read on that exact target; unknown visibility holds it. After both snapshots qualify, Agent OS checks selected Docker absence separately, including unused networks and volumes, reserved builders and task image tags. A returned resource holds removal; the check does not remove it. Both running and stopped configured paths are checked by physical ancestry. An unresolved running path, unknown volume storage, overlap or unqualified parent mount holds deletion. |
| 4 | Before removing a human QA cache or invoking Worktrunk, `WorktreeRemoval` checks consumers, then rechecks the source, ref, pinned locator and exact finish proof. Before deleting the saved directory, it checks consumers and directory identity, then rechecks source absence, Git outcomes, the locator and the finish proof. A hold preserves the remaining state; it does not undo earlier effects. |

Both output paths recheck directory identity and the locator after the consumer and absence checks. Registered
output also requires the saved Docker inventory to reconcile. [`Recovery::cleanup`](../../../scripts/Runtime/Recovery.php)
checks each pending Compose input or recovery record at its own deletion boundary after Docker teardown. A
repeat with no record or output to remove does not run a host-reader scan. For each install directory, dependency retirement
rechecks consumers, selected Docker absence and source authority, then compares the current root and its entries
against the original inventory and checks native protections. It rechecks the locator before calling native
removal. Publication and hook inspection still precede the final consumer checks. These checks do not lock
Docker, Git or the filesystem against changes before deletion.

## Guarded finish and retry (historical)

![Guarded teardown, consumer checks, Worktrunk removal and saved-state retirement](guarded-finish.png)

**Historical source trace at `f1ad08447dad9f13dd929dab1d15d2065383c96b`.** The diagram predates
[TASK-00779's trusted-local mount contract](../RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task).
The current guard checks configured host-backed local volumes as well as direct binds; it holds unresolved
running paths and does not require a live root identity for valid disjoint paths.
[Editable Python](guarded-finish.py) · [Retirement procedure](../RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task).

| Step | Source trace at that revision |
|---|---|
| 1a | [`Teardown::down/requireAbsent`](../../../scripts/Runtime/Teardown.php) verifies native absence without sweeping when there is neither Git registration nor a valid locator. A recreated directory or remaining saved state also holds completion. |
| 1b | [`Installation::resolve/initializeTeardownLocator/verifyTeardownIdentity`](../../../scripts/Runtime/Installation.php) pins validated locator bytes and runtime device/inode. Only an original registered checkout can create its first locator. `Teardown::down` rechecks before native effects and output removal. |
| 2 | The former `SourceProtection::checkBindConsumers` checks physical ancestry for running and stopped Docker binds. A missing running bind must not clear removal based on the configured pathname or output from the peer image. No engine/host live-root supplier is qualified here. |
| 3–4 | [`WorktreeRemoval::remove`](../../../scripts/Runtime/WorktreeRemoval.php) rechecks source, native absence and runtime identity before writing finish proof and invoking Worktrunk. It checks actual source/ref/registration outcomes and repeats absence and identity checks before retiring saved state. A retry uses the original locator and exact finish proof for a surviving ref, not name discovery. |

This is a source trace of the host cleanup boundary, not a live pass. It omits delivery and enrollment
checks, the already-absent success branch, detailed holds and runtime-free fixtures. The checks are snapshots,
not locks; an effect already completed is not rolled back when a later check holds the rest.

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

**Existing implementation at `0de691356bacdbe30bde3722c6e96395fa1dfa0c`.** The PNG and
[editable Python](worktree-allocation.py) are unchanged from `f8221b9e6b56ee1d7cb0160456635375718ed5f6`.
See the [layout contract and command](../LOCAL_TOOLING.md#worktree-layout-support).

| Step | Source or instruction trace at the implementation revision |
|---|---|
| 1 | Native Build and Work share [`selectTaskCheckout()`](../../../harness/pi/src/workflow/task-checkout.mjs), which checks explicit and registered choices before fresh allocation. [Build](../../../.pi/skills/build/SKILL.md) keeps its saved run context; [Sync](../../../.pi/skills/sync/SKILL.md) keeps its recorded checkout on retry and uses the current layout only for fresh recreation. [`Command::environments()`](../../../scripts/HumanQa/Command.php) discovers QA registrations and locators without reading the declaration. |
| 2–3 | For a fresh checkout, [native `allocationRoot()`](../../../harness/pi/src/build/target.mjs) and [`WorktreeLayout::allocationRoot()`](../../../scripts/Runtime/WorktreeLayout.php) read the [target declaration](../../../.config/fight-worktree-layout). `sibling-v1` selects the sibling source root; an absent declaration keeps the legacy root, and an invalid one refuses fresh allocation. QA's `Command::up()` uses the discovered path if present and calls `location()` only when it needs a new path. |
| 2–3, Build recovery | [`prepareReopening()`](https://github.com/johnnickell/fight-agent-os/blob/0de691356bacdbe30bde3722c6e96395fa1dfa0c/harness/pi/src/build/repair-owner.mjs#L435-L482) checks the original Land result, exact merge and current TASK. If the TASK is still done and no replacement was saved, it returns before reading the declaration, confirming a path or allocating source. A runnable reopening keeps its recorded replacement path; only a fresh replacement reads the declaration. The selected path is checked before saving new intent or creating source. |
| 4 | [`Installation::prepare()`](../../../scripts/Runtime/Installation.php) writes the locator for the path-derived Compose project and prepares its private output and Compose scratch. The path selection trace above explains how older state remains usable. |

The image shows fresh allocation and ownership. It does not show the still-done recovery return, ingress,
container startup order, process visibility or proof of retirement.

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

## Hard links in dependency retirement

![Agent OS inventories one install root at a time, the shared provider accounts for links, and Agent OS rechecks before removal](dependency-hard-links.png)

**Existing implementation at `0c33a9a916716296bca13f38dc888ad4220d0b8b`.**
[Editable Python](dependency-hard-links.py) · [Provider and pin guidance](../LOCAL_TOOLING.md#check-hard-links-before-retiring-a-dependency-install).

| Step | Source trace at that revision |
|---|---|
| 1 | Delivered-worktree finish ([`WorktreeRemoval::remove`](../../../scripts/Runtime/WorktreeRemoval.php#L406-L412)) and human QA down ([`Command::dispose`](../../../scripts/HumanQa/Command.php#L636-L653)) reach [`DependencyRetirement::retire`](../../../scripts/Runtime/DependencyRetirement.php#L31-L40). It requires `dependency-hard-links` before the walk. The [tooling loader](../../../scripts/tooling.php#L7-L26) uses the qualified installed pin when selected and otherwise uses the bundled provider. A pin that lacks the capability reports incompatibility; it does not fall back or change the saved selection. |
| 2 → 3 | [`DependencyRetirement::selection`](../../../scripts/Runtime/DependencyRetirement.php#L140-L183) keeps root eligibility in Agent OS, and [`entry`](../../../scripts/Runtime/DependencyRetirement.php#L319-L335) checks ownership, filesystem and file type. The physical [walk](../../../scripts/Runtime/DependencyRetirement.php#L253-L273) records entry snapshots and passes only regular-file names and `lstat` fields `dev`, `ino` and `nlink` from one root to [`Provider::requireConfinedHardLinks`](../../../scripts/Tooling/Provider.php#L51-L83). The provider groups distinct names by device and inode. A missing, inconsistent or unaccounted link count stops removal, even when another name is in a different eligible root. The provider neither walks nor deletes files. |
| 4 → 5 | For each root, [`DependencyRetirement::retire`](../../../scripts/Runtime/DependencyRetirement.php#L66-L92) rechecks identity, [mounts and readers](../../../scripts/Runtime/SourceProtection.php#L91-L127), selected Docker absence and source. It reruns selection and the provider decision for this root, compares the [snapshots, including file link counts](../../../scripts/Runtime/DependencyRetirement.php#L338-L354), then checks native protections and the locator again. Only then does [`removeRoot`](../../../scripts/Runtime/DependencyRetirement.php#L124-L136) invoke device-limited native removal and verify absence. A failed recheck keeps the remaining source, registration and recovery state; prior effects are not rolled back. |

This source trace focuses on the handoff from the native walk to the installed decision and back to
native deletion. It omits teardown and Worktrunk details: independently safe Docker teardown can finish
even if source is held. The checks are snapshots, not an atomic check and delete. This view does not
qualify additional mounts or replace live allow, hold and retry evidence.
