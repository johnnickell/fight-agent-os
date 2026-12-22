---
name: writing-for-agents
description: Draft or revise requested content, including planning batches from selected audit findings across projects. Commit, push or open a PR when requested.
---

# Writing for Agents

Follow the requested audience, purpose and destination. A README for users, an AGENTS.md for contributors,
an existing plan and a new TASK are all valid assignments. File names, formats and counts are open-ended.
Apply the guidance below where relevant to the material. Preserve the author’s intent and unrelated edits.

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
   or effects outside it. Skills guide the requested action. Do not require a mode, role, slash command,
   previous session, or repeated approval to honor a clear follow-up. Keep blockers tied to the specific
   effect that needs the missing fact; verification belongs to the agent. Preserve independent acceptance.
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

## Write and deliver the requested change

For a draft or discussion, respond in chat. When asked to create or revise content, write it directly in the
selected checkout. A clear initial request or follow-up is sufficient. Ask only when a material choice
about the content, destination or requested action remains unresolved. Follow the [interactive writing
assignment](../../../harness/pi/WORKFLOW_RULE.md#interactive-writing-assignment).

For selected assessment findings, use [the intake below](#batch-selected-assessment-findings) before writing.
For one record or a batch, use the target’s templates and conventions. When writing TASKs, apply the
[TASK scope guidance](../../../planning/tasks/_TASK_TEMPLATE.md#scope) to delivery exclusions and the
[QA scenario scope](../../../docs/engineering/QA.md#scenario-scope) when setting verification. When asked to turn an audit into
ten TASKs, use the findings as a single assignment. Check existing work for duplicates, check live and
archived IDs before allocating, and preserve the findings, parentage and dependencies across the set.
For Agent OS changes, apply the [compatibility rule](../../../docs/engineering/STANDARDS.md#application-compatibility-and-data).
Name the continuing caller for a compatibility requirement or plan the coordinated removal.
Write all requested records first. Run the target’s refresh once for the batch (in Fight projects,
`./bin/planning-check --write`), then run its read-only `./bin/planning-check` and inspect the full diff.
If validation fails, correct the affected records before committing. A request to commit the batch means
one commit containing the records and their derived changes. Each TASK can still have its own later
implementation PR. Prioritize the user’s chosen scope over per-record approval or commit prompts.

Inspect pending edits before refreshing views. Isolate overlapping work when needed and stage only the
requested changes. Before setup, use the [target's selected verification](../../../docs/engineering/EXECUTION.md#run-and-report-the-checks).
Recognized planning-only work needs offline planning and whitespace checks, not application preparation.
For other writing, check the resulting content, links and any affected project contracts.

Carry out the requested Git actions in this session. “Commit” ends at a local commit. “Commit and push”
includes a non-force push to the intended branch. If asked to open a PR, use the target’s publication rules
and the [planning and documentation delivery procedure](../../../docs/engineering/LANDING.md#publish-planning-and-documentation).
Report the actual commit, remote head or PR, as applicable. Writing a plan grants no authority to implement it.

## Batch selected assessment findings

Use the same intake for `audit-code`, `audit-runs`, `compare` and `retro`, whether one or several workers
explored the evidence. Accept the [shared draft request](../../../harness/pi/src/selectable-findings.md#from-selection-to-draft-request)
or the operator's explicit report name, version and finding IDs with the shareable finding summaries. Check
that the selection matches the issued reports before acting. Do not guess selections, include unselected
findings, or open private runs to fill in missing context. Ask only for unresolved decisions or required inputs.
A selection or forwarded draft is chat-only unless the operator asks to write; write authority is not publication authority.

Keep one assignment, grouped by owning repository. Resolve Agent OS as the provider and each affected consumer
using [project context](../../../docs/engineering/PROJECT_CONTEXT.md#execution-and-substantive-planning-context).
Plan shared skill and guidance changes in Agent OS; plan local adoption, drift or exceptions in the affected
consumer. Verify each target's checkout, current Planning authority, templates and requested Git effects. Use
that authority's supported workflow; do not fall back to Markdown or another project when it is unavailable.

Map every selected finding to a new TASK, a proposed amendment to named work, or existing coverage. Compare
outcomes and scope against current and archived work, including edits already made for this assignment. Combine
findings that need the same change. Preserve parentage and dependencies; if a prerequisite is missing or
unselected, hold the dependent item rather than inventing or dropping work. Hold only affected items when an
owner, target or prerequisite cannot be resolved; continue unrelated authorized work. Apply amendments only
within the operator's write request and the target's planning rules. Use shareable facts and target-owned TASK
IDs in plans and delivery text. Keep report/finding IDs and private references out of tracked and public material.

Before each project's writes, refresh or Git delivery, verify the exact destination checkout and the effects the
operator requested there. Use that checkout for those files and Git commands. A displayed selection can help
locate a destination; it does not grant or restrict permission. Preserve independent report custody: a batch
request does not allow replacing another stage owner's report.

Finish all authorized edits for each project before its single refresh, read-only validation and diff inspection.
When PR publication is requested, use one scoped commit and one PR per changed repository under the delivery
rules above. Report each finding's disposition and each target's actual result, including what is held and why.

On repeat or resume, check current records, generated views and any requested delivery state against the reported
results. Resume only unfinished targets and effects; verify uncertain outcomes before retrying. Do not replay a
completed project's writes, refresh, commit or PR. Do not implement or dispatch the planned work.

Adapted from Matt Pocock's MIT-licensed
[writing-for-agents](https://github.com/mattpocock/skills/blob/c55ee46073ed923f86ce59a5eb3b6d895095d1b7/skills/productivity/writing-for-agents/SKILL.md)
and its skill-mechanics companion, inspected at commit `c55ee46073ed923f86ce59a5eb3b6d895095d1b7`.
The [license notice](LICENSE) is retained. Agent OS planning, Pi packaging and authority rules are local adaptations.
