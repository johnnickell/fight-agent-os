---
id: TICKET-00037
epic: EPIC-00006
title: Configure and qualify Jev access for the Harness
status: done
---

# Configure and qualify Jev access for the Harness

## Problem statement

The human-operated Pi Harness needs one dependable way to obtain bounded Jev judgments before tool safeguards
and required file screening can use them. Existing main-Agent provider login does not establish decision-client
readiness. Future adopters need explicit setup, credential protection, cost limits and actionable failures.

## Solution and boundaries

Deliver the shared access capability from the [incremental Harness amendment](../../epics/archive/00006-EPIC.md#approved-incremental-harness-protection-and-retrieval--2026-10-07).
Use the OpenRouter Decisions API first, with an injected provider adapter, typed questions/results, strict response
validation and exact qualified evaluator identity. Keep connection configuration outside repository-controlled
instructions; credentials must remain outside Agent-visible source, prompts, logs and session artifacts.

Support bounded yes/no, choice and score judgments. Preserve the distinction between Yes probability and choice
confidence, including explicit unknown/failure outcomes; never fabricate certainty or substitute default answers
when the response is incomplete. Version questions/rubrics and record policy/evaluator/source identity with redacted
receipts. Consumers own their decision policy; this capability does not decide whether a tool effect is authorized.

Provide setup and readiness inspection for human-operated sessions without waiting for browser journeys, database
Planning cutover, full managed Harness distribution or TASK-00138 completion. Pin the minimal local integration and
protected credential boundary during TASK decomposition. Preserve the future first-party MCP service boundary;
this TICKET does not implement a second Workflow authority or grant arbitrary MCP origins. Main-Agent provider
selection remains independent of Jev access.

Exclude automatic main-model routing, workflow dispatch, sandbox provisioning, memory ingestion and the consumer
policies owned by [TICKET-00038](00038-TICKET.md) and [TICKET-00039](00039-TICKET.md). No current credential readiness,
provider access or net savings is presumed. No real-account setup or live request occurs merely by approving this plan.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Configure decision access | Set/revise explicit connection and limits; Pi owns local OpenRouter authentication | Inspect redacted effective connection, evaluator and limits | Local configuration revision fact; no Workflow transition | Protected nonsecret local configuration; no duplicate Jev credential store |
| Verify readiness | Run a bounded synthetic decision check | Inspect readiness and categorized failure | Check succeeded/failed with configuration identity | Small provider request without repository/private content and an observed result |
| Evaluate bounded questions | Submit authorized state and typed question block | Inspect typed answers, uncertainty and receipt | Evaluation completed/failed; observational only | Bounded upstream request and redacted usage/evidence |
| Inspect usage and failures | N/A: inspection is read-only | Read available cost, latency, limits and failure reasons | N/A: no domain transition from inspection | Bounded local presentation; no invented billing facts |

Names describe semantic operations, not preselected PHP classes, MCP wire methods or terminal commands.

## Validation and permissions

- Keep connection/model selection and configured limits under operator control; Agent-authored state cannot redirect
  the endpoint, select unapproved models, read credentials or expand disclosure permissions.
- Confirm permitted data disclosure before upstream dispatch. A file read permission alone is not provider-egress
  permission. Record only redacted bounded metadata by default; do not persist source bodies or credentials in receipts.
- Bound payloads, question/choice counts, concurrency, time, retries and spend. Track provider-reported usage without
  double counting; unavailable cost is not zero. Account for uncertain request outcomes before retrying billed work.
- Reject malformed/out-of-range/non-finite or mismatched answers, missing required measures, undeclared choices and
  stale configuration. Keep absence, refusal, timeout, denied access, billing failure and invalid response distinct.
- For the local slice, use an injected supported Pi model-registry API for OpenRouter authentication; no auth-file
  reads/copies or independently selected ambient fallback. Resolve only after explicit operator approval. Pi 1.2.0
  returns undefined for absent credentials and resolution errors: report opaque `credential-unavailable`, not
  unobservable locked/denied distinctions. Provider denial stays distinct. A managed installation may later provide
  infrastructure-owned protected credentials without per-Agent personal keys; local reuse is not isolation.
- Missing initial setup makes the Jev-enabled profile unavailable. Consumers receive explicit failures; this layer
  cannot silently downgrade their protection, choose another provider or fabricate successful evaluation.

## Acceptance and evidence

- A user can configure access, inspect redacted settings and run the documented synthetic readiness check with a
  bounded cost. Show missing/denied/billing/provider failure states without secret exposure.
- Valid typed answers preserve their meanings; invalid responses and timeouts cannot be mistaken for judgments.
  Exercise owned request/validation/budget behavior with controlled transport outcomes and qualify the real endpoint
  separately. Deterministic fixtures are not evidence of live model accuracy.
- Receipts identify evaluator, question/policy versions, supplied source revisions, outcome, elapsed time and available
  usage. Inspect actual logs/session output for credential disclosure and verify cancellation/resource cleanup.
- The chosen Pi integration loads and serves a real bounded synthetic question without changing the main Agent model.
  Document supported runtime versions and limitations, including reload/shutdown behavior and unavailable services.
- Record current endpoint/schema/model qualification and usage rather than relying on demo claims. Follow the
  repository-owned checks and full build for application changes; qualify infrastructure through its owning tools.

## Sequencing and TASK readiness

This is the first requirement area in the selected milestone. TICKET-00038 and TICKET-00039 consume its qualified
capability and may proceed independently after their needed slices are available; encode exact TASK dependencies
rather than blocking on unrelated EPIC work. At decomposition, settle the minimal runtime integration, protected
credential access and initial resource limits before marking affected TASKs executable. If a necessary capability
cannot be qualified, keep the affected TASK needs-info with its precise blocker. Live acceptance requires usable
OpenRouter access; a missing key does not prevent bounded implementation with controlled transport evidence.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00159](../../tasks/archive/00159-TASK.md) | Evaluate bounded typed questions with usage receipts | done |
| [TASK-00184](../../tasks/archive/00184-TASK.md) | Configure protected Jev access and verify Pi readiness | done |
<!-- /planning:children -->

