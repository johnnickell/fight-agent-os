---
id: TICKET-00166
epic: EPIC-00032
title: Save web appearance as a user preference
status: ready-for-agent
---

# Save web appearance as a user preference

## Problem statement

The [existing web theme picker](../tasks/00050-TASK.md) saves appearance per browser. Signed-in users should be able to keep their choice when they sign in from another browser or device.

## Solution and boundaries

Persist the web UI's existing System, Light, or Dark choice per authenticated user in PostgreSQL. Keep the existing accessible picker, semantic themes, and usable signed-out behavior. Do not store the resolved OS appearance. Named desktop palettes in the browser, user-authored styles, and a generic preferences service are outside the first delivery.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Change the signed-in user's theme | Save own appearance choice | Read own saved mode | Browser appearance update; no cross-surface event | Store one validated preference and apply it in the web UI |
| Sign in from another browser | None for theme | Read own saved preference after authentication | Existing session transition | Restore the saved choice without affecting another account or local terminal defaults |

## Validation and permissions

Derive preference ownership from the current authenticated user. Use the existing browser session and request protections. Reject invalid values and unauthorized writes. Do not put account preferences or credentials in public bootstrap HTML or expose them to the next account on the same browser.

## Acceptance and evidence

Show that the saved choice persists across fresh browser sessions for the same account, does not leak across users, keeps System following the OS, and visibly handles a failed save. Preserve accessible interaction and the signed-out fallback.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00715](../tasks/00715-TASK.md) | Persist the web theme choice per signed-in user | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

Keep the two surfaces independent at first. A later decision can compare a local command writing the web preference through an authenticated API, a trusted local client explicitly pulling web preferences, or leaving them separate. Any proposal must define opt-in direction, palette-to-mode mapping, conflict handling, account and device binding, and offline behavior. The web UI must not write machine files directly. No direction or synchronization implementation is approved by this ticket.
