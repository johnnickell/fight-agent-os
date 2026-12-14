# Native Pi TASK checkout intake

**Existing implementation** at `3d4b64c95464ad47aeb1ac72bee0565add71f074`.
This view follows fresh Agent OS Build and direct Work, including Work re-entry after an inspection.
Pi does not change the terminal's current directory; it records which checkout the workflow must use.

![Native Pi TASK checkout intake](intake-flow.png)

[Editable Python](intake-flow.py) · [TASK-00745](../../../planning/tasks/00745-TASK.md)

| Step | Source at the implementation revision | What it does |
|---|---|---|
| 1 | [`workflow-extension.ts`](../../../harness/pi/src/workflow-extension.ts), `input` handler | An interactive TUI command starts this path. SDK input does not grant operator authority, and trusted Work bindings keep their checkout. |
| 2 | [`workflow/access.mjs`](../../../harness/pi/src/workflow/access.mjs), `WorkflowAccess.savedWork` and `restore` | Work reads the original admitted checkout from the same session's native role checkpoints. A status or query checkpoint alone is not admission. Compatible inspections can intervene, but conflicts stop before claiming or changing a checkout. |
| 3 | [`build/repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs), `claimBuild` and `releaseBuilds` | Both paths share the TASK owner lock. On refusal after a new claim, intake releases that claim, not the existing Work owner's lock. |
| 4, 4a | [`workflow/task-checkout.mjs`](../../../harness/pi/src/workflow/task-checkout.mjs), `selectTaskCheckout` | Check the committed TASK and exact Git registration and branch. Fresh selection also requires a clean candidate containing the fetched base; only new allocations use the target's [layout declaration](../LOCAL_TOOLING.md#worktree-layout-support). Explicit main is allowed. Admitted Work revalidates the saved path and allows its in-progress edits. Failure does not fall back to main. |
| 5 | [`workflow-extension.ts`](../../../harness/pi/src/workflow-extension.ts), `persistRole` and `input` handler | After checkout selection, persist the exact path and whether it was default or explicit. Only fresh Build reserves a run and records an intake; Work records its role checkpoint without a Build run. |
| 6 | [`build/stages.mjs`](../../../harness/pi/src/build/stages.mjs), `authorized` and `prepareStage`; [`build/repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs), `checkPreparedStage` | A later Build stage request must match the selected checkout. The first request also checks the recorded prepared start, including the original repair allowance. Checkout selection does not itself dispatch a stage. |

This is a source trace, not a terminal recording. It omits Build continuation and publication recovery, the details
of trusted stage startup, and non-Agent OS selection. It makes no claim about independent acceptance or
filesystem isolation.
