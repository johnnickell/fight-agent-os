# Continue after native compaction

**Existing implementation:** `ad129a842a12cd03c901b5031e5a9fd7a92c824f`. This view shows how a continuing agent checks the original evidence. Fight adds no timing control, saved-question layer or separate allowance to reread evidence.

![Pi keeps private history; the agent rereads original evidence and checks existing authority before acting](native-compaction.png)

[Editable Python](native-compaction.py) · [Owning compaction runbook](../../../harness/pi/COMPACTION.md)

| Step | Source at the implementation revision | What to check |
|---|---|---|
| 1 | [Native compaction](../../../harness/pi/COMPACTION.md) | Pi writes the native compaction entry; the private history keeps original messages. |
| 2 | [Continue the same work](../../../harness/pi/COMPACTION.md#continue-the-same-work) | Reopen the exact session. If the summary omits a fact, read the original history, TASK and relevant evidence. |
| 3 | [Continuation checks](../../../harness/pi/WORKFLOW_RULE.md#compaction-and-verified-continuation), [Build recovery](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery) | Match current operator limits, the original run and checkout, repair totals, independent reports and prior effects. Existing owners verify uncertain effects. Evidence does not grant permission or answer an open question. |
| 4 | [Continuation checks](../../../harness/pi/WORKFLOW_RULE.md#compaction-and-verified-continuation) | Keep missing observations unknown and hold only dependent work. Continue independent authorized work without replaying a settled effect or dispatch. |

This diagram traces the documented procedure; it does not depict Pi's internal scheduler or show a provider, live worker restart or real publication. The installed exercise used a scripted provider and synthetic records. See [TASK-00830](../../../planning/tasks/00830-TASK.md) for the evidence and limits.
