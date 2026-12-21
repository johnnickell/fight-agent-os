---
name: audit-code
description: Assess a named code boundary against accepted project standards with read-only traces, counterchecked findings and explicit sampling limits. Not for explaining runs, retries or elapsed time.
---

# Audit Code

Use bounded native discovery and direct file reads under the shared
[native workflow rule](../../../harness/pi/WORKFLOW_RULE.md); load mandatory instructions directly.

Use for a scoped code assessment beyond one implementation diff. If the request is only about a slow run or
execution history, do not start a code assessment or substitute one for run analysis.

Establish the repository, revision or dirty-tree identity, selected modules/use cases, question and evidence
limits from the request. Read its applicable instructions
and accepted decisions. For Agent OS use [engineering standards](../../../docs/engineering/STANDARDS.md) and
[ADR 0001](../../../planning/adr/0001-application-ownership-and-orchestration.md). Another project's rules remain
its authority. Ask only for missing scope that materially changes the assessment.

Trace representative success, rejection and failure paths through their real callers, policy owner, persistence,
external effects and presentation. Read complete relevant methods and their contracts; name what was sampled.
Use [Graphify](../graphify/SKILL.md) for orientation when useful, then verify claims in current source. A graph,
search hit or passing gate does not establish semantic correctness or coverage of unread code.

Within the named boundary, apply the relevant [test, code and documentation checks](../../../docs/engineering/QUALITY.md).
Sample tests for independent expectations and defect sensitivity; countercheck valid snapshots, boundary
interactions and required ordering before flagging them. Inspect duplication, types, apparently dead paths and
error handling against actual ownership and compatibility. Include affected AGENTS.md/linked instructions and
README/CHANGELOG claims when they describe that boundary; separate factual drift, policy nonconformance and
optional prose improvements. State which tests, code paths and documents were inspected and which remain
unchecked. Recommend bounded replacements or corrections; do not delete tests, rewrite guidance, launch cleanup
agents or expand to a repository-wide sweep as a side effect of this checklist.

When the audit question includes verification or delivery guidance, assess [QA applicability](../../../docs/engineering/QA.md#applicability)
and evidence in that sample: absence of UI is not a sufficient N/A reason, and a green build or screenshot alone
does not prove behavior. Recommend focused checks for missing proof under the [QA scenario scope](../../../docs/engineering/QA.md#scenario-scope).
An audit does not issue a QA PASS or start runtime probes without an authorized QA scope.

For each candidate finding, check the strongest counterexample: alternate entry paths, package ownership,
accepted exceptions, transaction guarantees and existing tests. Use the severity meanings in
[review standards](../../../docs/engineering/REVIEW.md), without turning this assessment into independent TASK
acceptance. Trace the local requirement, trigger, affected behavior and exact file/symbol/line at the inspected
revision. Report severity, counterevidence and remaining uncertainty.

Keep confirmed defects, unanswered questions and optional improvements distinct. Missing evidence is not proof
of a defect; style taste is not a failure unless an applicable accepted rule requires it. No findings is valid for
a small sample, and does not certify the rest of the system.

Deliver findings in impact order using the shared [selectable audit findings](../../../harness/pi/src/selectable-findings.md)
format. When the operator selects findings, use the shared checks to return a copyable draft request or explain
what blocks it. Never dispatch the writer or write a TASK. Keep ordinary reports in the response; requested
local evidence belongs under ignored `.runs/` subfolders. No PDF, Desktop output, scanner or repository-wide
sweep is required.

If there is no proposal to hand off, end with the applicable `Next:` action:

- **No findings:** No change from this sample. Name a useful untested boundary only if it matters.
- **Insufficient evidence:** Ask for the specific check or shareable evidence needed and name its owner.
- **Fix already planned:** Point to the existing record and its current next step; do not propose a duplicate.

Stop after the assessment or requested draft handoff. Do not repair code, create records, publish or approve
implementation. For a separately requested follow-up, route an architecture choice to
[architecture](../architecture/SKILL.md), a reported bug to [fix](../fix/SKILL.md), or broader accepted requirements
through [planning conventions](../../../planning/CONVENTIONS.md). An independently requested TASK review
belongs to [review](../review/SKILL.md), preserving reviewer independence. Source comparison and local
qualification are recorded in the [skill assessment](../../../docs/engineering/SKILL_GAPS.md).
