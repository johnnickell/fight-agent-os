# Historical Build recovery by TASK ID

This records recovery before TASK-00764 removed selection-based stops. Current recovery verifies the
run, session, candidate and relevant effects; an intervening change of selection does not block it.
Use the [current Build recovery runbook](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery)
for continuation. The diagram and table below are historical evidence, not current instructions.

![Native Pi finds the original run and session before stage admission](build-recovery.png)

**Existing implementation source: `c9bbd416ba4d6a46362f03723ca3bee94ed14f45` (TASK-00711).**
[Editable Python](build-recovery.py). The artifact commit follows the source commit; only the
diagram, its trace and the TASK evidence differ from that source revision.

| Step | Source at that revision | What it does |
|---|---|---|
| 1. Find the run and its owner | [`workflow-extension.ts`](../../../harness/pi/src/workflow-extension.ts), [`checkBuildOwner` and `resolveBuild`](../../../harness/pi/src/build/repair-owner.mjs) | Interactive TASK selection checks for an active owner. It matches the native intake or settled receipts to Pi history and verifies the ledger and context. Before the first receipt, it reads the prepared ledger values and checks the registered checkout, branch and HEAD. Unknown or conflicting evidence holds. |
| 2. Reopen and re-select the original Build | [`claimBuild`](../../../harness/pi/src/build/repair-owner.mjs), [`fight-build-resume-session` and `selectRecovered`](../../../harness/pi/src/workflow-extension.ts), [`resumeBuild`](../../../harness/pi/src/workflow/access.mjs) | Pi claims the lock for the exact run and switches sessions. The receiving extension accepts only the one interactive handoff tied to the two session files. It verifies the same checkpoint and original Build scope, and can re-select it after read-only inspection. A conflicting reassignment holds. Forks and trusted launchers cannot enter this route. |
| 3. Request the next stage | [`fight_build_stage`](../../../harness/pi/src/build-stages-extension.ts), [`prepareStage`](../../../harness/pi/src/build/stages.mjs), [`checkPreparedStage`](../../../harness/pi/src/build/repair-owner.mjs), [`stageHistory`](../../../harness/pi/src/build/history.mjs) | The coordinator reads the ledger and current reports. The tool checks the run lock and live Git target; for a native first dispatch, it also checks the proposed target and accounting against the original prepared ledger. If a legacy Engineer lacks an output and HEAD advanced, only fresh independent Review at unchanged usage and the last stage's total may proceed. |

**REV-05 update to steps 1 and 3:** An approval recorded against a legacy Review that did not bind
stays in history. `resolveBuild` still checks the recorded branch and commit, but shows the last stage’s
unchanged accounting and marks recovery **Review only**. Both lookup and `stageHistory` use the same
approval checks from [`history.mjs`](../../../harness/pi/src/build/history.mjs). The earlier approval
cannot be used for the fresh Review retry.

Use `git show c9bbd416ba4d6a46362f03723ca3bee94ed14f45:PATH` to retrieve the implementation
behind the diagram and the original trace. The diagram omits new TASK intake, the SDK worker lifecycle, provider transport, report
verdicts and delivery. It shows the source path, not independent acceptance or a production observation.
See the [Build recovery runbook](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery) for
what to do when the original owner or evidence is unavailable.
