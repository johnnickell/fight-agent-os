---
id: TICKET-00125
epic: EPIC-00021
title: Promote and recover an explicitly approved release
status: ready-for-agent
---

# Promote and recover an explicitly approved release

## Problem statement

John needs to release a tested version and revert a bad application update without losing data.

## Solution and boundaries

Exercise a compatible rollback in staging. Manually promote the selected digest to isolated production.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Release | Deploy or revert by digest | Inspect version and health | No new domain events | Approved version serves requests |

## Validation and permissions

John approves the target and digest. Stop on unknown schema compatibility. Never infer permission to restore data.

## Acceptance and evidence

Record the staging rollback result and production sign-in, active digest and backup status.

## Coordination

Follow the [private deployment decisions](../epics/00021-EPIC.md#decisions-and-exclusions).

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00532](../tasks/00532-TASK.md) | Stage and recover an exact release candidate | ready-for-agent |
| [TASK-00900](../tasks/00900-TASK.md) | Launch private Fight Agent OS at fight-agent.dev | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

### Approved TASK decomposition and current handoff

Use the [staging recovery procedure](../tasks/00529-TASK.md). Keep public launch and product cutover separate.
