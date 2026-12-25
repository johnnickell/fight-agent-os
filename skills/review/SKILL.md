---
name: review
description: Independently assess a TASK change for correctness and fit with repository standards.
---

# Review

Use the checkout, TASK, base, candidate commit and relevant check results. Read the target's
instructions and compare the actual diff with the agreed base. Keep the candidate unchanged.

Use separate fresh reviewers for standards and specification. Check the target's conventions
and maintainability in one pass. In the other, trace each requirement to behavior or evidence.
Verify suspected failures against the candidate. Explain the impact and the smallest useful correction.

Return each [verdict](../../docs/engineering/REVIEW.md#findings-and-verdict) to Build with the revision
and supporting evidence. Report ACCEPT or REVISE. Both passes must accept. Identify any blocking finding precisely.
Send checks that only QA or hosted CI can perform to that stage.
