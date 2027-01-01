---
id: TICKET-00169
epic: EPIC-00034
title: Check whether a change improved delivery across comparable work
status: done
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

Add a manual monthly follow-up and year-over-year comparison. Count user outcomes once across TASK boundaries and include all recovery effort. Use the [annual measurement plan](../../tasks/archive/00744-TASK.md) to separate a local speedup from increased delivery capacity.

## Validation and permissions

Use comparable evidence and reveal gaps. Keep required checks, repository ownership and existing authorizations intact. A recommendation cannot change CI.

## Acceptance and evidence

Demonstrate a useful precedent, a difference worth retaining and an inconclusive result. Explain the quality tradeoff alongside the time and cost change.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00739](../../tasks/archive/00739-TASK.md) | Measure one operator-selected CI improvement before wider adoption | done |
| [TASK-00740](../../tasks/archive/00740-TASK.md) | Extend compare to identify improvements that transfer across projects | done |
| [TASK-00741](../../tasks/archive/00741-TASK.md) | Use retro to assess a problem, TASK, release or period | done |
| [TASK-00744](../../tasks/archive/00744-TASK.md) | Measure year-over-year progress toward a tenfold gain in delivery | done |
| [TASK-00748](../../tasks/archive/00748-TASK.md) | Skip redundant APT setup in hosted Pi Harness CI | done |
<!-- /planning:children -->

## Decisions and progress

The pilot can use the existing [comparison capability](../../tasks/archive/00594-TASK.md) and ordinary manual follow-up while the new reporting paths are developed.
