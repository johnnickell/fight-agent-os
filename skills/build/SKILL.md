---
name: build
description: Coordinate one TASK from its repository to a ready pull request.
---

# Build

Start with the target repository, TASK ID and requested base. Read its instructions and TASK.
Check prerequisites and apply the target's authorization rules. Resolve the registered project slug.
[Adversarial testing](../../docs/engineering/QA.md#scenario-scope) is opt-in.
Carry only the operator-approved objective and limits through assignments, repairs and resume.

1. Check Git, any existing PR and prior results. For a requested edit to an open PR, start with
   [Revise an open PR](#revise-an-open-pr), not ordinary TASK checkout selection. Otherwise resume
   at the first unfinished step. If only cleanup remains, go straight to [Land](../land/SKILL.md).
2. Run `fight-project SLUG worktree TASK-ID` to create or reuse the [isolated checkout](../../docs/engineering/PROJECT_ENVIRONMENTS.md).
   Verify its branch and base, read its instructions and record authorization where required.
3. Delegate implementation to [Work](../work/SKILL.md). Use [Simplify](../simplify/SKILL.md) only on request.
4. Send the commit for independent [Review](../review/SKILL.md), then independent [QA](../qa/SKILL.md)
   after acceptance. Use fresh agents or a [direct handoff](../README.md) to separate assessors.
   Never assess your own work. Return defects to Work and reassess affected behavior after fixes.
5. After QA passes or justifies N/A for each criterion, give [Land](../land/SKILL.md)
   the accepted revision and delivery permissions.

If a worker failed to start, check for active work and confirm the checkout and revision.
Hand the unfinished assignment to a fresh agent or independent person. A failed launch gives no verdict.
Continue without the old session or dispatcher receipt.

If evidence is missing, hand the specific check to its owner. Use an authorized draft for CI when needed.
Return the PR and cleanup status, or hand back the exact revision, results and next unfinished action.

## Revise an open PR

Use the operator's TASK, exact PR and requested edits. Respect checkout and publication limits.
This is new work on the published branch, not recovery of a historical Build. Use prior records as
context when they match; missing or stale records alone do not block work or trigger other stages.

1. Read the live PR and verify that it is open, its base matches target policy, and its head is the
   TASK's feature branch in the same registered repository (not a fork). Confirm the PR head commit
   equals `git ls-remote --heads origin "refs/heads/$branch"` for the full branch ref. If the commit
   is not local, fetch that ref without updating a local branch and confirm the fetched commit matches.
   Stop if these checks disagree or the PR cannot be identified. Do not infer identity from a receipt.
2. Check `git worktree list --porcelain` and the matching local ref for active ownership and unpublished
   work. Do not take over an active checkout, overwrite pending edits or reset a divergent ref. Report
   the conflicting path or ref and leave it intact. If a matching checkout is available, reuse it;
   otherwise use the existing restore path below. Do not run a bare `worktree` selection or remove a
   retained QA ref to make revision placement succeed.

   ```sh
   FIGHT_PROJECT_BRANCH="$branch" FIGHT_PROJECT_BASE_OID="$oid" fight-project "$slug" worktree "$task"
   ```

   The coordinator sets these values from the verified PR and Git results; the maintainer does not
   supply them. Confirm the returned path is registered at that branch and commit before starting Work.
3. Send the revision through fresh Work, independent Review and applicable QA. Hand Land the exact
   PR URL, repository, base, head branch, original remote head and accepted revision. Before publishing,
   Land rechecks the live PR and remote head against the original observation. If either moved, stop
   and reconcile before pushing. With publication authority, update only the same PR using a non-force
   push. Never create a replacement PR or merge on the operator's behalf.
