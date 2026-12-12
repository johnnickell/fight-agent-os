# Continue a Build by TASK ID

Current recovery flow for `/skill:build TASK-NNNNN` in a fresh Pi terminal in the same repository.
This is separate from the [historical Build SDK migration view](README.md).

![Native Pi finds the original run and session before stage admission](build-recovery.png)

**Existing implementation source: `eefc324c37acf8dd5e130402488cb3326efcc13c` (TASK-00711).**
[Editable Python](build-recovery.py). The artifact commit follows the source commit; only diagram
files and their documentation link differ from the source revision in this view.

| Step | Source at that revision | What it does |
|---|---|---|
| 1. Find the run and its owner | [`workflow-extension.ts`](../../../harness/pi/src/workflow-extension.ts), [`checkBuildOwner` and `resolveBuild`](../../../harness/pi/src/build/repair-owner.mjs) | An interactive TASK selection checks for an active owner. It matches the prepared run's native intake or the settled stage receipts to saved Pi history and checks the ledger and context. A run with unresolved or conflicting evidence holds. |
| 2. Reopen and verify the original Pi session | [`claimBuild`](../../../harness/pi/src/build/repair-owner.mjs), [`fight-build-resume-session` and `recovered`](../../../harness/pi/src/workflow-extension.ts) | The terminal claims the task lock for the exact owner and run, then uses Pi's session switch. The reopened session must restore the original Build selection and checkpoint. Prepared runs recheck their recorded target before first dispatch. |
| 3. Request the next stage | [`fight_build_stage`](../../../harness/pi/src/build-stages-extension.ts), [`stageHistory`](../../../harness/pi/src/build/history.mjs), [`prepareStage`](../../../harness/pi/src/build/stages.mjs) | The coordinator reads the existing ledger and current reports. Native dispatch checks the run lock and stage admission checks the registered checkout and actual branch and HEAD. If a legacy Engineer lacks an output and HEAD advanced, only fresh independent Review at unchanged usage and the last stage's total may proceed. |

Use `git show eefc324c37acf8dd5e130402488cb3326efcc13c:PATH` to retrieve the implementation behind
these traces. The diagram omits new TASK intake, the SDK worker lifecycle, provider transport, report
verdicts and delivery. It shows the source path, not independent acceptance or a production observation.
See the [Build recovery runbook](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery) for
what to do when the original owner or evidence is unavailable.
