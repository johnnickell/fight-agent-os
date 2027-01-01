# Wayfinder Map: Hierarchical agent memory

**Label:** `wayfinder:map`
**Status:** Closed

> This map is an **index, not a store**. Each material decision lives in exactly one linked ticket under
> `tickets/`; this map summarizes the linked decisions and shows the next decision frontier.

## Destination

Define durable shared memory that sandboxed Agents can retrieve across their authorized work scope, curate
locally, and promote only through separately authorized broader-scope owners. Preserve useful learning across
sessions and Workflow attempts without allowing an implementing Agent to publish workspace-wide guidance.

**Done** = the linked decisions are closed; remaining fog is resolved or explicitly excluded; and an approved
handoff identifies the resulting EPIC work or amendments to existing planning. EPIC creation and TICKET/TASK
decomposition remain separate operations.

## Notes

- Charted on 2026-09-28 at John's request from the shared memory discussion. The ownership and authority
  boundary was approved in WF-024 on 2026-10-09, lifecycle/promotion in WF-025 on the same date, and
  retrieval/MCP access in WF-026 on 2026-10-10. John approved the bounded memory EPIC handoff and
  delegation of remaining fog on 2026-10-10; the EPIC was written in a separate approved grill.
- [Harness and browser Agents](../../../epics/archive/00006-EPIC.md) already cover profile templates, trusted first-party MCP
  access and conversation continuity. Those capabilities do not define memory ownership or promotion.
- Preserve [repository identity](../../tickets/archive/WF-008-establish-repository-identity-and-registration-boundaries.md),
  [context precedence](../../tickets/archive/WF-009-define-repository-context-and-policy-precedence.md),
  [Harness ownership](../../tickets/archive/WF-014-define-skill-trust-and-harness-distribution.md), and
  [Workflow authority and independence](../../tickets/archive/WF-015-define-coordinated-task-authority-protocol.md).
- [SDLC intake triage](sdlc-intake-triage-map.md) is a related, separately decidable capability. Neither map
  automatically blocks or changes the approved first Team Lead → Software Engineer execution slice.

