# Skill completion and next actions

At a useful stopping point, finish with `Next:` and one copyable request that names the next skill file and the
actual target. Use the skill path as it resolves from the receiving repository. For a sibling Agent OS checkout,
a request could read `Read ../fight-agent-os/skills/review/SKILL.md and independently review TASK-00058.`
Keep the outcome, evidence, limits and durable handoff above it. A recommendation starts no work and grants no authority.

Read the receiving skill and current evidence before recommending it. If work needs a human decision, access,
evidence or publication authority, name that prerequisite on the `Next:` line. Give a resume request if it
helps. Keep a known next target specific. When several targets have no required order, show the distinct
requests without assigning priority.

## Readable handoff text

Apply this to user-facing handoffs, delegated stage requests and continuation summaries. Agents and humans must
be able to distinguish the requested action, current evidence, limits and next step without reconstructing words.
Use normal word spacing and punctuation, with short paragraphs or bullets and clearly separated labels and values.
Do not concatenate prose words or join labels to identifiers to shorten a prompt. Preserve literal paths, hashes,
commands, code and identifiers exactly; format or label them separately from the surrounding prose.

Reduce context by removing repetition and referencing canonical evidence with the relevant finding or section.
Keep the facts, authority boundaries and unresolved conditions needed for the receiving stage; a reference must
not conceal a blocker or imply acceptance. Before sending or saving, read back the text for joined words, ambiguous
labels and lost constraints, and rewrite affected prose. These checks also apply when adapting a compressed prior
handoff; do not carry its unreadable wording into the next request or silently repair quoted evidence.

## Engineering handoffs

