---
name: work
description: Implement or revise an approved TASK on a feature branch, verify it, and hand the committed work to independent review.
---

# Work

Read the target's instructions, TASK/parent, Board and [execution standards](../../../docs/engineering/EXECUTION.md).
Resolve [project context](../../../docs/engineering/PROJECT_CONTEXT.md); never substitute provider policy for the
target's own gates. Follow the [native workflow rule](../../../harness/pi/WORKFLOW_RULE.md).

For a fresh Engineer assigned by real [Sync](../sync/SKILL.md), follow its
[integration assignment](../sync/references/integration.md) instead of implementing new behavior or routing a
successful integration to Review. Preserve original acceptance reports; return the committed, verified handoff
to Sync for automatic Land. A prompt cannot promote this Engineer into Sync or authorize dispatch/publication.
Ordinary new implementation and repairs follow the procedure below. When an existing Build assigns only a
[publication prerequisite](#supply-a-publication-prerequisite), use that section instead of implementing or closing work.
Ordinary new implementation and repairs retain the complete sequence below. Standalone Work stops at the
local commit and review handoff. When the operator asks to implement and open a PR, use [Build](../build/SKILL.md)
in the same conversation so it can assign fresh Work and retain delivery. A bound Engineer does not take over
coordination; follow the assignment and carry the [request and limits](../../../docs/engineering/HANDOFFS.md#carry-the-delivery-request)
in the Work handoff without taking on later effects.

1. Verify origin, TASK approval and blockers, branch, base, status and active ownership. Apply the
   [checkout rules](../../../docs/engineering/EXECUTION.md#branches-and-commits). Keep a trusted stage or
   saved Work checkout for the requested TASK. For fresh Work, use an explicitly requested checkout when present;
   otherwise reuse an eligible isolated TASK checkout or use the target's
   [layout support](../../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support) for a fresh allocation. Use main only
   with explicit `--checkout /absolute/registered/checkout`. Pi's starting directory need not be the selected
   checkout: use absolute tool paths and run shell commands from the selected checkout. If it is unsafe or
   allocation fails, stop without falling back to main. Preserve unrelated work. Keep scratch in
   canonical `.runs/tasks/<TASK-ID>/runs/<run>/`, outside disposable checkouts. Use the assigned run for a
   delegated stage; a standalone Work allocates a unique run and reuses it on continuation. A different TASK or
   skill selected earlier does not require a new session or another approval for the requested work.
2. On revision read canonical base `.runs/reviews/<TASK-ID>/review.md` and current QA report. Trace each current
   finding against the exact subject. A Build repair assignment names the confirmed findings it owns in `request.md`.
   Before acting, reconcile the declared scope with the instructions. If a free assignment also directs a
   confirmed fix, or a repair combines conflicting scopes, report the contradiction to Build and do not start
   that assignment. Build can send the independent work separately at unchanged usage. Missing evidence
   routes to its owner, not a speculative repair. Do not change repair usage or repair an unchanged accepted
   implementation just to supply missing evidence.
3. Follow the target's resolved runtime/resource procedure; a library need not run Agent OS services.
   Before setup, reconcile any [bound local exclusions](../../../docs/engineering/EXECUTION.md#operator-directed-local-verification-exclusions).
   Prepare only the remaining checks' prerequisites. Recheck applicability against the actual implementation
   diff and report what stayed untested.
   For Agent OS, use the [selected gate runbook](../../../docs/engineering/BUILD.md#run-the-local-verification-passes)
   to resolve the original selection for the approved comparison ref and find the owning prerequisites.
   If only Planning and Pi Harness remain, use their standalone setup on a miss; no application or HTTPS
   setup is needed. When just a subset of app checks remains, use its owning setup, including any required
   smoke prerequisites even if Frontend checks are excluded. Use the
   [private verification procedure](../../../docs/engineering/RESOURCE_LIFECYCLE.md#prepare-an-isolated-task-for-private-verification)
   for ordinary isolated PHP and HTTPS smoke. Reserve the [shared preview](../../../docs/engineering/RESOURCE_LIFECYCLE.md#build-and-browse-an-isolated-agent-os-checkout)
   for obligations that need the real route; private smoke does not prove that route. `bin/up`/`bin/down` select main; `--worktree SELECTOR` selects a
   registered disposable project. Reuse that project across roles/repairs when needed. No resource receipt, branch/PID or worker-registration gate. Keep active-role
   evidence, not permanent source copies; source/Git holds cannot suppress explicit Docker teardown. Use the
   shared guarded Worktrunk remover for owned fixtures too: the exact repository down hook runs unattended
   after effective-hook inspection, without persistent approval. Unknown/user/changed hooks retain source only.
   When a remaining check needs shared HTTPS, follow [scoped ingress preparation/retirement](../../../docs/engineering/LOCAL_INGRESS.md#scoped-task-preparation-and-retirement):
   reuse the existing supplier, explicitly prepare exact leaves with its CA, render planned QA paths before
   allocation, preserve peer blocks and use supported full-test/graceful-reload tools with existing privilege.
   Routine authorized setup is not blanket human-only; no implicit trust/DNS/settings or shared-service restart.
   On macOS, explicit authorization can use the runbook's native administrator dialog for an exact digest/master-
   bound full-test/HUP command; credentials stay in the OS dialog, with no persistent permissions or restart.
   A `sudo -n` denial alone does not block that path. Respect cancellation and reconcile partial effects.
   Qualify genuinely missing capability/privilege and hold readiness honestly. On teardown remove the app route first;
   retain referenced leaves until verified scoped unload/reload. Report exact created/removed/held names and
   include digests independently of Docker/source cleanup.
4. Implement only accepted behavior. At intake, [choose checks for the deliverable](../../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable).
   Apply the [QA scenario scope](../../../docs/engineering/QA.md#scenario-scope) and carry any approved adversarial scope into the Work handoff.
   Translate inherited manual steps into agent-run checks without changing the required outcome or dropping live evidence.
   Use [PHP backend engineering](../php-backend-engineering/SKILL.md) for PHP use cases and entry adapters. Use [React UI engineering](../react-ui-engineering/SKILL.md) for production React work. Apply each within the target's conventions. For Agent OS PHP work, apply the shared
   [architecture contract](../../../docs/engineering/STANDARDS.md#architecture) and explicit ADR amendments,
   distinguishing approved target, current source and qualified supplier capabilities. Do not copy a conflicting
   source pattern or silently weaken policy; name the scoped correction/supplier owner when blocked.
   Reproduce confirmed bugs with a failing owning regression before repair.
   Test owned product behavior; qualify infrastructure with its own tools, not application tests of tooling.
   For material ownership, dependency-direction or runtime-flow changes, prepare the relevant maintained
   diagram and revision-linked authoring material under [PR diagram guidance](../../../docs/engineering/LANDING.md#architecture-diagrams-in-pr-descriptions);
   omit an unhelpful diagram for non-material changes. Render and inspect authored/changed diagrams using the
   target's format; apply [Mermaid validation](../../../docs/engineering/DIAGRAMS.md#mermaid-validation) to Mermaid
   documentation and prepared PR copies. This preparation grants no publication authority.
   Use [quality guidance](../../../docs/engineering/QUALITY.md) as needed and
   [Writing for Agents](../writing-for-agents/SKILL.md) for instruction changes. Keep affected current docs accurate.
5. Run focused checks during iteration, refresh affected planning views, check `git diff --check` and run **one
   final target gate** on frozen implementation. Follow the target's
   [verification command and evidence policy](../../../docs/engineering/EXECUTION.md#verification-and-evidence),
   including when to select all passes or force a fresh run. Record exact subjects, counts, warnings, failures
   and incomplete criteria. Later roles [report reuse](../../../docs/engineering/EXECUTION.md#gate-evidence-reuse) instead of
   repeating a passing suite for a role/commit/metadata change. Work cannot supply independent Review or QA.
6. Record implementation/results in the TASK and a readable ignored handoff: branch/head, changed paths,
   fresh/reused evidence, Compose project/config and minimal teardown locator, removed/remaining native
   resources, deliverable type, current versus future checks, precise blockers and the next agent-owned verification action. These are TASK/handoff evidence, not an authored Board update;
   follow the [routing boundary](../../../planning/CONVENTIONS.md#authored-routing-boundary). Do not add an assessment,
   acceptance or delivery-pending checkpoint to Board/Roadmap/README merely to record progress.
   Preserve evidence still needed by independent roles. Stage only owned paths, inspect the staged diff, commit
   and return to the coordinator or operator. The implementation assignment grants no push, PR, approval, merge,
   release or deployment.

Follow [handoff rules](../../../docs/engineering/HANDOFFS.md). Verified committed work ends with
`Next: /skill:review TASK-NNNNN — independent session required` using the actual ID. Incomplete work names its
real continuation/prerequisite, not a green handoff. Any later authorized closure includes eligible parent
rollup and generated views; Work does not close its own unaccepted TASK.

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
