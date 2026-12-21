# QA report: TASK-NNNNN
- QA disposition: PASS | FAIL | INCOMPLETE | N/A
- Candidate: full implementation commit
- Confirmed defects: []

For TASK reports, keep these four opening lines in order, then a blank line and the report body. Fill in
one disposition and the full candidate commit. Use a JSON list of actual finding IDs, such as `["QA-01"]`,
for demonstrated, in-scope defects that need an Engineer fix. Use `[]` when there are none. Do not list
advisories, withdrawn findings or evidence-only gaps. Build reads only this opening list, not report prose.
Remove these template instructions from the finished report.

For release subjects, title this report with the actual version and apply
[release acceptance](../../.pi/skills/release/references/acceptance.md): replace TASK identity/criteria with
repository/version, candidate-packet digest and release criteria; use its canonical path and release resume route.
Omit the TASK repair list for a release. Keep the disposition, candidate identity, independence and evidence fields.

## Identity and disposition

- Report version: 1
- Run ID and state: running | complete | interrupted
- Repository, TASK and requirements revision:
- PR URL and observed base/head (if applicable):
- Branch, baseline commit, implementation commit and working-tree state:
- Technical review path, digest, verdict and reviewed subject; reconciliation bridge if used:
- QA actor/session and independence declaration:
- Started/completed at (include timezone):
- Canonical report and retained run directory:

## Runtime and scope

- Affected TASK criteria, required scenarios and authorized exclusions:
- [Scenario scope](QA.md#scenario-scope), including the source and bounds of any approved adversarial testing; overall QA applicability:
- Visual evidence: list applicable acceptance criteria and required captures under the
  [QA visual-evidence rules](QA.md#visual-evidence), or state that no criterion requires a screenshot:
- Checkout/build/process or image provenance proving the served revision:
- Owned services/ports and disposable test data; startup commands and outcomes (no secrets):
- Browser/terminal tools, dimensions, dependency/build context and capture limitations:
- API/CLI/driver commands, test identities and resource/time/request bounds where applicable (no credentials):
- For instruction-only scenarios: entrypoints/references, concrete requests and walkthrough limits; runtime N/A reason:
- End-of-run source/runtime/PR-head recheck:

## Scenarios

| ID / TASK criterion / failure hypothesis | Steps and inputs | Expected and contract source | Observed output and effects | PASS / FAIL / INCOMPLETE / N/A / SKIPPED BY DIRECTION | Evidence |
|---|---|---|---|---|---|
| Replace with actual scenarios | | | | | |

Totals: passed / failed / incomplete / not applicable / skipped by direction. Explain checks not run within
scope and each N/A. There is no need to list unrequested checks.
For each [operator-directed exclusion](QA.md#operator-directed-scenario-exclusions), record the decision,
retained prior report and untested behavior. For an incomplete check, name the missing required evidence
and recovery action; keep the results of other checks.

## Findings and repair handoff

For each stable QA finding: ID, severity/impact, affected criterion, exact subject, reproducible steps, expected
and actual results, evidence references, and prior-finding disposition on reruns. State whether this is a confirmed
product defect or an environment/evidence limitation; identify scope decisions that require a human. Explain
each ID in the opening confirmed defects list here.

## Evidence manifest

| Artifact | Scenario and baseline/result/failure | Captured at | Source revision | SHA-256 | Inspection/redaction | Published URL or pending |
|---|---|---|---|---|---|---|
| Replace with actual artifact references | | | | | | |

Include retained probe scripts/invocations, inputs/fixture sources, randomized seeds, output/exit status and state
evidence where used. For visual evidence, identify the criterion, captured state, dimensions/theme/zoom and
final visual inspection. For comparisons, record comparable scenario/data, baseline/result captions and
"Not present before" when applicable. Keep local links valid from both the canonical and retained run report
(absolute paths are acceptable locally); never publish private local paths.

## Reuse and limitations

- Prior run/report and evidence reused; source revision/digest and applicability bridge:
- Missing prerequisites, unexecuted scenarios, warnings, uncertainty and recovery action:
- Technical acceptance implications of confirmed defects (do not rewrite the review):

## Publication and next action

- Publication: pending | accessible | not applicable; approved audience and evidence-access check:
- Current behavioral disposition and acceptance readiness:
- Next action: work repair | review | resolve prerequisite/resume qa | land | human pre-merge review
- Owned runtime/resources retained or cleaned, with authority and reason:

QA is evidence for the named subject, not merge, release or deployment approval.
