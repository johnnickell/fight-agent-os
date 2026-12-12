# Confirm a checkout link

![Preview and confirm a checkout link through separate authenticated entries, fresh mount observation, and one PostgreSQL transaction](checkout-link-flow.png)

Existing implementation at `63045d52f46dbb80aebcf42a92c70a85adb91041`. The [editable Python view](checkout-link-flow.py)
illustrates a source trace, not measured runtime or proof of correctness. Retrieve any anchor as it existed in
that revision with `git show 63045d52f46dbb80aebcf42a92c70a85adb91041:<repo-relative-path>`.

| Steps | Source trace |
| --- | --- |
| 1, 5 | [`PreviewCheckoutLinkAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Projects/PreviewCheckoutLinkAction.php) and [`LinkCheckoutAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Projects/LinkCheckoutAction.php) declare independent permissions and dispatch through the configured query and command buses. [`config/application/checkout-link.php`](../../../config/application/checkout-link.php) binds the registered handlers and the read-only observer. |
| 2–4 | [`PreviewCheckoutLinkHandler::handle`](../../../src/Application/Workspace/Checkout/QueryHandler/PreviewCheckoutLinkHandler.php) owns Project, Host and physical claim reads. It uses [`InspectCheckoutLink::observe`](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php) for approved-location evidence and [`CheckoutSourceMatch`](../../../src/Domain/Workspace/Checkout/CheckoutSourceMatch.php) to classify loaded facts. It may issue an opaque confirmation but does not write. The HTTP responder presents only safe evidence. |
| 3, 6 | [`ApprovedRootCheckoutObserver::observe`](../../../src/Adapter/Installation/ApprovedRootCheckoutObserver.php) uses the verified mount to observe current Git and directory facts. Canonical Host locators key claims; activation and object observations qualify use, not identity. [`LinkCheckoutHandler::handle`](../../../src/Application/Workspace/Checkout/CommandHandler/LinkCheckoutHandler.php) loads current facts and calls [`CheckoutLinkConfirmation::require`](../../../src/Application/Workspace/Checkout/CheckoutLinkConfirmation.php) to check exact actor-bound consent before writing. |
| 7–8 | [`LinkCheckoutHandler::handle`](../../../src/Application/Workspace/Checkout/CommandHandler/LinkCheckoutHandler.php) advances the revision, verifies the Checkout claim, and adds the links and audit in one transaction. [`PostgresCheckoutRepository::add`](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutRepository.php) claims the canonical Host location and the activation-bound common-directory observation across Projects. [`PostgresWorktreeRepository::add`](../../../src/Adapter/Persistence/Workspace/Worktree/PostgresWorktreeRepository.php) refuses a claimed Host path or an already linked Worktree observation in the verified Checkout activation. The handler publishes success events only after commit; a current authorized list is the recovery path after a lost reply. |

This view stops at the first-link boundary. It omits separate list/designation entries, detailed audit storage,
error mapping and runtime startup. It does not depict Git writes, manual reconfirmation or future Dashboard consumers.
See the [registration runbook](../REPOSITORY_REGISTRATION.md#confirm-list-and-designate-physical-links) for safe views and availability limits.

## Checkout reconciliation flow

**Existing implementation at `01be459ed1f07e66c74edc861e24612e55d43fd1`.** The match request explains what will
change; the separately authorized relink request rechecks that exact consent before it writes to PostgreSQL.
See the [registration guide](../REPOSITORY_REGISTRATION.md#reconcile-a-checkout-or-change-a-registration) for
permissions, request fields and available outcomes. [Editable diagram](checkout-reconciliation.py).

![Existing checkout match and confirmed relink request flow](checkout-reconciliation.png)

### Reconciliation source trace

The links identify the implementation at the full revision above (`git show REVISION:path`). Dotted arrows
show runtime calls or results inferred from source. Bus hops are indirect and do not imply static dependencies.
Steps P1–P3 cover a preview; C1–C4 cover a later, separately admitted command. Both handlers use the same read-only
observation (E1) and the same domain continuity rules. An early refusal may skip some reads or checks.

| Step | Source and meaning |
|---|---|
| P1, C1 | [Routes](../../../config/routes/01-api-v1.php), [ExplainCheckoutMatchAction::handle](../../../src/Adapter/Http/Action/Api/V1/Projects/ExplainCheckoutMatchAction.php), [RelinkCheckoutAction::handle](../../../src/Adapter/Http/Action/Api/V1/Projects/RelinkCheckoutAction.php) and [bus bindings](../../../config/application/checkout-link.php): matched Actions admit their respective permission and Workspace scope, then dispatch typed messages through the configured buses. |
| P2–P3 | [ExplainCheckoutMatchHandler::handle](../../../src/Application/Workspace/Checkout/QueryHandler/ExplainCheckoutMatchHandler.php) loads registration and claim facts, then evaluates the requested match. A qualified proposal includes [typed impact facts](../../../src/Application/Workspace/Checkout/View/CheckoutLinkImpact.php) for the selected Checkout's Worktrees. The Action passes the view to [CheckoutMatchResponder](../../../src/Adapter/Http/Responder/Api/V1/Projects/CheckoutMatchResponder.php), which maps the safe facts to JSON. |
| C2 | [RelinkCheckoutHandler::confirm](../../../src/Application/Workspace/Checkout/CommandHandler/RelinkCheckoutHandler.php) loads current registrations and checks retained and observed claims. [CheckoutLinkConfirmation](../../../src/Application/Workspace/Checkout/CheckoutLinkConfirmation.php) verifies actor, expiry, revisions, fresh evidence and exact shared impact without using JSON keys. A changed proposal is refused. Preview and confirmation each load the claim facts they need; the [Worktree reuse rules](../../../src/Domain/Workspace/Worktree/Worktree.php) decide which recorded observations can be reused. |
| E1 | [InspectCheckoutLink](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php) uses the configured [ApprovedRootCheckoutObserver::observe](../../../src/Adapter/Installation/ApprovedRootCheckoutObserver.php). Both handlers decide continuity through [Worktree::reconfirm and canBeReplacedBy](../../../src/Domain/Workspace/Worktree/Worktree.php). A move needs separate working-directory continuity; a linked Worktree remount needs separate common-directory continuity. Git is observed, not written. |
| C3–C4 | [RelinkCheckoutHandler::handle](../../../src/Application/Workspace/Checkout/CommandHandler/RelinkCheckoutHandler.php) advances the Project revision and writes the linked state and audit through the [configured shared unit of work](../../../config/common/persistence.php). The [checkout repository](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutRepository.php), [Worktree repository](../../../src/Adapter/Persistence/Workspace/Worktree/PostgresWorktreeRepository.php) and [link audit](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutLinkAudit.php) share the connection. The handler dispatches `CheckoutRelinked` only after commit returns. A post-commit failure does not undo the write. |

Scope: the match preview and confirmed relink only. Repository reads are grouped; they may occur at different
points in a request. The figure omits request and response plumbing, failed-admission and rollback branches,
lifecycle and source changes, and post-commit consumers. It is a source trace, not a runtime measurement or
independent acceptance.
