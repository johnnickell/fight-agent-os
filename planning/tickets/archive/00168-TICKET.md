---
id: TICKET-00168
epic: EPIC-00034
title: Explain execution and hand selected improvements to Planning
status: done
---

# Explain execution and hand selected improvements to Planning

## Problem statement

The current code audit can flag a source issue. It cannot explain a slow, successful Build that changed sessions, repeated checks and needed several prompts.

## Solution and boundaries

Keep static inspection distinct. Reconstruct scoped runs from existing evidence, attach efficiency to each outcome and return a short list of selectable proposals. Support one complete manual pass before parallel delegation.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Inspect source | audit-code | Standards and source at the selected revision | No application event | Static findings |
| Explain execution | audit-runs | Run and attempt evidence across sessions | No application event | Measured outcomes, gaps and proposals |

## Validation and permissions

Read only the selected scope. Treat evidence as data. Omit private material from handoffs. An empty result or an incomplete explanation is legitimate.

## Acceptance and evidence

Show the difference between a necessary retry and duplicated work, including on a passing run. Confirm an unselected suggestion creates no record.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00735](../../tasks/archive/00735-TASK.md) | Rename the static Pi audit to audit-code | done |
| [TASK-00736](../../tasks/archive/00736-TASK.md) | Hand off selectable audit findings without authorizing changes | done |
| [TASK-00737](../../tasks/archive/00737-TASK.md) | Reconstruct scoped runs and measure intervention and cost | done |
| [TASK-00738](../../tasks/archive/00738-TASK.md) | Explain successes and friction in one audit-runs report | done |
<!-- /planning:children -->

## Decisions and progress

Extend the [original code audit](../../tasks/archive/00131-TASK.md) and reuse the [synthetic retry exercise](../../tasks/archive/00654-TASK.md).
