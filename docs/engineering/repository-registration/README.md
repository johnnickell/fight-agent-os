# Checkout reconciliation flow

**Existing implementation at `1484e7e1a2f4d998f28673666b70d4b329bdbb7b`.** The match request explains what will
change; the separately authorized relink request rechecks that exact consent before it writes to PostgreSQL.
See the [registration guide](../REPOSITORY_REGISTRATION.md#reconcile-a-checkout-or-change-a-registration) for
permissions, request fields and available outcomes. [Editable diagram](checkout-reconciliation.py).

![Existing checkout match and confirmed relink request flow](checkout-reconciliation.png)

## Source trace

The links identify the implementation at the full revision above (`git show REVISION:path`). Dotted arrows
show runtime calls or results inferred from source. Bus hops are indirect and do not imply static dependencies.
Steps P1–P3 cover a preview; C1–C4 cover a later, separately admitted command. E1–E2 are checks used during
both requests; an early refusal need not reach E2.

| Step | Source and meaning |
|---|---|
| P1, C1 | [Routes](../../../config/routes/01-api-v1.php), [ExplainCheckoutMatchAction::handle](../../../src/Adapter/Http/Action/Api/V1/Projects/ExplainCheckoutMatchAction.php), [RelinkCheckoutAction::handle](../../../src/Adapter/Http/Action/Api/V1/Projects/RelinkCheckoutAction.php) and [bus bindings](../../../config/application/checkout-link.php): matched Actions admit their respective permission and Workspace scope, then dispatch typed messages through the configured buses. |
| P2–P3 | [ExplainCheckoutMatchHandler](../../../src/Application/Workspace/Checkout/QueryHandler/ExplainCheckoutMatchHandler.php) calls `explain()` in [InspectCheckoutLink](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php). The Action passes the safe view to [CheckoutMatchResponder](../../../src/Adapter/Http/Responder/Api/V1/Projects/CheckoutMatchResponder.php); only a selected qualified replacement lists the retained Worktrees and their post-replacement availability and designation. |
| C2 | [RelinkCheckoutHandler::handle](../../../src/Application/Workspace/Checkout/CommandHandler/RelinkCheckoutHandler.php) calls `confirmRelink()` before writing. [CheckoutLinkConfirmation](../../../src/Application/Workspace/Checkout/CheckoutLinkConfirmation.php) verifies the actor, expiry, revisions, observations and exact replacement impact. A changed proposal is refused. |
| E1–E2 | [InspectCheckoutLink](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php) uses the configured [ApprovedRootCheckoutObserver::observe](../../../src/Adapter/Installation/ApprovedRootCheckoutObserver.php) and applies [Worktree::reconfirm and canBeReplacedBy](../../../src/Domain/Workspace/Worktree/Worktree.php). An identity-preserving move needs separate working-directory continuity, not a matching primary layout. Git is observed, not written. |
| C3–C4 | [RelinkCheckoutHandler::handle](../../../src/Application/Workspace/Checkout/CommandHandler/RelinkCheckoutHandler.php) advances the Project revision and writes the linked state and audit through the [configured shared unit of work](../../../config/common/persistence.php). The [checkout repository](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutRepository.php), [Worktree repository](../../../src/Adapter/Persistence/Workspace/Worktree/PostgresWorktreeRepository.php) and [link audit](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutLinkAudit.php) share the connection. The handler dispatches `CheckoutRelinked` only after commit returns. A post-commit failure does not undo the write. |

Scope: the match preview and confirmed relink only. The figure omits request and response plumbing, repository
reads during preview, the failed-admission and rollback branches, lifecycle and source changes, and post-commit
consumers. It is a source trace, not a runtime measurement or independent acceptance.
