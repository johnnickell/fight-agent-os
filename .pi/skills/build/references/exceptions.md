# Build exceptions

Use the matching section in the original Build. The [native recovery rules](../../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery)
verify run custody; they do not confer new authority. An unrelated request does not reset the original run.

## Apply an operator’s local verification exclusions

Match the operator's actual words to the exact TASK and local passes under [Execution](../../../../docs/engineering/EXECUTION.md#operator-directed-local-verification-exclusions).
A setup failure, quotation or worker suggestion is not a decision. Use the [original ledger and reassessment procedure](../../../../harness/pi/SUBAGENTS.md#local-verification-decisions)
for a new decision, withdrawal or changed candidate. Keep the remaining obligations, confirmed findings and untested
behavior visible. Land discloses the exclusions; local decisions do not exclude QA scenarios or settle publication.

## Adopt an approved commit without changing TASK scope

Before Land, match every change from the last settled Engineer candidate to the clean proposed commit against
existing TASK scope and the operator's current approval. Inspect the whole diff, including modes and instructions.
Inspection and status requests are read-only. If the approval does not cover the entire commit, name the gap; never
adopt part of it. For a fully approved diff, use `fight_build_adopt_candidate` with the TASK, exact HEAD, paths whose
complete changes are approved and why they fit. Follow [the original-run adoption procedure](../../../../harness/pi/SUBAGENTS.md#adopt-a-commit-in-the-original-build)
for refusal, applicable prior local decisions and fresh paired Review. Do not reset Git, edit receipts, debit a repair,
reuse old acceptance or infer publication authority from adoption.

## Adopt an approved TASK scope change

A [Spec challenge](../../../../docs/engineering/REVIEW.md#challenge-acceptance-criteria) does not suspend the current
requirement or justify a repair debit. Resolve clarification within scope; refer a real change to the operator and
continue independent effects. Once the operator approves and the scope edit is committed, compare the full diff
with the actual decision. Follow [the original Scope decision and reassessment procedure](../../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery).
Keep tests still unperformed, earlier findings and separate limits in the next assignment; carry only still-applicable
verification exclusions. A substantive source change or unfinished Land effect is not a TASK scope edit.

## Revise an open PR

First decide if the operator asked for a change or a read-only explanation, proposal or status. For an edit, bind
the exact TASK and PR and call `fight_build_revise` with its URL, verbatim request and prior limits. `--revise`
selects a local edit, not publication. Use `retainedOnly` when work is limited to retained source; do not request
restoration against an explicit restriction. Pi shows the full request, PR and restoration/reuse decision before
claiming the original Build. A declined choice changes nothing; confirmation does not withdraw any limit.

Use [run recovery](../../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery) for verified restoration,
pending edits, a hosted lookup outage, old report backup and original pins/counts. Keep the same branch and PR.
Start on the verified published head, not old Land input, with fresh Engineer and no debit for the requested edit.
Dispatch Land only if revision publication is separately authorized. Require fresh independent acceptance/applicable QA
and any required hosted proof for the revision. If an edit is refused before binding, recover the original run;
never reset the branch, fall back to main or replay Land.

For a verified merged PR, the TASK-only Build command checks current upstream approval; `done` is report-only.
Follow the [merged replacement checks](../../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery) only for an
approved reopened TASK. Use Pi's replacement target and preserve the old PR, report bytes and counts. Honor checkout
and no-new-PR limits. This differs from an open-PR revision and from a request to simplify completed work.

## Simplify a completed change

Only a new [simplify request](../../simplify/SKILL.md) starts optional cleanup. Follow its existing authority
and [original publication recovery](../../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery). Record the exact
request and separate limits in the owning ledger. If Pi offers `fight_continue_simplify`, compare the **whole** flagged
request row to the original decision. Use it in that turn only if the row is a restatement with no extra restriction;
never edit the old decision, bypass the hold or infer a session transfer. A verified merge does not claim the old Build.

- **Unpublished:** reuse the clean settled candidate and original branch/run; fresh Engineer, `repair: false`.
- **Open PR:** use the same-PR revision custody rules above. The cleanup request permits ordinary isolated restoration
  unless restricted; use the verified published head, not Land's old input.
- **Merged:** verify exact merge provenance, including squash merges, and current target base. Compare the landed
  delta to current source first. If cleanup survives, prepare one linked, approved follow-up in a new isolated
  checkout from the verified base. Check live and archived TASK IDs and competing work. Do not reopen the old TASK,
  reuse its branch, replace the PR or change main. Prepare the follow-up ledger directly; Engineer commits its record
  with the actual cleanup, not as a planning-only PR.
- **Branch/range without Build:** verify ownership and resolve dirty work; match any published subject above. Prepare
  a linked record in the isolated layout if confirmed local work needs one.

Resume existing effects before allocating anything. If Engineer settles unchanged and clean, stop without assessment
or publication and retire only eligible disposable source or unused owned draft material made for this request.
Reconcile uncertain/dirty results instead of replaying. A changed candidate needs fresh independent acceptance and
applicable QA; honor no push and other existing limits. Only confirmed acceptance defects use repair accounting.

## Reconcile unverified readiness

If Land stopped on an exact draft, continue the same Build by TASK ID. An unexplained ready flag holds
publication and cleanup. Inspect the original attempt, live PR/ref, verified closeout and
[bound `land.md` readiness evidence](../../land/SKILL.md#record-the-build-readiness-attempt). Do not infer the
attempt from the flag or replay it. If the original settled subject, live ref/PR and retained clean checkout
still match, continue authorized independent local assessment under normal rules without changing source,
closeout, PR or cleanup. If the checkout is gone, report the hold without recreating it.

## Handle a safeguard hold

Stop the affected activity and record the diagnostic and any partial effects. If the operator withdraws that
activity, reconcile the actual TASK and record the decision. Carry it into the remaining assignments, including
manual checks. Name what remains unverifiable and keep independent work moving under normal admission. If refusal
persists, report the diagnostic; request provider or administrator clearance only when the governing rule requires it.
