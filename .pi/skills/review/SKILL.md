---
name: review
description: Independently challenge a TASK, PR or versioned release candidate against requirements, diff, tests and evidence; publish accept or revise without fixing it.
---

# Review

Resolve [project context](../../../docs/engineering/PROJECT_CONTEXT.md), target instructions and
[review standards](../../../docs/engineering/REVIEW.md). Follow the
[native workflow rule](../../../harness/pi/WORKFLOW_RULE.md); provider policy never replaces target-owned gates.
For `release <version>`, `release react-foundation <version>` or an assigned release PR, first apply
[release acceptance](../release/references/acceptance.md), substituting its subject, criteria, version-4 report
and canonical version path. Never guess a TASK from recent history or use TASK routing for a release subject.

For standalone TASK Review, coordinate without assessing either pass yourself. Resolve the same review subject
and evidence packet for both passes. Use the [standalone SDK request](../../../harness/pi/SUBAGENTS.md#standalone-task-review)
with two fresh workers. Read the settled pair and canonical report before returning. Resume only the affected
pass on the same subject. If the host cannot run the pair, report the missing capability; do not fall back to a
single reviewer. An ordinary PR without a TASK retains separate Standards and Spec sections in its own assessment.

For a bound TASK pass, follow the steps below within the pass named by `fight_workflow_status` and the fresh
assignment. Do not open the peer assessment or repeat Work's gate. Non-TASK assessments follow their owning
report and publication procedure.

1. **Bind and establish independence.** Read TASK/parent/decisions, requirements and completion claims. Verify
   cwd/origin/base/head/branch/status and full effective diff, including any reconciliation bridge. Disclose
   implementation/evidence contributions: a contributor cannot independently accept. Review is read-only over
   source/planning. A bound pass writes only to its assigned private evidence directory and assessment file.
2. **Reuse, don't multiply.** Follow the one shared [resource procedure](../../../docs/engineering/RESOURCE_LIFECYCLE.md).
   Check the [selection for the complete change](../../../docs/engineering/BUILD.md#select-affected-verification-passes).
   A planning-only change has no application prerequisites. If a selected probe needs a runtime,
   validate/reuse Work's Compose project/native state; no Docker worker-registration or receipt gate.
   Use [isolated verification](../../../docs/engineering/RESOURCE_LIFECYCLE.md#prepare-an-isolated-task-for-private-verification)
   for ordinary focused reruns, if needed. Verify the route identity in smoke evidence; private localhost
   is not shared routing evidence. Missing required source/readiness identity is Unverified, not another
   setup stack. Own probes have finite `finally` teardown. Keep evidence while roles need it, not permanent source/fixture archives.
3. **Challenge your assigned pass.** [Match verification to the deliverable](../../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable),
   separating the current change from future work. Spec maps every TASK criterion to evidence and
   [challenges criteria that do not reasonably express the intended outcome](../../../docs/engineering/REVIEW.md#challenge-acceptance-criteria).
   Keep the exact clause, problem, outcome, actual risk, evidence and proposed wording in the assessment. Refer
   needed clarification to the coordinator or operator; do not waive requirements, route a repair or add a
   speculative check. Continue work that does not depend on the decision. Standards applies the adopted rules. Use
   [quality guidance](../../../docs/engineering/QUALITY.md) and relevant engineering standards for changed code,
   tests, instructions and docs. Record Pass/Fail/Unverified/justified N/A per applicable ID, exact evidence and
   limits. Challenge removed coverage and new tests' independently derived expectations; qualify infrastructure
   with owning tools, not product tests of tooling. Independent review cannot be replaced by builder self-checks.
4. **Verify and judge.** [Qualify existing gate evidence](../../../docs/engineering/EXECUTION.md#gate-evidence-reuse)
   against actual source, inputs, runtime and warnings. Use the target's
   [verification command](../../../docs/engineering/EXECUTION.md#verification-and-evidence) and distinguish
   fresh, reused and unaffected checks. Run fresh focused checks for gaps, not a second full suite
   for independence or changed OIDs alone. Own [interactive probes](../qa/SKILL.md#interactive-evidence)
   and report missing prerequisites without asking the operator to run checks. Missing optional CI is not a blocker.
   Required hosted-only gaps route to their authorized evidence owner, not manufactured code edits.
   Both assessors apply [operator-directed local exclusions](../../../docs/engineering/REVIEW.md#local-gate-and-optional-hosted-checks).
   Reassess remaining obligations and prior findings without repeating excluded setup or checks.
   Apply the [proof rule](../../../docs/engineering/REVIEW.md#findings-and-verdict) to each finding. On a focused
   challenge, substantiate, downgrade or withdraw that finding without dropping other findings and verification gaps.
   `accept` requires sufficient evidence for all applicable IDs in your pass and no blockers; otherwise `revise`.
   Never fix findings yourself.
5. **Submit and stop.** Write and read back the assessment named in the binding's request. The designated
   publisher's submission authorizes Pi to publish the two settled results as one version-3 report at the canonical
   path. An incomplete pair or failed publication is not a chat-only verdict. Spec assesses QA applicability:
   changed behavior needs affected independent QA even without a UI; justify criterion-specific N/A.

Return verdict, absolute report path and [readable next action](../../../docs/engineering/HANDOFFS.md):
confirmed defects to Work, requirements clarification to the coordinator or operator, technical acceptance to applicable QA,
satisfied QA to authorized Land, or the exact evidence prerequisite.
Administrative closeout/delivery evidence alone routes to Land, not another independent acceptance or report rewrite.
Stop before source/planning repair, commit, push, PR approval or merge.