The [incremental Harness amendment](../../../epics/archive/00006-EPIC.md#approved-incremental-harness-protection-and-retrieval--2026-10-07)
now owns early repository-file relevance screening and subsequent session compaction support. WF-026 records the
connection to later memory retrieval. That independent milestone does not settle this map's ownership, lifecycle
or promotion decisions, change its frontier, or require a new map.

## Decisions so far

1. **[WF-024 — Define memory ownership and scope authority](../../tickets/archive/WF-024-define-memory-ownership-and-scope-authority.md)
   is closed.** Project memory uses `RepositoryId`; a stable Agent has a small Workspace-private general bank and
   repository/assignment-scoped working memory. Team Lead owns shared Workflow memory and explicit role handoffs;
   TASK memory spans separately authorized Workflows. Shared entries preserve attributed history, while an Agent
   may correct its own private working memory in place. Private reads for audit/improvement use the exact
   `READ_PRIVATE_AGENT_MEMORIES` Permission and current target authority, with an explicit audit TASK additionally
   required for audit Agents. Memory is intended to be database-backed, not a copy of Pi conversations.
2. **[WF-025 — Define memory lifecycle and promotion](../../tickets/archive/WF-025-define-memory-lifecycle-and-promotion.md)
   is closed.** Plain-language entries retain attribution, sources and verification state; shared corrections
   append and private owners may replace current text without retaining old private values by default. Memories
   do not expire, and completed Workflow/TASK associations remain available for authorized learning. Broader
   publication requires a separately attributed entry by an authorized target owner who checks underlying
   evidence; rejected proposals never become guidance. Routine archive/removal policy is deferred, while
   prohibited content requires exceptional removal. Source code establishes current behavior; published Planning
   establishes approved intent, and neither is displaced by memory.
3. **[WF-026 — Define sandbox memory retrieval and MCP access](../../tickets/archive/WF-026-define-sandbox-memory-retrieval-and-mcp-access.md)
   is closed.** An Agent starts with instructions and an authoritative handoff, then explicitly uses
   scope-authorized MCP tools for exact reads, writes and Jev typed questions over memory or a permitted scope.
   Jev can narrow entries to IDs without loading source text into Agent context; it is not an Agent identity or
   a summarizer. Ordinary execution reads close with the relevant Workflow/TASK, while permitted Project
   Manager, audit and human historical reads remain. No memory-specific cache or offline database fallback is
   approved. File/SQL access and concrete Jev thresholds stay with their own qualified use cases.

## Tickets

<!-- planning:decisions -->
| Decision ID | Title | Type | Mode | Status | Depends on |
|---|---|---|---|---|---|
| [WF-024](../../tickets/archive/WF-024-define-memory-ownership-and-scope-authority.md) | Define memory ownership and scope authority | wayfinder:grill | HITL | Closed | — |
| [WF-025](../../tickets/archive/WF-025-define-memory-lifecycle-and-promotion.md) | Define memory lifecycle and promotion | wayfinder:grill | HITL | Closed | [WF-024](../../tickets/archive/WF-024-define-memory-ownership-and-scope-authority.md) |
| [WF-026](../../tickets/archive/WF-026-define-sandbox-memory-retrieval-and-mcp-access.md) | Define sandbox memory retrieval and MCP access | wayfinder:grill | HITL | Closed | [WF-024](../../tickets/archive/WF-024-define-memory-ownership-and-scope-authority.md), [WF-025](../../tickets/archive/WF-025-define-memory-lifecycle-and-promotion.md) |
<!-- /planning:decisions -->

## Blocking relationships

```text
WF-024 scope and ownership → WF-025 lifecycle and promotion → WF-026 retrieval and MCP → Planning handoff
```

## Frontier

None.

No open Wayfinder decision remains. The approved
[Durable scoped Agent memory](#approved-epic-handoff--2026-10-10) destination produced
[EPIC-00011 — Deliver durable scoped Agent memory](../../../epics/archive/00011-EPIC.md) through its separate grill. This map
is Closed. John approved that EPIC's five requirement TICKETs on 2026-10-10; its TICKET phase is complete.
TASK decomposition has begun: TICKET-00046's TASK-00185/00186, TICKET-00047's TASK-00187/00188/00189,
TICKET-00048's TASK-00190/00191/00192, TICKET-00049's TASK-00193/00194/00195 and TICKET-00050's
TASK-00196/00197/00198 were approved on 2026-10-10. All linked EPIC/TICKET/TASK planning phases are now
complete; that does not change the Board's implementation priority or resolve TASK-level `needs-info`.

## Approved EPIC handoff — 2026-10-10

**Destination:** [EPIC-00011 — Deliver durable scoped Agent memory](../../../epics/archive/00011-EPIC.md), written in a
separate approved grill on 2026-10-10. The handoff specified one EPIC for database-backed private and shared
Agent memory, including scope-aware MCP read/write operations, controlled promotion, retained learning from completed work,
and Jev typed questions over authorized memory. Consume WF-024, WF-025 and WF-026 without re-deciding their
ownership, lifecycle, execution-access or provider boundaries. Keep mandatory Workflow handoffs, authoritative
Planning and source code, Harness session continuity and repository-file screening under their existing owners.
The resulting EPIC states its full staged delivery and dependencies; no memory capability
or incremental Jev integration is claimed implemented by approving this handoff. Prefer a distinct memory EPIC
rather than silently expanding the approved first Harness or Team Lead → Engineer execution milestone.

The approved requirement split is [TICKET-00046 — Private Agent memory](../../../tickets/archive/00046-TICKET.md),
[TICKET-00047 — Shared Workflow/TASK learning](../../../tickets/archive/00047-TICKET.md),
[TICKET-00048 — Broader publication](../../../tickets/archive/00048-TICKET.md),
[TICKET-00049 — Jev memory lookup](../../../tickets/archive/00049-TICKET.md), and
[TICKET-00050 — Human oversight and safety removal](../../../tickets/archive/00050-TICKET.md).
TICKET-00046 now has [TASK-00185 — Own private curation](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00185-TASK.md) and
[TASK-00186 — Scoped oversight](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00186-TASK.md), the latter still `needs-info` for a real audit-TASK
binding. TICKET-00047 now has [TASK-00187 — Workflow lessons](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00187-TASK.md),
[TASK-00188 — TASK summaries](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00188-TASK.md), and
[TASK-00189 — Historical inspection](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00189-TASK.md), the last still `needs-info` for real
Project Manager and audit-TASK authority. TICKET-00048 now has
[TASK-00190 — Scoped proposals](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00190-TASK.md),
[TASK-00191 — Target review/publication](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00191-TASK.md), and
[TASK-00192 — Derived-owner reassessment](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00192-TASK.md), with TASK-00191 still `needs-info` for
real Repository and Workspace steward authority. TICKET-00049 now has
[TASK-00193 — One-entry typed question](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00193-TASK.md),
[TASK-00194 — Current-scope ID selection](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00194-TASK.md), and
[TASK-00195 — Published/historical selection](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00195-TASK.md); the last retains explicit blockers
on the separately qualified oversight, historical and publication paths. TICKET-00050 now has
[TASK-00196 — Initial safety removal](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00196-TASK.md),
[TASK-00197 — Published-lineage removal](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00197-TASK.md), and
[TASK-00198 — Basic human oversight](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00198-TASK.md). All five requirement TICKETs now have
approved TASK decompositions. No runtime memory, live access, verified external erasure, Permission,
Agent or provider use follows from this planning handoff.

**Delegated questions and exclusions:**

- The EPIC grill chose staged full-capability delivery against Harness, database authority and managed
  execution. The accepted TICKETs own human inspection, correction, sharing and promotion-review requirements;
  implementation planning may qualify whether a MemorySpace aggregate is necessary alongside entries. Do not
  assume a new aggregate is already approved.
- Qualify retrieval usefulness, memory-specific Jev questions/thresholds and source coverage during downstream
  requirements and implementation. Semantic search and vector storage remain optional technology questions;
  WF-026 accepts typed judgments and exact reads, not an embedding provider.
- Deterministic routine archival and removal remain a **separate future lifecycle decision**, not a hidden
  delivery requirement. Workflow/TASK completion and age do not trigger deletion; retain authorized historical
  learning under WF-025. Exceptional prohibited-content removal remains required.
- Friendly generated names for multiple Agent instantiations, and choosing Director versus CTO as a template
  name or broader role, belong to future Harness/team-profile planning. Display names do not grant identity or
  authority; one stable Agent identity has at most one active session. Neither topic blocks this memory EPIC.

No EPIC, TICKET, TASK, schema, Agent, credential or live memory entry was created or changed by closing the map.

## Out of scope

- Runtime implementation, schemas, credential or Agent provisioning, package installation, and live memory ingestion.
- Editing personal assistant memory or importing private transcripts, host memory files or other projects' knowledge.
- Granting authority through remembered prose, changing Planning authority, or weakening independent review.
- Creating EPICs, requirement TICKETs or implementation TASKs during map creation; automatic archive or cutover.
