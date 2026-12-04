# Private checkout-link intent

![Two separate internal checkout-link commands observe outside a database transaction, then retain a proposal or commit pending intent.](intent-flow.png)

Existing internal implementation at `d6122822cde2488e631079224416e1ae1408b983`. [Editable](intent-flow.py).
Dotted arrows show runtime calls or data. Numbers distinguish preparation from a later confirmation; preparation
never dispatches confirmation. The bus-to-handler arrows compress the configured in-process command pipeline.

| Step | Source at that revision | What happens |
|---|---|---|
| 1, 2 | [Checkout-link composition](../../../config/application/checkout-link.php) | Registers both commands on the existing bus. It registers no external entry for either. |
| 1a, 2a | [Inspection](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php) and [installed observer](../../../src/Adapter/Installation/ApprovedRootCheckoutObserver.php) | Collects exact observations outside the transaction. The installed observer only reports read-only evidence. |
| 1b–c | [Preparation](../../../src/Application/Workspace/Checkout/CommandHandler/PrepareCheckoutLinkHandler.php) | Locks the scope and stores a proposal; no paths or IDs are reserved. |
| 2b–c | [Intent admission](../../../src/Application/Workspace/Checkout/CommandHandler/LinkCheckoutHandler.php) and [journal](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutLinkJournal.php) | Finds the original pending operation on exact retry. Otherwise it compares fresh evidence and commits one intent, its reservations and audit together. |

This diagram traces current source. PostgreSQL tests use injected native-write observations to exercise the
private flow. Public preview stays read-only and is not shown. There is no native writer, phase transport,
marker publication, finalization, or designation to show. See the [registration runbook](../REPOSITORY_REGISTRATION.md#private-first-link-preparation-and-intent).
