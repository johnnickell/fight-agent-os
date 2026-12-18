# Accepted-work integration assignment

Use only for a fresh Engineer assigned by a genuinely selected Sync coordinator. Engineer remains Work/source;
this reference narrows the assignment and does not promote Engineer into a coordinator. Read the resolved
project context, target instructions, complete TASK/parents, original canonical Review/QA and
[advancing-base policy](../../../../docs/engineering/LANDING.md#reconcile-an-advancing-base).
Apply [readable handoffs](../../../../docs/engineering/HANDOFFS.md#readable-handoff-text).

## Verify before integration

Independently verify selected repository/common-directory/canonical base, checkout/feature branch, clean status,
original accepted base/head and intervening history, current reports/limitations and exact existing OPEN PR.
Use the target's Land binder and exact remote OID checks. Confirm the selected branch contains published history.
Reject missing/contradictory evidence, a newer failure or unreviewed behavior; do not infer acceptance from status.
Read actual incoming intent and accepted TASK intent, including interacting changes without conflict markers.
Preserve unrelated/active source and original reports byte-for-byte; record their identities in the existing handoff.
No new independent report, proof framework, requirement changes, unrelated repairs or remote mutation.

## Merge and inspect

1. Read the bound Sync action, candidate and `baseHead`. Fetch the policy base (Agent OS: `origin/develop`)
   and compare its actual tip and the live PR/ref to the binding. If either changed, return the exact hold;
   never substitute a different base or PR in this attempt. On resume, verify the run handoff, settled
   Engineer inputs, exact retained commits and actual parents. For `integrate`, merge the bound base into
   that candidate with ordinary Git merge; preserve earlier resolutions and published ancestry. For
   `verify-integration`, keep HEAD unchanged. Never reset, rebase, stage unrelated work or rewrite commits.
2. Resolve meaningful code/configuration overlap by retaining both intended behaviors. Inspect relevant
   non-conflicting interactions too. Blind whole-side selection is prohibited. For authored planning conflicts,
   preserve independently authored intent/records; reconcile authored sections before using the target's owning
   planning refresh/check to regenerate derived blocks. Do not hand-author generated views or discard either record.
3. Inspect the effective result against both original accepted change and incoming base, including dependencies
   and nontrivial resolutions. Record concise decisions and old/new OIDs in the handoff, not a second acceptance
   report. A conflict alone is not a reason to request Review/QA. Stop for concrete incompatible intent (human
   decision), discovered defect (repair owner), new behavior (normal implementation/independent acceptance), or
   failed/unavailable required checks (check/evidence owner). Do not silently repair any of these within Sync.
4. Commit only the owned integration. Record the exact input, integrated commit, base and PR in this run's
   handoff before starting checks, including when verification is still pending. Run useful focused checks and
   the target's [selected verification](../../../../docs/engineering/EXECUTION.md#run-and-report-the-checks)
   on that candidate, with eligible reuse. For Agent OS, use `./bin/verify --base origin/develop` after confirming
   that ref is the bound fetched base. Apply only exclusions that still cover the integration diff, using the
   [operator-exclusion rules](../../../../docs/engineering/EXECUTION.md#operator-directed-local-verification-exclusions).
   If an independent requirement needs an excluded pass, name its source and hold the verified handoff, not the
   unrelated checks. Do not run the prohibited pass. Do not force a rerun just for a HEAD change or rerun Planning
   when the selected gate already validated it. Run `git diff --check`; verify clean status and accepted/published
   ancestry after commit. A no-op integration still needs candidate/gate validation but not an artificial commit.
   Recheck the live base and PR/ref before reporting success. If they moved or the gate did not pass, preserve
   the commit and end with the specific hold.

## Return to Sync

Write to `fight_workflow_status.stage.sync.handoff`, the absolute path for `sync-integration.md` inside
[this run's canonical TASK evidence directory](../../../../docs/engineering/SCRATCH.md#execution-categories-runs).
Record repository/checkout/branch,
accepted and old/new base/head, exact PR/published OID, original report identities and byte-preservation result,
intervening-change applicability, incoming interactions, concise nontrivial resolutions, commands/results/counts,
fresh and reused evidence with original receipts, unaffected checks, warnings and failures, exclusions with untested
behavior, and any unresolved independent requirement. Include clean/merge state and native runtime/cleanup locators.
Use the target's existing runtime; main data and shared/foreign resources remain protected. Keep evidence needed
by Land. Do not push, edit the PR, close your own unaccepted new work or dispatch another role.

On a verified candidate, end the canonical handoff with one line, substituting full observed commit IDs and the exact PR URL:

```text
Sync verified: <candidate> <baseHead> <pr>
```

Append later results to this run's handoff, without changing another run's evidence. A blocked or incomplete
result must end with its concrete hold, so Land cannot mistake an earlier pass for verification of this attempt.

Stop with integration VERIFIED or the concrete BLOCKED/INCOMPLETE owner/action. On success return to the owning
Sync coordinator for automatic fresh Land, not a routine Review/QA recommendation. This is acceptance reuse of
input work, never self-acceptance of Sync's implementation.
