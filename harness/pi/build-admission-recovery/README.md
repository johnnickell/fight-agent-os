# When Build can retry a refused stage

![Active Build or ordinary resume verifies the saved refusal and live prerequisite. It holds or dispatches one successor, with no automatic retry of a second refusal.](refused-stage.png)

Existing implementation at `e06001b0a5ac75f09277589c6df5d81a22e3a91d`. Dotted arrows show control flow,
not static dependencies. [Editable Python source](refused-stage.py) ·
[Build recovery instructions](../SUBAGENTS.md#continue-a-refused-stage)

| Step | Source at the implementation revision | What the code does |
|---|---|---|
| 1 → 2: enter continuation | [Build skill](../../../.pi/skills/build/SKILL.md#build); [`workflow-extension.ts`](../src/workflow-extension.ts), `continuation` / `recoveryAction`; [`build-stages-extension.ts`](../src/build-stages-extension.ts), `fight_build_continue_stage` / `executeStage` | The active coordinator or the same Build on ordinary resume calls the same tool with the TASK ID and original attempt path. The Pi adapter serializes calls and rejects nested dispatch. Neither entry authorizes new work or needs a second operator command. |
| 2 → 3 or hold: match the saved subject | [`history.mjs`](../src/build/history.mjs), `admissionRefusal` / `noStart`; [`stages.mjs`](../src/build/stages.mjs), `continueStage`, `prepareStage`, `checkAdmissionReceipt` | The stage code checks the owning session, no-start history and receipt, registered checkout, candidate and saved inputs. An active or uncertain attempt, changed subject, missing evidence or partial effects needs reconciliation. A linked successor blocks reuse of the original refusal. |
| 3 → 4 or hold: recheck live proof | [`stages.mjs`](../src/build/stages.mjs), `checkAdmissionRecovery`, `checkReportRecovery`, `refusalHold` and `runStage`; [`authority.mjs`](../src/build/authority.mjs), `checkStageExtensions` | The Pi operator owns extension loading; the loader result, not a restart claim, supplies proof. The original independent report owner reconciles canonical bytes and identity. The Build coordinator checks that the original backup destination is vacant or that retained bytes match the expected digest; a report-bearing stage still checks the canonical report. Missing or unchanged proof stops this dispatch. |
| 4 → 5 or hold: reserve one successor | [`stages.mjs`](../src/build/stages.mjs), `continueStage`, `runStage`, `runPreparedStage` | `continueStage` derives a fixed successor path from the original attempt. After proof and a subject recheck, `runStage` creates that attempt exclusively and copies the saved request. A conflicting reservation needs reconciliation, not a second attempt. The original role, candidate, model, repair flag, usage and approved total carry over. |
| 5: ordinary dispatch and receipt | [`stages.mjs`](../src/build/stages.mjs), `runPreparedStage` / `runWorker` / `runReviewPair`; [`authority.mjs`](../src/build/authority.mjs), `bindStageSession` | Normal admission still owns dispatch and binding; it rechecks the relevant prerequisites. The new outcome records `admissionRecovery` with the original refusal path and live proof. The original refusal is retained, and the coordinator does not replace an independent report. Paired Review can use two workers within one logical attempt. |
| 5 → 6: successor refuses | [`stages.mjs`](../src/build/stages.mjs), `admissionNext`, `runPreparedStage` / `save`, `continueStage`; [`workflow-extension.ts`](../src/workflow-extension.ts), `recoveryAction` | A new refusal retains the link and names the new hold. Trying the original again finds its successor; trying the successor is also refused. Resolve the hold with its owner rather than continuing automatically. |

This view traces code, not a live run. It omits the rest of the Build lifecycle, SDK (software development kit)
worker internals, acceptance and delivery, and the verified fresh-attempt path for older receipts without saved
dispatch inputs. A held stage does not block separately authorized work under its own admission rules. A stage
without a report has no canonical report bytes to recheck.
