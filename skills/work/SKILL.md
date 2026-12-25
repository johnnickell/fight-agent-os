---
name: work
description: Implement an authorized change and verify it in the assigned checkout.
---

# Work

Read the assigned checkout's instructions and TASK. Confirm the starting revision, requested
change and permission to edit. Preserve unrelated work.

Prefer deletion, existing tools or a native feature. Make the [smallest change](../../docs/engineering/STANDARDS.md#module-depth-and-interface-simplicity)
that meets the criteria. Test the behavior that changed. For a defect, reproduce it first.

Run the target's [applicable checks](../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable).
When services are needed, run `fight-project SLUG up TASK-ID` and use the
[returned URLs](../../docs/engineering/PROJECT_ENVIRONMENTS.md). For ingress changes use the
[disposable fixture](../../docs/engineering/PROJECT_ENVIRONMENTS.md#test-ingress-in-a-disposable-fixture).

Commit the authorized changes and return the checkout, commit, changes, checks and any remaining gaps to Build.
