# When Build can retry a refused stage

![Flow from a saved refusal to a hold or fresh attempt](refused-stage.png)

The diagram traces the original admission checks at `c468aa9912c89f89cf23051b02ceedcd4971aa07`.
[One-shot continuation](../SUBAGENTS.md#continue-a-refused-stage) uses those same checks and the normal
SDK dispatch. It copies the saved assignment into one new attempt after verifying the correction, and
links the original refusal in the new outcome. It does not choose a different stage or candidate.
[Editable Python source](refused-stage.py) · [Build recovery instructions](../SUBAGENTS.md#outcomes-reports-and-recovery)

| Step | Source at the named revision | What it checks |
|---|---|---|
| 1 | [`workflow-extension.ts`](../src/workflow-extension.ts), Build resume; [`history.mjs`](../src/build/history.mjs), `refusedStage` | An uncertain start stays with the owning Pi session. A settled refusal must match the original receipt and candidate. |
| 2a | [`stages.mjs`](../src/build/stages.mjs), `checkAdmissionRecovery`; [`authority.mjs`](../src/build/authority.mjs), `checkStageExtensions` | Pi checks that the current process can load the extensions needed for this role. Change the host setup only if those capabilities are missing. |
| 2b | `stages.mjs`, retention branch in `checkAdmissionRecovery` | The coordinator checks that a collided path is vacant or that retained bytes match the saved digest; Pi rechecks before dispatch. Only an older late failure without an explicit snapshot may use the verified original report owner's digest. |
| 2c | `stages.mjs`, `priorReportEvidence`, `checkAdmissionRecovery` and `priorReportBytes` | For report-bearing stages, the canonical report must still match the expected evidence. The coordinator cannot replace the independent owner's verdict. |
| 3 | `stages.mjs`, `refusalHold` and `runStage`; `history.mjs`, `stageHistory` | Missing proof holds. Verified proof permits one new attempt on the same stage and candidate at the same repair count. The normal admission check still runs before binding. |

This is a source trace, not a runtime observation. It omits the rest of the Build lifecycle, SDK internals, and acceptance and delivery decisions. A stage without a report has no canonical report bytes to recheck.
