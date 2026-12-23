---
name: build
description: Coordinate one approved TASK through fresh Engineer, independent Review, QA and authorized Land.
---

# Build

Coordinate, never implement or accept. Apply the [native workflow rule](../../../harness/pi/WORKFLOW_RULE.md); no managed identity or OS isolation.

## Bound one delivery

`/skill:build TASK-NNNNN` or a clear request to implement an approved TASK and open its PR starts Build. Carry
[the actual request and limits](../../../docs/engineering/HANDOFFS.md#carry-the-delivery-request). No push holds
publication, not authorized local work. Never infer approval, merge, release, deployment or another TASK.
Use explicit [Sync](../sync/SKILL.md) for accepted-work integration, not an abbreviated Build.

Resolve [target context](../../../docs/engineering/PROJECT_CONTEXT.md#execution-and-substantive-planning-context),
verify the exact approved TASK and blockers (a TICKET alone cannot start work). Use the assigned checkout and
[installed project runbook](../../../docs/engineering/PROJECT_ENVIRONMENTS.md#use-from-pi). On ordinary resume,
use the command and matching runbook Pi resolves from the [saved installation decision](../../../docs/engineering/PROJECT_ENVIRONMENTS.md#select-the-installation-for-isolated-builds),
not a new choice from PATH or the historical intake context.
For an unregistered project, use [its checkout rules](../../../docs/engineering/EXECUTION.md#branches-and-commits).
Identify the [current deliverable and checks](../../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable).
Give Work the comparison ref and verification goal; it resolves prerequisites, not a default application setup.

In Pi's exact private run directory (or `.runs/build/<TASK-ID>/<run>/` for direct preparation), write `context.md`
with resolved target facts and an `origin: ` URL, and `ledger.md` with the request, separate `- Operator limit:`
rows, scope, base/head, PR target, pins, attempts, evidence, repair counts and unfinished effects. Before first
dispatch include one unchanged `- Prepared start: ` JSON line with `checkout` (absolute), `branch`, `head` (full
OID), `repairsUsed` (zero) and `repairLimit` (approved total or five). Do not create or edit Pi's `active` lock.
Link Work/Land handoffs in `.runs/tasks/<TASK-ID>/runs/<run>/`; resolve canonical Review/QA through Git.

If this is not a fresh run, read its ledger, actual outcomes and current reports. Use
[original-run recovery](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery) for reservations,
Review-only recovery, no-starts and unknown effects; a separate request or stage does not clear a hold. For
unverified readiness use [the original readiness evidence](references/exceptions.md#reconcile-unverified-readiness), not a flag.

## Pin models, then launch fresh roles

Explicit choices override target bindings, then local defaults. Keep the configured provider; for `openai-codex`
default Team Lead, Engineer, Review, QA and Land to Sol/medium. Use installed Pi metadata (`pi --version`,
`--help`, `--list-models`) to resolve the newest stable numeric model in the chosen family and verify thinking
support. Exact IDs stay exact. Pin provider/model/thinking per role for the run; only an explicit human change
can supersede them without erasing history. No fallback, implicit refresh or shared host change.

Use [SDK dispatch](../../../harness/pi/SUBAGENTS.md#dispatch-one-stage) for one logical stage at a time. Only
its actual fresh binding grants worker custody. No nested dispatch, process fallback or shared transcripts.
Read back each `request.md` under the [readability rules](../../../docs/engineering/HANDOFFS.md#readable-handoff-text).
Send only the role's resolved context, applicable checks, evidence and limits. Under the [QA scenario scope](../../../docs/engineering/QA.md#scenario-scope),
carry any approved adversarial objective, bounds and source decision through assignments, repairs and resume.
Missing support holds dispatch; use [safe-boundary adoption](../../../harness/pi/WORKFLOW.md#safe-boundary-adoption) only when authorized.

## Advance by evidence

Check actual settled reports/handoffs and live state: exact TASK, branch, base/head, independence, coverage,
verdict, findings and limits. SDK completion is not acceptance; an older pass cannot override a current failure.
Apply [gate evidence reuse](../../../docs/engineering/EXECUTION.md#gate-evidence-reuse), not another gate per role.

- **Engineer:** committed Work and qualifying verification → fresh independent Standards and Spec Review.
- **Review:** current ACCEPT with both assessments → applicable [independent QA](../../../docs/engineering/QA.md#applicability).
  Incomplete pair → [focused Review recovery](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery).
- **QA:** PASS or justified criterion-specific N/A → authorized Land. INCOMPLETE needs [evidence recovery](../../../docs/engineering/QA.md#recover-missing-evidence)
  or a recorded [scenario exclusion](../../../harness/pi/SUBAGENTS.md#local-verification-decisions), not a guessed pass.
- **Review revise:** use the [finding standard](../../../docs/engineering/REVIEW.md#findings-and-verdict) before
  assigning repair or requesting more repairs. Route unsupported blockers to focused `reviewRetry`, and required
  evidence gaps to the evidence owner. On resume read the current dispositions, including what cleared prior claims.
- **Demonstrated defect:** assign bounded Work with the current finding IDs and original
  [repair accounting](../../../harness/pi/SUBAGENTS.md#dispatch-one-stage).
- **Hosted prerequisite:** only if required and authorized, assign [non-repair Work](../work/SKILL.md#supply-a-publication-prerequisite)
  for the exact candidate/draft; return the live result to the evidence owner without repeating acceptance.
- **Land:** give it the exact publication scope and current independent evidence. Keep a required pre-readiness
  check's PR in draft until it passes on the final head; merge-only checks do not hold readiness.

If a prerequisite is missing, continue independent authorized work and retry only after the relevant evidence changes.
Use the project command's cleanup result. For an interrupted Land, follow the recovery route in the same
[project runbook](../../../docs/engineering/PROJECT_ENVIRONMENTS.md#use-from-pi).
Report the actual PR, check state, repairs and separate cleanup outcomes. End `Next:` with the human PR URL or precise
remaining owner/action. A worker's `Next:` line does not stop or extend Build.

## Conditional routes

Use [Build exceptions](references/exceptions.md) for an approved candidate, pass exclusions, open-PR revision,
a safeguard hold or an explicit request to simplify completed work. Use only the matching route.
### Adopt an approved TASK scope change
Follow [the scope-change procedure](references/exceptions.md#adopt-an-approved-task-scope-change) in the original run.

### Continue a retained Land closeout

If Land settled after committing closeout but delivery did not finish, continue the original Build by TASK ID.
Use Pi’s local commit and publication observations, the original `land.md`, ledger and canonical reports.
Keep the verified commits and checkout. Recheck the exact diff, any active writer and the operator’s request and
limits before acting. If asked to keep an upstream record and renumber an unpublished follow-up, preserve the
upstream record, find the next available ID using the target’s planning rules, update the follow-up and its
references, then refresh and check planning. Record the decision and what changed in the existing handoff.
Do the authorized local work even if publication is uncertain; do not ask again or dispatch an Engineer repair
for administrative reconciliation. Do not classify the collision as a change to the accepted TASK requirements.

Use [the normal acceptance bridge](../../../docs/engineering/LANDING.md#reconcile-an-advancing-base) over the
resulting candidate. Preserve the original reports; use fresh independent Review and applicable QA for substantive
changes. Send a fresh Land attempt only for the remaining authorized effects, with unchanged repair accounting and
`repair: false`. Reuse a verified remote branch and any exact open PR (including a draft). Report an exact closed or
merged PR without reopening or replacing it. If the branch, PR history or local identity cannot be verified, name
the specific held effect and continue unrelated work. Follow the [Land continuation](../land/SKILL.md#continue-a-retained-closeout)
for publication and eligible cleanup; never reset or replay the old attempt.
