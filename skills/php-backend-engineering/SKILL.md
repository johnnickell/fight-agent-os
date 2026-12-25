---
name: php-backend-engineering
description: Implement a PHP use case or adapter using the target’s domain and application contracts.
---

# PHP Backend Engineering

Read the authorized use case, target conventions and [shared PHP guidance](../../docs/engineering/STANDARDS.md#php-use-cases).
Trace the existing caller, domain owner and persistence boundary.
Reuse the established [dispatch model](../../docs/engineering/STANDARDS.md#shared-services-and-bus-dispatch)
where adopted.

Keep input mapping and caller admission in the adapter. Dispatch a typed command or query.
Let the handler coordinate the transaction and the aggregate enforce its invariants. Keep subscribers
focused on reactions to committed events. Keep reads free of business writes.

For forms submitted to PHP, [declare validation on the Action](../../docs/engineering/STANDARDS.md#from-php-action-to-formik)
and regenerate the supported client rules with the host's exporter.

Verify the result and meaningful failure path through the affected interface. Check rollback when
writes must succeed together. Return changed contracts, behavior and test results through [Work](../work/SKILL.md).
