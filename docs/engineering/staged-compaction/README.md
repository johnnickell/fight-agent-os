# Staged compaction flow

![Staged compaction timing and recovery](staged-compaction.png)

Existing implementation at `e0fa3083d7907c6a3b1bd20d1916e589c7c992d4`.
[Editable Python](staged-compaction.py) · [Operator runbook](../../../harness/pi/COMPACTION.md)

| Step | Source | What it shows |
| --- | --- | --- |
| A1 | [`installCompactionStatus`](../../../harness/pi/src/workflow/compaction-status.ts), [`resolveTimingProfile`](../../../harness/pi/src/workflow/compaction-timing.mjs) | Match Pi's effective boundary before offering Fight tiers. Only a live, explicit request in an original session or live bound child reaches `ctx.compact()` at final idle. Pi owns automatic threshold and overflow checks. |
| A2 | [`session_compact` handler](../../../harness/pi/src/workflow/compaction-status.ts) | Pi appends the checkpoint; Fight observes its identity and correlates an early request only with its own native outcome. |
| B1 | [`restore`](../../../harness/pi/src/workflow/compaction-status.ts), [`unresolvedTimingAttempts`](../../../harness/pi/src/workflow/compaction-attempt.mjs) | Read native attempt records in session order. A tree move or unrelated checkpoint cannot resolve an outstanding attempt. |
| B2 | [`installCompactionQuestions`](../../../harness/pi/src/workflow/compaction-questions.ts), [`checkpointQuestions.resolve`](../../../harness/pi/src/workflow/compaction-question.mjs) | Reconcile the actual active checkpoint, exact private question and current workflow fingerprint. Discard a reply if the session changes while its dialog is open. |
| B3 | [`installCompactionQuestions`](../../../harness/pi/src/workflow/compaction-questions.ts), [workflow rule](../../../harness/pi/WORKFLOW_RULE.md#compaction-and-verified-continuation) | A saved reply and a successful native evidence check are not permission. Governing instructions, approvals and uncertain operations require checks with their owners. |

The view omits token sampling, snooze expiry, UI details and native queue execution. It does not claim that
Pi pauses after failure, that saving a reply starts work, or that Fight validates an external operation.