## Decisions and progress

John approved the three-TICKET split on 2026-10-07. This record is ready for TASK decomposition, not a claim of
implementation readiness for uncreated TASKs. The narrower Harness milestone is explicitly selected; the rest of
EPIC-00006 and the open memory/triage maps remain separate planning work. No TASKs, credentials or provider calls
were created by this decomposition.

### Approved TASK decomposition — 2026-10-07

John approved [TASK-00184](../../tasks/archive/00184-TASK.md), protected Jev setup and fixed synthetic Pi readiness, and
[TASK-00159](../../tasks/archive/00159-TASK.md), bounded typed judgments with receipts. TASK-00159 depends on TASK-00184.
The selected local integration is the existing TypeScript Pi Harness and an injected macOS Keychain credential
capability, with operator-owned settings outside the repository. Initial ceilings are 64 KiB serialized input,
eight questions, sixteen choices, two concurrent requests, fifteen seconds and zero automatic retries; tighter
provider limits apply. Request/session monetary ceilings require explicit operator configuration and conservative
reservation, with unknown charges retained. Both TASKs are unranked; current Board priority is unchanged.
Implementation and live acceptance remain outstanding. No credentials or provider calls were used in planning.

### Approved credential amendment — 2026-10-14

John approved replacing TASK-00184's dedicated Keychain helper/setup with injected Pi-managed OpenRouter
resolution (`ctx.modelRegistry.getApiKeyForProvider('openrouter')`) after qualification of its actual semantics.
The 2026-10-07 Keychain choice above is historical and superseded for local access, including its TASK-00159
consumer. Nonsecret operator settings, endpoint/evaluator, fixed synthetic disclosure, explicit monetary ceilings,
conservative reservation, limits, validation and lifecycle guarantees remain required. Authentication stays Pi-owned;
its configured source may prompt. Opaque credential unavailability is honest within this API's observability;
upstream denial remains distinct. No duplicate Jev store, auth-file inspection/copy or silent alternate source.
No real credential resolution or paid requests are authorized for automated implementation; live acceptance needs
John's explicit ceilings and successful permitted check. Managed infrastructure-owned credentials remain future work.

