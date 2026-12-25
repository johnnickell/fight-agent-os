---
name: qa
description: Independently check the accepted candidate through the interfaces people use.
---

# QA

Start from the reviewed commit, checkout, TASK, prior results and fixture permissions.
Read the target's instructions. Reuse matching evidence. For each [additional check](../../docs/engineering/QA.md#scenario-scope),
identify a realistic failure, its consequence and what the check would establish.

Exercise the remaining behavior independently. Prepare and retire your own authorized disposable
fixtures with [fight-project](../../docs/engineering/PROJECT_ENVIRONMENTS.md). Use returned URLs.
Test ingress changes in the [isolated fixture](../../docs/engineering/PROJECT_ENVIRONMENTS.md#test-ingress-in-a-disposable-fixture).
Capture [screenshots](../../docs/engineering/QA.md#visual-evidence) only for visual criteria.

Leave implementation and publication to their owners. Return the revision, observed results,
fixture cleanup and PASS, FAIL or INCOMPLETE to Build.
Give reproduction steps for a failure or the missing observation for an incomplete check.
