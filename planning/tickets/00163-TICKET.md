---
id: TICKET-00163
epic: EPIC-00031
title: Qualify opt-in Herdr theme tracking
status: ready-for-agent
---

# Qualify opt-in Herdr theme tracking

## Problem statement

Users switching Herdr palettes currently have to change Pi and agnoster separately. A terminal's
light/dark appearance alone cannot identify which Herdr palette is active.

## Solution and boundaries

Find out whether a supported Herdr signal reliably identifies the active palette and lets running
consumers recognize a change. If qualified, offer opt-in tracking: Pi changes in place and agnoster
updates its colors at the next prompt. If not qualified, document why and keep manual selection.
Do not automatically source `~/.zshrc`, restart live sessions, or rewrite dotfiles. This does not
change Herdr layout, Fight authority, or ordinary Pi use outside Herdr.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Switch among supported palettes while opted in | Use the normal Herdr theme selection | Read the active palette through a qualified Herdr mechanism | Observe a palette change through that mechanism | Pi updates in place; agnoster uses the new colors at the next prompt |
| Use manual selection | Select the palette directly in Pi and agnoster | None required | No tracking when disabled; missing, ambiguous, or unknown values trigger no switch | Manual choices remain usable |

## Validation and permissions

Tracking is opt-in and limited to selecting known palettes. It grants no workflow permission and
requires no Fight API, database writes, or application events. Do not infer the active palette from
a saved preference or from light/dark appearance alone.

## Acceptance and evidence

Record the supported mechanism and what running Pi and zsh can observe, or document the evidence that
tracking is not reliable. Distinguish a real switch from an unchanged setting and test a switch between
two palettes of the same appearance. If supported, demonstrate the live Pi and next-prompt zsh updates
and confirm that disabled tracking and missing, ambiguous, or unsupported palette values leave manual
selection intact.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00681](../tasks/00681-TASK.md) | Qualify Herdr theme tracking and ship it only if supported | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

Approved independent investigation under [EPIC-00031](../epics/00031-EPIC.md). Research may start
alongside the Gruvbox work; a live demonstration needs matching themes for the palettes used in the test.
Neither palette delivery waits for tracking.