### Authorized live evidence — 2026-10-14

John subsequently approved exactly one fixed synthetic paid check through Pi-managed OpenRouter resolution,
with request/session ceilings $0.002688/$0.005376; the session ceiling does not authorize a second call.
[TASK-00184](../../tasks/archive/00184-TASK.md#authorized-live-evidence-recovery--2026-10-14) records the successful actual
Pi 1.2.0/macOS TUI check against the expected TypeSafe build: Yes probability 0.99, 438 ms, 290 input/23 output
tokens and provider-reported cost $0.00001218. The retained ledger settled 13 micro-USD with no pending reservation;
zero additional requests are authorized. Actual in-process disclosure scans found zero credential occurrences,
reload returned unchecked without dispatch, and the main Agent model remained unchanged. Controlled cancellation
is separate from unexercised live pending-network cancellation; no native screenshots or persisted notification-only
JSONL were obtained. Independent Review/QA and H-01's exact historical synthetic-item human cleanup remain pending.
This evidence supersedes the earlier live authorization hold, not other acceptance or managed-credential boundaries.

### Authorized mixed-question qualification — 2026-10-14

John separately approved exactly one TASK-00159 synthetic mixed-question request with **$0.002688/$0.002688**
request/session ceilings, a fresh actual Pi session, Pi-managed OpenRouter credentials, zero retries and no extra
readiness call. Its exclusive `live-BqDtKP` grant is now consumed; **zero calls remain**. TASK-00184's allowance
and existing operator settings/accounting were preserved, not inherited/reset.

[TASK-00159's live checkpoint](../../tasks/archive/00159-TASK.md#authorized-r-02-live-evidence-recovery--2026-10-14) records
actual Pi 1.2.0/macOS SDK/json production-capability qualification over native HTTPS after public build/price
reconfirmation. HTTP 200 reported the expected **TypeSafe / typesafe/jev-1.13-20260917**; strict mixed-form
validation returned complete: Yes probability **0.9**, blue choice/confidence **0.98** (blue/unknown **0.99/0.01**),
warmth score/confidence **1/1** on [0,2], distribution **0/1/0** and exact legend. Capability latency **321 ms**,
provider usage **366 input / 62 output tokens**, cost **$0.000015372**, ledger settled **16 micro-USD** once with
no pending reservation. Source/question/rubric/authority/policy identities are synthetic v1, not repository content.

In-process exact-key scans found zero credential occurrences in actual native/output/session/evidence artifacts;
receipts omit source bodies. Exclusive durable claims and current source-owner checks bind the exact synthetic
input, session, configuration revision and allocation. Actual orderly start/shutdown had zero extension errors and
kept the main model unchanged. Reload/pending cancellation remains inherited controlled evidence, not fresh live
network cancellation; no TUI captures, invoice verification or model-accuracy claim is supplied. Ignored evidence
is checkout-local at `.runs/build/TASK-00159/run-V3MunP/live-BqDtKP/evidence/`.

The required live proof is now available for **fresh independent Review of R-02 and applicable QA**. TASK-00159
remains in-progress, not done; this parent remains open. Qualification neither self-accepts the TASK nor authorizes
further paid calls, managed credential enrollment, publication or merge.

### Managed web-content consumer handoff

TICKET-00095's approved TASK-00381 consumes TASK-00171's protected first-party judgment integration and this TICKET's
shared evaluator transitively. It owns the web-injection rubric, conservative thresholds and PHP admission policy,
not another provider client or broader local milestone. TASK-00184/00159 retain their accepted local scope/limits;
local readiness does not qualify managed access. TASK-00382/00383/00384 own search, retrieval and retained/resumed
web delivery; none reverse-blocks these primitives or makes universal screening a prerequisite. Exact runtime,
endpoint and current authority still need fresh qualification. No credential/provider effect follows from planning.
