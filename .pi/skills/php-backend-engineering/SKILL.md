---
name: php-backend-engineering
description: Apply Fight PHP backend conventions when implementing a use case, modeling an aggregate, or exposing an existing capability through HTTP, Console or MCP.
---

# PHP backend engineering

Use this guidance inside the assigned engineering task. Start with the target project's conventions and the caller's observable outcome. For Agent OS, the [architecture contract](../../../docs/engineering/STANDARDS.md#architecture) governs implementation. Check installed supplier contracts when the use case belongs to Fight Common or Access Control.

## Model one use case

- Name the intent in business language. A Command requests a change and dispatches with a void result. A Query answers a question with a safe typed View. Name the success Event for the past-tense fact and dispatch it after commit. For an ordinary create, generate the typed ID at the entry with the owner's factory and carry it in the Command. After a lost response, reconcile current state through an authorized read.
- Identify the bounded context, the aggregate that can reject the change, and the rule it protects. Put behavior on that owner. Use a readonly Value Object when a value has domain meaning, valid construction, comparison or operations that callers would otherwise repeat. Reuse an existing identifier or value when its meaning matches. Keep one-off transport formatting in the adapter.
- Let the registered Application handler coordinate the aggregate, repository and transaction. Keep framework, storage and wire details in adapters. Dispatch existing package use cases through their configured buses. Add owned orchestration only for an actual business decision or coordination across owners. [Ownership and dependencies](../../../docs/engineering/STANDARDS.md#inward-dependencies-and-canonical-contracts)
- Decide what must succeed together. Persist required audit and durable intent in the owning transaction on the same connection. A policy EventSubscriber may issue a secondary Command for a distinct reaction. If publication fails after commit, the write and its audit can already be durable. Reconcile through a currently authorized read before deciding whether to retry. If the reaction must survive delivery failure, identify the durable intent and who recovers it. Keep credentials in the qualified synchronous operation when its owner requires one. [Transactions and audit](../../../docs/engineering/STANDARDS.md#handler-owned-transactions-and-audit)

## Choose the entry from the caller

| Caller and need | Entry and contract |
| --- | --- |
| Browser or external HTTP client | Use an HTTP Action for the interaction. Map checked input into the use case and let the Responder present a safe result. |
| Trusted operator needs a repeatable maintenance, recovery or administration procedure | Use a registered Symfony Console Command behind `bin/console`. Define its inputs, operator trust boundary, safe output, failure exit status and rerun behavior. |
| An agent needs a discoverable, structured tool during a workflow | Use MCP when the target supports the transport and can authorize the current agent, operation and target. Define tool input, result and failure semantics for the agent. A shell-accessible CLI is a separate authority. |
| Internal application policy reacts to a fact | Use the subscriber and configured Command bus. An internal reaction needs no public endpoint. |

For a custom Role rename, Agent OS middleware enforces the Action’s declared permission before input validation. The Action checks installation-scoped `UPDATE_ROLES`, takes the Role ID from the route and reads `name` and `expected_revision` from the validated `JsonBody` attribute. It dispatches the package Command and queries the current Role for the response. A lost response or a 500 can follow a committed rename. Refresh under current authorization and obtain fresh confirmation before another change. A second CLI or MCP entry needs its own caller and admission case. See the [implemented Role interaction](../../../docs/engineering/CUSTOM_ROLES.md).

## Check the changed boundary

- **Permission.** Establish the real principal or trusted operator, exact operation, target and scope before dispatch. Use the existing admission path. Keep intrinsic business eligibility with the Domain or package. Check a permitted caller and a relevant denial, including what the denied caller can learn. [Entry admission](../../../docs/engineering/STANDARDS.md#entry-admission-and-authorization-timing)
- **Validation.** Declare the accepted source, field names, types and limits. Map the validated values once. Check malformed input at the transport and invalid business transitions at their owner. Preserve expected-state or uniqueness checks where concurrent changes matter.
- **HTTP and OpenAPI.** Declare the operation on the Action’s `handle()` method and its response schemas on the owning Responder. Cover the method, path, operation ID, security, input, supported responses and headers. The private JSON export is generated from those attributes. Reconcile them with actual responses and affected clients. For an Agent OS API change run `./bin/openapi export` and `./bin/openapi check` under the [API guide](../../../docs/api/README.md#owning-feature-conventions). CLI and MCP have their own contracts.
- **Verification.** Exercise the owned behavior and applicable failure at the narrowest meaningful boundary. Use a real interaction for a transport claim. Hand the result and remaining uncertainty back through the [owning workflow](../work/SKILL.md).
