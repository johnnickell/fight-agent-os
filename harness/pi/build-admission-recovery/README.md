# Build admission and recovery

## Local evidence while a draft lookup is unavailable

![Build checks the retained draft and Git subject, separates local evidence from hosted work, and rechecks before binding](draft-admission.png)

Existing implementation at `b5dd64a9f76e96b81a62b21b0a2eed55d27ffcd5`.
Editable source: [`draft-admission.py`](https://github.com/johnnickell/fight-agent-os/blob/a66680c426e8355785cfb3fc0daf513184ffba4a/harness/pi/build-admission-recovery/draft-admission.py) in the repository, not in the installed package.
[Build recovery instructions](../SUBAGENTS.md#outcomes-reports-and-recovery)

| Step | Source at the named revision | What it checks |
|---|---|---|
| 1 | [`repair-owner.mjs`](../src/build/repair-owner.mjs), `resolveBuild`, `publicationCheckpoint`; [`history.mjs`](../src/build/history.mjs), `buildAdmissions` | Resume and dispatch use the existing checkpoint, settled candidate and attempt evidence. A Work preflight refusal leaves no SDK attempt to replay. |
| 2–3 | `repair-owner.mjs`, `publicationCheckpoint` → `offlineDraft`; [`publication.mjs`](../src/build/publication.mjs), `initialPublication`, `reconcileDraft`, `verifyOriginHead` | A forge outage differs from an invalid or conflicting result. The recorded destination, exact live Git ref and clean candidate must match. An unresolved Land write prevents this fallback. |
| 4 | `repair-owner.mjs`, `checkPublicationStage`; [`stages.mjs`](../src/build/stages.mjs), `prepareStage`; [`workflow-extension.ts`](../src/workflow-extension.ts), Build resume | An outage leaves hosted proof pending. Independent local Review or QA may proceed. If the forge returns and the exact draft matches, a non-repair Work assignment for unfinished draft delivery is limited to the same-head prerequisite. Existing scope, authority and report checks still apply. |
| 5 | `stages.mjs`, `beforeSessionStart` and `checkRefusals`; `repair-owner.mjs`, `checkPublicationStage` recheck | Admission rechecks the relevant facts before binding; the preflight result is not a permission or a promise that the worker will start. |

This is a static source trace of the active retained-draft path, not a runtime observation, acceptance verdict or proof of readiness. It omits reopened and restored checkouts, report writing, repair accounting and publication effects. Retrieve the exact represented code with `git show b5dd64a9f76e96b81a62b21b0a2eed55d27ffcd5:harness/pi/src/build/repair-owner.mjs`.

The active flow still follows these steps. In current source, `offlineDraft` calls `verifyRetainedDraft` for the live Git ref and clean checkout checks. `replacementCheckpoint` also calls that verifier for a reopened TASK, after checking the merged predecessor, approved replacement and matching draft binding from a settled stage. The diagram does not show those reopening checks. It also does not show ready-PR revisions. Initial restoration requires the exact live ready PR. After revised Work settles, `verifySettledReadyRevision` checks the same candidate and Work receipt in retained and restored checkouts. Recovery and admission check the live Git destination and ref before allowing independent local assessment during a PR lookup outage. Hosted work still waits for a live PR result.

To update the image, copy `draft-admission.py` to a temporary directory under `docs/` (the renderer's mount), run `./bin/diagrams render docs/<temporary-directory>/draft-admission.py`, inspect the PNG and copy it back beside the source. Remove the temporary copy.

## Historical view: retrying a refused stage

![Active Build or ordinary resume verifies the saved refusal and live prerequisite. It holds or dispatches one successor, with no automatic retry of a second refusal.](refused-stage.png)

Existing implementation at `e06001b0a5ac75f09277589c6df5d81a22e3a91d`. Dotted arrows show control flow,
not static dependencies. [Editable Python source](https://github.com/johnnickell/fight-agent-os/blob/e06001b0a5ac75f09277589c6df5d81a22e3a91d/harness/pi/build-admission-recovery/refused-stage.py) ·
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
