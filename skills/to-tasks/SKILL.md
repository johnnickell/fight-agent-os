---
name: to-tasks
description: Turn an accepted TICKET into independently reviewable implementation TASKs.
---

# To Tasks

Read the TICKET, EPIC, decisions, Board and target templates. Check live and archived work for
overlap and available IDs. Split by observable outcome, normally one vertical change per PR.

Show the owner each slice’s outcome, real blockers, exclusions and acceptance examples.
For additional verification, name the failure, its consequence and the gap in current evidence.
For errors, require the application to catch the error and tell the user what went wrong.
Do not prescribe [adversarial tests or infrastructure fault injection](../../docs/engineering/QA.md#scenario-scope)
unless the operator explicitly requests them and defines the scope.
Keep work with its owning repository. Mark missing decisions explicitly.

Apply an approved split using the target’s TASK template and parent links. Refresh and validate
planning. Return the ordered TASKs, holds and first executable step. Leave execution to the operator.
