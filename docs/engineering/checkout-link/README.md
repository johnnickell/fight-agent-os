# Private checkout-link phases

![Internal checkout-link phases: prepare, admit, finalize under a writer boundary, and read the original result.](intent-flow.png)

[Editable diagram](intent-flow.py). Dotted arrows show calls or data, not network access. The trace extends the
intent flow introduced at `d6122822cde2488e631079224416e1ae1408b983`; finalization is the TASK-00079 Work change
based on `78b8c0ece0097548f793aca4059d64d5bacce455`. The numbers separate interactions: no earlier step implies a
later one ran.

| Step | Source | What happens |
|---|---|---|
| 1 | [Preparation](../../../src/Application/Workspace/Checkout/CommandHandler/PrepareCheckoutLinkHandler.php) and [inspection](../../../src/Application/Workspace/Checkout/InspectCheckoutLink.php) | Observe before opening the database transaction. Lock the scope and store a proposal without reserving paths or IDs. |
| 2 | [Intent admission](../../../src/Application/Workspace/Checkout/CommandHandler/LinkCheckoutHandler.php) and [journal](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutLinkJournal.php) | Re-observe and verify the exact proposal, then commit the pending operation, reservations and intent audit together. An exact admitted retry does not repeat this transaction. |
| 3 | [Finalization](../../../src/Application/Workspace/Checkout/CommandHandler/FinalizeCheckoutLinkHandler.php), [writer boundary](../../../src/Application/Workspace/Checkout/CheckoutLinkWriterBoundary.php) and [linked persistence](../../../src/Adapter/Persistence/Workspace/Checkout/PostgresCheckoutLinks.php) | Accept readback only under current admission and Host exclusion. Recheck exact evidence and reservation under the database fence; commit both links, original result and initial locator history before emitting events. |
| 4 | [Status query](../../../src/Application/Workspace/Checkout/QueryHandler/GetCheckoutLinkResultHandler.php) | On a separately admitted read, recover the original typed result or pending state without reopening Git. |

The [composition](../../../config/application/checkout-link.php) gives these commands and the status query no
external entry. PostgreSQL tests inject qualified observations; the installed writer adapter refuses. Public
preview is read-only and is not shown. Native marker publication, bounded discovery of pending operations,
linked availability reads and designation are not implemented here. See the
[registration runbook](../REPOSITORY_REGISTRATION.md#private-first-link-preparation-intent-and-finalization).
