---
id: TICKET-00156
epic: EPIC-00029
title: Make local runtime startup safe to retry
status: ready-for-agent
---

# Make local runtime startup safe to retry

## Problem statement

An interrupted configuration write can block the next startup. On a fresh database volume, a temporary PostgreSQL server can also satisfy a local socket check before the application can connect over the network.

## Solution and boundaries

Resolve audit findings #10 and #11. Preserve atomic private configuration replacement and allow a later invocation to proceed without deleting unknown files or disturbing peer worktrees. Check PostgreSQL readiness over the network before startup proceeds. Keep this local; no production deployment or changes to schema ownership, storage retention, or teardown policy.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Retry an interrupted local setup or startup | Existing runtime setup and `./bin/up` commands | Read selected checkout configuration and registry | N/A: local tooling | Replace only owned configuration; preserve peer state |
| Start with a fresh database volume | Existing main and worktree startup commands | Check database network readiness and existing migration currency | N/A: local tooling | Start application traffic only after the existing readiness and schema checks pass |

## Validation and permissions

Preserve ownership checks, private permissions, shared registry locking, and isolation between runtime projects. Do not run migrations implicitly or remove unknown files. Follow the [resource lifecycle](../../docs/engineering/RESOURCE_LIFECYCLE.md).

## Acceptance and evidence

Interrupt an owned configuration replacement and show safe retry with peer state intact. Verify genuinely cold main and worktree readiness using disposable test resources; a warm retry does not qualify cold startup.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00643](../tasks/00643-TASK.md) | Let local runtime setup retry after an interrupted configuration write | ready-for-agent |
| [TASK-00644](../tasks/00644-TASK.md) | Wait for PostgreSQL network readiness on cold startup | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

High Board priority after the first two priority groups. Neither fix is a new shared frontend release prerequisite.