A handoff records what was done, what remains and where to check it. It does not restrict a later request.
Carry forward explicit limits and unresolved effects; name the exact operation each gap affects. Use a fresh
independent assessor for acceptance, not a new session to clear an old role or selection. Agents run the checks
and capture evidence, including interactive probes. Name the current deliverable and checks, future observations,
any uncovered requirement and the agent who owns the next action. Carry any approved scope under the
[QA scenario rule](QA.md#scenario-scope). Keep suggestions advisory. Do not assign the
operator a test, request for evidence or waiver.

Apply current [review](REVIEW.md), [QA](QA.md) and [landing](LANDING.md) standards; this table summarizes routing,
not new acceptance or publication authority.

The read-only [Next skill](../../skills/next/SKILL.md) recommends [Build](../../skills/build/SKILL.md) for
new implementation and confirmed repair. Use the [direct Build request](../../skills/README.md) with the selected
TASK and the authorized outcome. After an explicit Build request, the coordinator reads each stage result and
continues within the operator's authority. Send missing evidence to its owner and continue independent approved
prerequisites when possible. Individual workers return to their coordinator. Their recommendations carry the
actual state and existing limits.

Resume in-flight Pi Builds through their [original installation](PROJECT_ENVIRONMENTS.md#cut-over-at-a-safe-boundary).

| Completed state | Next recommendation |
|---|---|
| Work implemented or repaired the TASK, required checks passed and committed evidence is ready | Send the TASK and committed revision to [Review](../../skills/review/SKILL.md) in an independent session |
| Review says revise for implementation defects | Send the TASK and canonical findings to [Work](../../skills/work/SKILL.md) |
| Review lacks required evidence but found no defect | Name the evidence owner and next check, then return to independent Review |
| Review accepts and behavioral QA is applicable or applicability remains unresolved | Send the TASK and reviewed revision to [QA](../../skills/qa/SKILL.md) in an independent session |
| Review accepts and applicable QA is satisfied, including justified overall N/A | Send the TASK and accepted revision to [Land](../../skills/land/SKILL.md) when publication is authorized. Otherwise name the missing authority |
| QA confirms a defect | Return the TASK and defect to [Work](../../skills/work/SKILL.md), then repeat Review and affected QA after material repair |
| QA is incomplete | Name and resolve the actual prerequisite, then resume independent QA; missing technical acceptance routes to independent Review, while hosted evidence may require an authorized draft from Work |
| QA passes or establishes justified N/A, with current technical acceptance | Send the TASK and accepted revision to [Land](../../skills/land/SKILL.md) within publication authority |
| Explicitly requested synchronization of an accepted TASK with an existing open PR | Send the TASK and open PR to [Sync](../../skills/sync/SKILL.md) for fresh integration and Land. Reuse original Review and QA only under advancing-base policy |
| Accepted candidate A has administrative closeout B, ready for publication | [Land](../../skills/land/SKILL.md) verifies closeout and ready publication, reports pending merge checks and finishes eligible cleanup. Administrative closeout alone needs no fresh independent review |
| TASK closes | Close eligible TICKET/EPIC ancestors and refresh views in the same operation under [automatic parent completion](../../planning/CONVENTIONS.md#automatic-parent-completion); no separate parent-closeout handoff |
| Explicit Land resume observes an ended original merge handoff | Use [ended-handoff recovery](LANDING.md#resume-an-ended-delivery-handoff) for that exact TASK/PR within authority; no automatic invocation or replacement delivery |
| Ended-handoff reconciliation finishes | Name the actual corrective PR's human action, the closed-unmerged maintainer decision, or no remaining subject action for a no-op; never repeat merge of the ended original PR |
| Land publishes successfully | Human review/merge of the actual PR link; do not imply automatic merge or start another TASK |

Failed required implementation checks keep work incomplete; recommend the same work skill only when continuing
it can resolve the issue, otherwise name the prerequisite. Land verifies ready publication and completes eligible cleanup while hosted checks run.
For an open-PR QA invocation, the observed PR URL can be the resume target; resolve its TASK for work/review/land.

Land owns accepted TASK/current-doc closeout during publication. Keep live delivery results in the durable
ignored receipt and actual PR, not tracked delivery markers/tables or a persistent awaiting-merge queue. A PR
link is publication history, not proof of current state; no routine post-merge planning maintenance is required.
Preserve independent reports and historical facts in their owning records, plus genuine planning/decomposition
handoffs. Apply the [authored routing boundary](../../planning/CONVENTIONS.md#authored-routing-boundary): no per-TASK
acceptance/delivery journal on the Board or copied into Roadmap/README. Planning stays offline.

Work, Build and Sync carry native [resource observations](LANDING.md#inventory-and-preserve) in their existing
handoffs to Land: Git checkout/ref/published OIDs, Compose project/config/minimal teardown locator, current native
containers/networks/volumes/task tags/builders, live source consumers and evidence still needed. Task database/
storage is disposable by definition; main/foreign projects and shared images/caches are separate. No second
resource inventory ledger or Docker worker/PID registration. Land owns
[required safe cleanup and postcondition verification](LANDING.md#cleanup-and-handoff), not another registry or
an unconditional branch-retention handoff. A qualified native `retained_unmerged` result is eligible closeout
with source/runtime/registration/config gone and the exact unchanged local ref intentionally retained pending
integration, not all refs deleted or an unchanged cleanup retry. Other holds remain incomplete. Return
published/delivery state separately from cleanup: a verified PR with a genuinely held resource is publication
with incomplete cleanup, naming the resource, reason, recovery owner/action
and durable receipt. Resume only missing effects; never recommend repeating publication to resolve a cleanup hold. Use
[Land](../../skills/land/SKILL.md) with an explicit cleanup-only request and the actual TASK ID for
local resource retirement, including after merge. Follow [cleanup-only intake](LANDING.md#cleanup-only-intake).
When the hold is the Land worker's own cwd, its owning Build or Sync coordinator observes worker exit and continues from the
safe canonical checkout under existing authority before human handoff. Read-only virtualization handles require
[consumer qualification](LANDING.md#qualify-live-consumers), not automatic shared-VM shutdown. Explicit
repository merged-resource cleanup also inventories orphan Docker stacks independently of registered worktrees;
ordinary one-TASK Land still does not sweep unrelated subjects.

During authorized normal publication, Land applies [current subject handoff synchronization](LANDING.md#synchronize-current-subject-handoffs)
to applicable authored current Board/Roadmap/README handoffs as well as source records, parent rollups and derived
views. A historical acceptance/delivery-pending checkpoint is not today's instruction: preserve source TASK evidence
and canonical reports, not redundant Board copies. Update/remove an existing actionable pointer when necessary;
do not create an assessment section or prepend a new checkpoint to record acceptance, publication or cleanup.
Use the TASK/PR and ignored handoff for that evidence, with only genuine current decisions in routing surfaces.
Missing proof or unresolved contradictory handoffs need a precise hold, not an inferred merge, unrelated repair
or another metadata commit merely to certify final-head success. Recommendations and read-only routing do not
perform this reconciliation or acquire Land authority. There is no background watcher, post-exit update or
routine marker retirement. When explicitly resumed after an ended original PR,
Land uses the [bounded recovery path](LANDING.md#resume-an-ended-delivery-handoff), including safe checkout
selection after cleanup and inspection of existing correction/publication state before retry. A verified merge
and a closed-unmerged outcome require distinct instructions; unavailable or mismatched proof holds correction.
Already-consistent unchanged state needs no commit or publication retry. Historical acceptance and reports stay
intact, and observing closure never authorizes reopening or replacing the original PR.

## Carry the delivery request

An operator request such as “fix it and open a PR” covers repair and ready PR delivery for the same resolved,
approved TASK. Use Build in this conversation once the target is clear. Do not require another selection, mode,
session or approval to continue; the coordinator still assigns fresh independent assessors and checks their
evidence before Land. Standalone Work remains local. Planning-only publication still uses its own Land route.

Keep the operator's request, relevant later corrections, repository, TASK, checkout choice and verified path,
PR target branch, permitted effects and explicit limits together in the existing handoff, run context and
continuation summary as applicable. For a delegated stage, identify the operator request and carry only the
facts, evidence and limits needed for that assignment, not the parent transcript. A handoff records the request;
it does not grant authority. Use current operator instructions and, for a worker, the trusted assignment.

A question is read-only and does not reset the ongoing request. “Continue” resumes its unfinished effects,
not permission for new ones. “Diagnose only” stops before edits; “fix locally, no PR” stays local on resume.
A later correction only changes what it addresses, and unrelated work inherits none of the earlier authority.
If the intended TASK, checkout, destination or effect is genuinely unclear, ask only for that missing decision
before the affected action. Do not infer merge, release or deployment from a PR request.

## Live delivery handoff evaluation

This applies during Land publication/resume, or an explicitly requested read-only delivery observation, not
ordinary routing, historical PR references or `done` records. Resolve the exact subject/repository/PR from the
TASK and durable publication receipt. Use at most one supported exact-PR hosting lookup per relevant subject,
at most 16 subjects, 15 seconds and 16 KiB per response, without retries/history scanning; missing capability
or inconsistent evidence holds the affected recommendation/effect. Bind canonical URL/repository/number,
TASK/title, live default/base, subject-owned branch, full head OID and complete consistent state/merge fields.
Land additionally checks independent acceptance/QA, the recorded candidate bridge and exact remote head.
Planning validation never performs these requests or creates delivery markers.

| Live observation | Required recommendation |
|---|---|
| Verified OPEN | Return the actual evidence-supported human/Land action, retaining acceptance, QA and delivery holds. Open is not readiness, acceptance, CI success or permission to merge. |
| Verified MERGED, already `done`, published-head → merge → local-HEAD ancestry proven | Report exact PR, base/head, merge time/OID and integration as an observation, not new acceptance. No routine post-merge Board maintenance or marker retirement. |
| MERGED but nonterminal or local integration unverified | Hold the affected route for its requirement/Git owner; merge is not acceptance. Recover scope/integration without a read-only fetch or guessed retirement. |
| Verified CLOSED without merge | Report **not delivered through this PR**, exact PR and the same Land reconciliation route. Future delivery is a maintainer decision; do not infer merge, reopen implementation or propose an automatic replacement PR. |
| Missing CLI/access/authentication, timeout/API failure, malformed/incomplete or mismatched/contradictory identity/state | State **unverified** and hold the affected recommendation. Name the operator's exact access/metadata recovery or Land identity-resolution action, then rerun only that subject. Never fall back to an offline freshness claim or assumed state. |

Report observation separately from correction: this checker does not dispatch Land or authorize edits. Use
[ended-handoff recovery](LANDING.md#resume-an-ended-delivery-handoff) only when explicitly invoked; carry the
exact original PR, observed state/time/OIDs, selected checkout and authority/holds. Read-only routing changes no
tracked files, refreshes no views and fetches/publishes/merges nothing. Keep available unrelated TASK work,
Board ordering and separate planning/Wayfinder routes visible. Do not audit every marker on ordinary navigation.
Preserved historical references trigger no live requests or selection holds solely for that history.
Local validation/build remains offline; live proof is a separate,
subject-specific observation and must never be relabelled independent acceptance.

## Release handoffs

Use [Release](../../skills/release/SKILL.md) for the exact package, version and authorized stage.
Release review and QA return to the release coordinator with any preparation repair, evidence recovery or delivery
needed. Standalone assessors give the coordinator the exact version and remaining action. Include the packet and
context paths when handing off independent review or QA. Name concrete actions for signing and publication.
A status request is read-only. Existing Pi release sessions keep their original
[acceptance rules](../../.pi/skills/release/references/acceptance.md) and use `/skill:release <actual-version> resume`.

## Planning handoffs

Follow [map-wide planning order](../../planning/CONVENTIONS.md#map-wide-planning-order). Recommend one next
operation within the current phase, not automatic execution of the entire map. Use real record IDs and repository
paths; include the selected map path when it disambiguates a destination. Read the receiving skill's input rules.

| Current state | Next recommendation |
|---|---|
| Wayfinder map has an unblocked authored decision frontier | Ask [Wayfinder](../../skills/wayfinder/SKILL.md) to work on the selected decision within its scope |
| Map decisions are resolved and an approved EPIC destination remains unwritten | Send the map path and approved destination title to [Grill](../../skills/grill/SKILL.md) |
| Grill wrote an EPIC but another destination in the same map still needs grilling/EPIC creation | Send that map's next approved destination to [Grill](../../skills/grill/SKILL.md) |
| All map EPIC destinations are resolved and written or explicitly excluded; an EPIC still needs accepted TICKET decomposition | Send the selected EPIC to [To Tickets](../../skills/to-tickets/SKILL.md) |
| One EPIC's TICKETs are written but another EPIC in the map still needs TICKET decomposition | Send the next EPIC to [To Tickets](../../skills/to-tickets/SKILL.md) |
| All map TICKET decompositions are accepted; a TICKET still needs TASK decomposition | Send the selected TICKET to [To Tasks](../../skills/to-tasks/SKILL.md) |
| One TICKET's TASKs are written but another TICKET in the map remains to decompose | Send the next TICKET to [To Tasks](../../skills/to-tasks/SKILL.md) |
| Planning phases are complete | Use [Next](../../skills/next/SKILL.md) to recommend work from the authoritative Board |

Return research or prototype evidence to [Wayfinder](../../skills/wayfinder/SKILL.md) and name
the owning decision to reconcile. Once the decision is closed, use the current authored
frontier. A map may be Closed while its linked EPIC handoff remains unfinished; continue that handoff without
reopening settled decisions. An unrelated standalone EPIC/TICKET can use its normal next decomposition step.
Pending human acceptance remains the next action; a prepared proposal is not a written/accepted planning record.
