# Confirm a checkout link

![Preview and confirm a checkout link through separate authenticated entries, fresh mount observation, and one PostgreSQL transaction](checkout-link-flow.png)

Existing implementation at `7070beb16e9a3f52a89c6d3c3b5e43dee7f860ab`. The [editable Python view](checkout-link-flow.py)
illustrates a source trace, not measured runtime or proof of correctness. Retrieve any anchor as it existed in
that revision with `git show 7070beb16e9a3f52a89c6d3c3b5e43dee7f860ab:<repo-relative-path>`.

| Steps | Source trace |
| --- | --- |
| 1, 5 | [`PreviewCheckoutLinkAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Projects/PreviewCheckoutLinkAction.php) and [`LinkCheckoutAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Projects/LinkCheckoutAction.php) declare independent permissions and dispatch through the configured query and command buses. [`config/application/checkout-link.php`](../../../config/application/checkout-link.php) binds the registered handlers and the read-only observer. |
| 2–4 | [`PreviewCheckoutLinkHandler::handle`](../../../src/Application/Workspace/Checkout/QueryHandler/PreviewCheckoutLinkHandler.php) calls [`InspectCheckoutLink::preview`](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php). Preview can issue an opaque confirmation but does not write. The HTTP responder presents only safe evidence. |
| 3, 6 | [`ApprovedRootCheckoutObserver::observe`](../../../src/Adapter/Installation/ApprovedRootCheckoutObserver.php) uses the verified mount to observe current Git and directory facts. Canonical Host locators key claims; activation and object observations qualify use, not identity. [`InspectCheckoutLink::confirm`](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php) observes again and checks the exact actor-bound consent and revisions before the handler writes. |
| 7–8 | [`LinkCheckoutHandler::handle`](../../../src/Application/Workspace/Checkout/CommandHandler/LinkCheckoutHandler.php) advances the revision, checks the canonical claim, and adds the links and audit through the shared transaction. A stale existing claim cannot supply a new Checkout ID. The handler publishes success events only after commit; a current authorized list is the recovery path after a lost reply. |

This view stops at the first-link boundary. It omits separate list/designation entries, detailed audit storage,
error mapping and runtime startup. It does not depict Git writes, manual reconfirmation or future Dashboard consumers.
See the [registration runbook](../REPOSITORY_REGISTRATION.md#confirm-list-and-designate-physical-links) for safe views and availability limits.
