---
id: TICKET-00161
epic: EPIC-00031
title: Use matching Gruvbox themes in Pi and agnoster
status: ready-for-agent
---

# Use matching Gruvbox themes in Pi and agnoster

## Problem statement

People using Herdr's Gruvbox palettes need readable, coordinated colors in Fight Pi and the Oh My Zsh
agnoster prompt without waiting for automatic theme tracking.

## Solution and boundaries

Ship hand-tuned Gruvbox Dark and Gruvbox Light themes for Pi and matching agnoster prompt colors.
Document manual selection and how to restore previous settings. Do not change personal dotfiles,
restart sessions automatically, or require Herdr for ordinary Pi use. Other palettes and automatic
tracking are separate requirements.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Select a Gruvbox pair | Use native Pi theme selection and the documented agnoster palette selection | No Herdr lookup needed | No automatic tracking | Only the explicitly selected colors change |
| Restore a previous look | Follow the documented steps to restore the prior selections | None | None | The previous Pi and prompt settings take effect |

## Validation and permissions

Use supported Pi and Oh My Zsh theme mechanisms. Selection is user-controlled and grants no Fight
workflow permission. This feature needs no Fight API, database writes, or application events.

## Acceptance and evidence

Show both pairs in the actual Herdr workspace. Verify Pi text, selections, and success, warning, and
error states, plus the readability of agnoster segments. Show that a user can select either pair and
restore the previous look using the documented steps. Ordinary Pi remains available without Herdr.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00679](../tasks/00679-TASK.md) | Ship matching Gruvbox Dark and Light themes for Pi and agnoster | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

Approved as the first release under [EPIC-00031](../epics/00031-EPIC.md). No dependency on automatic tracking.
