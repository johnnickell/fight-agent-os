# Roadmap

A developer signs in, creates a project from a released starter, models a use case, plans it on a board
and starts a change that ends in a reviewed pull request. A human merges. Start with one real customer need.

## Approved blended delivery strategy

1. **Align first-user bootstrap and recovery.** Follow the [Board](tasks/BOARD.md) for the next change.
2. **Release all five starters at v1.0.0.** Follow the [AccessControl roadmap](https://github.com/johnnickell/fight-access-control/blob/develop/planning/epics/00022-EPIC.md)
   one use case at a time, beginning with invitations and activation after bootstrap. Keep Agent OS aligned
   in each change. Fight Systems records shipped behavior in EventCatalog. Carry tests with the code.
3. **Create and plan in the browser.** Once the five starters ship and Agent OS follows the same standards,
   offer all five immutable templates in a workspace. Register each new project with its own hosted board.
   Model the domain, create an EPIC, TICKET and TASK, and move work into Ready. A new project starts
   directly on its board. Existing project file migration can wait.
4. **Run one workflow.** Select a named agent with scoped memory, versioned prompts, skills and instructions.
   Authorize one assignment on a separate execution host. Keep start, stop, progress, cost, reconnect
   and outcome in Agent OS. A replaceable worker runs the job. Review the exact change independently,
   test changed behavior and publish one ready PR. Preserve human merge control.

Use the same domain boundaries throughout. Aggregates own invariants. Handlers coordinate transactions.
Adapters dispatch commands or queries. Subscribers respond to committed events. Keep framework details
in the hosts. Share a new abstraction only after a second real caller needs it.

## Current planning handoff

- Use the [six core skills](../skills/README.md) from the target checkout for new Builds.
  Keep independent Review and QA, shared project tooling and repository CI. The operator merges.
  Request [optional skills](../skills/README.md#optional-skills) as needed.
- Run [private deployment](epics/00021-EPIC.md) alongside starter work. The first release lets John
  sign in at `https://fight-agent.dev` and recover the current application. Public signup stays closed.
  1. [Publish](tasks/00523-TASK.md) one tested private image through `fight-deployments`.
  2. [Stage it](tasks/00524-TASK.md) over HTTPS and [operate enabled services](tasks/00525-TASK.md).
  3. [Restore an off-host backup](tasks/00529-TASK.md) and [roll back the application](tasks/00532-TASK.md).
  4. [Promote the staged digest](tasks/00900-TASK.md) after John's approval. No rebuild or automatic deployment.
- After the first useful delivery, use actual time, cost and manual interventions to decide what to improve.
  Add tenant administration and isolation before taking outside tenants. Director scheduling and executive
  oversight follow the human-started workflow.

### Continuous engineering improvement

The backlog reset retires standalone assignments outside these outcomes as `wontfix`. It supersedes older
sequencing, terminal-first and single-template requirements. Completed work and active Builds keep their history.
Use the [Board](tasks/BOARD.md) for status. A closed dependency never proves that its code shipped.
Implement any essential behavior in the feature that uses it. Skip work whose only output is a qualification report.
Keep ordinary tests with the implementation and open a separate fix only for a concrete defect.

## EPIC status

<!-- planning:epics -->
| EPIC ID | Title | Target | Status |
|---|---|---|---|
| [EPIC-00005](epics/00005-EPIC.md) | Deliver the registered Planning workspace | registered-planning-workspace | ready-for-agent |
| [EPIC-00007](epics/00007-EPIC.md) | Coordinate one TASK through implementation | coordinator-builder-awaiting-review | ready-for-agent |
| [EPIC-00008](epics/00008-EPIC.md) | Complete independent review and PR publication | review-publish-pr-handoff | in-progress |
| [EPIC-00009](epics/00009-EPIC.md) | Create and register new projects | deterministic-project-creation | ready-for-agent |
| [EPIC-00021](epics/00021-EPIC.md) | Deploy and recover private Fight Agent OS in staging and production | first-private-production | ready-for-agent |
<!-- /planning:epics -->

## Planning Frontier

This generated view keeps requirement decomposition visible without changing executable TASK priority on the
[TASK Board](tasks/BOARD.md). Non-terminal EPICs and TICKETs remain listed until they receive their next-level
records. [Automatic parent completion](CONVENTIONS.md#automatic-parent-completion) closes eligible parents in
the same operation that completes their children.

<!-- planning:frontier -->
### EPICs without TICKETs

| EPIC ID | Title | Status |
|---|---|---|
| None | — | — |

### TICKETs without TASKs

| TICKET ID | Title | Parent EPIC | Status |
|---|---|---|---|
| None | — | — | — |
<!-- /planning:frontier -->
