---
id: TICKET-00028
epic: EPIC-00005
title: Activate an empty hosted Planning workspace
status: wontfix
---

# Activate an empty hosted Planning workspace

## Problem statement

A Project must be able to retire the file backlog without inheriting any legacy record, numbering sequence or
dependency. An operator needs one writer and an auditable recovery point, including if the Git change is delayed.

## Solution and boundaries

The December 13 decision replaces the complete import in the original Wayfinder handoff. Keep current file
authority until an authorized per-Project switch. Assign a unique prefix during web setup. Start hosted EPIC,
TICKET and TASK collections empty, with independent counters from 00001. Preserve stable internal Project
identity. Retain Git history and current engineering guidance outside the retired backlog. Never ingest historical
records, files, private notes or local execution scratch. Do not generate a new backlog from outstanding tasks.

## Use cases

- Prepare Project setup, queue semantics and role checks before activation. Inspect readiness and current revision.
- Activate in a single application transaction. Resolve uncertain responses by querying the committed operation.
- Keep local skill files and provide the same hosted operations to the browser and terminal. Retire old planning
  files through a coordinated human-merged PR. This Git effect is separate from the database transaction.
- Keep other projects on their current authority. The Project owner decides when each consumer cuts over.

## Validation and permissions

Require scoped operator authorization, prefix, paused file writers, disposition of outstanding work, a final
revision for historical links and qualified recovery. A failed transaction leaves the original writer unchanged.
After commit never infer rollback from stale files or failed Git effects. Repair outstanding document retirement
without reopening the file writer. Keep read-only exports distinct from source inputs.

## Acceptance and evidence

Prove empty creation, concurrency, repeat activation, offline refusal, first task allocation, fresh clone, file-skill
continuity, recovery and a second unaffected Project in staging. Verify production recovery before the real switch.
Keep acceptance in the activation record and reviewed PR. No legacy TASK must exist in the new database.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00098](../../tasks/archive/00098-TASK.md) | Inventory immutable Markdown Planning source | wontfix |
| [TASK-00099](../../tasks/archive/00099-TASK.md) | Map complete Markdown baseline events | wontfix |
| [TASK-00100](../../tasks/archive/00100-TASK.md) | Rehearse and compare complete PostgreSQL import | wontfix |
| [TASK-00101](../../tasks/archive/00101-TASK.md) | Approve an exact Planning migration rehearsal | wontfix |
<!-- /planning:children -->

## Decisions and progress

### First hosted delivery

The approved first release serves one existing Project. A human plans work in the browser and uses
local Pi for delivery. The server owns Planning. The checkout keeps skills, locks and execution evidence.
This decision narrows the first release wherever earlier descriptions require the full factory.

| Deliver now | When the deferred work becomes necessary |
|---|---|
| [User access](../../tasks/00498-TASK.md) and the [Pi bridge](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00730-TASK.md) | Before independent Agent use, qualify signed authentication and typed Agent access in [terminal Start](../../tasks/00139-TASK.md). |
| [Durable evidence references](../../tasks/00091-TASK.md) | [Research and prototypes](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00087-TASK.md) introduce managed files and their retention rules. |
| [Operate the staging services](../../tasks/00525-TASK.md) with direct health and failure inspection | Before [full browser Wayfinder promotion](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00533-TASK.md), qualify hosted generation and the complete live and archived diagnosis workflow. |
| [Restore enabled state](../../tasks/00529-TASK.md) and prove [production recovery](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00530-TASK.md) independently | If Agent state or effects exist or cannot be ruled out, require [controlled Agent restoration](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00233-TASK.md) before resumption. |

Prove one delivery on staging with a second Project still using files. Require the same task, revision
and recorded PR outcome in a fresh session. Keep independent Review and QA, human merge and explicit
single-Project activation. No history import, account changes, spending, provisioning or deployment is
authorized by this decision. Keep the deferred outcomes in the handoff before retiring these files.

### Incoming new-Project authority capability gap

[TASK-00102](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00102-TASK.md) supplies the existing-Project operation. [TASK-00422](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00422-TASK.md)
and [TASK-00425](../../tasks/00425-TASK.md) must still qualify a newly created Project, including registration,
configuration and first context. Allocation alone does not settle their holds or grant either operation.

### Original requirement handoff

[WF-011](../../wayfinder/tickets/archive/WF-011-prove-markdown-migration-and-authority-switch.md) records the earlier import
design. Its import, rehearsal and frozen-source requirements are superseded. Registration, scoped authority,
server-side eligibility and recovery remain required. [TICKET-00029](../00029-TICKET.md) consumes the new contract.
