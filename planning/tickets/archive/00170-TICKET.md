---
id: TICKET-00170
epic: EPIC-00034
title: Scale a manual audit across workers and repositories
status: done
---

# Scale a manual audit across workers and repositories

## Problem statement

Large reviews can duplicate inspection, spend more than they save or multiply the same guidance defect into many TASKs.

## Solution and boundaries

Use bounded read-only exploration and one accountable synthesis. Carry the operator’s selected findings into the existing writing workflow once per affected project.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Divide the evidence | Manual Pi audit | Assigned sources and budgets | No application event | Reconciled findings and coverage gaps |
| Write selected work | writing-for-agents | Selection, ownership and existing records | No application event | Requested planning edits grouped by project |

## Validation and permissions

Workers inherit no additional authority. Keep private references within their approved audience. A planning request does not authorize implementing the change.

## Acceptance and evidence

Compare one-worker and parallel answers on the same evidence. Repeat a mixed-project selection without duplicate records or repeated approvals.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00742](../../tasks/archive/00742-TASK.md) | Coordinate bounded Pi explorers for read-only audits | done |
| [TASK-00743](../../tasks/archive/00743-TASK.md) | Write selected improvements in batches across owning repositories | done |
<!-- /planning:children -->

## Decisions and progress

Keep the [file-based bridge](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00730-TASK.md) compatible. Qualifying hosted tools and scheduling recurring audits are separate decisions.
