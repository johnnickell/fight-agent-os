---
id: TICKET-00152
epic: EPIC-00029
title: Prevent overlapping invitation changes during recovery
status: ready-for-agent
---

# Prevent overlapping invitation changes during recovery

## Problem statement

A local timeout releases the browser's duplicate-submit guard while the first invitation change can still finish on the server. A status reload can show old state and invite a second write.

## Solution and boundaries

Resolve audit finding #4. Keep a pending change guarded until its request settles. Show the unresolved outcome rather than offering another change while the first is pending. Keep existing server-side rules; do not add automatic retry or new authority.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Wait for a timed-out correction or resend | No second mutation while the first is pending | Existing status read | No new Domain events | Show uncertainty; retire stale status when the first request settles |

## Validation and permissions

Preserve the [existing invitation admission rules](../adr/0001-application-ownership-and-orchestration.md#task-00060-invitation-admission-amendment--2026-11-03): status and mutation permissions remain separate. A client guard does not grant or replace server authority.

## Acceptance and evidence

Hold the first mutation past its deadline. Return old status and attempt a second confirmation; show that no second write is sent. Show that normal operation can resume once the first request settles and the page reevaluates status and authority.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00636](../tasks/00636-TASK.md) | Prevent a second invitation change while the first is unresolved | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

This is a first-priority shared frontend release prerequisite. It does not depend on the session fixes.
