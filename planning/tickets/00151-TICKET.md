---
id: TICKET-00151
epic: EPIC-00029
title: Keep browser sign-in and refresh consistent
status: ready-for-agent
---

# Keep browser sign-in and refresh consistent

## Problem statement

A refresh can read a session and its credential history from different database snapshots. Separately, the browser can start a login or refresh after its local wait has expired.

## Solution and boundaries

Resolve audit findings #1 and #3. Read refresh state consistently in the Agent OS PostgreSQL adapter. Check the browser deadline before sending a mutation, including after a delayed request proof. Distinguish a request not sent from one already sent whose outcome is unknown. Access Control owns replay classification (#2); qualify any supplier capability used here rather than assuming it is available.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Refresh in overlapping tabs | Existing refresh request | Session and ordered history from one snapshot | Existing refresh outcomes only | Preserve normal rotation and conflict handling without a cookie clear caused by inconsistent reads |
| Request proof arrives after the local deadline | No new login or refresh request | Existing request-proof lookup | No new Domain events | Do not change the session cookie by starting a late mutation |

## Validation and permissions

Preserve same-origin and request-proof checks, cookie rules, and the sole in-memory authority owner. Keep the existing terminal outcomes; do not pretend that a sent request was undone. See [browser authentication](../adr/0003-browser-authentication-security-profile.md) and [client authority](../adr/0004-client-authority-and-runtime-state.md).

## Acceptance and evidence

Use controlled timing to show the adapter returns coherent state when a concurrent rotation commits. Separately, delay real browser request proof past the deadline and show neither login nor refresh starts afterward. Retain coverage of successful rotation and ordinary sign-in.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00634](../tasks/00634-TASK.md) | Read refresh session state from one database snapshot | ready-for-agent |
| [TASK-00635](../tasks/00635-TASK.md) | Prevent login and refresh from starting after the browser deadline | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

Both findings are first-priority shared frontend release prerequisites. Keep their local verification independent; only supplier-dependent checks wait on the supplier.
