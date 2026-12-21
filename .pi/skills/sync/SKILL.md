---
name: sync
description: Integrate current origin/develop into one independently accepted TASK and automatically refresh its existing open PR through fresh Engineer and Land roles.
disable-model-invocation: true
---

# Sync

`/skill:sync TASK-NNNNN [--checkout /absolute/registered/checkout]` authorizes one accepted-work integration,
with fresh Work and automatic Land on the same existing PR. Act as coordinator, not implementer or acceptor.
Apply the [native workflow rule](../../../harness/pi/WORKFLOW_RULE.md), [target context](../../../docs/engineering/PROJECT_CONTEXT.md#execution-and-substantive-planning-context)
and [advancing-base policy](../../../docs/engineering/LANDING.md#reconcile-an-advancing-base). Honor narrower
limits. No replacement PR, new behavior, rebase, force-push, approval, merge or another TASK.

## Bind the accepted subject

1. Verify the repository/common directory and canonical base. Read the owning Build ledger, settled Land
   outcome and Work/Land handoffs. Keep original repairs used, effective approved total and role pins.
   A completed TASK or PR link is not acceptance or current publication proof.
2. Use [the target binder](../../../docs/engineering/LANDING.md#bind-the-publication-target) for the exact OPEN
   PR, TASK/title, repository, base/head and live remote OID. Fetch a missing head without changing feature refs;
   verify its OID. Under advancing-base policy qualify original independent Review/applicable QA and intervening
   bridges, not an older pass over a newer failure. Preserve the reports and their actual subjects.
3. Check active consumers. Create the private Sync run and call `fight_sync_checkout` with its context,
   branch and exact `sync` subject below. It uses the original Build's lifecycle; use the checkout it returns.
   Only a `legacy` result calls for the target's [isolated layout](../../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support)
   on the same PR branch. Never use that route after a command fails. Verify registration, clean status,
   matching branch and published ancestry. Hold unexplained commits, divergence, main-owned branch or an
   occupied destination. Never reset an existing ref or switch main to recover a checkout.

## Delegate integration, then delivery

Use the [Build pins](../build/SKILL.md#pin-models-then-launch-fresh-roles) and [SDK dispatch](../../../harness/pi/SUBAGENTS.md#dispatch-one-stage).
Use the same exclusive `.runs/build/<TASK-ID>/active` lock and private ledger/context convention, recording
workflow `sync` and the actual checkout. Use the matching canonical TASK evidence run. No fallback executor,
shared host change or nested dispatch; missing support holds delegation, not independently authorized work.

1. Assign fresh `engineer` with the absolute [integration assignment](references/integration.md) and exact
   PR, original reports, current candidate/base, retained merge/attempt if any, target gate and runtime facts.
2. Read the settled outcome, verified clean commit and bound integration handoff, including actual merge/diff,
   reported checks and original receipts. Exit zero is not proof. Stop for incompatible intent, defects,
   new behavior or missing required verification; name the owner. Do not assign Review/QA merely for code overlap.
3. On success assign fresh `land` with the same PR, evidence and narrower limits. It verifies integration-only
   scope and the live base/ref/PR, completes outstanding authorized effects and verifies publication and cleanup.
   No second approval for an admitted effect and no routine new Review/QA. A changed base/ref/PR holds an
   affected push, not authority to substitute another candidate.
4. Verify publication and use the cleanup result from the [installed project runbook](../../../docs/engineering/PROJECT_ENVIRONMENTS.md#use-from-pi).
   Report actual PR, old/new commits, original verdicts, gate provenance/warnings and separate
   resource outcomes. Use [readable handoffs](../../../docs/engineering/HANDOFFS.md#readable-handoff-text) and
   end `Next:` with the human PR URL or precise remaining owner/action. Release only your own settled lock.

## SDK request and recovery

Use `repair: false` and unchanged counts. Include `sync: { pr, baseBranch, baseHead, publishedHead }` with the
exact URL, policy base name, fetched live base commit and original published head. A forward base advance
changes `baseHead`, not the PR branch, starting published head or run. Carry original local verification
decisions only as [qualified for this candidate](../../../harness/pi/SUBAGENTS.md#local-verification-decisions).

The actual `fight_workflow_status.stage.sync` binding selects the worker action:

- `integrate`: merge the bound base into the assigned head, preserving any qualified retained resolutions.
- `verify-integration`: verify the existing unpublished merge, both parents and its effective diff; keep its commit.
- `update-pr`: Land may update only the admitted PR after the verified Engineer handoff.
- `verify-published`: the remote already has this candidate; verify it and finish only authorized metadata/cleanup.

After interruption read original outcome, worker lifetime, actual Git state, exact PR/ref and native resources
before retrying. Uncertain execution, rewritten base, unexplained commits and conflicting refs hold dependent work.
Verify any retained merge from exact parents and handoff, including legacy input-only receipts. Use
`stage.sync.handoff`; a legacy task-wide handoff is usable only for its matching settled old Engineer attempt.
Missing proof goes to Engineer verification before Land; never edit old receipts or write new handoffs there.

If no worker started, recheck the prerequisite, counts and PR and use a fresh attempt in the same run.
For an old refusal with only `request.md`, verify absence of dispatch lock and worker evidence first. For a stale
Land hold after verified cleanup, use [original host recovery](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery).
If the PR is unchanged but the base moved, return to Engineer from the latest proven candidate. If the exact
candidate is already published, do not push again, even if the base moved later. An ended PR goes to its existing
Land recovery or maintainer; never replace it. Preserve unresolved merge state. If no authorized effects remain,
stop without another worker.
