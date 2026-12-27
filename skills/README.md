# Start a TASK

Install the [shared project commands](../docs/engineering/PROJECT_ENVIRONMENTS.md) and register the target
repository. Open that repository in a fresh coding session. Replace the TASK and base below.
If Agent OS isn't a sibling checkout, use its actual path.

> Read ../fight-agent-os/skills/build/SKILL.md and deliver TASK-00044 from this repository in an isolated worktree. Open a ready PR to develop, remove the worktree after publication and leave the merge to me.

Read the files here in place. Links resolve from each file. Use the target's instructions,
[registered project](../docs/engineering/PROJECT_ENVIRONMENTS.md) and checks.
Start new Builds from these files and the target project's commands. Keep in-flight Pi Builds on their
original installation.

[Build](build/SKILL.md) coordinates [Work](work/SKILL.md), [Review](review/SKILL.md),
[QA](qa/SKILL.md) and [Land](land/SKILL.md). Request [Simplify](simplify/SKILL.md) separately.

For a [handoff](../docs/engineering/HANDOFFS.md#readable-handoff-text), send the skill path,
target checkout, TASK, base, exact revision, permissions, relevant results and remaining work.
Use a fresh session or pass this directly to the next person. An assessment grants no write access.

## Optional skills

Request any of these directly from the target checkout. For example, to choose work without starting it,
send the following request.

> Read ../fight-agent-os/skills/next/SKILL.md and recommend the next TASK in this repository.

- **Planning** — [Wayfinder](wayfinder/SKILL.md), [Grill](grill/SKILL.md), [To Tickets](to-tickets/SKILL.md), [To Tasks](to-tasks/SKILL.md), [Next](next/SKILL.md).
- **Design** — [Design](design/SKILL.md), [Prototype](prototype/SKILL.md), [Design Review](design-review/SKILL.md).
- **Engineering** — [Architecture](architecture/SKILL.md), [PHP Backend Engineering](php-backend-engineering/SKILL.md), [React UI Engineering](react-ui-engineering/SKILL.md), [Writing for Agents](writing-for-agents/SKILL.md).
- **Delivery** — [Sync](sync/SKILL.md), [CI](ci/SKILL.md), [Release](release/SKILL.md), [Handoff](handoff/SKILL.md).
- **Improvement** — [Compare](compare/SKILL.md), [Audit Code](audit-code/SKILL.md), [Audit Runs](audit-runs/SKILL.md), [Retro](retro/SKILL.md).

Keep diagnostics read-only unless authorized to make changes. None of these skills is a Build prerequisite.
