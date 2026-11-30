---
id: TICKET-00157
epic: EPIC-00029
title: Keep application build evidence reusable after a graph refresh
status: ready-for-agent
---

# Keep application build evidence reusable after a graph refresh

## Problem statement

Refreshing the generated Graphify navigation index changes the application build fingerprint and can trigger a full rebuild even though application inputs have not changed.

## Solution and boundaries

Resolve audit finding #12. Exclude only the generated Graphify output from application evidence inputs. Keep source, governing instructions, dependencies, and required generated application inputs covered. Preserve fresh planning validation and existing receipt checks. No automatic Graphify refresh or broader ignore rule.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Build after refreshing only the navigation index | Existing build command | Read application inputs and qualifying evidence | N/A: local verification | Reuse valid application evidence instead of rebuilding |
| Build after a real application input changes | Existing build command | Read changed inputs | N/A: local verification | Reject stale evidence and run the affected checks |

## Validation and permissions

No permission changes or scope expansion. Preserve the existing build validation and evidence contract, including any replacement under [the verification passes](00149-TICKET.md) that still owns this behavior.

## Acceptance and evidence

Through the owning build command, show a hit after a Graphify-only change and a miss for a real application input change. Reuse qualifying evidence rather than repeating unchanged gates.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00645](../tasks/00645-TASK.md) | Reuse application build evidence after a Graphify-only change | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

High Board priority after the first two priority groups. Not a new shared frontend release prerequisite.
