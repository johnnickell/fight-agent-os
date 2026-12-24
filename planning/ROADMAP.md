# Roadmap

A developer signs in, creates a project from a released starter, models a use case, plans it on a board
and starts a change that ends in a reviewed pull request. A human merges. Start with one real customer need.

## Approved blended delivery strategy

1. **Ship BootstrapSuperAdmin.** Start with Symfony's fresh PostgreSQL install and Console command.
   Deliver the same behavior in Slim, Laravel, Yii, CodeIgniter and [Agent OS](tasks/00794-TASK.md).
   Update the host wiring and lock Common v2.0.0 and AccessControl v0.13.0 together.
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

- Finish the active ingress work for Yii and Laravel. Use existing Build sessions and working installations.
- [Extract the six delivery skills](tasks/00843-TASK.md) alongside the next real feature. Use the Symfony
  database change for the first delivery with native sessions, shared project tooling and repository CI.
  Keep independent Review and QA. The operator merges. Use this path for new Builds after the first real PR.
- [Keep the selected optional skills](tasks/00844-TASK.md), including Design, Prototype and Design Review.
  [Remove Pi from shared tooling](tasks/00845-TASK.md) and [delete the Pi package and checks](tasks/00846-TASK.md)
  once existing Pi Builds finish. Keep this work parallel to BootstrapSuperAdmin and staging.
- Keep private staging moving in parallel. Deploy an immutable build with HTTPS, restricted access,
  PostgreSQL, off-host backup, restore and rollback. Keep public production a separate decision.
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
| [EPIC-00001](epics/00001-EPIC.md) | Establish project-local planning skills | foundation | done |
| [EPIC-00002](epics/00002-EPIC.md) | Establish project-local execution and design skills | foundation | done |
| [EPIC-00003](epics/00003-EPIC.md) | Establish the web application architecture foundation | foundation | done |
| [EPIC-00004](epics/00004-EPIC.md) | Deliver the invite-only authenticated application shell | foundation | done |
| [EPIC-00005](epics/00005-EPIC.md) | Deliver the registered Planning workspace | registered-planning-workspace | ready-for-agent |
| [EPIC-00006](epics/00006-EPIC.md) | Deliver browser Planning Agents and the trusted Harness | browser-planning-agents-harness | done |
| [EPIC-00007](epics/00007-EPIC.md) | Coordinate one TASK through implementation | coordinator-builder-awaiting-review | ready-for-agent |
| [EPIC-00008](epics/00008-EPIC.md) | Complete independent review and PR publication | review-publish-pr-handoff | in-progress |
| [EPIC-00009](epics/00009-EPIC.md) | Create and register new projects | deterministic-project-creation | ready-for-agent |
| [EPIC-00010](epics/00010-EPIC.md) | Edit Project instructions safely | project-instruction-editing | wontfix |
| [EPIC-00011](epics/00011-EPIC.md) | Deliver durable scoped Agent memory | durable-agent-memory | wontfix |
| [EPIC-00012](epics/00012-EPIC.md) | Introduce TASK Triage and the direct hotfix route | task-triage-hotfix-routing | wontfix |
| [EPIC-00013](epics/00013-EPIC.md) | Support release TASKs and project-specific release Workflows | project-specific-release-workflows | wontfix |
| [EPIC-00014](epics/00014-EPIC.md) | Deliver the working managed Agent team | working-managed-agent-team | done |
| [EPIC-00015](epics/00015-EPIC.md) | Deliver mailbox-confirmed human email change | human-email-address-change | wontfix |
| [EPIC-00016](epics/00016-EPIC.md) | Deliver usable Feature Flags management and enforcement | feature-flags-lifecycle | wontfix |
| [EPIC-00017](epics/00017-EPIC.md) | Author versioned Agent templates with human-approved AI assistance | browser-agent-template-authoring | wontfix |
| [EPIC-00018](epics/00018-EPIC.md) | Publish the qualified Agent OS AccessControl reference-consumer handoff | accesscontrol-reference-consumer-handoff | wontfix |
| [EPIC-00019](epics/00019-EPIC.md) | Diagnose Agent OS operations and managed runs with live and archived logs | operational-diagnosis | done |
| [EPIC-00020](epics/00020-EPIC.md) | Keep delivery handoffs synchronized through Land | land-owned-delivery-handoff-synchronization | done |
| [EPIC-00021](epics/00021-EPIC.md) | Deploy and recover private Fight Agent OS in staging and production | first-private-production | ready-for-agent |
| [EPIC-00022](epics/00022-EPIC.md) | Make feature architecture reviewable with Python diagrams | feature-architecture-review | done |
| [EPIC-00023](epics/00023-EPIC.md) | Adopt canonical Fight contracts and refactor Agent OS around Project-owned CQRS | maintainable-project-owned-cqrs | done |
| [EPIC-00024](epics/00024-EPIC.md) | Sync an accepted TASK with its updated base and refresh its PR | accepted-task-base-synchronization | done |
| [EPIC-00025](epics/00025-EPIC.md) | Serve the browser application from root URLs with managed access defaults | root-browser-urls | done |
| [EPIC-00026](epics/00026-EPIC.md) | Compare related projects and recommend evidence-backed alignment work | local-project-comparison | done |
| [EPIC-00027](epics/00027-EPIC.md) | Release a shared React and Bootstrap frontend for the application suite | shared-frontend-first-release | done |
| [EPIC-00028](epics/00028-EPIC.md) | Run four independently cached verification passes with PHP-native tooling | php-native-verification | done |
| [EPIC-00029](epics/00029-EPIC.md) | Agent OS audit fixes | unassigned | done |
| [EPIC-00030](epics/00030-EPIC.md) | Build and prove the Fight React design system | unassigned | wontfix |
| [EPIC-00031](epics/00031-EPIC.md) | Match Fight Pi and agnoster themes to Herdr | herdr-companion-themes | done |
| [EPIC-00032](epics/00032-EPIC.md) | Make Fight appearance easy to change and keep | coordinated-appearance-defaults | done |
| [EPIC-00033](epics/00033-EPIC.md) | Finish isolated work without disturbing the main development stack | external-worktree-layout | done |
| [EPIC-00034](epics/00034-EPIC.md) | Improve engineering work through operator-led audits and retrospectives | continuous-engineering-improvement | done |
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
