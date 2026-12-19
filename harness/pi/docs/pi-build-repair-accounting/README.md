# Build repair accounting

Build spends one repair for an Engineer assignment to fix confirmed Review or QA defects on the assigned
candidate. Ordinary work leaves usage unchanged. In the original Pi session, the operator can correct a
legacy debit when the original assignment and matching outcome prove it was ordinary work.

![Build shares repair usage across readers; a held retry or Review-only continuation may need the previous limit](build-repair-accounting.png)

**Implementation: `73d076770fb1b1b829ee44991e9852d74a5236c9`.** [Editable Python](build-repair-accounting.py).
For operator instructions, see [correct a legacy repair debit](../../SUBAGENTS.md#correct-a-legacy-repair-debit).
The separate [Build recovery view](../../../../docs/engineering/native-workflow/build-recovery.md) is historical and unchanged.

| Arrow | Source at the implementation revision | What crosses the boundary |
|---|---|---|
| D1. Request → preflight | [`prepareStage`](../../src/build/stages.mjs), [`stageHistory` and `engineerRepairEvidence`](../../src/build/history.mjs) | The assignment's declared scope and the proposed count. Contradictory declarations are refused; free work stays possible even at the approved limit. |
| D2. Report → preflight | [`reviewSubject` and `publishReview`](../../src/build/review-pair.mjs), [`runWorker`](../../src/build/stages.mjs), [QA report template](../../../../docs/engineering/QA_REPORT_TEMPLATE.md), [`revisionSnapshot`](../../src/build/revision-edits.mjs), [`engineerRepairEvidence`](../../src/build/history.mjs) | Review and QA declare confirmed IDs in their report headers. QA records its snapshot in the report observation only when binding and settlement match. Preflight checks the bound owner's receipt, report bytes, commit and working-tree snapshot before reading the header. Old reports without a snapshot and reports about different working-tree contents cannot authorize a repair, even at the same commit. A current bound report can reconfirm the same findings for an exact no-start retry. Report prose is not proof. |
| D3. Dispatch → history | [`runStage`](../../src/build/stages.mjs), [`dispatched` and outcome append](../../src/build-stages-extension.ts) | After preflight, Build records dispatch and reserves a repair before worker binding. It then records the outcome, including a verified no-start, which retains its reservation for retry. |
| C1. Original owner → history | [`fight-repair-correct`](../../src/build-stages-extension.ts), [`repairCorrection`](../../src/build/history.mjs) | The idle original session checks the unchanged assignment and matching receipts. An explicit assignment to finish the remaining commands from the original request can qualify; vague or contradictory scope cannot. A verified no-start and its exact completed retry can together prove one misclassified charge. Either attempt name refers to that same original reservation. The correction appends evidence and adjusted usage without replacing receipts, raising the limit or starting a worker. |
| R1. History → count | [`buildRepairCount`](../../src/build/history.mjs) | Settled attempts, approved increases and validated corrections. A correction cannot be applied twice. |
| R2. Count → readers | [`stageHistory`](../../src/build/history.mjs), [`fight_workflow_status`](../../src/workflow-extension.ts), [`resolveBuild` and `checkSyncRepairAccounting`](../../src/build/repair-owner.mjs) | Status shows the saved usage and approved total for settled history; Sync checks the saved count without reserving a repair. Dispatch and resume carry the same usage but use the earlier limit for a held retry or Review-only recovery. For example, the next Review can still require 10/10 when a saved approval for 15 does not yet apply. |

Retrieve the exact sources with `git show 73d076770fb1b1b829ee44991e9852d74a5236c9:PATH`. The view traces
accounting only. It omits worker initialization, publication, report retention and checkout recovery. It does
not infer intent from prose; Work stops on contradictory instructions. Source traces are not evidence of
live provider execution, publication or independent acceptance.

After preparing the renderer as described in the [diagram guide](../../../../docs/engineering/DIAGRAMS.md#render-locally),
run this from the selected checkout. It replaces only the maintained PNG and starts no application service.

```sh
FIGHT_AGENT_OS_USER="$(id -u):$(id -g)" ./bin/runtime docker compose --profile diagrams run \
  --rm --no-deps --pull never -T \
  --volume "$PWD/harness/pi/docs/pi-build-repair-accounting:/harness-accounting" \
  diagrams /harness-accounting/build-repair-accounting.py
```
