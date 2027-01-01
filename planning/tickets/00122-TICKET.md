---
id: TICKET-00122
epic: EPIC-00021
title: Operate isolated staging and production environments
status: ready-for-agent
---

# Operate isolated staging and production environments

For the [first hosted delivery](archive/00028-TICKET.md#first-hosted-delivery), operate only the enabled staging and production services. Full provider, managed file and live/archive requirements below apply to the expanded TASK-00533 release.

## Problem statement

John needs a place to exercise the actual application before promoting it.

## Solution and boundaries

Run the private image on staging with HTTPS, a private database and only the services the current application uses.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Operate staging | Start or restart | HTTPS and service status | No new domain events | Persistent staging state |

## Validation and permissions

Keep secrets outside the image. Limit sign-in to approved users. Use separate production credentials.

## Acceptance and evidence

Verify sign-in, real mail and the enabled services on staging. Record the digest and how to diagnose failures.

## Coordination

Follow the [private deployment decisions](../epics/00021-EPIC.md#decisions-and-exclusions).

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00524](../tasks/00524-TASK.md) | Run the staging application behind real HTTPS | ready-for-agent |
| [TASK-00525](../tasks/00525-TASK.md) | Operate staging's protected services and diagnosis | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

### Approved TASK decomposition and current handoff

Use [TASK-00523](../tasks/00523-TASK.md) for the image. [TASK-00900](../tasks/00900-TASK.md) applies the same setup to production.
