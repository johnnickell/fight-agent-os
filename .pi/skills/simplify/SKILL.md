---
name: simplify
description: Clean up and deliver a selected completed change after Build or Land. Use audit-simplify for findings only.
---

# Simplify a delivered change

A new request to simplify authorizes scoped cleanup and ordinary PR delivery unless the operator limits it.
For “review only,” use [audit-simplify](../audit-simplify/SKILL.md) and leave the assignment and files alone.
Carry earlier and current [delivery limits](../../../docs/engineering/HANDOFFS.md#carry-the-delivery-request);
old inspection history and saved selections grant nothing. Never merge, release or deploy.

Resolve the exact PR, branch, TASK, revision range or current change from the request and verified evidence.
Prefer the unambiguous Build just completed or PR just inspected when the operator names no target. Ask only
for a missing choice. Check repository, comparison base, head, ownership, local changes and live publication
state before acting. A closed unmerged PR, competing writer or contradictory evidence holds the affected work.
Use the [Build cleanup intake](../build/references/exceptions.md#simplify-a-completed-change) in this conversation. Do not ask
for another command, run an automatic cleanup after ordinary Build, or start a second delivery workflow.

Assign fresh Engineer to read the **whole change** against its verified base, including earlier attempts,
callers and tests. Remove dead code, stale fallbacks and scaffolding. Finish shortcuts within accepted behavior.
Share logic where callers share a rule; inline one-use helpers or remove generality where clearer. Remove a
check only when every caller already gets the guarantee or the ordinary downstream error meets the contract.
Preserve trust boundaries, permissions, useful errors and public behavior. Before consolidating tests, identify
what still catches each distinct failure and meets the [quality and coverage rules](../../../docs/engineering/QUALITY.md).
Aim for less code without a deletion quota.

If nothing warrants changing, report why and stop: no empty commit, repair, Review, QA or PR. Otherwise report
what changed and why, production and test line deltas separately, verification and actual PR outcome. Use fresh
independent Review, applicable QA and authorized Land; keep original commits, reports, model pins and repair history.
