---
id: TICKET-00162
epic: EPIC-00031
title: Complete the built-in Herdr palette set
status: ready-for-agent
---

# Complete the built-in Herdr palette set

## Problem statement

Users of Herdr's other built-in palettes should be able to keep Fight Pi and agnoster coordinated,
not just when using Gruvbox.

## Solution and boundaries

Verify the complete named palette inventory for the qualified Herdr baseline, including distinct
light variants, then fill the gaps in both Pi and agnoster. Build on the manual selection established
by [TICKET-00161](00161-TICKET.md). Herdr's `terminal` option inherits terminal colors and does not need a
new palette. User-defined palettes and later upstream additions are out of scope.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Find a matching pair | Consult the documented palette list | Use the qualified Herdr inventory as the reference; no runtime lookup required | None | None until the user selects a pair |
| Select a supported pair | Use the same manual selection and restore steps as for Gruvbox | None | No automatic tracking | Only the selected Pi and prompt colors change |

## Validation and permissions

Selection stays explicit and local. It needs no Fight API, database writes, application events, or new
workflow permissions. No personal settings are rewritten automatically.

## Acceptance and evidence

Record the qualified palette inventory and show a Pi and agnoster match for every in-scope entry.
Verify that the additional pairs render legibly in the real workspace, with clear selections, statuses,
and prompt segments. Document the inheritance option and other exclusions without requiring tracking.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00680](../tasks/00680-TASK.md) | Ship matching Pi and agnoster themes for the remaining built-in Herdr palettes | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

Approved follow-up to the Gruvbox pair under [EPIC-00031](../epics/00031-EPIC.md). It does not wait for
automatic tracking research or implementation.
