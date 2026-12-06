---
id: TICKET-00159
epic: EPIC-00030
title: Ship the Fight design system pilot on Roles, Users, and Permissions
status: ready-for-agent
---

# Ship the Fight design system pilot on Roles, Users, and Permissions

## Problem statement

Operators need a consistent way to browse access information and find the actions they can take. Agents need examples that show how to build those screens with the shared React Foundation components, not just a catalog of individual controls.

## Solution and boundaries

Start with Roles to establish the patterns. Apply and refine them on Users and Permissions, then ship all three as the pilot. Share what repeats: page and action hierarchy, tables, loading, empty and error states, and permission-dependent controls. Keep Permissions read-only; preserve existing role and user operations.

Provide a short agent guide linking to semantic theme roles, public component imports, usage recipes, and production-backed Storybook examples. Separate rules, recommendations, and open decisions. Reuse existing Bootstrap theming, Storybook and review rather than creating a parallel catalog, component library or review service. Public account flows follow in [TICKET-00160](00160-TICKET.md). The release and checkout rename stay with [TASK-00599](../tasks/00599-TASK.md).

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Browse Roles, Users and Permissions | None | Existing list and detail reads where supported | No new events | Clear page hierarchy and loading, empty, denied and error states |
| Complete an available role or user action | Existing authorized operations | Existing target and authority reads and refreshes | Existing server events and audit only | Clear action, validation, confirmation and feedback where applicable |
| Apply the guide to another pilot screen | None | Consult the guide, public component exports and Storybook | None | A bounded production change that reuses applicable patterns |

## Validation and permissions

Keep existing server authorization and validation. UI visibility does not grant authority; managed roles and read-only Permissions remain protected. Preserve existing table capabilities and route ownership. Add no endpoints, search, domain events or application permissions. Use synthetic data in stories and design evidence.

## Acceptance and evidence

- All three screens ship in the pilot and share applicable patterns without forcing the same interactions on each screen.
- A fresh agent implements a bounded part of Users or Permissions from the guide without copying the Roles implementation. Independent review checks the change and records gaps in the guidance.
- Exercise changed workflows at narrow and wide widths in light and dark themes. Verify keyboard navigation, visible focus, and relevant failure and recovery states. Report what was not checked; screenshots and automated scans alone do not establish full accessibility.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00673](../tasks/00673-TASK.md) | Improve Roles and establish the pilot guide | ready-for-agent |
| [TASK-00674](../tasks/00674-TASK.md) | Improve Users using the pilot guide | ready-for-agent |
| [TASK-00675](../tasks/00675-TASK.md) | Improve the read-only Permissions catalog | ready-for-agent |
<!-- /planning:children -->

## Decisions and progress

The maintainer approved this pilot as the first delivery in [EPIC-00030](../epics/00030-EPIC.md). Reuse the [existing authority catalog and custom-role contract](00031-TICKET.md) and [shared frontend contract](00142-TICKET.md). TASK decomposition is next.
