---
id: TICKET-00153
epic: EPIC-00029
title: Reject broken reset links before sending mail
status: ready-for-agent
---

# Reject broken reset links before sending mail

## Problem statement

The console delivery worker can accept a password-reset URL that HTTP rejects, then record delivery of an unusable link.

## Solution and boundaries

Resolve audit finding #5. Enforce the same trusted browser origin and exact completion path in HTTP and delivery-worker setup. Reject invalid configuration before delivering or changing delivery state. Keep status and expiry independent of mail configuration. A new mail provider or reset policy is out of scope.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Run delivery with a mismatched reset origin or path | Existing delivery command stops during preflight | Read configured link and trusted origin | No delivery event on refusal | No mail or delivery-state mutation |
| Check status or expire work | Existing expiry command when requested | Existing status query | Existing expiry behavior only | No need to configure mail for either operation |

## Validation and permissions

Keep the console operator boundary and existing safe diagnostics. Do not expose reset credentials or change HTTP admission. See the [password recovery requirements](00019-TICKET.md).

## Acceptance and evidence

Exercise real worker configuration with a correct link, a wrong origin, and a wrong path. Show rejection precedes delivery effects and that status and expiry still work without mail configuration.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00637](../tasks/00637-TASK.md) | Reject invalid password-reset links before the worker sends mail | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

Rank after the release prerequisites alongside interrupted planning refresh. This is not a new shared frontend release prerequisite.
