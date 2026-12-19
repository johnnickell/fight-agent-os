---
name: land
description: Publish planning decisions, cancellations, documentation or accepted implementation as a ready PR. Resume an ended handoff or finish eligible cleanup.
---

# Land

Resolve [project context](../../../docs/engineering/PROJECT_CONTEXT.md), target rules and
[landing standards](../../../docs/engineering/LANDING.md). Follow the
[native workflow rule](../../../harness/pi/WORKFLOW_RULE.md). Land acts on the requested subject, not the last
selected TASK. Check the [carried request and its limits](../../../docs/engineering/HANDOFFS.md#carry-the-delivery-request)
against the exact repository, subject, checkout and PR target branch. A ready PR already requested for that
subject needs no second permission prompt once independent acceptance and delivery checks are satisfied.
A recommendation or copied handoff alone does not authorize publication. If an earlier publication is uncertain,
verify it before retrying; independent planning edits, local reconciliation and authorized delivery for other
subjects may continue.

1. **Choose the route.** Explicit `cleanup-only` or a cleanup-only SDK assignment enters
   [cleanup intake](../../../docs/engineering/LANDING.md#cleanup-only-intake), never publication. For the SDK assignment,
   recheck the bound ready PR and head and finish only cleanup already authorized by the original request. An ended PR
   enters [ended-handoff recovery](../../../docs/engineering/LANDING.md#resume-an-ended-delivery-handoff).
   For interactive publication of planning or documentation, including cancellation, follow
   [Publish planning and documentation](../../../docs/engineering/LANDING.md#publish-planning-and-documentation),
   without application preparation for a planning-only selection. Then continue at step 4 for applicable owned
   resources and step 5 for the handoff. A Build or Sync worker
   stays bound to its assigned implementation. For implementation publication, check current independent Review and applicable QA
   PASS/criterion-specific N/A against the [current deliverable](../../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable).
   Do not turn future live checks in a plan into delivery conditions for the edit, or count a walkthrough as live proof.
   A current FAIL/INCOMPLETE cannot be replaced by an older pass. Route required gaps to the agent who can resolve
   them; neither an advisory suggestion nor a voluntary operator preview is a delivery condition. For a PASS
   with [authorized QA exclusions](../../../docs/engineering/QA.md#operator-directed-scenario-exclusions),
   carry the excluded scenarios and untested behavior into the delivery handoff and PR verification summary.
2. **Bind the subject.** Verify target origin/live default/policy/base, exact checkout/ref/OIDs, canonical reports,
   independence and actual live PR. An advancing base follows the standards' behavior-preserving integration
   boundary, including code conflicts without routine Review/QA. A Sync assignment also requires its original
   reports, integration handoff and same existing OPEN PR; no replacement PR. Stop for concrete incompatible
   intent, defects, new behavior or failed verification. A scenario exclusion alone does not prohibit Land
   from running applicable integration checks. Honor any separate instruction to perform no additional
   testing: if integration requires a fresh check that the instruction prohibits and qualified evidence
   cannot cover it, name the check and why it is required, and hold publication. Never rewrite acceptance or
   published history.
3. **Close out and publish only when authorized.** Reconcile applicable current TASK/parent/docs/handoffs;
   generated Board changes only here unless separate authored planning is approved. Apply the
   [authored routing boundary](../../../planning/CONVENTIONS.md#authored-routing-boundary): update/remove existing
   relevant actions, never append per-TASK assessment/acceptance/delivery checkpoints or move them to Roadmap/README.
   Preserve proof in the owning TASK/reports and delivery receipt/PR. No authored Board entry is required for acceptance
   or publication. Refresh/check planning,
   inspect exact administrative diff and whitespace. [Reuse qualified gate evidence](../../../docs/engineering/EXECUTION.md#gate-evidence-reuse)
   rather than repeating it for metadata. Use the target's
   [verification command](../../../docs/engineering/EXECUTION.md#verification-and-evidence) and distinguish
   fresh, reused, unaffected, failed and excluded checks. Carry any [operator-directed local verification exclusion](../../../docs/engineering/EXECUTION.md#operator-directed-local-verification-exclusions)
   over an applicable integration only after checking its diff. Do not rerun excluded passes. In the PR
   verification section name each pass “excluded by operator” and state what remained untested. Keep QA
   scenario exclusions and hosted checks separate. Genuinely new implementation
   needs renewed verification/independence; integration-only changes follow advancing-base policy. Commit only
   owned files, non-force push, create/update the exact PR using its template and `TASK-NNNNN — <title>`. Verify
   current base/head/remote OID and audience-accessible applicable captures. Once local verification, independent
   acceptance and applicable QA pass, mark the TASK `done`, refresh planning and publish a non-draft PR.
   Reuse the exact subject draft if one exists. If target policy requires hosted proof before readiness, verify the
   scoped run on Land's own final head, not just the implementation head; keep that PR in draft while required
   proof is pending, failed or unverified. Verify live identity again before marking the same PR ready once.
   When bound to Build on a draft, [record the actual readiness attempt](#record-the-build-readiness-attempt)
   in the existing Land handoff before cleanup. On interruption inspect the existing remote ref, PR and run, and finish only missing effects. If the exact
   closeout is already pushed, use the original implementation's acceptance evidence and the verified
   administrative delta. Do not recreate closeout or ask for fresh Review just to finish readiness. If required
   checks reveal an in-scope defect, keep the same PR in draft while Work repairs it. If QA needs a hosted run
   on the repair, Build can assign [the draft update to Work](../work/SKILL.md#supply-a-publication-prerequisite)
   after fresh independent Review. Land verifies that Review and applicable QA before finishing delivery.
   Verify required hosted proof on the final head before readiness. Report merge-only checks and complete
   eligible cleanup. Verify final published
   diagrams under [PR diagram guidance](../../../docs/engineering/LANDING.md#architecture-diagrams-in-pr-descriptions),
   including the rendered Mermaid body and linked source when present. Follow the standards'
   upload/partial-publication recovery and the [native attachment method](#github-native-artifact-attachments) below;
   missing required proof keeps delivery incomplete. No approval or merge.
4. **Retire and inspect.** Follow the target's [layout and teardown contract](../../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support)
   for the exact owned checkout and runtime, not the current allocation default. Agent OS uses its
   [resource procedure](../../../docs/engineering/RESOURCE_LIFECYCLE.md).
   Routine owned cleanup is already authorized. Invoke `bin/down --worktree SELECTOR` FIRST: task DB/storage
   is disposable; native Compose/Docker metadata governs teardown without worker/PID/receipt gates. Preserve
   main data and foreign/shared projects. Follow [scoped ingress retirement](../../../docs/engineering/LOCAL_INGRESS.md#scoped-task-preparation-and-retirement):
   verify the selected gateway/route is gone, then use supported tools/existing privilege to remove only its
   owned front-door blocks, full-test and gracefully reload before exact leaf removal. Preserve peer blocks,
   referenced material and shared supplier services/network/trust; no restart or blanket human-only cleanup.
   Explicit macOS authorization may use the runbook's native administrator dialog for an exact digest/master-
   bound test/HUP command; credentials stay in the OS dialog, with no persistent permissions or restart.
   `sudo -n` denial alone does not establish unavailability. Respect cancellation and reconcile partial effects.
   If full-test/reload privilege is genuinely unavailable, report exact names/include/digest and retain their leaves;
   that hold does not block independent Docker/source effects. Any required recovery setup uses the same
   runbook's explicit exact-name preparation, never silent infrastructure enrollment.
   For an eligible delivered feature worktree, follow the [guarded finish procedure](../../../docs/engineering/RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task).
   For an enrolled worktree, retire the exact binding after down while still registered and run the actual
   `bin/runtime finish` inside `with-retirement`: use `registered` for source removal or `removed` to resume
   saved-state cleanup. If proof is unavailable, stale or foreign, keep the affected source and registration
   or saved state; independently eligible Docker and ingress cleanup may continue.
   Guarded finish qualifies and removes the four disposable dependency installs
   by directory; do not delete them separately or recreate a reference install. Report any hold and verified
   partial effects. The shared guarded remover qualifies source, ref, other private data, consumers and filesystem
   protections before Worktrunk removal. It rechecks effective
   canonical/target hooks and uses per-invocation noninteractive consent only for absent hooks or the exact
   reviewed repository down hook. Do not ask the user for that routine cleanup; unknown/user/changed hooks
   refuse source removal without blocking Docker teardown. Never persist approvals, bypass hooks, force, prune,
   strip protections or stop a shared VM. An exact structured `retained_unmerged` outcome with absent source/
   registration/runtime, unchanged ref and no registered owner permits generated config retirement. Report
   the local ref intentionally retained pending integration separately; do not call eligible closeout failed,
   claim all refs deleted, retain secrets until merge or retry unchanged cleanup. Unknown/raced/checked-out/
   failed outcomes remain holds. After config retirement, repeats use only the original absolute path, never
   branch-based redirection or fabricated publication.
   No mandatory source copies or permanent local archive. Keep active-role evidence until outcomes reach TASK/PR.
   If this worker consumes source, hand the exact remaining effects to its owning coordinator, which follows
   [automatic cleanup continuation](../../../docs/engineering/LANDING.md#automatic-cleanup-continuation)
   after actual exit. A `stage-target-changed` refusal of a relocated worker is not itself a source hold:
   use the already-authorized coordinator cleanup path when available, without changing stage identity or
   requesting another cleanup prompt. That source hold cannot block explicit Docker teardown.
   No second cleanup helper or resource ledger.
5. **Report and stop.** Write TASK delivery and cleanup evidence under the assigned canonical
   `.runs/tasks/<TASK-ID>/runs/<run>/`, not a separate Land tree. On retry follow the exact receipt from the
   original handoff or ledger; do not move old evidence or derive a disposal target from a receipt path.
   For standalone Land, allocate a unique run only for a new TASK handoff; cross-task handoffs belong under
   `.runs/handoffs/<scope>/`. Return actual publication state separately from removed/absent/held/failed resource counts,
   exact remaining identities/reasons, fresh/reused evidence and finite next action. Preserve scoped dependency
   warnings: distinguish temporary minimum-lane advisories from ordinary dependency results using actual evidence;
   neither a disclosure nor cleanup implies an advisory was fixed. Verify postconditions yourself;
   a helper exit, successful PR or technical acceptance is not complete cleanup. No tracked cleanup-result loop,
   persistent delivery queue, routine post-merge maintenance, remote-ref deletion, archive, release or deployment.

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

## GitHub-native artifact attachments

Use this only within explicit evidence-publication authority, after binding the exact repository/PR and checking
capture sanitization, captions and provenance. Prefer **`gh pr edit --attach`** for PR-body evidence; use
**`gh pr comment --attach`** only when a comment is the authorized destination. Inspect the installed
`gh pr edit --help` and `gh pr comment --help` for actual capabilities, not a version-number gate or an assumed
separate `gh upload` command. Do not request browser/manual upload, use gists or commit screenshots to product
source merely because no separate upload command exists. Keep credentials and private images out of logs/publication.

Preserve the current PR body and other contributors' work in a task-owned body file, adding/updating the readable
Before/After table with matching local Markdown image references. Recheck the live body before editing; reconcile
concurrent changes rather than overwrite them. For example, with `pr_url`/`repo` bound to the verified exact PR
and `evidence_dir` the owned sanitized capture directory, preserve the body in `pr-body.md` there and include:

```markdown
| Before | After |
|---|---|
| ![Before: baseline terminal](./before.png) | ![After: reviewed terminal](./after.png) |
```

Use actual filenames and scenario captions, baseline/result commits and any comparison limits. From that directory:

```sh
cd "$evidence_dir"
gh pr edit "$pr_url" --repo "$repo" --body-file ./pr-body.md \
  --attach './before.png#Before: baseline terminal' \
  --attach './after.png#After: reviewed terminal'
```

Repeat `--attach` for multiple files; supported image syntax is `'path#alt text'`. `gh` rewrites matching local
body references to uploaded assets, retaining the reference's alt text; unmatched attachments are appended.
For an authorized comment destination, use `gh pr comment` with the same body-file/reference/attachment method,
not an extra comment alongside a PR-body update.

A nonzero exit is not proof that nothing published: `gh pr edit` can upload some attachments and update the PR
with those successes before exiting nonzero. After any partial/uncertain result, inspect the actual exact PR or
comment body and uploaded URLs first. Retain successful asset URLs/references; retry only proven missing effects,
without duplicate uploads/comments or replacing successful URLs with local paths. If current state is unverified,
hold retries. Before claiming upload unavailable, inspect relevant native help/capabilities and actual authorized
errors; do not blindly update the global CLI or broaden authentication grants. Report the precise capability,
authority or access prerequisite when blocked. Verify the actual rendered body/table and each required asset's
access for the intended PR audience; command success, an uploader-only view or local paths alone is insufficient.
Missing required access keeps delivery incomplete.

Use [readable handoffs](../../../docs/engineering/HANDOFFS.md). Finish with the actual human PR review/merge URL,
cleanup prerequisite, or owning Work/Review/QA route. Never recommend merging an already-ended original PR.
