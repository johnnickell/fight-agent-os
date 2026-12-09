# Confirm a checkout link

![Preview and confirm a checkout link through separate authenticated entries, fresh mount observation, and one PostgreSQL transaction](checkout-link-flow.png)

Existing implementation at `bb664b60d2f13674aa6581b3a3ccf05665d63b9f`. The [editable Python view](checkout-link-flow.py)
illustrates a source trace, not measured runtime or proof of correctness. Retrieve any anchor as it existed in
that revision with `git show bb664b60d2f13674aa6581b3a3ccf05665d63b9f:<repo-relative-path>`.

| Steps | Source trace |
| --- | --- |
| 1, 5 | [`PreviewCheckoutLinkAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Projects/PreviewCheckoutLinkAction.php) and [`LinkCheckoutAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Projects/LinkCheckoutAction.php) declare independent permissions and dispatch through the configured query and command buses. [`config/application/checkout-link.php`](../../../config/application/checkout-link.php) binds the registered handlers and the read-only observer. |
| 2–4 | [`PreviewCheckoutLinkHandler::handle`](../../../src/Application/Workspace/Checkout/QueryHandler/PreviewCheckoutLinkHandler.php) calls [`InspectCheckoutLink::preview`](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php). Preview can issue an opaque confirmation but does not write. The HTTP responder presents only safe evidence. |
| 3, 6 | [`ApprovedRootCheckoutObserver::observe`](../../../src/Adapter/Installation/ApprovedRootCheckoutObserver.php) uses the verified mount to observe current Git and directory facts. Canonical Host locators key claims; activation and object observations qualify use, not identity. [`InspectCheckoutLink::confirm`](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php) observes again and checks the exact actor-bound consent and revisions before the handler writes. |
| 7–8 | [`LinkCheckoutHandler::handle`](../../../src/Application/Workspace/Checkout/CommandHandler/LinkCheckoutHandler.php) advances the revision, verifies the Checkout claim, and adds the links and audit in one transaction. [`PostgresCheckoutRepository::add`](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutRepository.php) claims the canonical Host location and the activation-bound common-directory observation across Projects. [`PostgresWorktreeRepository::add`](../../../src/Adapter/Persistence/Workspace/Worktree/PostgresWorktreeRepository.php) refuses a claimed Host path or an already linked Worktree observation in the verified Checkout activation. The handler publishes success events only after commit; a current authorized list is the recovery path after a lost reply. |

This view stops at the first-link boundary. It omits separate list/designation entries, detailed audit storage,
error mapping and runtime startup. It does not depict Git writes, manual reconfirmation or future Dashboard consumers.
See the [registration runbook](../REPOSITORY_REGISTRATION.md#confirm-list-and-designate-physical-links) for safe views and availability limits.

## Checkout reconciliation flow

**Existing implementation at `797bf454390881c921a898d316de2a6f35d0e80d`.** The match request explains what will
change; the separately authorized relink request rechecks that exact consent before it writes to PostgreSQL.
See the [registration guide](../REPOSITORY_REGISTRATION.md#reconcile-a-checkout-or-change-a-registration) for
permissions, request fields and available outcomes. [Editable diagram](checkout-reconciliation.py).

![Existing checkout match and confirmed relink request flow](checkout-reconciliation.png)

### Reconciliation source trace

The links identify the implementation at the full revision above (`git show REVISION:path`). Dotted arrows
show runtime calls or results inferred from source. Bus hops are indirect and do not imply static dependencies.
Steps P1–P3 cover a preview; C1–C4 cover a later, separately admitted command. E1–E2 are checks used during
both requests; an early refusal need not reach E2.

| Step | Source and meaning |
|---|---|
| P1, C1 | [Routes](../../../config/routes/01-api-v1.php), [ExplainCheckoutMatchAction::handle](../../../src/Adapter/Http/Action/Api/V1/Projects/ExplainCheckoutMatchAction.php), [RelinkCheckoutAction::handle](../../../src/Adapter/Http/Action/Api/V1/Projects/RelinkCheckoutAction.php) and [bus bindings](../../../config/application/checkout-link.php): matched Actions admit their respective permission and Workspace scope, then dispatch typed messages through the configured buses. |
| P2–P3 | [ExplainCheckoutMatchHandler](../../../src/Application/Workspace/Checkout/QueryHandler/ExplainCheckoutMatchHandler.php) calls `explain()` in [InspectCheckoutLink](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php). A qualified proposal includes [typed impact facts](../../../src/Application/Workspace/Checkout/CheckoutLinkImpact.php) for the selected Checkout's Worktrees. The Action passes the view to [CheckoutMatchResponder](../../../src/Adapter/Http/Responder/Api/V1/Projects/CheckoutMatchResponder.php), which maps the safe facts to JSON. |
| C2 | [RelinkCheckoutHandler::handle](../../../src/Application/Workspace/Checkout/CommandHandler/RelinkCheckoutHandler.php) calls `confirmRelink()` before writing. [CheckoutLinkConfirmation](../../../src/Application/Workspace/Checkout/CheckoutLinkConfirmation.php) verifies the actor, expiry, revisions, fresh observations and exact shared impact without using JSON keys. A changed proposal is refused. |
| E1–E2 | [InspectCheckoutLink](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php) uses the configured [ApprovedRootCheckoutObserver::observe](../../../src/Adapter/Installation/ApprovedRootCheckoutObserver.php) and applies [Worktree::reconfirm and canBeReplacedBy](../../../src/Domain/Workspace/Worktree/Worktree.php). A move needs separate working-directory continuity; a linked Worktree remount needs separate common-directory continuity. Git is observed, not written. |
| C3–C4 | [RelinkCheckoutHandler::handle](../../../src/Application/Workspace/Checkout/CommandHandler/RelinkCheckoutHandler.php) advances the Project revision and writes the linked state and audit through the [configured shared unit of work](../../../config/common/persistence.php). The [checkout repository](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutRepository.php), [Worktree repository](../../../src/Adapter/Persistence/Workspace/Worktree/PostgresWorktreeRepository.php) and [link audit](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutLinkAudit.php) share the connection. The handler dispatches `CheckoutRelinked` only after commit returns. A post-commit failure does not undo the write. |

Scope: the match preview and confirmed relink only. The figure omits request and response plumbing, repository
reads during preview, the failed-admission and rollback branches, lifecycle and source changes, and post-commit
consumers. It is a source trace, not a runtime measurement or independent acceptance.
