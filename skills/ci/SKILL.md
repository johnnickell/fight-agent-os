---
name: ci
description: Diagnose a failing or missing check on a specific revision.
---

# CI

Match the repository, PR head, workflow, tested revision, job and attempt. Read the target’s
workflow and check commands. Distinguish a merge result from its head and a skipped job from a pass.

Trace the first actionable failure through the log and available artifacts. Separate dependent
failures from independent ones. Compare with the last relevant success. Use the project’s own
command for a focused reproduction when authorized.

Return the run link, cause or smallest remaining question, affected checks and next action.
Keep logs private and redact sensitive values. Retry only with permission and a reason the result
could change. Send a confirmed code defect to [Work](../work/SKILL.md).
