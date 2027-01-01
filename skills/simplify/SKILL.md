---
name: simplify
description: Find and remove unnecessary complexity in a requested scope while preserving behavior.
---

# Simplify

Remove [duplicate prose](../../docs/engineering/STANDARDS.md#code-and-comments) and comments that repeat the code.

Start with the requested scope, checkout, revision and permission to assess or edit.
Read the target's instructions. Trace callers before proposing deletion. Look for unused paths,
duplicate decisions and custom code already covered by native tools.
For PHP starters, check [who owns each rule](../../docs/engineering/STANDARDS.md#php-use-cases)
before preserving a transaction callback.

Revisit [deliberate tradeoffs](../../docs/engineering/STANDARDS.md#module-depth-and-interface-simplicity).
Keep justified shortcuts. Remove stale `shortcut:` comments and address reached limits within scope.
Flag anything outside the assignment.

For an assessment, return concrete opportunities and tradeoffs without editing.
If authorized, make the smallest useful reduction through [Work](../work/SKILL.md).
Preserve behavior, errors and data. Leave the code alone when no change helps.

Return what changed or could be removed, the revision and supporting checks.
Send changed candidates back to Build for independent assessment before delivery.
