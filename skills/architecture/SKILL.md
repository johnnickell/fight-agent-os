---
name: architecture
description: Compare ownership and interface options for a concrete engineering decision.
---

# Architecture

Read the use case, current contracts and target decisions. Trace a real caller from entry through
state changes and failure. Name the owner of each rule, transaction and side effect.

Compare the simplest viable option with an alternative. Include keeping the current design when
it works. Show the caller’s code or message shape, what each option hides and what a likely change
would cost. Use the [architecture standards](../../docs/engineering/STANDARDS.md#architecture) where adopted.
Keep an abstraction local until another caller demonstrates a shared rule.

Return a recommendation, tradeoffs, conflicting decisions and what would change your advice.
Leave code and decision records unchanged during exploration.

Adapted from Matt Pocock’s architecture guidance. [MIT notice](LICENSE).
