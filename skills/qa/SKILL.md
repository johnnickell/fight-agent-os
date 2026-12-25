---
name: qa
description: Independently check the accepted candidate through the interfaces people use.
---

# QA

Start from the reviewed commit, checkout, TASK, prior results and fixture permissions.
Read the target's instructions. Reuse matching evidence. For each extra check, identify a realistic
failure, its consequence and what remains unknown. For errors, verify the user gets a safe, useful
message. [Adversarial tests and infrastructure fault injection](../../docs/engineering/QA.md#scenario-scope)
are opt-in. Omit them without a hold or repair unless the operator expressly requested them.

Exercise the remaining behavior independently. Use `fight-project` to prepare and retire your own
[authorized disposable fixture](../../docs/engineering/PROJECT_ENVIRONMENTS.md#prepare-and-retire-a-disposable-qa-fixture). Use returned URLs.
Test ingress changes in the [isolated fixture](../../docs/engineering/PROJECT_ENVIRONMENTS.md#test-ingress-in-a-disposable-fixture).
Capture [screenshots](../../docs/engineering/QA.md#visual-evidence) only for visual criteria.

Leave implementation and publication to their owners. Return the revision, observed results,
fixture cleanup and [verdict](../../docs/engineering/QA.md#dispositions-and-repair-routing) to Build.
Report PASS, FAIL with reproduction steps, or INCOMPLETE with the missing observation.
Use N/A only when no behavioral check applies and explain why for each criterion.
