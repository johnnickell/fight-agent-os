---
name: sync
description: Integrate current origin/develop into one independently accepted TASK and automatically refresh its existing open PR through fresh Engineer and Land roles.
disable-model-invocation: true
---

# Sync

Act as local coordinator, never implementer or independent acceptor. This is accepted-work integration, not
Build's new-implementation sequence. Read [project context](../../../docs/engineering/PROJECT_CONTEXT.md), the
target instructions, complete TASK/accepted parents, canonical Review/QA and
[advancing-base policy](../../../docs/engineering/LANDING.md#reconcile-an-advancing-base).
Follow the [native workflow rule](../../../harness/pi/WORKFLOW_RULE.md).

## Admit one accepted subject

`/skill:sync TASK-NNNNN [--checkout /absolute/selected/checkout]` selects exactly one TASK. No TICKET expansion,
new PR, approval, PR merge, rebase, force-push, release, deployment or other-TASK sweep. Explicit operator invocation
authorizes bounded integration/commit/checks, automatic Land, non-force update of the same PR and ordinary
eligible cleanup, subject to narrower instructions. An explicit checkout must already be registered. Omit
`--checkout` to let Sync select or recreate an isolated worktree and continue the same run.

1. Resolve the requested TASK and checkout. If no checkout was named, use the isolated-worktree procedure
   below. Pass the resolved target and exact PR facts to the SDK stages using `sync`. Saved workflow status
   does not choose the stage route. A missing Sync capability affects only delegation, not independent local
   work; do not update settings or the active installation to obtain it.
2. Verify the invoking repository's origin, Git common directory and canonical base checkout.
   Read the original Build ledger, settled Land outcome and Work/Land handoffs before selecting effects.
   The harness checks the original Pi session and saved outcomes for the Build that published this PR.
   Keep the verified repairs used and effective approved total, including recorded increases. Do not infer
   either count from the TASK, copy a different run's budget or reset an exhausted Build. A completed TASK
   or PR URL does not prove current acceptance or hosting state.
3. Bind the exact existing PR using Land's [target binder](../../../docs/engineering/LANDING.md#bind-the-publication-target)
   from the canonical checkout with actual origin, accepted base policy, PR URL and feature branch. Require
   OPEN, correct TASK/title, repository/base/head identity and exact remote OID. No silent retargeting or
   replacement of an ended PR. Fetch the exact bound head if its commit is missing locally and verify the
   fetched OID against the live PR before inspecting acceptance. Leave local feature branches untouched.
4. Require canonical independent Review ACCEPT and applicable QA PASS or criterion-specific justified N/A.
   Match TASK/branch/reviewed base/head, independence, coverage, findings and limitations. Inspect intervening
   commits and prior integration/administrative bridges against their actual subjects. A newer failure,
   incomplete required scenario, missing evidence or unreviewed intervening behavior blocks the fast path;
   never select an older pass. Preserve original report bytes and provenance, including reports in a different
   canonical base checkout. Record their original identities in the existing ledger; do not rewrite them.

## Resolve and prepare the checkout

Check the existing Build/Sync run for active consumers and acquire the shared subject lock before creating
or preparing a checkout. Validate the selected checkout against the bound Git common directory, PR head
branch, clean status and current OIDs. Preserve unrelated changes. Local history must contain the published
head. Unexplained local commits, divergence or an unsafe checkout hold integration.

- With an explicit path, use only that checkout after validation.
- Otherwise reuse the registered isolated checkout for the bound PR branch if it qualifies. Prefer the
  recorded Sync checkout on retry, or the previous Build checkout when its ledger and registration agree.
  If Land removed the source and there is no pinned Sync recreation, allocate an isolated checkout on the
  same PR branch using the target's [current layout](../../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support).
  On older targets retain the prior qualified location when their tooling calls for it.
  Use the target's native Git worktree workflow; selection does not grant source disposal authority. If the local
  branch is missing, create the same feature branch at the verified published OID. If the local branch
  exists, verify it and preserve its ref. Hold if the branch is checked out in main, the intended path is
  occupied, or ownership is unclear. Never reset a ref
  or switch main to the feature branch to recover a checkout.

Verify the resulting Git registration, branch, clean status and head before dispatch. Record the actual
checkout and ownership in the existing ledger. Select verification on the complete integration change before
runtime setup. For an exclusively planning change, use offline planning and whitespace checks without
preparing an application. For other cases follow the target's selected prerequisites and guarded cleanup.
Preserve the original Build ledger and independent reports.

## Delegate integration, then delivery

Reuse [Build's model pinning rules](../build/SKILL.md#pin-models-then-launch-fresh-roles) and the
[shared SDK stage tool](../../../harness/pi/SUBAGENTS.md#all-role-build-default) for both roles. Keep the
original role pins, repair allowance and usage. Set `repair: false` for every Sync stage. A missing tool or
unsupported installed engine holds dispatch. Inspect the original attempt before considering a replacement.

Use the SAME canonical `.runs/build/<TASK-ID>/active` exclusive lock and private
`.runs/build/<TASK-ID>/<run>/` ledger/context convention as Build, recording workflow `sync`. Check current
ownership before acquiring/resuming. Keep task execution scratch in the matching canonical
`.runs/tasks/<TASK-ID>/runs/<run>/`. Give both stages the same run context; a retry creates a new attempt inside
that run, not a new run or task-wide handoff.

1. Use `fight_build_stage` with `role: engineer` owning [Work](../work/SKILL.md), with the absolute
   [integration assignment](references/integration.md), resolved context and intake evidence. The assignment
   permits only accepted-work integration, not repairs/new behavior. Pass original acceptance/report locations,
   PR identity/published OID, current base/head, any retained merge and its original attempt/handoff, and
   gate/runtime facts. Never reset to the published head to recover an integration.
   Do not copy private worker dialogue into another request.
2. Observe the original SDK attempt through settlement. Inspect admission, execution status, actual model/thinking, clean
   committed candidate, original reports, integration decisions, focused results, normal gate's original receipt
   and warnings. Exit zero is not success. Stop on incompatible intent, discovered defect, new behavior or failed/
   unavailable required verification. Name the concrete decision/repair/evidence owner; do not launch Review/QA
   merely for code overlap or automatically repair a defect. New implementation retains normal independent acceptance.
3. On successful integration and verification, use the same tool to launch a fresh `role: land` owning
   [Land](../land/SKILL.md), with the same context, original reports, exact existing PR and integration handoff.
   No second manual invocation/approval prompt and no routine Review/QA child. Land validates the integration-only
   scope/evidence under its normal policy, not another full semantic review. It updates only that existing OPEN PR
   by non-force push of the verified candidate. Recheck the live base and PR/ref immediately before the push;
   if either changed, stop and return the observed state to Sync without merging or publishing a different
   candidate. Verify actual publication and ready state, report pending merge checks, and apply eligible closeout
   and cleanup. Missing or changed identity holds the affected effect.
4. Inspect actual publication and cleanup postconditions. Reuse the target's
   [resource procedure](../../../docs/engineering/RESOURCE_LIFECYCLE.md), protecting main data, foreign/shared
   services, unique source and active consumers. If Land's own cwd holds source, observe its exit and continue
   from the safe canonical checkout through [automatic cleanup continuation](../../../docs/engineering/LANDING.md#automatic-cleanup-continuation),
   using the existing fresh cleanup-only Land route if needed. Never confuse protected source with permission
   to suppress independent Docker teardown.

## SDK request and recovery

Pass the same TASK, registered checkout, canonical base, branch, current candidate, context, record, fresh
attempt with `request.md`, original pinned model/thinking, repair counts and timeout as for Build.
Include `sync: { pr, baseBranch, baseHead, publishedHead }` from intake. Keep the original published head
through retries. Supply the exact PR URL, policy base name and fetched **live** base commit. A forward advance
changes `baseHead`, not the base branch, starting PR head or run. Check the saved attempt, existing handoff,
actual merge parents and effective diff of each retained integration. For older receipts that record only the
input, the handoff can identify the exact local merge and base even if verification had not finished. Do not
edit old receipts to fill the gap. A rewritten base, unexplained commit, competing remote head or unsettled
attempt holds dispatch; reconcile the concrete mismatch without replaying effects.

Reconcile any [local verification decision](../../../harness/pi/SUBAGENTS.md#local-verification-decisions)
from the original Build against this exact PR and candidate. Carry it to Engineer and Land while it still
applies. Recheck the actual integration diff before using it on a new head; record the result in the existing
Sync ledger and handoff. Do not treat an exclusion as integration evidence or overwrite earlier acceptance.

Inspect `fight_workflow_status.stage.sync` in the worker. Its action binds the assignment:

- `integrate` merges the new base into the assigned head. If a clean unpublished merge is retained, start
  from that merge and preserve its resolutions.
- `verify-integration` resumes verification of an existing unpublished integration. Verify its recorded provenance,
  actual diff and both parents before running the gate. Preserve its commit.
- `update-pr` permits Land to update only the admitted PR after the Engineer's verified candidate handoff.
- `verify-published` means the remote already contains this candidate. Verify it and perform remaining authorized
  metadata or cleanup only. A push whose result was lost must not be sent a second time.

Read the exact SDK outcome and handoff before advancing. Keep the exclusive TASK lock until worker settlement.
For a stale Land hold after verified cleanup, follow the
[original host exit and ledger recovery procedure](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery).
An unknown worker lifetime holds replacement. An old refusal with only `request.md` and no dispatch lock
or worker evidence did not start a worker. Recheck the counts and PR against the original Build, then use a
fresh attempt in the same Sync run. Resuming after a settled attempt uses the original ledger, reports,
candidate and repair counts. Read the integration handoff at the bound `stage.sync.handoff`
path. The installed Harness can read an older task-wide handoff only for a matching settled old Engineer attempt;
missing or unverified evidence needs Engineer verification before Land. Never populate the old path for a new run.

## Reconcile and finish

After interruption, timeout or partial publication inspect the original attempt's SDK outcome, worker lifetime and session,
Git/merge/commit, exact remote/PR and native resource state before another launch. Uncertain liveness holds
redispatch. If the PR is unchanged and the base moved again, return to Engineer from the latest proven
candidate in the same run. A handoff for an older base cannot authorize a push. If the PR already contains
that exact verified candidate, finish only missing metadata or cleanup; do not push again, even if the base
moved after publication. If no effects remain, stop without a new worker. A failed merge may remain
uncommitted; record its exact state and owner, never discard source automatically. An ended PR routes to its
existing Land recovery/maintainer decision, never replacement. Retain needed evidence until its consumers finish.

Record a readable handoff under [handoff rules](../../../docs/engineering/HANDOFFS.md): actual branch, old/new
base/head, preserved report identities, role attempts, concise resolutions, fresh/reused gate receipt provenance,
warnings/incomplete checks, exact PR/publication state and removed/remaining resource counts with finite holds.
Retire eligible owned scratch only after durable TASK/PR outcomes and child exit; release only your own lock.
Success ends `Next:` with the actual human PR review/merge URL. Otherwise name the exact remaining owner/action.
Stop after this subject. Do not claim independent acceptance, publication or cleanup from walkthroughs or simulations.
