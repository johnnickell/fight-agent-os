# Project TASK startup and retirement

## Switch the installation for a saved Pi Build

![Pi checks allocation, records the confirmed installation, and binds it to a later stage](pi-build-installation-switch.png)

**Existing implementation at `d58604eafed07e62ed9c43e1b20ed7c70b3ba6bf`.**
[Editable Python](pi-build-installation-switch.py) · [Operator procedure](../PROJECT_ENVIRONMENTS.md#switch-a-saved-build-before-its-first-runtime).
Retrieve the traced source with `git show d58604eafed07e62ed9c43e1b20ed7c70b3ba6bf:<path>`.

| Step | Source and effect |
|---|---|
| 1–2 | The `fight-project-switch` handler in [`workflow-extension.ts`](../../../harness/pi/src/workflow-extension.ts) checks the original owner, saved checkout, pending edits and installations. [`runProject`](../../../harness/pi/src/workflow/project-command.mjs) sends the exact assignment to the successor command. [`ProjectEnvironment::run`](../../../scripts/Runtime/ProjectEnvironment.php) delegates `allocation` to [`ProjectCompose::requireUnallocated`](../../../scripts/Runtime/ProjectCompose.php), which reads runtime and recovery state, ingress binding and owned Docker resources, including stopped containers. A hold blocks the switch. |
| 3 | The handler displays both verified executable paths and registration directories. After confirmation it repeats the checks and uses native Pi's `appendEntry` for `fight-build-project-switch-v1`. The complete entry records the old and new selections and the original checkpoint. A decline or failed recheck writes no decision. |
| 4 | [`resolveBuild`](../../../harness/pi/src/build/repair-owner.mjs) reads `savedHistory` and calls `buildProjectSelection`. An identifiable incomplete append without dependent evidence does not select the successor; corrupt history or a missing confirmed executable holds continuation. The coordinator uses the result for the same Build and checkout. |
| 5 | [`prepareStage` and `runStage`](../../../harness/pi/src/build/stages.mjs) call the same selection logic at admission, name the matching runbook and put the selected project into the worker binding. The bound `fight_project` tool reads that binding. |

This source trace follows the eligible switch and later stage binding. It omits ordinary startup, retirement,
Sync and native resource inventory details. It is not evidence of a live Pi run, an actual allocation and stop,
or a completed delivery.

## Pi assignment, retirement and restoration

![Pi binds a TASK action, runs the installed project command and checks the result](pi-assignment-flow.png)

**Existing implementation at `9d5b7b9ca7f89a3a2cb81accf0b01c7bdd7ded6e`.**
[Editable Python](pi-assignment-flow.py) · [Shared runbook](../PROJECT_ENVIRONMENTS.md#use-from-pi).
Retrieve the exact sources below with `git show 9d5b7b9ca7f89a3a2cb81accf0b01c7bdd7ded6e:<path>`.
The advancing-base merges and Land closeout preserve the traced lifecycle paths. The later
TASK-00825 merge updates finding instructions, not the actions or checks shown here.

| Arrow | Source and effect |
|---|---|
| 1 → A/B/C | [`workflow-extension.ts`](../../../harness/pi/src/workflow-extension.ts) binds the selected TASK and role. [`projectLifecycle`](../../../harness/pi/src/workflow/project-command.mjs) distinguishes committed opt-in from registration. [`repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs) carries the original run and validates current continuation evidence. |
| 2A | [`selectTaskCheckout`](../../../harness/pi/src/workflow/task-checkout.mjs) uses the selected lifecycle to request `worktree` for isolated allocation; Pi checks the returned path. |
| 2B | `fight_project` in [`workflow-extension.ts`](../../../harness/pi/src/workflow-extension.ts) admits bound Land or a pending retirement in the original Build. `retireDelivery` and `deliveryInputs` in [`project-command.mjs`](../../../harness/pi/src/workflow/project-command.mjs) derive the OID, PR and original outside-checkout outcome from verified evidence. A missing proof can hold source removal independently of teardown. Resume uses the same path, not new Land dispatch or another push. |
| 2C | `prepareRestoration` and `projectWorktree` in [`repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs) recheck the original Land evidence and exact open PR, then ask the original project command to restore the published head if source is absent. [`observeSync`](../../../harness/pi/src/build/sync.mjs) requires the same open PR and live ref before Sync proceeds. |
| 3 | `runProject` in [`project-command.mjs`](../../../harness/pi/src/workflow/project-command.mjs) calls the installed command with the bound slug, action and TASK. [`ProjectEnvironment::run` and `task`](../../../scripts/Runtime/ProjectEnvironment.php) select the native action and checkout. The command owns Worktrunk placement and Docker-first guarded retirement; Pi does not duplicate those steps. |
| 4 | `ProjectEnvironment::run` emits the result. `runProject` checks its subject, action, completion list and status. `retirementComplete` in [`repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs) requires a matched successful result; a hold is not completion. `prepareRestoration` requires the clean registered result at the exact published head before recording it. |

This source trace omits explicit main, disposable QA retirement, unchanged service internals, and
individual reviewer handoffs. It is not runtime proof. QA-10 (bound Pi `up` followed by live
navigation to its returned URLs over enrolled HTTPS) was not run by operator direction. Controlled
URL transfer and native HTTPS were observed separately; the combined check belongs to the Slim
rollout in [TASK-00773](../../../planning/tasks/00773-TASK.md#coordination).

## Managed project startup

![The shared command resolves existing bindings, runs project preparation and readiness around Compose, and verifies HTTPS](managed-startup.png)

**Existing implementation at `d04469425584be4c8967e0fc6b2cd65feab8a520`.**
[Editable Python](managed-startup.py) · [Project runbook](../PROJECT_ENVIRONMENTS.md#prepare-the-application-and-check-readiness).
Use `git show d04469425584be4c8967e0fc6b2cd65feab8a520:<path>` to read the exact source.

| Step | Source and effect |
|---|---|
| 1–2 | [`ProjectEnvironment::run`](../../../scripts/Runtime/ProjectEnvironment.php) selects the checkout. [`ProjectCompose::run`](../../../scripts/Runtime/ProjectCompose.php) checks any declared HTTPS selection through [`ProjectRetirement::lookup`](../../../scripts/Runtime/ProjectRetirement.php) before preparation and supplies the verified hostnames as declared inputs. A required binding must already exist. |
| 3 | `ProjectCompose::command` fixes the native Compose project, directory and files. The optional `startup` command receives that selection. Native Compose reads the checkout's `.env` when invoked, even if that hook just created it. `run` rechecks the binding and the file selection before validating the model. |
| 4 | `ProjectCompose::start` starts the selected services with `up --wait` and runs the optional `readiness` hook. A readiness failure reports that the services started and leaves them available for recovery. |
| 5–6 | With a binding, [`IngressPreview::start`](../../../scripts/Runtime/IngressPreview.php) rechecks it and verifies the exact HTTPS routes. `ProjectEnvironment::run` reports verified URLs, or an empty list when no binding is selected. |

This view covers managed Compose startup only. It omits already-prepared Agent OS runtimes, engine and
resource checks, shutdown and retirement. The historical view below explains the original retirement
flow. These are source traces, not runtime results or independent acceptance.

## Native supplier view (historical)

![Ordered startup and retirement for one enrolled TASK checkout](task-lifecycle.png)

**Existing implementation at `bb819046f11dc32f8cfef77e7013292a2f9c1af6`.**
[Editable Python](task-lifecycle.py) · [Agent runbook](../PROJECT_ENVIRONMENTS.md).
Use `git show bb819046f11dc32f8cfef77e7013292a2f9c1af6:<path>` to read the exact source;
the links below navigate the maintained files. The arrows show order, not necessarily direct calls.

| Step | Source and effect |
|---|---|
| 1 | The installed symlink uses [`bin/project`](../../../bin/project) and [`scripts/project.php`](../../../scripts/project.php). [`ProjectEnvironment::run`, `root` and `task`](../../../scripts/Runtime/ProjectEnvironment.php) select the canonical Git root and exact TASK assignment. Only `up` and `worktree` can ask Worktrunk to allocate a vacant source slot. |
| 2a–3a | [`ProjectCompose::run`, `command` and `start`](../../../scripts/Runtime/ProjectCompose.php) pin the task Docker engine and use the selected Compose project, checkout and files. For enrolled startup, [`DomainBinding::ensure`](../../../scripts/Runtime/DomainBinding.php) establishes the exact binding before Compose starts the services and waits for readiness. |
| 4a–5a | `ProjectCompose::start` passes the supplier, selected target, binding ID and hostname to [`IngressPreview::start`](../../../scripts/Runtime/IngressPreview.php). Preview rechecks that binding, attaches to the selected Compose services and verifies HTTPS before returning URLs to `ProjectEnvironment::run` for the final JSON result. |
| 2b–3b | `ProjectEnvironment::run` looks up any binding before shutdown. `ProjectCompose::run` removes the selected Compose runtime and calls [`Teardown::requireAbsent`](../../../scripts/Runtime/Teardown.php) before `ProjectRetirement::finish` can proceed. Shared resources remain external to disposable teardown. |
| 4b–5b | [`ProjectRetirement::finish`, `guarded` and `remove`](../../../scripts/Runtime/ProjectRetirement.php) delegate retirement to [`DomainCommand::plan` and `apply`](../../../scripts/Runtime/DomainCommand.php). [`DomainRetirement::guard`](../../../scripts/Runtime/DomainRetirement.php) rechecks the proof and runs the child under the supplier lock. [`WorktreeRemoval::removeSelected`](../../../scripts/Runtime/WorktreeRemoval.php) rechecks runtime absence and qualifies the exact source, ref and removal hooks before invoking Worktrunk. Only verified delivery can pass `--force-delete` for the local branch; disposable QA uses ordinary non-force removal. A source hold can leave runtime and binding retirement complete. |

This trace covers ordinary enrolled TASK `up` and `down`. It omits main, read-only actions, stop and restart,
Git-only allocations, and the existing prepared application startup and recovery path. It follows source,
not a live execution. It does not verify separate repositories sharing one enrolled zone.
