---
name: sync
description: Reconcile accepted work with a newer base and update its existing pull request.
---

# Sync

Read the target’s delivery rules. Match the TASK, checkout, accepted commit, PR, head branch,
remote ref and requested base. Preserve local work and any unfinished integration. Reuse the
bound worktree or restore the same branch in isolation. Resolve unexpected divergence first.

Follow the target’s [base integration procedure](../../docs/engineering/LANDING.md#reconcile-an-advancing-base)
where adopted. Incorporate the current base without rewriting published history. Check the actual
result against the accepted change. Keep applicable evidence for mechanical integration.
Return behavior changes to [Work](../work/SKILL.md) for independent Review and QA.

Run the selected checks. Recheck both refs and the PR before authorized [publication](../land/SKILL.md).
If the base advanced, reconcile the retained result. Update only the same PR. Leave merging to its owner.
