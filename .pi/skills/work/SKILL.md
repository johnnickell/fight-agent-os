---
name: work
description: Implement or revise an approved TASK on a feature branch, verify it, and hand the committed work to independent review.
---

# Work

Apply the [native workflow rule](../../../harness/pi/WORKFLOW_RULE.md) and verify the bound assignment or
resolve [target context](../../../docs/engineering/PROJECT_CONTEXT.md#execution-and-substantive-planning-context)
for standalone Work. Read the target instructions and approved TASK/parents. Standalone Work stops at the
local commit and independent review handoff. A request to implement and open a PR goes to [Build](../build/SKILL.md)
in the same conversation; a bound Engineer returns to the coordinator, never takes over delivery.

- If assigned by Sync, follow the [integration assignment](../sync/references/integration.md) instead.
- If assigned only a [publication prerequisite](#supply-a-publication-prerequisite), use that route instead.

1. **Verify the checkout.** Use the target's [branch and checkout rules](../../../docs/engineering/EXECUTION.md#branches-and-commits).
   Verify origin, approval and blockers, exact branch/base/head, status and ownership. Keep the bound or saved
   checkout; never switch to main as a fallback. Use the [installed project runbook](../../../docs/engineering/PROJECT_ENVIRONMENTS.md#use-from-pi)
   for required lifecycle actions. Preserve unrelated work and use the assigned canonical TASK run
   for scratch. For standalone continuation, reuse the run that owns the work.
2. **Check the scope.** For revision, apply [Review](../../../docs/engineering/EXECUTION.md#review-handoff-intake)
   and [QA intake](../../../docs/engineering/EXECUTION.md#qa-handoff-intake). Check assigned defects against the
   [finding standard](../../../docs/engineering/REVIEW.md#findings-and-verdict). If the proof does not hold or the
   assignment mixes repair and independent work, return the concrete mismatch to the coordinator before editing.
   Do not change the shared repair count or write independent verdicts.
   Before editing, ask what is needed now and what can be deleted or reused. Check the standard library, native
   features and installed dependencies before adding code. Use one line if it is clear; stop at the smallest
   readable change that meets the contract. Remove superseded code in scope.
   Follow the [simplicity guidance](../../../docs/engineering/STANDARDS.md#module-depth-and-interface-simplicity):
   use `shortcut:` only for a deliberate tradeoff with a concrete limit, stating when it matters and how to upgrade.
3. **Implement and verify.** [Reuse applicable evidence and check consequential gaps](../../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable).
   Follow the target's engineering rules and reproduce confirmed bugs with a failing owning regression before repair.
   Load [PHP](../php-backend-engineering/SKILL.md), [React](../react-ui-engineering/SKILL.md) or
   [writing](../writing-for-agents/SKILL.md) guidance only when relevant. For material architecture changes,
   prepare and inspect [the applicable PR diagram](../../../docs/engineering/LANDING.md#architecture-diagrams-in-pr-descriptions).
   Apply bound [local exclusions](../../../docs/engineering/EXECUTION.md#operator-directed-local-verification-exclusions)
   before setup and check applicability against the actual diff. Use the target's gate and only its needed
   prerequisites; Agent OS uses [selected verification](../../../docs/engineering/BUILD.md#run-the-local-verification-passes).
   For changes to ingress itself, use the [disposable ingress fixture](../../../docs/engineering/PROJECT_ENVIRONMENTS.md#test-ingress-in-a-disposable-fixture).
   For a real shared-route obligation only, use [scoped ingress preparation](../../../docs/engineering/LOCAL_INGRESS.md#scoped-task-preparation-and-retirement),
   including its privilege and partial-effect rules. Follow [final verification](../../../docs/engineering/EXECUTION.md#run-and-report-the-checks)
   on the finished tree; do not also run an owning pass for the same inputs.
4. **Commit and hand off.** Record implementation and actual results in the TASK, not acceptance or closure.
   Use [readable handoffs](../../../docs/engineering/HANDOFFS.md#readable-handoff-text) and retain the
   [request and limits](../../../docs/engineering/HANDOFFS.md#carry-the-delivery-request). Record exact branch,
   tested tree, changed paths, original receipts, warnings/untested behavior, native resource and teardown facts,
   approved adversarial scope and next owner in the canonical TASK run. Stage only owned paths, inspect the
   staged diff, commit and record its full OID. Do not push or open a PR from an implementation assignment.

Verified work ends with `Next: /skill:review TASK-NNNNN — independent session required`, using the actual ID.
Incomplete work names its real prerequisite instead. A trusted worker returns the handoff to its coordinator.

## Supply a publication prerequisite

Use the existing Work assignment only when the coordinator names the exact commit, repository, branch, policy
base and permitted external effects from the operator's request. A Work binding or existing PR alone does not
authorize a push or draft. Verify the registered checkout and clean committed subject. Do not change source or
TASK status, consume a repair, mark ready, merge, or clean up the checkout.

Read the live remote ref and exact open PR before writing, including after interruption. An unreadable lookup
is not absence. Do not replace an unexpected branch head, PR, base or ready state. If the prerequisite is for a
repair on a held closeout draft, verify current independent Review and the exact existing draft URL, base and old
head. Push the exact reviewed candidate without force only if the ref still needs it and the update is safe.
Reuse that draft; never open a replacement. For an initial draft, create it only after observing the matching
remote head and an authoritative lookup proving no matching open PR exists.
After a lost response, read both effects again and finish only what is missing. Verify the same-repository PR's
URL, branch, base, full head and draft state. Save the observed state in the existing Work handoff without replacing
the original implementation proof. Return it and any remaining obstacle to Build for the waiting evidence owner.
