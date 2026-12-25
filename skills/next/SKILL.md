---
name: next
description: Recommend the next action from the target’s current Board and decision index.
---

# Next

Read the target’s routing rules first. Run its read-only planning validator if available.
Report a stale or invalid Board to its owner. Do not regenerate it during selection.

Check current human decisions and all active work. Otherwise take the first eligible TASK in Board
order. Verify the record, prerequisites and authority. If nothing is ready, use the project’s waiting
rules and name the exact decision that would unblock work. Check open map frontiers when applicable.

Return the recommendation, linked evidence and one concrete next action. Distinguish resuming work
from starting a new [Build](../build/SKILL.md). A recommendation starts nothing.
