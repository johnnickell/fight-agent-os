---
id: TICKET-00169
epic: EPIC-00034
title: Check whether a change improved delivery across comparable work
status: ready-for-agent
---

# Check whether a change improved delivery across comparable work

## Problem statement

A fast job can reflect a cache hit or missing verification. A merged change can leave the original problem unresolved.

## Solution and boundaries

Measure one selected CI improvement. Extend the existing comparison report to judge transferability and let an operator revisit a finding, unfinished TASK, release or period.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Check a result | Manual pilot or retro | Original expectation and later results | No application event | Outcome and recommended next steps |
| Find a precedent | compare | Equivalent responsibilities and observed checks | No application event | Recommendations per owner and justified differences |

## Validation and permissions

Use comparable evidence and reveal gaps. Keep required checks, repository ownership and existing authorizations intact. A recommendation cannot change CI.

## Acceptance and evidence

Demonstrate a useful precedent, a difference worth retaining and an inconclusive result. Explain the quality tradeoff alongside the time and cost change.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00739](../tasks/00739-TASK.md) | Measure one operator-selected CI improvement before wider adoption | ready-for-agent |
| [TASK-00740](../tasks/00740-TASK.md) | Extend compare to identify improvements that transfer across projects | ready-for-agent |
| [TASK-00741](../tasks/00741-TASK.md) | Use retro to assess a problem, TASK, release or period | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

The pilot can use the existing [comparison capability](../tasks/00594-TASK.md) and ordinary manual follow-up while the new reporting paths are developed.
