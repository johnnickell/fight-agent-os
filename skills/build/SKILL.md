---
name: build
description: Coordinate one TASK from its repository to a ready pull request.
---

# Build

Start with the target repository, TASK ID and requested base. Read its instructions and TASK.
Check prerequisites and apply the target's authorization rules. Resolve the registered project slug.
[Adversarial testing](../../docs/engineering/QA.md#scenario-scope) is opt-in.
Carry only the operator-approved objective and limits through assignments, repairs and resume.

1. Check Git, any existing PR and prior results. Resume at the first unfinished step. If only
   cleanup remains, go straight to [Land](../land/SKILL.md).
2. Run `fight-project SLUG worktree TASK-ID` to create or reuse the [isolated checkout](../../docs/engineering/PROJECT_ENVIRONMENTS.md).
   Verify its branch and base, read its instructions and record authorization where required.
3. Delegate implementation to [Work](../work/SKILL.md). Use [Simplify](../simplify/SKILL.md) only on request.
4. Send the commit for independent [Review](../review/SKILL.md), then independent [QA](../qa/SKILL.md)
   after acceptance. Use fresh agents or a [direct handoff](../README.md) to separate assessors.
   Never assess your own work. Return defects to Work and reassess affected behavior after fixes.
5. After QA passes or justifies N/A for each criterion, give [Land](../land/SKILL.md)
   the accepted revision and delivery permissions.

If evidence is missing, hand the specific check to its owner. Use an authorized draft for CI when needed.
Return the PR and cleanup status, or hand back the exact revision, results and next unfinished action.
