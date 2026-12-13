---
id: TICKET-00167
epic: EPIC-00033
title: Keep task source and disposable runtime outside shared development mounts
status: ready-for-agent
---

# Keep task source and disposable runtime outside shared development mounts

## December 13 delivery decision

Complete compatibility and allocation first. Then align producers and prove reversible cleanup on an inactive example. Keep active coordination and independent evidence local across hosted activation. Historical cleanup is never a condition for a normal Land.

## Problem statement

A bind of the main checkout covers nested worktrees and generated files. Even after task Docker teardown, an unreadable process in the shared web container can keep a published checkout, local ref and config behind. Moving source alone leaves the runtime exposed.

## Solution and boundaries

Implement [the sibling layout](../epics/00033-EPIC.md) through the target's lifecycle tools. Resolve existing paths first. Switch creation only for capable targets. Preserve current Pi, Git, Worktrunk, Docker, local-domain, ingress and human QA entry points. No change to application APIs, database authority, publication policy or operator selection.

## Use cases

| Use case | Commands | Queries | Events | Expected effects |
|---|---|---|---|---|
| Start or resume | Build, Sync, human QA, target up | Git registrations, target capability, pinned locator | Existing local run evidence | Prepare one source and runtime or reuse the exact assignment |
| Finish or recover | Target down and guarded finish, QA down | Live mounts and consumers, route and publication or QA proof | Existing teardown receipts | Retire only owned resources, retain a usable locator on interruption |

## Validation and permissions

Use the selected canonical Git repository, exact checkout, project ID and current authority for each effect. Reject aliases, ambiguous state and foreign ownership. Preserve active and unknown overlapping consumer holds. These are local tooling operations with no new Domain command or event.

## Acceptance and evidence

Show mixed-layout resume, HTTPS access and cleanup with main and a second task still usable. Report verified absence, legitimate holds, retries and timings. Preserve review and QA evidence, open remote heads and any local ref retained by Worktrunk policy.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00720](../tasks/00720-TASK.md) | Resolve external worktrees and existing runtime locations before changing defaults | ready-for-agent |
| [TASK-00721](../tasks/00721-TASK.md) | Allocate isolated Build and human QA checkouts outside the main mount | ready-for-agent |
| [TASK-00724](../tasks/00724-TASK.md) | Keep new run evidence under its canonical owner | ready-for-agent |
| [TASK-00725](../tasks/00725-TASK.md) | Inventory historical run directories and prove reversible cleanup | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

The first slice must support an older target without changing its defaults. The second exercises actual allocation and delivery. Record measured results and remaining limits before recommending rollout.
