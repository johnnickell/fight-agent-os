---
name: review
description: Independently assess a TASK change for correctness and fit with repository standards.
---

# Review

Flag [misleading guidance](../../docs/engineering/STANDARDS.md#code-and-comments) when it would change a decision. Avoid requesting prose that restates code.

Use the checkout, TASK, base, candidate commit and relevant check results. Read the target's
instructions and compare the actual diff with the agreed base. Keep the candidate unchanged.
For PHP or React, review the changed slice against the [shared use-case conventions](../../docs/engineering/STANDARDS.md#shared-use-case-conventions).

Use separate fresh reviewers for standards and specification. Check the target's conventions
and maintainability in one pass. In the other, trace each requirement to behavior or evidence.
Verify suspected failures against the candidate. Explain the impact and the smallest useful correction.

For [unnecessary complexity](../../docs/engineering/STANDARDS.md#module-depth-and-interface-simplicity),
show the actual cost and a simpler way to preserve behavior. Taste, speculative load or a
`shortcut:` comment alone cannot block delivery. Challenge unnecessary criteria separately.
Never require [adversarial tests or infrastructure faults](../../docs/engineering/QA.md#scenario-scope)
without an explicit operator request.

Return each [verdict](../../docs/engineering/REVIEW.md#findings-and-verdict) to Build with the revision
and supporting evidence. Report ACCEPT or REVISE. Both passes must accept. Identify any blocking finding precisely.
Send checks that only QA or hosted CI can perform to that stage.
