---
name: handoff
description: Give another person or coding session the next concrete action on unfinished work.
---

# Handoff

Read the latest request and reconcile it with the target’s current Git, PR and check results.
Use [plain language](../../docs/engineering/HANDOFFS.md#readable-handoff-text) and disclose uncertainty.
Keep credentials and private context out of shared text.

Name the target checkout, TASK, branch, base, exact revision and relevant instructions.
State the outcome, pending edits, what passed and what remains untested. Link the smallest
useful evidence. Preserve decisions, permissions and any live resources the recipient inherits.

End with one next action, its owner and the condition for continuing.
For example, “Next: QA should verify checkout-specific HTTPS on the reviewed commit.
Reuse the passing restart check.” A handoff grants no additional authority.
