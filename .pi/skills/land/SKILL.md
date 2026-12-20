---
name: land
description: Publish planning decisions, cancellations, documentation or accepted implementation as a ready PR. Resume an ended handoff or finish eligible cleanup.
---

# Land

Apply the [native workflow rule](../../../harness/pi/WORKFLOW_RULE.md). Use the bound assignment or resolve
[target context](../../../docs/engineering/PROJECT_CONTEXT.md#execution-and-substantive-planning-context) for standalone
Land. Check the [request and limits](../../../docs/engineering/HANDOFFS.md#carry-the-delivery-request) for this exact
repository, checkout, subject and PR target branch. A recommendation or role label grants nothing. An authorized
ready PR needs no repeat approval. Never approve or merge it yourself.

1. **Choose the route.** A cleanup-only request/assignment starts at [cleanup intake](../../../docs/engineering/LANDING.md#cleanup-only-intake),
   never publication. An explicit ended-handoff resume uses [ended-handoff recovery](../../../docs/engineering/LANDING.md#resume-an-ended-delivery-handoff).
   For authorized planning, cancellation or documentation publication use [the writing route](../../../docs/engineering/LANDING.md#publish-planning-and-documentation),
   then steps 4–5 as applicable; do not run implementation closeout. A Build retained-closeout assignment uses
   [the retained route](#continue-a-retained-closeout). For ordinary implementation publication follow
   [implementation intake](../../../docs/engineering/LANDING.md#intake-and-authority), checking current independent Review
   and [applicable QA](../../../docs/engineering/LANDING.md#qa-report-intake-and-publication). Route missing evidence to its owner.
2. **Bind the subject.** Use [the target binder](../../../docs/engineering/LANDING.md#bind-the-publication-target)
   and exact live ref/PR checks. Preview the [owned cleanup inventory](../../../docs/engineering/LANDING.md#inventory-and-preserve).
   If the base moved, apply [advancing-base policy](../../../docs/engineering/LANDING.md#reconcile-an-advancing-base).
   Sync requires the bound action, original reports, integration handoff and same existing OPEN PR. A verification-only
   Sync action never pushes. If required new checks are prohibited, name and hold the affected effect.
3. **Close out and publish.** Follow [Verify and publish](../../../docs/engineering/LANDING.md#verify-and-publish)
   for accepted closeout, selected checks, PR metadata and final identity. Respect no push. Reconcile any
   uncertain write before retrying and finish only missing effects. Use the exact draft when required proof is
   pending on the final head; report merge-only checks separately. For Build Land marking a draft ready, record
   [the actual attempt](#record-the-build-readiness-attempt) before cleanup. For required artifacts only, follow
   [diagram](../../../docs/engineering/LANDING.md#architecture-diagrams-in-pr-descriptions) or
   [capture publication](../../../docs/engineering/LANDING.md#visual-evidence). Do not turn optional previews into gates.
4. **Retire and inspect.** Use [guarded cleanup](../../../docs/engineering/LANDING.md#cleanup-and-handoff), Docker
   before source and config. When applicable follow [scoped ingress retirement](../../../docs/engineering/LOCAL_INGRESS.md#scoped-task-preparation-and-retirement)
   for owned routes/leaves and privilege. Source-only holds do not block eligible Docker teardown. If this
   worker consumes source, record what remains for [coordinator continuation](../../../docs/engineering/LANDING.md#automatic-cleanup-continuation)
   after actual exit. Do not replay publication for cleanup or start another TASK.
5. **Hand off.** Record exact publication, separate removed/retained/held/failed resources, checks and warnings
   under [verified postconditions](../../../docs/engineering/LANDING.md#verify-results-and-resume). Use the assigned
   `.runs/tasks/<TASK-ID>/runs/<run>/land.md` (unique run for new standalone Land; `.runs/handoffs/<scope>/` for
   cross-task work). Keep the original handoff on resume. Use [readable handoffs](../../../docs/engineering/HANDOFFS.md#readable-handoff-text)
   and end `Next:` with the human PR URL or remaining owner/action, not merge of an ended PR.

## Record the Build readiness attempt

When Build admitted Land on a draft, use `land.md` in the assigned canonical TASK run. Immediately after
actually invoking the readiness write, record one `Readiness: ` line with a single JSON object. Do this before
cleanup, even if the write's response is lost; preserve the other handoff evidence. Use the exact absolute
`attempt` from the trusted stage binding, the canonical `pr` URL, `baseBranch`, full final `head`, and
`"action":"mark-ready-attempted"`. For `hosted`, record `status: "passed"` and `runs`, listing each required
run's GitHub Actions run `url` and full actually tested `head`. In the handoff prose, cite the tested checkout,
event and required jobs. If the target does not require hosted proof before readiness, instead record
`hosted` with `status: "not-required"` and a `policy` string citing the target rule. Merge-only checks are not
proof for readiness. Never write this line for a planned or skipped action, pending or failed required proof,
or a forge flag that changed without this Land action. Replace a stale `Readiness: ` line, not prior verdicts.

Build matches this handoff to the settled attempt and verifies the live result separately. If the original
handoff was unreadable, inspect the original action and applicable exact-head proof without changing the PR or
using a new Land attempt. Restore only the original evidence to the same `land.md`; do not reconstruct it from a
ready flag or a later green check, or replace proof already saved in the SDK outcome. Build rechecks the same run
on `/skill:build TASK-NNNNN` or stage admission. Keep delivery and cleanup on hold until verified.
## Continue a retained closeout

Use this route when Build assigns the unfinished delivery of a settled Land attempt in its original checkout.
If Build assigns only readiness after a previously ready PR became a draft, keep the exact head, branch and PR.
Recheck them and the original destination, then make that same PR ready if still needed and authorized. Verify
ready status and matching PR and origin heads before finishing any eligible unfinished cleanup. Do not integrate,
commit, push or create a PR for this assignment. If a prerequisite changed, report the affected step to Build.

For other unfinished closeout work, read the saved request, handoff and independent reports. Compare the exact input, retained output and current
candidate; apply the normal [advancing-base rules](../../../docs/engineering/LANDING.md#reconcile-an-advancing-base)
and verify any extra commits against the operator’s decision. Keep acceptance for administrative-only changes
when the evidence still applies. If substantive changes lack independent acceptance, return the gap to Build
without publishing. Recheck live origin refs and exact PR history immediately before the affected operation:

- No branch or PR: push and open only if still authorized and both are verified absent.
- Exact branch, no PR: reuse the branch. Push only a missing descendant by non-force push, then open one PR.
- Exact open PR: update it only as needed, make it ready if required and verify the final head and state. Reuse
  completed effects, including PR-linked TASK metadata and previously verified cleanup.
- Closed, merged, competing or unverified PR or branch: do not republish or change the PR. Record the exact
  disposition and continue only independent effects, including eligible cleanup under the ordinary rules.

If work stops after committing locally, record ``- Local closeout: `<full commit ID>` `` in the original
canonical `land.md`. Record the checkout, base, acceptance bridge, current publication facts and remaining
operations there too. Update the same handoff on continuation; never rewrite the settled SDK receipt.
