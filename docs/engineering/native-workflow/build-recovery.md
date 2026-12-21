# Historical Build recovery by TASK ID

This records recovery before TASK-00764 removed selection-based stops. Current recovery verifies the
run, session, candidate and relevant effects; an intervening change of selection does not block it.
Use the [current Build recovery runbook](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery)
for continuation. The first diagram and table are historical evidence, not current instructions. The separate
[approved-commit view](#current-view-continue-review-on-an-approved-commit) shows the newer route.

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

## Current view: Continue Review on an approved commit

![The interactive approval goes through the original Build, which saves the new candidate before separately admitting fresh Standards and Spec reviewers. A failed check holds the affected action.](approved-commit-review.png)

**Existing implementation source: `a3b64c9a7cc1cb2639896e471f9fff5b1eb833d2` (TASK-00797).**
[Editable Python](approved-commit-review.py). A is the original settled candidate; B is the approved direct child.
Dotted arrows show ordered runtime steps. The checkpoint-to-admission arrow includes the coordinator's separate
stage request; saving the checkpoint does not start a worker. SDK means Pi's software development kit.

| Step | Source at the implementation revision | What the source shows |
|---|---|---|
| 1. Operator → original Build | [`input`, `fight_build_adopt_candidate`, `agent_before_settle`](../../../harness/pi/src/workflow-extension.ts), [Build decision procedure](../../../.pi/skills/build/references/exceptions.md#adopt-an-approved-commit-without-changing-task-scope) | The coordinator compares the full diff with what the operator actually approved. The tool requires the current interactive terminal input in the original saved session. A question does not authorize adoption; provider retry can keep input in the same turn, but settlement, abort or session replacement clears it. |
| 2. Reconcile → save | [`resolveBuild`, `verifyCandidateAdoption`, `adoptCandidate`](../../../harness/pi/src/build/repair-owner.mjs), [`candidateAdoptionType`](../../../harness/pi/src/build/history.mjs) | Match saved outcomes to Pi history and verify the registered checkout, branch, clean HEAD, direct parent and exact changed paths. Recheck the settled evidence under the existing lock, then append A, B, the decision and reason without replacing the Engineer outcome or spending a repair. |
| 3. Saved B → stage preflight | [`resolveBuild`](../../../harness/pi/src/build/repair-owner.mjs), [`stageHistory`](../../../harness/pi/src/build/history.mjs), [`prepareStage`](../../../harness/pi/src/build/stages.mjs) | Reopening the original session reads the checkpoint. Repeating the approval does not append another one. The next stage must be fresh Review on B; earlier verdicts and verification exclusions do not transfer. A local exclusion needs recorded applicability at B. |
| 4. Preflight → fresh pair | [`runReviewPair`, `runWorker` / `beforeSessionStart`](../../../harness/pi/src/build/stages.mjs), [`reviewPasses`, `reviewSubject`](../../../harness/pi/src/build/review-pair.mjs) | The SDK admission callback rechecks the candidate and prerequisites before each worker binds to B. The earlier report is retained before replacement. This is admission, not a verdict. |
| Refusal | [`resolveBuild`, `verifyCandidateAdoption`](../../../harness/pi/src/build/repair-owner.mjs), [`stageHistory`](../../../harness/pi/src/build/history.mjs), [`beforeSessionStart`](../../../harness/pi/src/build/stages.mjs) | An unapproved change, dirty checkout, wrong branch or parent, unsettled attempt or later drift holds the affected action. Preserve the work and reconcile the named difference; do not reset Git, rewrite receipts or clear an unrelated hold. |

Retrieve the cited files with `git show a3b64c9a7cc1cb2639896e471f9fff5b1eb833d2:PATH`. This view
traces code and the coordinator's documented responsibility, not a live run or proof that the operator's intent
was interpreted correctly. It omits TASK scope amendments, interrupted Engineer recovery, provider transport,
report verdicts, QA and delivery. Advance only with current independent acceptance and applicable QA; the diagram
proves neither and grants no publication authority. See [Adopt a commit in the original Build](../../../harness/pi/SUBAGENTS.md#adopt-a-commit-in-the-original-build)
for the owning procedure.
