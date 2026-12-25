---
name: prototype
description: Build a disposable example to answer a specific interaction or behavior question.
---

# Prototype

Take a question, expected observation and constraints. Pick a static page, state model or small
runnable example. Use invented data and [disposable storage](../../docs/design/STANDARDS.md#disposable-evidence-bundle)
under `.runs/prototypes/<scope>/`. Label the artifact as a prototype.

Expose the starting state, action and outcome. For a retry flow, simulate failure and recovery
and show what input survives. Run it, record what happened and leave reproducible instructions.
Keep experiments out of production code, live services and persistent data.

Return the artifact path, how to try it, the answer and remaining uncertainty.
A working example grants no production approval.
