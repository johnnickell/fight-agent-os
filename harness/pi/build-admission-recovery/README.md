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

![Flow from a saved refusal to a hold or fresh attempt](refused-stage.png)

Existing implementation at `c468aa9912c89f89cf23051b02ceedcd4971aa07`.
Editable source: [`refused-stage.py`](https://github.com/johnnickell/fight-agent-os/blob/develop/harness/pi/build-admission-recovery/refused-stage.py) in the repository, not in the installed package.
[Build recovery instructions](../SUBAGENTS.md#outcomes-reports-and-recovery)

| Step | Source at the named revision | What it checks |
|---|---|---|
| 1 | [`workflow-extension.ts`](../src/workflow-extension.ts), Build resume; [`history.mjs`](../src/build/history.mjs), `refusedStage` | An uncertain start stays with the owning Pi session. A settled refusal must match the original receipt and candidate. |
| 2a | [`stages.mjs`](../src/build/stages.mjs), `checkAdmissionRecovery`; [`authority.mjs`](../src/build/authority.mjs), `checkStageExtensions` | Pi checks that the current process can load the extensions needed for this role. Change the host setup only if those capabilities are missing. |
| 2b | `stages.mjs`, retention branch in `checkAdmissionRecovery` | The coordinator checks that a collided path is vacant or that retained bytes match the saved digest; Pi rechecks before dispatch. Only an older late failure without an explicit snapshot may use the verified original report owner's digest. |
| 2c | `stages.mjs`, `priorReportEvidence`, `checkAdmissionRecovery` and `priorReportBytes` | For report-bearing stages, the canonical report must still match the expected evidence. The coordinator cannot replace the independent owner's verdict. |
| 3 | `stages.mjs`, `refusalHold` and `runStage`; `history.mjs`, `stageHistory` | Missing proof holds. Verified proof permits one new attempt on the same stage and candidate at the same repair count. The normal admission check still runs before binding. |

This is a source trace, not a runtime observation. It omits the rest of the Build lifecycle, SDK internals, and acceptance and delivery decisions. A stage without a report has no canonical report bytes to recheck.
