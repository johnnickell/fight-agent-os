---
id: TICKET-00050
epic: EPIC-00011
title: Inspect memory and remove prohibited content safely
status: wontfix
---

# Inspect memory and remove prohibited content safely

## Problem statement

Durable private and shared memory needs a basic human oversight path and an exceptional way to remove secrets
or other prohibited text. An ordinary correction or retraction that leaves the offending bytes in history,
provider inputs or derived views is not safety removal; unrestricted human or Agent browsing of private notes
would be another privacy failure.

## Solution and boundaries

- Offer an authorized human a basic inspection path for shared and permitted private memory, its current versus
  historical state, ownership/scope, provenance and source links, and promotion acceptance/rejection history.
  Keep it proportionate: no polished memory dashboard, general repository-file editor, human access by job title
  alone or browser-side permission authority. Reuse the authenticated Dashboard and current-principal boundaries
  from ADR 0003/0004 when available.
- Support owned-scope human corrections, supersession or retractions under the same memory lifecycle as Agent
  operations. A human oversight read is not a right to rewrite another author's attributed history. Private
  Agent-content inspection requires `READ_PRIVATE_AGENT_MEMORIES` plus current target access; an audit Agent
  additionally requires the explicit scoped audit TASK. Record safe attributed audit for private inspection.
- Provide a **separately authorized** exceptional safety-removal intent for prohibited content. Remove offending
  payload from the entry, copies in linked published content, rebuildable search/summary views and applicable
  exports, and address backup retention; preserve only non-sensitive audit/tombstone metadata where safe.
  Alert owners of linked entries to inspect for remaining copies without reproducing the prohibited bytes in
  alerts. Do not ask an Agent to delete routine shared history or mislabel retraction as redaction.
- Make safety removal and secret-safe provider handling available before claiming live memory ingestion and
  Jev disclosure safe. Treat links, citations, previews, logs and provider receipts as potential leak paths;
  source memory must not remain available through a stale derived result after removal. Exact operational
  backup/export remediation follows the qualified installation's capabilities; do not claim impossible
  instantaneous erasure from third-party systems or retain a forbidden payload merely for history.
- Keep human oversight subject to Workflow/TASK lifecycle and separate project/historical authority: closure
  removes ordinary execution access, not the Project Manager's currently authorized estimation read or
  permitted human/audit history. Source code and published Planning still outrank memory; an interface cannot
  present an unverified memory as an approved instruction.

Routine scheduler-based archival/removal, generated Agent names, detailed UX design and external oversight
publication are separate concerns. This TICKET does not grant an audit Agent private access just because it
can read shared history, nor does it authorize hidden Pi reasoning export.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Inspect authorized shared memory | N/A — pure read where no access audit is required; otherwise use TASK-00189's explicit audited inspection | Authorized bounded shared current/history and safe lineage Views; required-audit results only after audit succeeds | N/A for pure read; safe attributed access audit where required | No new instruction, access grant or memory-content mutation |
| Inspect separately permitted private memory | Existing audited inspection command from [TASK-00186](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00186-TASK.md) | Separate safe typed inspection result read only after required audit succeeds | Safe attributed private-access audit without private text | Protected content disclosed only to the admitted principal; no publication or access grant |
| Correct within owned scope | Append linked correction/retraction or change own current private text through owning operation | Inspect current entry, sources and ownership | Correction or retraction recorded under owning lifecycle | Attributed history remains; obsolete guidance stops being current |
| Inspect promotion outcomes | N/A — read-only | Query proposal rationale and linked accepted/rejected publication | N/A — inspection does not publish | Rejected text stays out of ordinary Agent context |
| Remove prohibited content | Authorize exceptional safety removal with reason and target | Resolve linked copies, derived views and export/backup reach | Safety removal and safe audit fact recorded | Forbidden bytes are removed or access blocked pending verified remediation; safe metadata remains |

## Validation and permissions

Each HTTP/Console/MCP entry authenticates its actual caller and admits current Permission, Project/Workspace
target and ownership scope before configured bus dispatch or disclosure. MemoryEntry/promotion owners retain
intrinsic lifecycle/lineage and quarantine invariants; no blanket Application/bus permission gate is added. Server checks are
binding; browser controls and role labels are only presentation. Apply separate authorization to safety removal,
record bounded secret-free reasons and results, and reject stale target/derived copies rather than return removed
content. Do not allow ordinary Agent roles to invoke permanent shared deletion or bypass mandatory Workflow
handoffs. Safe failure when part of a required removal is not yet verified must block further disclosure of
that payload; registered handlers coordinate quarantine/state/required audit using the generic transaction and collection-like
repositories. Safe typed status Views and protocol-specific failures preserve incomplete remediation; external
copy/backup effects retain durable intent/reconciliation, not a claim that one DB transaction erases provider bytes.

## Acceptance and evidence

- Demonstrate allowed human inspection of shared memory, permitted private oversight with attributed access
  audit, and denied peer/reviewer or out-of-scope human access. Show accepted/rejected proposal history without
  turning rejected content into ordinary guidance.
- Demonstrate ordinary correction versus exceptional safety removal on a representative prohibited payload,
  including linked published entries and derived views/exports where applicable; verify no source body or
  credential is copied into notifications/receipts. Inspect actual backup/export handling before claiming
  complete removal; surface any unverified external retention honestly.
- Verify the usable basic human journey and authoritative server denials with focused application and browser
  behavior evidence. Do not add product-suite tests for migration files, generated indexes, build wrappers,
  planning Markdown or deliberately seeded failures.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| None | — | — |
<!-- /planning:children -->

## Decisions and progress

Approved under [EPIC-00011](../../epics/archive/00011-EPIC.md), [WF-024](../../wayfinder/tickets/archive/WF-024-define-memory-ownership-and-scope-authority.md)
and [WF-025](../../wayfinder/tickets/archive/WF-025-define-memory-lifecycle-and-promotion.md). Basic human oversight
was explicitly included during the EPIC grill; no live human operation, Agent access grant, deletion, backup
change or provider call occurred through this planning TICKET. TASK decomposition is separate.

### Approved TASK decomposition — 2026-10-10

John approved three independently reviewable safety-first outcomes:
[TASK-00196 — Contain and remove prohibited private and shared memory](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00196-TASK.md),
[TASK-00197 — Remove prohibited content across published lineage](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00197-TASK.md), and
[TASK-00198 — Inspect and correct authorized memory in the browser](https://github.com/johnnickell/fight-agent-os/blob/bfea2d9e3b41c6cebeed6d567ce60592f86b5f8b/planning/tasks/00198-TASK.md).
The initial private/shared safety operation does not depend on publication; the published extension follows
actual target-entry lineage, and the basic human path follows qualified private/historical access,
authenticated browser authority and the full safety operation. All three remain unranked. Real
backup/export and provider retention require direct qualification before claiming safe live ingestion or
complete removal; neither a planning approval nor a fixture proves external erasure. This closes the
map's TASK-decomposition phase, not any implementation, review, activation or merge.
