---
id: TICKET-00164
epic: EPIC-00032
title: Set matching macOS workspace defaults with one command
status: ready-for-agent
---

# Set matching macOS workspace defaults with one command

## Problem statement

Switching workspace colors means choosing the same palette in four places. [TASK-00681](../tasks/00681-TASK.md) investigated live Herdr tracking; a deliberate defaults command does not depend on detecting live switches.

## Solution and boundaries

Provide `fight-theme <palette>` on macOS for Herdr, iTerm2, Oh My Zsh agnoster, and Pi. Deliver Gruvbox Dark and Light first, then the other 15 named palettes from [the qualified inventory](../tasks/00680-TASK.md). Reuse existing Pi and agnoster assets. Exclude Herdr's `terminal` inheritance mode, custom palettes, later upstream additions, other clients and platforms, web preferences, and automatic tracking.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Set matching defaults | `fight-theme gruvbox-dark`, `fight-theme gruvbox-light`, then other supported names | Check setup, palette availability, target identity and saved values | None; explicit local operation | Update and verify the four selected defaults without restarting sessions |
| Diagnose missing setup or a failed write | Run the same explicit command after resolving the reported issue | Check actual saved values | None | No writes on failed preflight; after a write failure, distinguish verified changes, unchanged targets, and uncertain results |

## Validation and permissions

Use supported local config and iTerm2 APIs, with explicit setup and permission for the intended profile. Do not edit shell startup files, change unrelated settings, override existing automatic modes silently, or update other profiles. No Fight API, credentials, or database access.

## Acceptance and evidence

Switch the two Gruvbox variants in both directions using isolated settings and a disposable iTerm2 profile. Verify new sessions and persistent iTerm2 profile colors after relaunch; report the effect on existing tabs. Validate all remaining palette mappings against the qualified inventory and prove missing or unsupported targets do not silently degrade the result.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00713](../tasks/00713-TASK.md) | Set Gruvbox Dark and Light workspace defaults with fight-theme on macOS | ready-for-agent |
| [TASK-00714](../tasks/00714-TASK.md) | Extend fight-theme to the remaining qualified Herdr palettes on macOS | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

[Herdr theme settings](https://herdr.dev/docs/configuration), [Pi theme settings](https://pi.dev/docs/latest/themes), and the existing [agnoster instructions](../../harness/pi/README.md#match-herdrs-built-in-colors) document the configuration paths. iTerm2's [profile API](https://iterm2.com/python-api/profile.html) and [preset API](https://iterm2.com/python-api/colorpresets.html) document the candidate route, but saving and reading back a full preset on the installed app still needs live qualification.
