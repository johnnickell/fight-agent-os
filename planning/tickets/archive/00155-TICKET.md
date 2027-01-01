---
id: TICKET-00155
epic: EPIC-00029
title: Make Build and Sync reliable during local delivery
status: done
---

# Make Build and Sync reliable during local delivery

## Problem statement

Build can reject a documented TICKET entry or look for reports in the wrong checkout. Sync can stop enforcing its deadline if progress output blocks its monitor.

## Solution and boundaries

Resolve audit findings #6, #7, and #9. Make Build's documented entry agree with exact TASK admission and require the canonical report base. Make Sync deadline and cancellation independent of a connected progress reader, while retaining the private log. Do not change stage authority, independent acceptance, or the existing [Build](00130-TICKET.md) and [Sync](00137-TICKET.md) dispatch routes.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Start Build from a TICKET reference | Existing Build selection and stage dispatch | Resolve eligible TASK and read trusted selection | Existing workflow observations | Clearly require an explicit TASK selection when necessary; dispatch only for that TASK |
| Observe Review or QA from a worktree | Existing stage dispatch | Resolve the canonical base and inspect its report | Existing report observation, not acceptance | Never watch the linked worktree as the canonical base |
| Stop Sync while progress has stalled | Existing timeout or cancellation | Observe process state and private progress log | Existing shutdown evidence | Stop the stage without waiting for the progress reader |

## Validation and permissions

Keep the trusted host binding, exact TASK and registered checkout checks, and existing worker roles. No new publication rights or automatic redispatch on uncertainty.

## Acceptance and evidence

Exercise a documented TICKET entry with one eligible TASK, a registered linked worktree supplied as the base, and a connected reader that stops draining progress. Confirm the correct response for each and retain truthful shutdown and report evidence.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00639](../../tasks/archive/00639-TASK.md) | Keep Sync timeouts working when progress output stalls | done |
| [TASK-00640](../../tasks/archive/00640-TASK.md) | Make Build's TICKET instructions match exact TASK selection | done |
| [TASK-00641](../../tasks/archive/00641-TASK.md) | Require the canonical base for Build reports | done |
<!-- /planning:children -->

## Decisions and progress

High Board priority after the first two priority groups. Build and Sync corrections do not block one another or the shared frontend release.
