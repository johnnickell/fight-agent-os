---
name: work
description: Implement an authorized change and verify it in the assigned checkout.
---

# Work

Prefer clear names and types. Explain only [non-obvious constraints](../../docs/engineering/STANDARDS.md#code-and-comments).

Read the assigned checkout's instructions and TASK. Confirm the starting revision, requested
change and permission to edit. Preserve unrelated work.
For PHP or React, apply the [shared use-case conventions](../../docs/engineering/STANDARDS.md#shared-use-case-conventions) to the slice you touch.

Before coding, ask what can be deleted or reused. Could the standard library, a native feature,
an installed dependency or one clear line solve it? Stop at the [simplest complete solution](../../docs/engineering/STANDARDS.md#module-depth-and-interface-simplicity).
Remove superseded code. Skip speculative abstractions, extra dependencies, boilerplate and duplicate checks.
Reserve `shortcut:` for a deliberate tradeoff. Name its limit, when it matters and how to upgrade.

Test changed behavior. Reproduce defects first. For errors, check that the application catches them
and gives the user a useful, safe message. [Adversarial tests and fault injection](../../docs/engineering/QA.md#scenario-scope)
require explicit operator approval.

Run the target's [applicable checks](../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable).
When services are needed, run `fight-project SLUG up TASK-ID` and use the
[returned URLs](../../docs/engineering/PROJECT_ENVIRONMENTS.md). For ingress changes use the
[disposable fixture](../../docs/engineering/PROJECT_ENVIRONMENTS.md#test-ingress-in-a-disposable-fixture).

Commit the authorized changes and return the checkout, commit, changes, checks and any remaining gaps to Build.
