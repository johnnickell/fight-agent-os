---
id: TICKET-00124
epic: EPIC-00021
title: Back up and restore coherent application state
status: ready-for-agent
---

# Back up and restore coherent application state

For the [first hosted delivery](archive/00028-TICKET.md#first-hosted-delivery), both restores cover all enabled services. The Agent reconciliation requirements below apply whenever protected state or effects are present or uncertain.

## Problem statement

A lost application host must not take the only usable copy of current data with it.

## Solution and boundaries

Automate consistent off-host backups for the database, referenced files and required key versions. Reuse the same procedure in production.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Recover state | Capture and restore | Inspect recovery points | No new domain events | Isolated restored copy |

## Validation and permissions

Restrict backup access. Keep recovery keys separately available. Suppress outbound effects during restoration.

## Acceptance and evidence

Read back known data from an isolated restore and report the age of the backup and time to recover.

## Coordination

Follow the [private deployment decisions](../epics/00021-EPIC.md#decisions-and-exclusions).

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00529](../tasks/00529-TASK.md) | Back up and restore coherent staging state | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

### Approved TASK decomposition and current handoff

Start with enabled staging services. Add Planning rebuild and redaction when those features actually store data.
