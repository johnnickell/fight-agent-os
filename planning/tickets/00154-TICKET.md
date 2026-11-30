---
id: TICKET-00154
epic: EPIC-00029
title: Preserve planning records when refresh is interrupted
status: ready-for-agent
---

# Preserve planning records when refresh is interrupted

## Problem statement

An interrupted in-place write can truncate a TICKET or EPIC, including uncommitted text, instead of leaving only a stale generated view.

## Solution and boundaries

Resolve audit finding #8. Each replaced Markdown file must be intact or fully updated. An interrupted refresh across several files may leave stale views, but the next check must identify them and a refresh must be able to recover. Do not change Markdown ownership, parent closure, or the offline planner's scope.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Interrupt and retry a planning refresh | `./bin/planning-check --write` | `./bin/planning-check` reads records and views | N/A: local file maintenance | Preserve complete files and restore current generated views on retry |

## Validation and permissions

Keep read-only validation as the default and require explicit write mode. Retain existing planning validation and do not add publication or database effects. See the [existing Planning validator contract](00145-TICKET.md).

## Acceptance and evidence

Use the owning tooling check to verify interruption before a file replacement preserves the original, and interruption between replacements is detectable and recoverable without losing authored text.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00638](../tasks/00638-TASK.md) | Keep Markdown records intact when a planning refresh is interrupted | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

Rank after the release prerequisites alongside reset-link validation. This is not a new shared frontend release prerequisite.
