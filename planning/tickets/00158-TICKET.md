---
id: TICKET-00158
epic: EPIC-00029
title: Load Project pages without a query per row
status: ready-for-agent
---

# Load Project pages without a query per row

## Problem statement

Listing Projects reads their sources with an extra database query for each row, including the lookahead row used to detect another page.

## Solution and boundaries

Resolve audit finding #13. Use a bounded number of queries regardless of how many rows are in the page. Preserve workspace isolation, stable ordering, pagination, source ordering, and response contents. Do not alter creation, claims, permissions, or the API contract.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| List a workspace's Projects | N/A: read-only | Existing Project list query with bounded source loading | N/A: no state change | Return the same page and source descriptors with fewer database round trips |

## Validation and permissions

Preserve the [Project inspection contract](00134-TICKET.md), including existing workspace admission and pagination validation. Queries must not read or expose sources belonging to another workspace.

## Acceptance and evidence

Compare empty, partial, and full pages, including a full page with another page after it. Verify stable ordering, workspace isolation, and unchanged source data. Show that query count does not grow with page size.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00646](../tasks/00646-TASK.md) | Load Project pages without a query per row | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

Rank behind correctness and recovery fixes in this EPIC. Not a shared frontend release prerequisite.
