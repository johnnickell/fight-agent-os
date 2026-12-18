# Build repair accounting

Build spends one repair for an Engineer assignment to fix confirmed Review or QA defects on the assigned
candidate. Ordinary work leaves usage unchanged. In the original Pi session, the operator can correct a
legacy debit when the bound assignment and outcome prove it was ordinary work.

![Bound findings authorize an Engineer debit; a verified correction changes the count used by dispatch, status, resume and Sync](build-repair-accounting.png)

**Existing implementation: `a529d33cc443212e0639f7756b148ac7a9d46cda`.** [Editable Python](build-repair-accounting.py).
For operator instructions, see [correct a legacy repair debit](../../SUBAGENTS.md#correct-a-legacy-repair-debit).
The separate [Build recovery view](../../../../docs/engineering/native-workflow/build-recovery.md) is historical and unchanged.

| Arrow | Source at the implementation revision | What crosses the boundary |
|---|---|---|
| D1. Request → preflight | [`prepareStage`](../../src/build/stages.mjs), [`stageHistory` and `engineerRepairEvidence`](../../src/build/history.mjs) | The assignment's declared scope and the proposed count. Contradictory declarations are refused; free work stays possible even at the approved limit. |
| D2. Report → preflight | [`engineerRepairEvidence`](../../src/build/history.mjs) | The bound owner's receipt and matching report bytes connect actual finding declarations to this TASK, branch and candidate. Quoted, fenced or commented examples and a negative verdict on its own do not prove a defect. |
| D3. Dispatch → history | [`runStage`](../../src/build/stages.mjs), [`dispatched` and outcome append](../../src/build-stages-extension.ts) | After preflight, Build records dispatch and reserves a repair before worker binding. It then records the outcome, including a verified no-start, which retains its reservation for retry. |
| C1. Original owner → history | [`fight-repair-correct`](../../src/build-stages-extension.ts), [`repairCorrection`](../../src/build/history.mjs) | The idle original session checks the unchanged assignment against a narrow ordinary-scope form and checks the bound receipt. An exclusion attached to other instructions does not prove that the assignment was ordinary work. It appends evidence and adjusted usage for one proven legacy charge, without replacing receipts, raising the limit or starting a worker. |
| R1. History → count | [`buildRepairCount`](../../src/build/history.mjs) | Settled attempts, approved increases and validated corrections. A correction cannot be applied twice. |
| R2. Count → readers | [`stageHistory`](../../src/build/history.mjs), [`fight_workflow_status`](../../src/workflow-extension.ts), [`resolveBuild` and `checkSyncRepairAccounting`](../../src/build/repair-owner.mjs) | The same count governs the next stage, status, resume and Sync; Sync does not reserve a repair. |

Retrieve the exact sources with `git show a529d33cc443212e0639f7756b148ac7a9d46cda:PATH`. The view traces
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
