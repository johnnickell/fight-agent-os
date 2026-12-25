---
name: php-backend-engineering
description: Implement a PHP use case or adapter using the target’s domain and application contracts.
---

# PHP Backend Engineering

Read the authorized use case, target conventions and [shared PHP guidance](../../docs/engineering/STANDARDS.md#php-use-cases).
Trace the existing caller, domain owner and persistence boundary.
Reuse the established [dispatch model](../../docs/engineering/STANDARDS.md#shared-services-and-bus-dispatch)
where adopted.

In the HTTP Action, MCP tool or Console command, validate input and check caller and target access.
Build the typed Command or Query and call the injected bus directly. Respect the package's
[sensitive input contract](../../docs/engineering/STANDARDS.md#sensitive-synchronous-operations-and-supplier-qualification).
Give the safe result or known outcome to the Responder or transport output. Surface errors safely.

Question each intermediary. Remove forwarding services. If a starter must coordinate AccessControl
commands, assemble a View from repeated lookups or infer a write's outcome, check the installed
package. Wire existing capabilities through configuration or report the gap to AccessControl.
Keep shared business logic out of both helpers and entry points.
Let handlers coordinate transactions, aggregates enforce invariants and subscribers react to
committed events. Keep reads free of business writes.

For forms submitted to PHP, [declare validation on the Action](../../docs/engineering/STANDARDS.md#from-php-action-to-formik)
and regenerate the supported client rules with the host's exporter.

Verify the result and meaningful failure path through the affected interface. Check rollback when
writes must succeed together. Return changed contracts, behavior and test results through [Work](../work/SKILL.md).
