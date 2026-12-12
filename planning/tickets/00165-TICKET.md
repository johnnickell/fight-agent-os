---
id: TICKET-00165
epic: EPIC-00032
title: Research Ghostty, Bash, Vim, and other theme targets
status: ready-for-agent
---

# Research Ghostty, Bash, Vim, and other theme targets

## Problem statement

Users who do not run iTerm2 and zsh on macOS may still want one way to set matching defaults. A terminal, a shell prompt, and an editor own different settings and may support different platforms.

## Solution and boundaries

Research Ghostty on macOS and Linux, Bash with a named compatible prompt, and Vim or Neovim with a named colorscheme. Consider alternatives only where they address an actual compatibility or setup gap. Compare supported ways to discover, set, verify, and undo defaults; distinguish changes for future launches from any effect on open sessions. Research only: no new command targets, global installs, real preference changes, or browser synchronization.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Pick the next targets | None in the product | Inspect primary docs and run disposable probes where available | None | Produce a recommendation and qualification gaps |

## Validation and permissions

Use current primary sources and isolated configuration. Record actual tested versions and platforms separately from documented support. Check setup cost, startup-file and package ownership, palette availability and licensing, and recovery from a failed change. Do not assume Bash supports zsh agnoster or that the terminal palette determines editor colors.

## Acceptance and evidence

Produce a cited comparison for Ghostty, Bash prompts, and Vim/Neovim. For each, name the supported path or the exact gap, provide a reproducible probe or state why it could not run, and recommend the smallest useful follow-up. Keep Linux support explicit rather than treating macOS results as Linux qualification.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| None | — | — |
<!-- /planning:children -->

## Decisions and progress

Research is follow-up only and does not block the initial macOS command. Start with [Ghostty themes](https://ghostty.org/docs/features/theme) and [Bash startup files](https://www.gnu.org/software/bash/manual/html_node/Bash-Startup-Files.html). Create implementation TASKs only after the evidence supports a named target and the maintainer selects it.
