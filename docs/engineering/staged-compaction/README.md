# Staged compaction flow

![Staged compaction timing and recovery](staged-compaction.png)

Existing implementation at `d3e326f796cd318637d4ff0221ae70ba82f48345`.
[Editable Python](staged-compaction.py) · [Operator runbook](../../../harness/pi/COMPACTION.md)

| Step | Source | What it shows |
| --- | --- | --- |
| A1 | [`installCompactionStatus`](../../../harness/pi/src/workflow/compaction-status.ts), [`resolveTimingProfile`](../../../harness/pi/src/workflow/compaction-timing.mjs) | Match Pi's effective boundary before offering Fight tiers. Only a live, explicit request in an original session or live bound child with a verified starting record reaches `ctx.compact()` at final idle. Pi owns automatic threshold and overflow checks. |
| A2 | [`session_compact` handler](../../../harness/pi/src/workflow/compaction-status.ts) | Pi appends a checkpoint on success; the completion event can point at an older entry with identical summary text. |
| A3 | [`session_compact_failed` handler](../../../harness/pi/src/workflow/compaction-status.ts) | Known manual preparation failure settles the owned request even when Pi skipped its start hook, if the terminal record can be verified. |
| A4 | [`timingNotice`](../../../harness/pi/src/workflow/compaction-timing.mjs), [`installCompactionStatus`](../../../harness/pi/src/workflow/compaction-status.ts) | A threshold check may have no eligible cut and emit no native outcome. Advice makes no promise of a summary. An uncertain early attempt stays held. |
| B1 | [`withNativeHistory`](../../../harness/pi/src/workflow/compaction-native-file.mjs), [`unresolvedTimingAttempts`](../../../harness/pi/src/workflow/compaction-attempt.mjs) | Match Pi's entries to the complete private file before restoring attempt state or allowing timing writes. A mismatch holds Fight, not Pi. Use the active new checkpoint on the starting lineage, not its text. A tree move or unrelated checkpoint cannot resolve an outstanding attempt. |
| B2 | [`installCompactionQuestions`](../../../harness/pi/src/workflow/compaction-questions.ts), [`checkpointQuestions.resolve`](../../../harness/pi/src/workflow/compaction-question.mjs) | Reconcile the actual active checkpoint, exact private question and current workflow fingerprint. Discard a reply if the session changes while its dialog is open. |
| B3 | [`installCompactionQuestions`](../../../harness/pi/src/workflow/compaction-questions.ts) | The tool returns question evidence or a hold to the Agent. It does not contact operation owners or validate continuation. |
| B4 | [Workflow rule](../../../harness/pi/WORKFLOW_RULE.md#compaction-and-verified-continuation) | The Agent must consult current governing instructions, approvals and uncertain operation outcomes with their owners. No combined owner result is available to the adapter. |

The view omits token sampling, snooze expiry, UI details and native queue execution. It does not claim that
Pi pauses after failure, that saving a reply starts work, or that Fight validates an external operation.
