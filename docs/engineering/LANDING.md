# Landing Standards

Land publishes an independently accepted TASK against its verified target default branch and returns merge control to a human.
An explicit resume can also reconcile an ended original delivery handoff through the bounded recovery path below.
The bounded draft-publication path below can obtain hosted evidence before final acceptance. Apply the shared [execution](EXECUTION.md) and [review](REVIEW.md) boundaries. Landing may reconcile a reviewed branch with an advancing base; a changed commit OID by itself is not a changed implementation.

## Intake and authority

Read the TASK, parent, decisions, Board, and canonical review report. Confirm independence, verdict, requirement coverage, findings and limitations, reviewed branch/base/head and status. Inspect local and remote branches, current base, PR, worktrees and unrelated changes. Choose the user's authorized checkout; preserve unrelated work. Confirm hosting credentials and push path before modifying the target. An explicit `land TASK-NNNNN` authorizes branch reconciliation, TASK/PR metadata, non-force push, PR publication and ownership-proven cleanup. It does not authorize implementation fixes, force push, approval, merge, remote-branch deletion, archive, release or deployment.

Apply the [local-first verification policy](REVIEW.md#local-gate-and-optional-hosted-checks): require the local
gate, and require hosted acceptance evidence only when the target explicitly calls for it. When hosted CI is
optional, its absence or unavailability does not block technical acceptance or ordinary publication; disclose
its state and preserve actual merge restrictions separately.

Ordinary landing requires independent `accept`. Before that acceptance, a `revise` report with only unresolved
required hosted checks can enter initial draft publication. For already-pushed administrative closeout B,
resume [final delivery verification](#verify-and-publish) whether required proof is pending or available.
Verify accepted A in the canonical report and the permitted closeout policy; land establishes the A → B bridge
in its ignored receipt. An older delivery-only `revise` report can use this route only if it explicitly preserves
independent acceptance of A and has no substantive or unresolved acceptance findings. Preserve that report;
no delivery-only canonical update is needed. Missing or ambiguous acceptance still requires independent review.
Do not reopen A, repeat initial draft intake or make another metadata commit solely to resume delivery.
An explicit `land TASK-NNNNN` or request to publish for CI authorizes these bounded evidence paths; a review
report or `work` invocation alone does not.

## Bind the publication target

Before reconciliation or publication, resolve the target's exact origin and **live** GitHub default branch.
Use `python3` with the owning provider's `.pi/skills/land/scripts/bind-target.py`, supplying `--root` as the
selected target checkout and `--policy` as that target's actual accepted integration branch. When a subject PR
exists also supply its exact `--pr` URL and intended `--head` branch. The helper performs one repository read
and at most one PR read, each bounded to 15 seconds and 16 KiB; it writes nothing and never fetches. Record its
JSON observation in the ignored delivery receipt. Missing tooling/authentication, malformed identity, a policy/
default conflict or an existing PR targeting another base holds publication for an explicit owner disposition;
never retarget an existing PR silently. Stale local `origin/HEAD` is not authority.

Bind all following base/ref/fetch, ancestry, push/PR creation and final verification operations to that observed
branch. References to `develop` below are Agent OS's current policy/examples, not a provider-wide literal.
Recheck the binding immediately before publication and at final handoff; a changed live default holds the old
binding until its policy/PR conflict is resolved. The helper does not establish subject acceptance or remote
head equality; retain the exact PR/title/candidate/remote checks below. Ordinary planning/builds stay offline.

## Acceptance candidate and administrative closeout

Before using required hosted evidence, identify its scope in the accepted TASK/repository policy. Distinguish:

- **Acceptance candidate A:** the implementation snapshot, with required local and hosted acceptance proof,
  independently accepted before tracked completion is recorded.
- **Administrative closeout B:** a later commit limited to truthful completion/review/PR metadata and regenerated
  planning views. `done` records acceptance of A, not a claim that B's hosted checks or publication succeeded.
  Requirements, instructions, code, dependencies and behavioral changes are not administrative closeout.
- **Final delivery checks:** any required checks on the literal final published head B remain blocking for
  successful landing and cleanup. They are not prerequisites for recording A's already-established acceptance.

This split must be permitted by the target's accepted policy; it is not a CI waiver or an automatic reinterpretation
of existing criteria. If a criterion makes literal-final-head hosted success a prerequisite for tracked `done`,
the completion commit would move that head. Stop before completion mutation and ask the authorized requirement
owner to amend the owning policy/TASK: accept a named implementation candidate, permit administrative closeout,
and retain literal-final-head proof as a delivery gate. Ambiguous scope needs the same clarification. Publication
permission alone does not authorize this amendment. If the owner declines, retain incomplete status and the
worktree, and report the incompatible requirements; do not loop through status commits or change consumer policy.
Independent review must use the recorded decision, not a builder's interpretation.

With that contract established, the finite sequence is A → accepted A → closeout B → verified B → cleanup.
Acceptance evidence identifies A; delivery evidence identifies B. No tracked commit is needed after B succeeds.
A genuinely new implementation creates a new acceptance candidate. Behavior-preserving base integration can
retain acceptance under [advancing-base reconciliation](#reconcile-an-advancing-base), including code conflicts;
non-administrative does not by itself mean new behavior.

## Draft publication to obtain hosted evidence

Use this path only when an independent canonical review establishes that all other applicable requirements pass,
local verification is sufficient for the current content, and the only unresolved items require hosted evidence.
Older reports need no schema conversion if they establish these facts. Missing unrelated proof, implementation
findings, an ambiguous report or a changed target without a valid provenance bridge cannot use this exception.

1. Verify the clean reviewed branch/base/head, existing PR, remote identity, actual CI triggers and applicable
   publication authority. Inspect intervening changes and any proven mechanical bridge; do not silently rebase
   or repair the candidate just to obtain a run. Preserve the candidate when fresh substantive review is needed.
2. Push the reviewed feature branch without force and create a draft PR against the intended base, or reuse the
   existing TASK PR. Mark final acceptance and hosted verification pending in the PR body. Preserve its identity;
   if an existing PR is ready, return it to draft within this publication authority. Use the ordinary TASK title
   and PR template without claiming completion. A draft can disclose pending post-review behavioral QA; the normal
   QA requirement still applies before accepted landing.
3. Capture the run URL, event, source head/base, actual tested commit and required job results. Determine whether
   CI tests the source head or a merge candidate, and establish its relationship to the reviewed change. Follow
   the target's accepted evidence requirement; do not quietly weaken a literal exact-head condition. Drafts or
   workflow filters may suppress runs: inspect the cause and report the next authorized action, rather than
   marking ready, changing CI policy, or manufacturing commits to trigger a run.
4. Keep the TASK incomplete, preserve `revise`/`Unverified`, and retain the worktree and review evidence. Store the
   publication/run receipt in ignored TASK scratch and link it in the handoff. Do not make a tracked PR-metadata
   commit during this phase merely to record the URL and thereby move the candidate awaiting CI.
5. Return the PR link and evidence for focused independent review of acceptance candidate A. Pending or
   infrastructure-failed checks remain evidence work; confirmed implementation failures route to `work`.
   Tracked completion, applicable behavioral QA and closeout B follow the accepted landing path below.
   Required final-head delivery checks must cover B, including metadata commits; A's run cannot substitute.
   Do not waive required CI because a change was mechanical.

This is an incomplete landing handoff, not successful acceptance, approval, merge or cleanup. Do not poll
indefinitely; report queued/unavailable evidence and resume when new results or an explicit monitoring request arrive.

## Reconcile an advancing base

The accepted report anchors **review provenance**, not a requirement that `develop` remain frozen. If the feature branch is still based on the reviewed base, reconcile it with current `develop` when needed:

1. Record accepted/current base/head and published OID. Require a clean selected target, canonical independent
   Review ACCEPT and applicable QA PASS or justified criterion-specific N/A covering the accepted work. Inspect
   intervening changes/bridges; missing evidence, unreviewed behavior or a newer failure cannot inherit an older pass.
   Fetch and merge the verified policy base (`origin/develop` for Agent OS). Never rebase or force-push this route.
2. Inspect incoming and accepted TASK intent, relevant non-conflicting interactions and the effective result.
   Resolve meaningful code/configuration overlap to retain both behaviors, never blind whole-side selection.
   Preserve authored planning changes, then regenerate derived views from authoritative records. Compare the
   accepted change with the new-base effective diff; identical patches alone do not establish dependency safety.
3. Record old/new base/head, concise nontrivial resolutions, effective differences/interactions and focused
   results in the existing ignored handoff. Commit the integration and run the [target verification command](EXECUTION.md#verification-and-evidence) on the candidate
   under [gate evidence reuse](EXECUTION.md#gate-evidence-reuse), naming original receipts and warnings. Required
   hosted/final-head checks remain binding. Behavior-preserving integration can retain original acceptance even
   with code conflicts; do not require fresh Review/QA solely for overlap. Preserve original report bytes and
   actual subjects, never rewrite them to claim assessment of new OIDs.
4. Stop for incompatible intended behaviors (human decision), a discovered defect (repair owner), genuinely new
   behavior (normal implementation/independent acceptance), or failed/unavailable required verification (check/
   evidence owner). Missing applicability needs its concrete evidence action, not automatic repair or an invented
   accept. New implementation still requires normal gates, independent Review and affected QA.

Example: two independent TASKs update the Board, an index or completion notes. Preserve both source records,
regenerate derived views, inspect the effective diff and run required checks. Existing acceptance remains usable;
no second model review, extra human approval step or revision-cycle charge is required solely for that conflict.
A Markdown requirement, authority rule or behavioral contract change is substantive and does not get this exception.

Landing can perform behavior-preserving integration, not implementation repair. For explicit
[`/skill:sync TASK-NNNNN`](../../.pi/skills/sync/SKILL.md), the real Sync coordinator delegates integration to fresh
Work and automatically delegates successful verification to fresh Land through the existing process dispatcher.
Land checks the integration-only scope, candidate/gate evidence and original independent reports without acting
as another full Review/QA stage. It retains target binding, exact live PR/base/head/remote checks, relevant
closeout, hosted/final-head requirements and resource procedures below. Sync requires an existing OPEN PR:
update that same PR by non-force push, never create/replace/retarget it. If the base advances again, apply this
same bounded policy and verify the resulting candidate, or hold with the concrete remaining integration action.
An ended PR uses its existing owner/recovery route, never automatic replacement.

## Synchronize current subject handoffs

During normal publication, Land owns the exact subject's applicable authored **current** Board, Roadmap and
README handoffs, not just parent statuses and generated views. Apply this procedure in the authorized target
checkout before closeout/publication commits, and recheck it before returning control to the human. Follow the
target's paths and bindings; shared provider links do not authorize edits in a different checkout or project.

Land closes the independently accepted TASK, eligible parents and applicable authored current documentation
in this delivery. There is no tracked delivery marker/table, persistent awaiting-merge section, routine
reconciliation mode or post-merge maintenance obligation. A TASK's `pr` records publication history, not a
current merge action. Keep truthful acceptance checkpoints in the owning TASK and delivery results in the durable
ignored receipt and actual PR. Apply the [authored routing boundary](../../planning/CONVENTIONS.md#authored-routing-boundary):
reconcile existing actionable pointers, never append acceptance/publication-pending journals to Board/Roadmap/README.
An absent or already-correct routing action needs no new entry; do not maintain a competing tracked live ledger.

Require [exact live PR evidence](HANDOFFS.md#live-delivery-handoff-evaluation) during publication and explicit
resume. Preserve exact repository/default/base/head/OID, independent Review/QA and accepted-candidate bridge.
A missing or contradictory observation holds the affected effect, never a guessed merge. Human merge remains
separate; do not delete its remote head. Planning checks/build stay offline. Preserve all historical
acceptance/publication and canonical reports. These provider instructions grant no secondary edit authority.

1. **Inventory and classify.** Resolve the authoritative TASK/parent records, Board, Roadmap and README from
   the target's instructions, planning tools and existing bindings, not provider path defaults. Inventory the
   source TASK/review/PR facts and eligible ancestor rollups alongside those surfaces, including standalone/no
   parent and absent/unrelated surfaces. Follow subject-specific current-section/source links only as needed.
   For each applicable authored handoff record the path/section, exact TASK and PR identity (when known), claimed stage/action, authoritative
   source and disposition. Include current subject-related capability/acceptance claims, even without a `Next:`
   label. Distinguish generated blocks, authored current instructions and historical checkpoints. Record absent,
   unrelated, history-only and already-consistent surfaces as such; do not create a README, scan every historical
   PR or change unrelated routing merely to fill the inventory. Generated freshness alone cannot prove authored
   handoffs are current.
2. **Resolve evidence before mutation.** Compare current claims with source-record status, canonical independent
   Review/QA, accepted-candidate/reconciliation provenance and the relevant hosting observation. For a PR handoff,
   verify repository, PR URL, base/head branch, live state and remote head against the intended candidate; record
   the observation and time in the ignored receipt. Neither `done`, a PR URL nor a historical pending note proves
   publication, delivery success or merge. Correct an unambiguously stale factual stage/pointer only when its
   source evidence and edit authority are established. Unresolved identity, conflicting authoritative sources,
   inaccessible required evidence or an unsafe checkout holds the affected mutation/publication: name the exact
   sections/claims, missing proof, blocked operation and recovery owner/action. Do not pick an arbitrary winner,
   infer success or repair unrelated requirements. An ended PR needs [ended-handoff recovery](#resume-an-ended-delivery-handoff);
   stop normal publication rather than inventing a replacement or treating closed-unmerged as delivered.
3. **Reconcile current facts, preserve history.** Update authoritative TASK/PR metadata and applicable authored
   current handoffs to the evidenced stage, then roll up eligible parents and refresh derived views with the
   target's owning planning command. Preserve requirements, priorities, dependencies, Won't Fix decisions and
   unrelated work. Never edit canonical Review/QA reports, accepted-candidate provenance or historical completion/
   delivery-pending evidence in owning records to manufacture later evidence. Update or remove an ended current
   routing pointer rather than append another checkpoint. Redundant authored Board summaries may be removed when
   the owning TASK retains their evidence; do not transplant them to README/Roadmap. A genuine pending decision
   needs only its source-linked target, phase/decision and owner. Factual stage/PR-locator maintenance may accompany permitted
   administrative closeout; changing executable workflow rules, requirements, implementation or acceptance is
   not metadata. Apply the [closeout contract](#acceptance-candidate-and-administrative-closeout): substantive
   edits require a new acceptance candidate and independent review, not a broadened Land repair exception.
4. **Freeze truthful wording, verify delivery.** Before the final metadata commit, the owning TASK records the
   accepted candidate and still-pending publication/final-head checks with real receipt/PR locators. This is not
   a requirement to add that checkpoint to navigation surfaces. While proof is pending, evidence recovery through
   Land remains the next action, not unconditional human merge. Put later delivery results in the ignored receipt
   and PR body; do not change historical source evidence or create another tracked commit solely to certify B's
   success. If an applicable current routing pointer is already truthful and concise, leave it unchanged.
   A failed/pending required check retains the draft/resources and precise hold under Verify and publish.
5. **Check and report consistency.** Inspect the effective diff and every inventoried current handoff after
   refresh, checking authored sections separately from generated blocks. After the final push verify the actual
   open PR and head, and reconcile the receipt/PR body to that observation before declaring success. Return the
   inventory/dispositions, changed current sections, preserved history/report identities, verification and
   unresolved holds in the durable ignored receipt. Successful publication hands the actual open PR to human
   review/merge; it never anticipates merge, starts another TASK or overrides a hold. Already-consistent state
   needs no correction or empty commit. Missing required delivery or cleanup proof still blocks successful Land.

The [draft-evidence path](#draft-publication-to-obtain-hosted-evidence) retains its fixed candidate and incomplete
TASK. Inventory applicable handoffs there, but record pending state/contradictions in the ignored receipt and PR
body without tracked reconciliation commits that move the candidate awaiting proof. Never claim synchronized
tracked handoffs or successful landing while a required correction remains deferred. The separate read-only
live check introduces no hosted-CI requirement, automatic repair/dispatch or cross-project rollout. Ended-handoff
recovery below consumes this inventory and preservation contract rather than replacing it.

## Resume an ended delivery handoff

Use this path only on an **explicit Land resume for the exact TASK and ended original PR**, when an exceptional
factual correction is actually necessary. No routine post-merge maintenance or new correction is required. A routing
recommendation or observed merge is not an invocation. This is factual current-handoff reconciliation, not
implementation repair or a replacement delivery attempt. Read the TASK, parent, Board and original canonical
Review/QA and accepted-candidate receipts; keep their identities and bytes intact. No new independent acceptance
is needed merely to interpret historical delivery evidence. Missing proof needed to support a claim holds that
claim's correction; it never permits fabricating acceptance or rewriting a report.

1. **Prove subject and current state before edits.** Resolve the intended repository/remote, original PR URL and
   number, TASK, original base/head branches and recorded accepted/published OIDs from authoritative sources.
   Query that exact PR with existing hosting capabilities, for example `gh pr view "$original_pr" --repo "$repo"
   --json url,number,state,mergedAt,mergeCommit,baseRefName,headRefName,headRefOid,headRepository,headRepositoryOwner`.
   These are shell variables bound to the verified identities, not literal placeholders to paste unresolved.
   Compare returned repository/URL, base/head and head OID with the recorded candidate and any established
   reconciliation/closeout bridge. Deleted branches do not require recreating them: use PR evidence and retained
   commit provenance. Record observation time, source and OIDs in ignored TASK scratch. A changed OID without a
   bridge, wrong repository/PR/branch, contradictory evidence or missing candidate provenance is a hold, not a
   best guess. `done`, old prose and a PR link are not live proof.

   | Verified observation | Permitted current instruction |
   |---|---|
   | MERGED, with merge time/OID and matching subject provenance | Retire the original merge action; state the observed merge and point to current routing or the correction's remaining action. This proves merge, not deployment/release or unobserved checks. |
   | CLOSED with no merge, matching subject provenance | Retire the false merge action; state **closed without merge / not delivered through this PR**. Preserve acceptance/status and name the maintainer decision about future delivery. Do not reopen implementation, reopen the PR or invent a replacement implementation PR. |
   | OPEN | This ended-handoff path does not apply. Leave files unchanged and return the exact ordinary Land/delivery or human action justified by current evidence. |
   | Unavailable CLI/authentication/hosting, inconsistent state or identity | Leave affected files unchanged; name the blocked correction/publication and the owner/action to restore exact PR evidence. Never assume merged, closed or still open. |

2. **Select a safe correction location and effects.** Inspect `git worktree list --porcelain`, status, branch,
   origin, local history and current remote base. Confirm the base OID with `git ls-remote --heads origin
   refs/heads/develop` (using the bound base), fetching it within authority before using a stale local tracking
   ref. Read-only inspection/no-op needs no new correction worktree or publication authority; select those only
   for a necessary correction/effect. The original worktree may be absent; neither its absence nor an
   ended original PR authorizes switching, resetting or repurposing a human checkout. Honor an already-selected
   safe checkout; otherwise ask for the correction checkout/worktree choice. After inspecting existing corrections
   in step 3, a user-authorized fresh isolated registered worktree can be created from the verified current
   `origin/develop` (or target's bound base) using an unused owned `feature/task-NNNNN-ended-handoff-correction`
   branch, with the actual TASK ID. Do not recreate/reuse the ended original feature branch to publish correction.
   Resolve branch/path collisions by ownership evidence, not deletion or an automatically incremented suffix.
   Unrelated dirty changes, ambiguous ownership or stale checkout state block mutation until its owner resolves
   it. An existing proven owned correction diff may continue only after the interruption checks below.
   Keep scratch under `.runs/tasks/<TASK-ID>/runs/` and retain the durable receipt at the canonical base before
   any authorized worktree cleanup. Never mutate another checkout's tracked files through provider paths.

   Explicit Land authority covers bounded factual correction/publication under the intake rules, but still
   verify that it applies to the selected correction checkout, branch and new/existing correction PR. A narrower
   instruction (read-only, local-only or no new PR) wins. If an effect or checkout choice is missing, return the
   exact requested authority; do not repeat an approval already supplied. Observing closure alone grants none.

3. **Inspect interruption and existing correction before retry.** Bind a correction identity to repository,
   original TASK/PR, observed ended state/OID, target base and current-handoff-only scope. Inspect retained
   receipts, local branches/log/diffs, the exact remote correction ref (`git ls-remote --heads origin
   "$correction_ref"`) and hosting results. Query the recorded corrective PR directly; if absent, use a bounded
   exact-head search including all states, for example `gh pr list --repo "$repo" --state all --head
   "$correction_branch" --json url,state,baseRefName,headRefName,headRefOid,body`. Establish subject ownership from
   its body/receipt and actual diff, not title or branch name alone. Check fork/repository identity on a match.
   Do not scan every historical PR or create anything merely to discover whether an earlier create succeeded.

   - Matching local uncommitted correction: inspect and continue only its proven owned diff, without resetting
     it. A local committed/unpushed correction is reused after revalidation, not committed again.
   - Push succeeded but PR creation did not: verify remote OID and, after proving no matching corrective PR
     exists, create only the missing PR within authority. Never blindly repeat the push/create sequence.
   - Matching open corrective PR: reuse its branch/PR and reconcile its actual remote/local head and diff before
     any update. If it already contains the desired candidate, record that result without another commit/push.
   - Corrective PR already merged: inspect the current base's sources/views. If consistent, finish read-only;
     if not, identify the remaining discrepancy and request the needed new correction scope/authority rather
     than assuming another PR is allowed. A closed-unmerged corrective PR needs a maintainer disposition, not
     automatic reopening or replacement.
   - Nonzero/timeout after push or create: inspect actual remote ref, exact-head PR results and PR body before
     retrying. Confirm success, prove the missing effect, or **hold** with the unresolved publication operation
     and recovery action. Conflicting matches, inaccessible hosting or unknown remote OID never justify another
     PR/commit or declaring success. One bounded inspection pass suffices; do not poll/retry indefinitely.

4. **Reconcile only necessary current facts.** Apply [current subject handoff synchronization](#synchronize-current-subject-handoffs)
   to the correction's current-base sources: inventory authored Board/Roadmap/README actions and source records,
   distinguish history, reconcile factual stage/pointers and refresh derived views with the target's owning tool.
   Keep original PR metadata/provenance distinguishable from the corrective PR; do not replace the original
   TASK PR locator with the corrective PR and thereby disguise non-delivery. Record the correction link and its
   original-subject relationship in the current section/ignored receipt and PR body where appropriate. Preserve
   canonical reports, historical acceptance/completion checkpoints, priorities, dependencies and unrelated work.
   In the closed-unmerged case, implementation acceptance remains historical acceptance, not merge or automatic
   `wontfix`/reopen. If correcting the handoff would alter requirements, workflow rules, implementation or
   acceptance, stop for the authorized work/review route; this recovery exception cannot accept substantive edits.

5. **Finish finitely, verify any actual candidate.** Compare the intended current facts and derived views with
   the existing tree/correction. Unchanged, already-consistent sources need only a read-only receipt, even on
   repeated resume: no empty commit, acceptance toggle, report rewrite, duplicate PR or publication retry.
   For an actual factual correction, inspect its complete diff and run focused checks, planning refresh/read-only
   validation, `git diff --check` and qualified gate-receipt reuse under [Verify and publish](#verify-and-publish).
   Preserve original accepted A and any closeout B/bridge; a factual correction C is not retroactively reviewed
   A and supplies no new independent acceptance. Apply the administrative-only assessment and all applicable
   candidate/publication checks; a substantive change needs its own independent review and applicable QA.
   Before commit/publication, recheck the original PR's live identity/state and current base/source snapshot;
   a reopened original or changed/contradictory source holds the stale correction for bounded reassessment.
   Stage only owned files, reuse the proven correction branch, commit only necessary changes, and non-force
   publish/create or update **the corrective PR**, never the ended original PR. Verify corrective PR repository,
   open state, base/head, actual remote OID and any required final-head proof before successful delivery/cleanup.
   Missing/failed required proof retains resources and a precise hold. Administrative factual metadata can reuse
   qualified evidence; executable instructions and requirements remain substantive even in Markdown.

   Freeze truthful tracked wording before the last necessary commit: observed original merge or non-delivery,
   correction publication/checks pending at that checkpoint, and an actual durable result locator. Put subsequent
   results in ignored evidence/PR body, not another metadata commit certifying C. Return original and correction
   identities, inventory/dispositions, preserved report hashes/provenance, commands/results, publication outcome,
   resources and exact remaining human action. Normal ownership-proven cleanup applies only with its existing
   authority; no new approval/merge, original-PR reopening/replacement, deployment, release, archive or remote
   branch deletion is authorized. A no-op does not trigger unrelated cleanup or start another TASK.

For example, after a verified merge the current section can say “Original PR merged at the recorded merge OID;
current correction result is in the durable TASK receipt; no original-PR merge action remains.” After verified
closure it must instead say “Original PR closed without merge; implementation acceptance is preserved, delivery
through that PR did not occur; maintainer must decide future delivery.” Use actual PR/receipt locators and observed
OIDs in execution, not these example descriptions. Historical delivery-pending text stays untouched beneath a
clearly separate current pointer. The correction's human review/merge action, if any, names only its own open PR.

## Architecture diagrams in PR descriptions

Require a relevant diagram when the effective change materially affects **class ownership, dependency direction
or runtime flow**. Choose the smallest view explaining the changed boundary or interaction, not a picture of the
whole application. For non-material changes where a diagram adds no useful information, omit the section; that is complete,
not missing evidence. A copy edit, for example, does not require a diagram. Follow the existing
[source/image and rendering standard](DIAGRAMS.md), using the target project's declared format. For Mermaid,
apply its [validation and publication checks](DIAGRAMS.md#mermaid-validation) to the complete prepared body,
final GitHub display and linked documentation. This section adds no renderer or application gate.

For an applicable change, prepare the following in the PR description before authorized publication:

- Name the changed responsibilities, dependency direction or flow and the view's scope. Distinguish existing
  implementation from **PROPOSED** elements; a proposal is not a picture of implemented behavior.
- For Agent OS, embed the maintained PNG and link its canonical editable Python source and owning feature
  documentation. For a target using Mermaid, embed the validated block and link its maintained editable diagram.
  Use repository URLs pinned to a full commit, not local filesystem paths or moving branch links. Keep the
  source and image at the same artifact revision; name the full implementation source revision they describe
  (which can precede the documentation commit). If the PR head differs, explain the relevant unchanged-source
  bridge or update and reinspect the view against the head. Never relabel an old image as current without checking.
- State known omissions, uncertainty and unverified edges beside the image; link the feature's class/arrow traces.
  If the PR viewer cannot display the image, retain a usable repository image link and disclose that limitation.
  An unavailable or misleading view needs an explicit evidence/correction handoff, not a claim of completeness.

The diagram supplements existing architecture, behavior, security and evidence checks. Inclusion or successful
rendering alone proves none of them and grants no publication, approval or merge authority. Independent Review
[compares the view to source](REVIEW.md#two-named-passes) within its existing criteria.

### Material-change example

This is a historical PR-description walkthrough of the CSRF ownership slice, **not** a claim that TASK-00549 or
TASK-00550 changes PHP. Compare base `5746b3422b2a656415f2f2dcb127d158e3a584ee` with implementation source
`b986243f613bf1542b1d275b9e34ed8c010aa20b` for that slice. The range includes other changes; the selected view
only explains the material placement of the query/result and the signing capability, not the entire range.
The artifact links below all use documentation commit `2718678c6b35d8abb5b5e031d7369bf871b73aa5`; its Python,
PNG caption and source traces identify the same implementation revision. A real PR must bind these claims to its
own exact base/head, not copy the example's historical identities.

> **Changed architecture:** CSRF bootstrap separates the HTTP Action/Responder from query coordination. The
> query, result and proof value live in Domain; the handler and signing interface live in Application; the HMAC
> implementation stays in Adapter. The handler depends on `CsrfProofs`, not `HmacCsrfProofs`. R1 is indirect
> dispatch through the registered QueryBus, not an Action-to-handler static dependency.
>
> **Implementation source:** [`b986243f613bf1542b1d275b9e34ed8c010aa20b`](https://github.com/johnnickell/fight-agent-os/tree/b986243f613bf1542b1d275b9e34ed8c010aa20b).
> **Canonical view and traces:** [CSRF ownership documentation](https://github.com/johnnickell/fight-agent-os/blob/2718678c6b35d8abb5b5e031d7369bf871b73aa5/docs/engineering/browser-auth-requests/README.md),
> [editable Python](https://github.com/johnnickell/fight-agent-os/blob/2718678c6b35d8abb5b5e031d7369bf871b73aa5/docs/engineering/browser-auth-requests/csrf-ownership.py),
> [owning feature documentation](https://github.com/johnnickell/fight-agent-os/blob/2718678c6b35d8abb5b5e031d7369bf871b73aa5/docs/engineering/BROWSER_AUTH_REQUESTS.md).
>
> ![Existing CSRF bootstrap ownership at b986243f613bf1542b1d275b9e34ed8c010aa20b](https://github.com/johnnickell/fight-agent-os/raw/2718678c6b35d8abb5b5e031d7369bf871b73aa5/docs/engineering/browser-auth-requests/csrf-ownership.png)
>
> [Open the maintained PNG](https://github.com/johnnickell/fight-agent-os/blob/2718678c6b35d8abb5b5e031d7369bf871b73aa5/docs/engineering/browser-auth-requests/csrf-ownership.png)
> if inline display is unavailable. **Limits:** selected dependencies only; clock/nonce collaborators, admission,
> mutation-time verification and full request ordering are omitted. S1–S8/R1 have source traces, not measured
> runtime proof. This depicts existing placement, not certification of conformity to the architecture target.

The reviewer can retrieve the named source with `git show b986243f613bf1542b1d275b9e34ed8c010aa20b:PATH`
using the feature's class/arrow tables, and compare the scoped base/head diff. The renderer result is not evidence
that the handler uses the right interface or that the registered bus hop executes successfully.

### Non-material example

For a PR that only corrects prose in the
[CSRF feature explanation at the same artifact revision](https://github.com/johnnickell/fight-agent-os/blob/2718678c6b35d8abb5b5e031d7369bf871b73aa5/docs/engineering/browser-auth-requests/README.md),
without changing its source/arrow claims, Python or PNG, the implementation remains
`b986243f613bf1542b1d275b9e34ed8c010aa20b`. A complete description can simply say:

> Correct the CSRF explanation's wording. No class ownership, dependency direction or runtime flow changes;
> application source and diagram artifacts are unchanged.

Omit the architecture-diagram section and image for that PR; no placeholder or obligatory N/A field is needed.
If the diff actually moves the signing interface or changes dispatch, this example no longer applies: update
and include the relevant view instead. A documentation-only diff that changes architecture claims still needs
source checking; a file extension alone does not decide materiality.

## Verify and publish

Use the TASK completion notes to record the accepted candidate/report and any finding dispositions, reconciliation
proof, fresh checks with counts/warnings, risks, and publication state. `done` means accepted implementation and
all required acceptance verification, including hosted proof when required, not successful delivery, PR approval
or merge. For required hosted checks, first establish the [closeout contract](#acceptance-candidate-and-administrative-closeout).
Record `done` in B only after A is independently accepted and required QA is complete; say explicitly that final
publication/checks are pending. [Synchronize current subject handoffs](#synchronize-current-subject-handoffs)
alongside these source records; a generated refresh does not reconcile authored Board/Roadmap/README actions.
Close eligible TICKET and EPIC ancestors in this same administrative closeout
under [automatic parent completion](../../planning/CONVENTIONS.md#automatic-parent-completion). Run
`./bin/planning-check --write` and include the parent statuses and generated views in the same commit. No separate
parent review, approval or closeout handoff is required.

Run the [target verification command](EXECUTION.md#verification-and-evidence) before initial publication;
it validates automatic reuse. Apply
[gate evidence reuse](EXECUTION.md#gate-evidence-reuse) to reporting and administrative-only closeout; run focused checks for affected contracts.
A substantive implementation/input change needs one complete final gate, not another run for each publication step.
Run `./bin/planning-check` and `git diff --check` for owned metadata changes. Stage only owned planning or reconciliation files; inspect the staged diff and commit them if needed. Push the feature branch without force; create or update its PR against `develop`. For a TASK PR, set and verify the title `TASK-NNNNN — <TASK title>` (the body template cannot set a title), and use the editable [PR body template](../../.github/pull_request_template.md) for scope, behavior, verification, warnings, evidence, and outstanding review/merge status. Apply the [conditional architecture-diagram guidance](#architecture-diagrams-in-pr-descriptions) when preparing its description. Remove placeholder text and avoid implying a check passed if it was not run. Preserve an existing PR's identity when updating it; do not rename an unrelated or historical branch merely to match the new convention. Record the actual PR URL in the TASK and refresh generated views. Inspect the exact administrative diff, validate planning, whitespace and applicable live delivery provenance before committing/pushing PR metadata; reuse the qualified implementation receipt without relabeling it final-head execution. If a result changes, correct the evidence and rerun the affected checks. Avoid repeating gates for an unchanged tree merely to accumulate receipts.

Land owns final delivery verification after independent acceptance. Verify the A → B diff contains only
permitted administrative closeout and preserve any mechanical-reconciliation bridge. For required final-head
delivery checks, retain the draft PR and worktree after pushing B until proof covers B. Record the run URL,
event, source head/base, actual tested commit, required job conclusions and warnings. Distinguish source-head
runs from merge-candidate runs and verify the tested head/base relationship against the accepted requirement;
a stale run, wrong target or skipped required job is not proof.

Record the accepted A checkpoint, B, the administrative diff assessment, any reconciliation bridge and delivery
proof in the ignored receipt and PR body. Once applicable QA, publication and required delivery checks are
satisfied, mark the PR ready and proceed to ownership-proven cleanup without another tracked commit. No additional
independent review or canonical review update is required solely for administrative closeout, changed commit IDs
or newly available delivery CI results. Preserve the canonical acceptance report; do not rewrite it to claim B
was independently reviewed. The tracked note remains a truthful checkpoint (accepted A, delivery pending at
closeout), not a live run ledger. Missing required delivery proof blocks successful landing and cleanup without
rescinding A's acceptance or requiring another review.

A queued, unavailable or infrastructure-failed final run leaves delivery incomplete: retain B, draft status and
resources, disclose the cause, and retry the same head when authorized. Do not toggle `done` just to record run
state. A run demonstrating an implementation defect invalidates acceptance: stop landing, route to `work` to
reopen the TASK and repair it, then require new verification and independent review. Genuinely new behavior
cannot inherit A's completion claim. Behavior-preserving base integration follows the
[advancing-base boundary](#reconcile-an-advancing-base), not an automatic Review/QA rerun for code conflicts;
missing interaction evidence holds its concrete owner/action. Any later commit changes the delivery candidate
and requires its own applicable final-head proof. Never use A's green run for B.

After final push, query the hosting service: PR open, base `develop`, intended head branch, remote head equal to local `HEAD`. Authentication failure, failed required checks, publication failure, or remote-head mismatch blocks a successful landing; preserve the worktree. No approval or merge occurs here.

## Cleanup and handoff

### Cleanup-only intake

An explicit `/skill:land TASK-NNNNN cleanup-only`, or a request to clean this repository's merged TASK
resources, enters here **before** publication or ended-handoff correction. Ordinary one-TASK Land does not
silently sweep unrelated tasks. Bind a repository-scoped request to its canonical checkout and explicit exclusions;
preview a bounded candidate inventory from registered worktrees **and** Docker project/configuration/mount
metadata beneath that repository. Resolve each candidate to its exact TASK and PR using authoritative records
or retained handoffs, then query that PR directly. Do not scan every historical PR or other repositories.

For merged candidates, prove repository/base/head identity, final PR head, merge OID/time and inclusion in current
`develop` (use hosting provenance for squash/rebase). Requalify any remaining local tip against that head and
preserve unpublished work. An absent worktree/ref does not prevent independently qualified Docker cleanup.
For a published-open subject, retain the ordinary delivery/QA/provenance gates below. Closed-unmerged, unknown
identity or inaccessible proof holds the affected candidate; a merged status alone does not prove resource ownership.
Preserve existing Review/QA and acceptance receipts; do not rerun implementation acceptance merely to remove
an already-merged test stack. Missing historical reports limit acceptance claims, not independently proven
ownership/merge cleanup under the explicit request.

Reconcile the existing receipt with **current** Git/Docker/process state, including resources recreated since a
recorded removal. Apply the inventory, preservation, consumer and postcondition rules below to remaining effects
only. Historical publication wording does not require a corrective PR or tracked changes before independently
qualified ownership-proven cleanup. Do not publish, create a correction checkout,
repeat gates, rewrite reports or commit metadata just to retire resources. Ended-handoff correction remains a
separate explicitly requested operation. Return per-subject removed/retained/held results and actual next actions.

### Executable local operation

Land, Build, Sync and Worktrunk use the [explicit Compose resource procedure](RESOURCE_LIFECYCLE.md).
`bin/down --worktree SELECTOR` disposes task Docker resources BEFORE source/config deletion. Main down retains
main persistent data. Native Git effects remain separate from Docker and publication. No resource ledger,
worker/PID receipt gate, parallel cleaner or archive; these tools are not shell enforcement or OS isolation.

### Standing authority and upstream readiness

Ordinary task-owned disposal is standing authority across roles, failure and cancellation; do not ask again.
Work hands off the actual Compose project/checkout/config, minimum interrupted-teardown locator and native
observations; all roles reuse that project. Task DB/storage is disposable by definition. Inspect native resources
and source consumers, not a duplicate resource ledger, per-stage proof archives or full-source copies. Keep active-role evidence until necessary outcomes reach existing TASK/PR, then
retire temporary material. Independent effects proceed beside narrow holds. Controlled probes are not independent
acceptance or publication. Native session-lifetime and independent-role admission remain unchanged.

### Completion ownership

Safe cleanup is a required effect of authorized Land, not an optional follow-up after publication. Remove the
eligible isolated worktree, disposable test containers, unused task-owned networks and qualified task-created
named/anonymous disposable volumes; let Worktrunk's non-force policy decide local feature-branch deletion.
An exact qualified `retained_unmerged` outcome completes eligible source/runtime/registration/config retirement
with the unchanged local ref intentionally retained pending integration, not all refs deleted. It needs neither
merge first nor repeated unchanged cleanup; the user's ordinary post-merge branch command remains separate. Account separately for created versus reused/shared
images and caches; unsupported exact retirement is a finite hold, never an implicit leak exemption.
TASK-00543 replaces the earlier receipt-gated Docker lifecycle with explicit Compose teardown. Remove task
image tags and a dedicated task builder/backing volume if created. Ordinary shared builders/caches and downloaded
bases are not task-exclusive; separate explicit operator maintenance owns them. Other TASKs' historical resources/
evidence remain outside this one-TASK cleanup.
Publication does not require merge first. A resource that fails qualification stays in place with an explicit
hold; successful publication with cleanup held is **not complete Land**. Do not request another cleanup prompt
for effects already within Land authority. Never delete the main checkout or a current/active branch, terminate
an unrequested session, delete a remote branch, prune globally, stop a shared stack/VM or erase durable data.

### Automatic cleanup continuation

Continue eligible remaining cleanup within the original Land/Build/Sync authorization; do not end with a
manual `cleanup-only` recommendation when the current owner can complete it. Keep the exact target repository,
TASK, original removal path, published head/PR, surviving outcome record and remaining effects in the existing
handoff. The safe execution checkout is distinct from the worktree being removed. Reconcile current native
state and publication proof under [cleanup-only intake](#cleanup-only-intake); never republish for cleanup.

If the Land worker consumes the removal candidate, it records remaining effects and exits. Its coordinator
observes actual settled exit and continues from the canonical safe checkout. Where the target supports it,
run `./bin/runtime check-consumers --worktree "$checkout"` after task down and before disposing of ignored
output. A writable parent bind calls for this check. Retain the checkout on an observed consumer or
incomplete inspection and record the diagnostic. For other targets follow [live consumer qualification](#qualify-live-consumers).
When the check passes, reconcile ignored output against the delivery evidence, dispose only qualified
temporary files, and continue to guarded finish in this run. Prefer
the target's existing guarded `bin/runtime finish` operation under the [resource procedure](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task)
when coordinator cleanup is authorized and available. This is resource retirement, not implementation or
acceptance. Docker teardown still precedes source/config retirement; keep every ownership, hook and data guard.

Use a fresh cleanup-only Land worker only when delegation is required and the owning stage route admits its
checkout. Build's `stage-target-changed` means its recorded stage checkout/base differs from the new request;
do not retry the same request, reset history, relabel the target, switch executors or launch an unbound worker.
After confirming the rejected attempt started no worker and prior execution is settled, the authorized
coordinator should complete cleanup directly through the same guarded operation above. The dispatch refusal
alone does not prove that source/config removal is unsafe. If role/tool restrictions prevent that operation,
retain the affected resources and report the exact missing capability and recovery owner. Never bypass a denial.

Verify filesystem, worktree registration, runtime/config and deleted-or-retained ref postconditions before
reporting completion. Preserve dependency-warning scope in the existing handoff: temporary minimum-lane
advisories and ordinary dependency results are separate evidence, not an extra cleanup gate or a claim of repair.
Only genuine unresolved holds warrant a finite recovery command; unchanged holds do not warrant repeated attempts.

### Inventory and preserve

Preview candidates before publication; carry the inventory in the existing Work → Build → Land handoff and
native Compose teardown locator while active, not a duplicate registry or permanent archive. Re-observe before effects. Bind each
entry to the target repository/TASK and record exact identity, ownership evidence, dependencies, intended
remove/retain/hold disposition and reason, command/result and postcondition:

- Selected and canonical safe checkouts, Git common directory, registered worktree paths, local full branch ref,
  local OID, accepted/published candidate and bridge, remote URL/ref/OID, exact PR identity/state/merge evidence.
- Exact Compose project/config/env and minimum teardown locator, native container/network/volume IDs and source
  mounts. Compose project metadata owns disposable task storage; no separate per-resource creation receipts or
  preservation approvals. Compare the selected project/checkout with the handoff; include interrupted-removal
  locators after source disappearance. Never recreate source to run down or expose environment/credential values.
  Task-specific image tags/dedicated builders are separate from shared downloaded images/build caches; record
  retained shared resources without claiming task-exclusive ownership or physical disk reclamation.
- Task processes/sessions (identity, liveness and cwd), shared consumers, volumes/bind data, ignored/untracked
  artifacts, canonical reports, captures, drafts and private runtime/credential paths. Explicitly record none,
  unknown or unavailable; missing inventory is not proof of absence. Active coordinators and child sessions
  retain their checkout/branch/mount dependencies; ask their owner for an authorized later retirement, not kill.

Before checkout removal inspect tracked, untracked **and ignored** data. Move genuine needed private/durable
material to its owner and verify bytes/permissions; keep active-role reports outside disposable source. After
outcomes reach TASK/PR, dispose owned temporary artifacts, not source copies/archives. Unknown/private source
data or a live source consumer holds checkout removal ONLY. Explicit task down uses `--volumes --remove-orphans`:
task DB/storage is disposable, while main and foreign/shared projects remain protected. Preserve genuine protections.
The shared remover may retire only the exact owner delete ACL on otherwise empty reserved `.runs`/`var`
mount targets after all source/delivery/hook checks, as specified in
[local resource retirement](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task). Never strip other ACLs
or filesystem flags, or apply this exception to unknown/private data.

### Qualify live consumers

A task session/coordinator cwd, writer, active Docker bind mount or other actual dependency holds its checkout.
Recheck exited worker PIDs by identity/liveness, not a historical receipt. Do not kill an unrequested session or
stop a shared VM. A generic virtualization process's read-only descriptors are **not alone** an active-task proof,
nor is their read-only mode alone permission to delete. Qualify them from a separate safe checkout:

1. Identify the live process, owner, executable and descriptor access modes. Establish it is the local Docker
   file-sharing/virtualization service using local runtime/process evidence, not a similar name or old PID.
2. Successfully inspect **all** containers, including stopped ones, for source mounts into the candidate and
   parent mounts exposing it, plus host sessions/process cwd, write-capable descriptors and known non-Docker
   consumers. Retire qualified task containers first, independently of source LINK/ACL/copy eligibility. An explicit candidate mount/session/writer, incomplete
   visibility or unknown consumer holds the affected checkout. A parent-only shared repository mount is not by
   itself a task dependency: inspect that container's configured source, processes/cwd and actual candidate use;
   positively establish unrelated use or hold it. Never stop a shared stack to clear general path exposure,
   infer absence from an inspection error, or kill an unknown consumer to proceed.
3. Preserve genuine needed private/durable data outside the checkout, verifying bytes/permissions. Keep required
   role evidence while active; after its outcome is recorded, dispose owned temporary output instead of copying
   the whole source tree. Unknown data or changed source holds checkout deletion only.
4. When only positively qualified read-only file-sharing handles remain, record that evidence and proceed with
   normal non-force Git cleanup. Handles need not reach zero; do not demand VM shutdown to clear file-sharing
   cache descriptors. Any new actual dependency or removal failure stops the affected effect without force.

This exception is bounded to qualified read-only runtime file sharing, not arbitrary readers or an exclusion for
all VM processes. Preserve the observation and postconditions in the existing receipt.

### Qualify local Git cleanup

Ordinary publication cleanup requires completed applicable QA, publication and final delivery verification under
[Verify and publish](#verify-and-publish), and reconciled current handoffs under
[subject synchronization](#synchronize-current-subject-handoffs). Preserve accepted-candidate/report provenance.
An explicitly resumed ended-handoff **correction** also requires its live-state and correction-publication proof;
closure alone does not authorize disposal. An explicit cleanup-only request instead uses
[its intake](#cleanup-only-intake): merged-resource retirement needs no new acceptance, handoff correction or
corrective publication. Then establish one proof path:

| State | Required proof for the local feature ref |
|---|---|
| Published, still open/unmerged | Exact repository/PR/base/head identity and verified delivery; fresh `git ls-remote --heads` for the exact full remote ref equals the recorded published candidate **and** local tip. The PR remains open for human review; leave its remote branch intact. |
| Merged, including a deleted remote branch | Fresh exact PR evidence establishes MERGED, merge time/OID and verified final published PR head; the local tip equals that proven head through its recorded acceptance/closeout bridge. Verify the merge in the intended current base (including hosting evidence for squash/rebase merges). An absent remote ref is not itself merge proof. No remote recreation is needed. |
| Missing/mismatched/inaccessible proof, closed without merge, or local-only commits | Hold the local branch and affected checkout. Name the missing observation, unpublished OIDs or maintainer delivery decision; never infer safety from `done`, a gone tracking ref or a similar name. |

Resolve commits locally and inspect `git log`/`git rev-list` between the proven published head and local ref:
there must be zero local-only commits and the tips must match, not merely share an ancestor. A later local
metadata commit is still unpublished work. If the remote advanced, reconcile provenance/delivery first; do not
quietly delete the older branch. Keep publication proof separate from merge proof and timestamp both observations.

From a separate verified safe checkout, recheck registered worktrees, status, branch/OID, sessions and mounts
under [consumer qualification](#qualify-live-consumers). If the Land worker itself uses the candidate, return its
exact remaining effects to the owning coordinator. After observing worker exit, that coordinator must follow
[automatic cleanup continuation](#automatic-cleanup-continuation) from the canonical safe checkout within
existing authority. Do not dispatch that continuation from the removal candidate, terminate the active
coordinator, or return an already-ended worker-cwd hold as a human prerequisite.
Record exact publication/cancellation disposition in the existing TASK/PR and handoff, not a lifecycle ledger.
Use the [shared resource procedure](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task): task down first,
then source-qualified Worktrunk removal from the safe checkout. There is no resource `complete` receipt.
Only Worktrunk removes the qualified isolated checkout/local ref: the owning command uses explicit-target
`wt remove --foreground --format=json --yes` with closed stdin ONLY through the shared guarded remover.
Immediately before the effect it inspects complete effective pre/post-remove hooks in canonical AND target
contexts, including system/user/project sources. Only absent hooks or the exact reviewed project
`pre-remove.runtime` down template are admitted; unqualified/user/changed hooks refuse source removal.
Per-invocation `--yes` is qualified not to persist approval. Never add/clear saved approvals, alter global trust,
hide real hooks, force, reap or skip hooks.
Recheck exact ref/OID, registration, clean source, ignored/private data and consumers before removal; an OID change,
competing activity or unavailable visibility holds the affected effect. Never switch or remove the selected
main/current checkout merely to make its branch eligible, or delete a ref checked out in another worktree.

Publication/cancellation proof does not override Worktrunk's integration or hook requirements. Missing/unsupported
`wt`, additional unqualified removal hooks and unknown/checked-out/raced/failed native outcomes are specific
holds, not authority for direct Git removal or a compare-and-delete fallback. The shared remover's exact
`retained_unmerged` result is different: verify original source/registration absence, exact unchanged ref and
no registered owner, then retire generated configuration after successful Docker down. Report that ref as
intentionally retained pending integration, not a failed eligible closeout or authority to delete it. The known project pre-remove hook calls the SAME down
command and runs unattended under standing owned-cleanup authority after those checks; do not ask the operator
for routine known-hook approval. Unexpected hooks require a separate owner decision, not blanket approval.
Declining hooks is not Docker teardown. Clean qualification fixtures use the same guarded callable with exact
OID/ancestor proof, not fabricated publication proof. Explicitly owned generated repositories with no runtime
may select its [runtime-free fixture mode](RESOURCE_LIFECYCLE.md#runtime-free-qualification-fixtures), which
requires native absence and no removal hooks; missing `bin/down` alone never selects it. Actual delivery
retains public Docker-first teardown and all publication guards above.
Verify actual filesystem, registration, runtime and configuration absence plus the exact deleted-or-retained
ref disposition as well as structured output; native exit 0 alone can mean incomplete removal. Resume only
remaining effects through the same command, including Worktrunk branch-only removal while an interrupted
teardown locator remains. Once configuration is retired, repeat only by original absolute path; absence does
not rediscover/delete the retained ref, fabricate publication or redirect to a reattached worktree. Unknown
inventory is not absence. Do not retain secret configuration merely to await merge or require an unchanged
retry for qualified retained-unmerged closeout. Surviving task-branch local configuration is a
metadata hold recorded in the existing handoff, including absent-ref retries; the operator owns its exact disposition.
Do not delete Git configuration or shared Worktrunk caches/state. Record actual tool outcomes and holds separately
from independently eligible Docker effects. Do not delete any remote ref.

### Retire task Docker resources

Original task cleanup never waits for possible future human QA. The initial
[human QA convenience layer](HUMAN_QA.md) can recreate a fixed published OID in a separate native QA checkout,
subject to its explicit setup/ingress prerequisites and still-pending full qualification/independent acceptance.
When handing off an already opened QA environment, carry its exact revision, synthetic-data limitations and
printed `bin/qa down /absolute/checkout` command; do not substitute terminal/browser closure or a new publication.
QA down uses the same Docker-first guarded remover with QA-purpose exact-revision proof. This does not waive
Land's publication proof or change existing task completion, acceptance, merge or cleanup timing.

Use `bin/down --worktree SELECTOR` with the registered checkout or minimal interrupted-removal locator.
Compose `down --volumes --remove-orphans` governs the disposable project, followed by remaining native project
resources, task-specific image tags and a dedicated task builder if created. No per-resource preservation
approval, worker/PID/branch gate or second ownership ledger. Task DB/storage is disposable; shared infrastructure
MUST have separate projects. Main down never passes `--volumes`.

Inspect native labels/mounts, remaining volumes/networks/tags and route disappearance. Native removal refuses
foreign volume/network consumers; never disconnect others or force image removal. Shared downloads/build caches
are not task-exclusive: separate explicit maintenance, never task/global prune. Report actual command failures
and remaining resources clearly; unavailable inventory is not absence. Source sessions/ACL/private-data holds
cannot block explicit Docker teardown. Keep needed role evidence separately until outcomes reach TASK/PR. No
shared VM/service shutdown or implicit ingress/certificate operation.

### Verify results and resume

Keep only the minimal teardown locator outside removal candidates; record native results in the existing handoff. Record removed,
retained-by-policy, held and failed entries separately, including exact exits/errors and remaining dependencies.
Permission failures are holds, not permission to use force, sudo, broad pruning or an alternate owner. Re-query
`git worktree list --porcelain`, the exact ref with `git for-each-ref`, `docker ps -a --no-trunc` and
`docker network ls --no-trunc`/`docker network inspect`, exact volume inventories/inspections and content-addressed
image observations to prove absence or retained state. Report Docker logical size separately from unknown
physical host reclaim; do not sum shared layer sizes into a reclaim claim. Distinguish a
successful empty inventory query from a daemon/auth/permission failure. Verify retained data/evidence digests,
canonical reports and shared runtime, and recheck the published remote ref/PR remains intact (or the already
verified merged/deleted-remote state is unchanged). Failed postconditions leave cleanup incomplete.

On interruption/resume, inspect the existing receipt and current Git/Docker/PR state once, reconcile uncertain
operations, and attempt only remaining authorized effects whose prerequisites now pass. Already-absent owned
resources are recorded as such, not deleted again. Never repeat publication, create a duplicate PR, recreate a
removed worktree, rewrite independent reports or make another metadata commit solely to record cleanup success.
If a hold is unchanged, return its exact resource, reason, recovery owner/action and record locator; do not
poll or retry indefinitely. After necessary outcomes reach existing TASK/PR, retire eligible temporary evidence
and cleanup's own locator/config files too. No mandatory local archive or final-head cleanup-certification loop.

Return the actual PR/delivery state, review/QA provenance and bridge, target-specific current-handoff inventory,
checks/warnings, before/after cleanup results and precise holds. The next human action must distinguish PR
review/merge from remaining cleanup recovery. Publication, local cleanup, human approval/merge, remote-branch
deletion, archive, release and deployment remain separate facts.

## QA report intake and publication

Apply [QA applicability](QA.md#applicability) to the reviewed scope. Changed behavior requires QA even without a
UI; verify criterion-specific N/A reasons in the technical handoff or canonical QA report for changes without
behavioral consequences. Missing assessment routes to `qa`. Read the canonical
`<base-worktree>/.runs/qa/<TASK-ID>/qa.md` for required or requested QA. Check current subject,
independence, scenario coverage, artifact digests and any reconciliation bridge under [QA standards](QA.md).
A current FAIL blocks accepted landing and routes to `work`; INCOMPLETE or missing required evidence routes to
`qa` or its stated prerequisite. Do not select a historical PASS or treat requested QA as optional after it fails.
Non-visual evidence can use real requests, command/driver outputs, state checks or instruction walkthroughs as
appropriate. No screenshot requirement does not imply overall QA N/A.

Publish sanitized captures through an available mechanism within the existing publication authority and verify
access for the intended PR audience. A local behavioral PASS may have publication pending. No working upload
path means an explicit human handoff and incomplete delivery, not invented URLs or product-source screenshot
commits. Keep reports/captures outside disposable worktrees; retain resources while required QA or artifact
publication is pending. Already-open PRs can receive QA before merge; this does not itself authorize PR updates.

## Visual evidence

For UI/TUI changes consume current post-review QA evidence under [QA standards](QA.md) and include the PR
Before/After table with accessible real captures. Non-visual work records visual N/A or omits that section while
retaining its behavioral QA results and relevant evidence in the PR verification summary. Do not run
unnecessary screenshot steps on documentation-only changes. Missing required evidence remains visible.
