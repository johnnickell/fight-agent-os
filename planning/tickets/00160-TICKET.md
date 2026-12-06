---
id: TICKET-00160
epic: EPIC-00030
title: Improve login, password reset, and activation with the Fight design system
status: ready-for-agent
---

# Improve login, password reset, and activation with the Fight design system

## Problem statement

People who cannot sign in, reset a password, or activate an account need to understand what happened and what they can do next. The admin pilot does not cover public forms or expiring links.

## Solution and boundaries

After the [admin pilot](00159-TICKET.md) ships, apply its visual language to login, password reset request and completion, and activation. Reuse approved components and theme roles, and extend the guide with examples of form errors, expired links, and recovery steps the current application supports. Fold recurring review findings into approved guidance or checks when they apply beyond one screen.

Keep existing authentication, credential handling, link lifetimes, mail delivery and host navigation. Add no endpoints, domain events, application permissions or recovery operations. Do not duplicate the release or checkout rename owned by [TASK-00599](../tasks/00599-TASK.md).

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Sign in | Existing sign-in operation | Existing form schema and current-session reads where applicable | Existing events only | Clear input, pending and failure feedback; existing success and navigation behavior |
| Request or complete password reset | Existing reset request and completion operations | Existing public validation reads where applicable | Existing events only | Clear acknowledgement, validation feedback and available recovery steps |
| Activate an account | Existing activation operation on explicit submission | Existing public validation reads where applicable | Existing events only | Clear completion, expired-link or error feedback; no new credential effects |

## Validation and permissions

Preserve the [browser authentication profile](../adr/0003-browser-authentication-security-profile.md) and existing server validation. Do not disclose whether an account exists through copy or change when credentials are submitted. Use synthetic data in stories and design evidence; never include real account details or link credentials in screenshots or logs.

## Acceptance and evidence

- Login, password reset and activation use the approved visual language and explain relevant errors and available next steps without changing the underlying behavior.
- The guide links to production-backed examples for form validation, expired links and recovery. Explain which patterns carry over from the admin pilot and which are specific to public flows.
- Exercise the changed journeys in a browser, including relevant success, failure and recovery paths, keyboard and focus behavior, and narrow and wide layouts in light and dark themes. Record what was not verified.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00676](../tasks/00676-TASK.md) | Improve sign-in and document public form patterns | ready-for-agent |
| [TASK-00677](../tasks/00677-TASK.md) | Improve password reset from request to completion | ready-for-agent |
| [TASK-00678](../tasks/00678-TASK.md) | Improve activation and its recovery guidance | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

The maintainer approved this follow-up in [EPIC-00030](../epics/00030-EPIC.md). Plan its TASKs separately from the admin pilot; sequence implementation after the pilot ships.
