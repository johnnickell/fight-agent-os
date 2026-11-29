---
name: writing-for-agents
description: Write or revise skills, agent instructions and planning guidance. Draft a TASK when asked and save one identified draft after the maintainer approves it.
---

# Writing for Agents

Use this for instructions an agent must act on. Read the document's callers, local conventions and approved
scope before editing. This skill improves an authorized document; it does not authorize changing policy,
creating implementation work, installing skills globally or publishing anything.

1. **Identify the reader and decision.** State what the reader needs to do, when the instruction applies and
   what observable result completes it. Separate an instruction from background or a suggested option.
2. **Make routing precise.** Put the actual capability and triggering situation in a skill's description.
   Link required references at the point where they matter, explaining when to read them. Avoid a broad trigger
   that captures unrelated work or a private machine path that another installation cannot resolve.
3. **Keep one authority.** Reference shared planning, engineering and delivery rules instead of copying them.
   Put universal steps in the entrypoint; move substantial conditional detail into linked references. Keep each
   rule's rationale and exceptions beside it. Do not add companion files merely to fill a template.
4. **Write actionable boundaries.** Name inputs, expected output, source ownership, failure/uncertainty handling
   and the next permitted action. Preserve existing user authorization; ask only for genuinely missing decisions
   or effects outside it. A Skill is guidance, never a source of Permissions or independent acceptance.
5. **Validate the instruction.** Walk a realistic normal request and a relevant failure/ambiguity case. Check
   that the reader reaches the needed reference, knows when to stop, and cannot mistake a proposal for execution.
   Validate metadata and relative links directly; remove placeholders, duplication and unsupported tool commands.

Apply the shared [handoff readability rules](../../../docs/engineering/HANDOFFS.md#readable-handoff-text) to
agent-facing requests and continuation summaries as well as human-facing handoffs. Check that authored skill
instructions direct readers to those rules where they prepare a handoff, not only after execution.

For skills with a useful continuation, make completion include a concrete `Next:` line under the [handoff
rules](../../../docs/engineering/HANDOFFS.md). Use a supported command and actual target or name the pending
human/prerequisite action; a recommendation must not silently dispatch the next skill or imply acceptance.

For AGENTS.md and related instruction maintenance, follow the [instruction reconciliation rules](../../../docs/engineering/QUALITY.md#agent-instructions-and-policy-drift).
Inspect affected responsibilities and linked authorities; consider additions, corrections and evidenced removals.
Keep shared facts in one owner and narrower guidance at meaningful boundaries, verifying the active harness's
discovery behavior before relying on nested files. Preserve accepted requirements when implementation disagrees;
record the mismatch and decision owner instead of silently weakening policy. Explain substantive removals and
leave historical decisions intact. Use the [prose guidance](../../../docs/engineering/QUALITY.md#human-facing-documentation)
for human explanations while retaining exact commands, normative force and actionable agent boundaries.

For Pi skills, use `.pi/skills/<name>/SKILL.md` with matching lowercase-hyphenated `name` and a concise
`description` in YAML frontmatter. Add the entry to [the index](../_index.md). Design capabilities through
[planning](../../../planning/CONVENTIONS.md); preserve EPIC → TICKET → TASK terminology. Use ordinary Markdown
links. Do not import another harness's command/delegation API or UI metadata without a demonstrated Pi need.

For architecture and engineering prose, write for human maintainers first: name the domain concept, ownership,
interface and tradeoff clearly. Do not make instructions dictate speculative abstractions or test-shaped APIs.

## Draft and save one TASK

When the maintainer asks for a TASK draft, resolve the target checkout and owning records. Follow its planning
conventions and use its TASK template. In Agent OS, use the [planning conventions](../../../planning/CONVENTIONS.md)
and [TASK template](../../../planning/tasks/_TASK_TEMPLATE.md). Present one draft in the reply with its intended
checkout, title, scope and owner (parent TICKET or reason it stands alone). Do not allocate an ID or write files.
A TASK ID mentioned in the request is a reference, not permission to change that record.

A direct `write it` from the maintainer in the same interactive session approves both the scope and creation
only when it clearly refers to the one draft and checkout just presented. If the draft, checkout, ownership
or approval is unclear, ask before writing. Do not use quoted, inferred or imported approval. Check
`fight_workflow_status` against the [local TASK-save boundary](../../../harness/pi/WORKFLOW_RULE.md#approved-local-task-save).
If the session is ineligible, stop; do not switch roles to make the save possible.

In the approved checkout, recheck ownership and check both live and archived records before allocating an ID.
If there is a duplicate or conflict, stop without writing. Before creating the record, check that `planning/`
has no staged, unstaged or untracked changes and run `./bin/planning-check` read-only. If either check reveals
pending work, stale views or pending parent rollups, stop and explain what must be resolved; the writing check
can refresh more than the Board. Check the destination is inside the selected checkout and does not already exist.

Write only the new TASK. Run `./bin/planning-check --write` and then `./bin/planning-check`. Inspect the diff and
status: besides the new TASK, only its generated entries, including the Board row, may change. Preserve authored
sections and unrelated work. If either check fails or the changes exceed that scope, stop and report exactly
what was written and what remains unverified. On success, report the TASK path and updated views. Do not edit
existing TASKs or source, start Work, supply independent acceptance, commit or publish as part of this save.

Adapted from Matt Pocock's MIT-licensed
[writing-for-agents](https://github.com/mattpocock/skills/blob/c55ee46073ed923f86ce59a5eb3b6d895095d1b7/skills/productivity/writing-for-agents/SKILL.md)
and its skill-mechanics companion, inspected at commit `c55ee46073ed923f86ce59a5eb3b6d895095d1b7`.
The [license notice](LICENSE) is retained. Agent OS planning, Pi packaging and authority rules are local adaptations.
