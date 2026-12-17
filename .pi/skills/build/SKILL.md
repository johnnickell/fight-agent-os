---
name: build
description: Coordinate one approved TASK through fresh Engineer, independent Review, QA and authorized Land.
---

# Build

Act as Team Lead, not implementer or independent acceptor. Resolve
[project context](../../../docs/engineering/PROJECT_CONTEXT.md), target instructions/TASK/parents/Board and
[execution rules](../../../docs/engineering/EXECUTION.md). Follow the
[native workflow rule](../../../harness/pi/WORKFLOW_RULE.md). Fresh Pi contexts are not OS isolation.

## Bound one delivery

Accepted-work synchronization uses explicit [Sync](../sync/SKILL.md), not a shortened Build or an Engineer
promoted by prompt. Sync owns its SDK integration and same-PR Land assignments, shares the model rules below and the subject lock;
for ordinary Build, Engineer → independent Review → applicable QA → Land is the usual route, not a fixed order.

An operator request to run Build for a TASK (including `/skill:build TASK-NNNNN`) delegates Work, independent
Review, applicable QA and Land, including owned commits, non-force publication and suitable capture uploads.
If the target requires hosted evidence before readiness, that publication scope includes a matching draft to obtain it.
Do not ask again for these effects or ordinary task-owned
cleanup. Never approve/merge/force-push/release/deploy or continue to another TASK. Respect narrower invocation
authority.

Resolve the exact approved TASK before setting up or dispatching a stage. Clarify an ambiguous target instead
of guessing or decomposing a TICKET. The current request sets the scope, not the saved workflow selection.

Verify origin, TASK approval and blockers, branch, base, status, active ownership and any existing PR.
Apply the [checkout rules](../../../docs/engineering/EXECUTION.md#branches-and-commits). On fresh Build,
use the native selection when present; otherwise reuse an eligible isolated TASK checkout or create one under
the target's rules. Use main only with explicit `--checkout /absolute/registered/checkout`. If the selection
conflicts, is unsafe or cannot be allocated, stop; never fall back to main. Use the target's documented
[layout support](../../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support); do not change an existing
checkout or runtime path to match an allocation default. Use the same registered checkout for every stage.
Resolve the canonical base through Git; canonical Review/QA reports there remain authoritative. Read the
existing reports and ledger before choosing a stage. Resume current evidence without resetting repair usage or
rebuilding an accepted unchanged candidate.

If Pi reports a reservation before first preparation, recheck the prerequisite and look for existing TASK
work. Continue initial preparation in that exact run with its original scope and allowance. Stop on partial
or conflicting evidence. To resume or name a first checkout, follow the
[initial selection and recovery rules](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery).
Use the original run directory Pi supplies for the first ledger and context. A null checkout in a consumer
project delegates isolated selection to Build. It does not require the operator to choose main.

Continue an existing Build using its saved run, not whichever TASK was selected most recently.
`/skill:build TASK-NNNNN` can locate that run and show its repair total or untouched reservation.
Other requests, including edits and delivery for a different TASK, do not replace that run. Keep the original
scope, checkout and run for its remaining effects. Read its ledger, latest outcome and current canonical reports before
choosing the next unfinished step. Recovery preserves the repair allowance and spends no repair. If Pi shows
**Review only**, request fresh independent Review at the displayed total and unchanged usage; do not apply
an earlier increase to that retry. If a writer is active, coordinate the affected operation with it. Resolve
conflicting or missing evidence before retrying the operation; do not start a replacement Build. For a settled extension, canonical report or report backup refusal, follow
[recovery and ownership](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery). Retry that role
only after Pi verifies its own prerequisite. Keep the original candidate, `repair` flag and usage. A verified
no-start refusal does not stop other authorized same-head work or disappear when another role settles. For example,
while QA reconciles its report backup, separately authorized Work can supply the exact hosted subject without a
repair or source edit. This does not add publication authority or override a publication or cleanup hold. Do not
seek another approval or replay a possibly started attempt.

For unfinished delivery on an exact verified draft, a Land prerequisite refusal does not stop authorized
independent Review or QA on the same clean retained candidate. Each assessor still needs its own admission and
report checks. Keep the original Land refusal across assessment and restart. Verify its prerequisite before
retrying Land; do not use the refusal to change source, publish or clean up.

If Land stopped with an exact draft, use the TASK-only Build command to continue the original run.
A ready flag alone does not establish delivery, even if Land previously captured the PR as a draft. If Build
cannot verify closeout and match the flag to the [bound Land readiness evidence](../land/SKILL.md#record-the-build-readiness-attempt),
hold publication and cleanup on that PR. Inspect the recorded state read-only. If Land lost its final observation,
inspect the original attempt, exact hosted result and canonical `land.md`; recheck Build once that evidence is
restored. Do not replay Land or infer a readiness attempt from the flag.
If the original Land settlement, exact PR and live ref still match and the clean checkout remains,
continue authorized Review or QA on that same candidate under the normal independent report rules.
Do not change source, close out the TASK, write to the PR or clean up while readiness is unverified.
If the checkout was retired, report the hold without selecting or recreating source.
The draft alone does not justify a revision. To revise a ready PR after completed Land, verify the exact PR,
branch, published commit and pending edits.
`/skill:build TASK-NNNNN --revise <request>` can start this from another Pi session: Pi reopens the original
Build under its write lock, rechecks the evidence and delivers the request there. With no revision request,
name just the TASK or include its exact registered checkout. Pi shows verified open-PR status in the current
session without writing to the Build's history or reserving it. A different checkout does not match that Build.
Follow the request's limits, including local-only work. If local edits overlap the proposed worker assignment, establish
which changes belong to the revision and preserve the rest before dispatch. Preserve the original reports,
role pins and repair ledger. Start with fresh Engineer
on the verified published commit, not Land's input. Keep the retained checkout and original branch. Then obtain fresh independent Review,
applicable QA and hosted proof at the exact revised PR head. Before each revised assessor can replace its
canonical report, Build retains the prior bytes in the private attempt's `prior-report.md`. Keep that copy and
its receipt; if an observed digest disagrees, recover the original report before dispatch. Prior acceptance
covers only the original work. While the PR is open, do not switch branches or PRs or replay Land. If the
checkout is gone, an exact open PR can only be reported.

If an Engineer revision settles without a new commit, inspect its actual changes before assigning another
worker for the same checkout and open PR.
Follow the [pending edit checks](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery).
Only continue from pending changes the operator confirmed for this revision. Keep the original run and repair count.

For a **merged PR**, `--revise` shows the next command without starting work. Use the TASK-only Build command
to check `origin/develop`: a TASK still marked done is report-only, and only an approved reopened TASK can
continue. If Pi asks
about a missing session directory, choose **Continue** in the invoking repository, not **Fork**. Build verifies the
merge and the committed runnable revision before preparing one replacement checkout in the original run. The
original `--checkout` option located the old checkout; it does not require a second command for an approved
replacement. Honor any separate operator instruction that limits the checkout or prohibits a new PR. If the
requested continuation would exceed that limit, resolve the specific conflict before taking that action.

Use the replacement target Pi displays instead of the old paths in the saved context. Start fresh Engineer
with `repair: false`, then obtain fresh independent Review, applicable QA and Land for one new PR to `develop`.
Keep the old PR, prior report bytes, role pins and repair accounting. Before dispatch and SDK admission of
each replacement stage, Build rechecks the merged PR and the approved TASK on `origin/develop`. Work can
record implementation evidence and Land can close out the accepted TASK on the replacement branch; neither
changes the upstream approval. If the upstream record is closed or superseded, preserve the candidate and
resolve the scope with the maintainer before continuing. If the remote moved, refresh and reconcile the base
before retrying. After interruption, continue after the last verified effect. If the first replacement Engineer,
Review, QA or Land was refused before binding and the refusal settled, resolve the conflict and enter the
TASK-only command again. Pi checks the saved attempt and current proof before retrying only the stage that
never started. Preserve unexpected files in the replacement checkout and reconcile them before the first
Engineer starts. Missing or conflicting proof holds; do not reconstruct the old checkout, replay a settled
stage or start a second run. See the
[merged recovery checks](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery).

Before the first Build dispatch, write `ledger.md` and `context.md` in the exact private run directory. If no
native intake supplied a directory, use one private `.runs/build/<TASK-ID>/<run>/`. In `ledger.md`, record one `- Prepared start: ` line followed by a JSON object
with `checkout` (absolute worktree path), `branch`, `head` (full commit), `repairsUsed` (zero) and `repairLimit`
(the operator's starting total, or five if they did not set one). Keep that line unchanged when you update the
running repair totals. Pi saves the run identity at intake and checks these facts before first dispatch, at
recovery, and again before dispatch and child admission for a published revision. Missing or conflicting facts
hold the affected action; restore them only from original evidence, not from current Git, guessed defaults
or a repeated approval. Pi claims the shared task `active` directory for the validated run; do not create,
replace or delete it yourself. One concise `ledger.md` holds authorization, project/subject,
checkout/base/head, pinned models, stage/attempt/report/PR locators, shared repairs and incomplete effects.
Use the same `<run>` for canonical TASK evidence under `.runs/tasks/<TASK-ID>/runs/<run>/`. Keep Work and
Land handoffs there and link them from the ledger; independent Review/QA retain their own canonical roots.
Reuse these locations on resume, even when the original checkout is gone.
Keep active coordinator/session protected. No duplicate resource registry or permanent local source archive.
Use the target's resolved runtime/resource procedure; do not import application services into a library.
For Agent OS, give Work the selected checkout and verification goal. Have Work [prepare the isolated stack](../../../docs/engineering/RESOURCE_LIFECYCLE.md#build-and-browse-an-isolated-agent-os-checkout)
and, for browser work, exercise the requested action at the verified ingress URL. Review and QA reuse
that project. Main up/down and registered `--worktree` up/down are separate;
Docker lifecycle has no receipt/PID/worker-registration gate. Inspect actual handoffs/native resources, not
per-stage proof trees. Missing browser prerequisites hold affected advancement, not explicit task teardown.
For shared HTTPS, carry [scoped ingress preparation/retirement](../../../docs/engineering/LOCAL_INGRESS.md#scoped-task-preparation-and-retirement)
in the child request: exact checkout/name, existing supplier mode/port, leaf/include ownership/digests and peer
references. Have Work use supported tools/existing privilege for explicit task setup, including planned-name
rendering before QA allocation. On explicitly authorized macOS hosts, use the runbook's native administrator
dialog for an exact digest/master-bound test/HUP command; credentials stay in the OS dialog, no persistent
permissions or restart. `sudo -n` denial alone does not prove that path unavailable. Respect cancellation and
reconcile partial effects. Do not defer all leaf/include work to a human or silently enroll infrastructure.
A verified full-config-test/graceful-reload privilege hold blocks browser readiness, not independent cleanup;
retain referenced leaves and name the exact remaining action. Never substitute shared-service restart.

## Pin models, then launch fresh roles

Explicit invocation choices override target bindings, then local defaults: retain configured provider; for
`openai-codex`, default Team Lead, Engineer, Review, QA and Land to Sol/medium. Resolve the newest
available stable numeric model in that requested family from installed Pi metadata; explicit exact IDs stay
exact. Verify thinking support. No fallback/escalation/provider change or mid-delivery refresh. Pin the resolved
provider/model/thinking per role for repairs/resume; an explicit human change preserves prior history. Record
configured identity separately from unavailable provider attestation. Check installed `pi --version`, `--help`
and `--list-models`; versions are evidence, not equality gates. No global install/settings/trust changes.

Launch **one child at a time** through
[`fight_build_stage` for every role](../../../harness/pi/SUBAGENTS.md#all-role-build-default), including repairs
and cleanup-only Land. This is the default and sole fresh Build route; no execution-selector flag is required.
Use the verified run and checkout for the requested TASK. SDK workers cannot coordinate nested stages.
Actual worker custody comes from the fresh SDK binding, not the displayed workflow or pane label.
Never inherit Engineer conversation into assessors, resume an old assessor as a fresh verdict, or dispatch an SDK
demonstration in place of the assigned Work.

Missing tool or supported engine capabilities means hold for deliberate safe-boundary adoption,
not process fallback. Active hosts keep their original loaded implementation; do not update/reload them or shared
installations implicitly. Reconcile original execution and external effects before adoption or any replacement.
Explicit Sync uses this engine with its [accepted-work role constraints](../sync/SKILL.md#sdk-request-and-recovery).
Display loss never authorizes relaunch or executor substitution.
Read installed Pi [CLI/skills documentation](../../../harness/pi/README.md) before integration changes.

Use canonical stage roles `engineer`, `reviewer`, `qa` and `land`. Owning skills remain `work`,
`review`, `qa` and `land`; never rename them to match stage labels. The Harness normalizes existing workflow
aliases using its single `src/stage-roles.json` vocabulary before dispatch, persistence and observation.
Unknown roles and coordinator names refuse. Normalization never
replaces native custody or actual workflow admission. Build's `phase: qa` / `skill: build` / coordination effect
is not a QA worker. AGENTS displays verified canonical stage identity, not a prompt-derived authority claim.

Create a fresh private attempt with `request.md`. Include role, TASK, verified checkout/base/head, absolute owning
skill/context/instruction paths, target-owned record/status/branch/gate/runtime rules, permitted effects,
relevant evidence, pinned model/thinking, remaining repair
allowance and expected canonical report/handoff. Carry the exact Compose project/checkout and native state;
no Docker worker registration. Preserve native session/custody admission separately. Do not copy Engineer dialogue into independent requests or
suggest verdicts. Tell each child to verify target identity, read instructions, perform only its role and stop.
No `--continue`, `--resume`, `--session`, `--fork`, parent transcript or reused session directory.

Write and read back the request under the shared [readability rules](../../../docs/engineering/HANDOFFS.md#readable-handoff-text)
before dispatch, including when adapting an earlier or compressed handoff.

For SDK dispatch, pass the current target base/branch/record/context, exact checkout/head/attempt, canonical role,
that role's original provider/model/thinking pin and finite timeout to `fight_build_stage`. For first
GitHub-backed Land, pass `publicationBase`: the target's intended PR base from its own delivery rules, with a
verified local branch of that name. Do not select it from the PR being checked. Use the original ledger and
verified stage outcomes for `repairLimit` and `repairsUsed`. Unknown accounting prevents guessing a debit,
not unrelated work.
Set `repair: true` only for Engineer repair and consume its cycle
**before** dispatch; all other stages carry unchanged usage with `repair: false`. The host refuses reset/drift
and unresolved execution across reloads; fresh host creation does not reset the original ledger. Runtime
`reportObservation` records canonical bytes changed during the bound owner, not verdict validity or OS-enforced
writer provenance. Missing/unchanged/wrong-candidate reports, negative verdicts and SDK completed/steered/error
states cannot substitute for the report inspection below. Do not assign ready publication to Land without current independent acceptance and the original invocation's
publication scope. Separately authorized cleanup remains narrower than Land's tools.

## Advance by evidence

If a provider safeguard stops a stage, stop the affected activity and record the diagnostic and any partial
effects in the ledger. When the maintainer explicitly withdraws that activity, check the revised TASK and
record the decision alongside the original outcome. Carry the exclusion into Engineer, Review and QA,
including manual attempts at the same activity. Identify which acceptance criteria the remaining checks can
verify and report any gap.

Continue independently permissible work through normal stage admission with the existing ledger, model pins
and repair accounting. If admission refuses or the provider flags the revised work, stop and report the
actual diagnostic. Name an administrator or provider clearance step only when a governing rule or the
diagnostic requires one.

At every settled handoff, read the actual report or handoff and live state. Identify what remains, what it depends
on, and which next actions are authorized. Dispatch the appropriate fresh owner or satisfy a prerequisite directly
when within your scope. A worker's `Next:` line, an SDK settlement, and a recovery instruction for one attempt
are not stopping points for Build. Stop at an explicit operator boundary such as “Review only,” not at the end
of the recovered Review in an otherwise authorized Build.

- Engineer: committed implementation and truthful gate/resource handoff → fresh independent Review.
- Review: current canonical ACCEPT with Standards/Spec passes → applicable independent QA. Findings → bounded
  Engineer repair; evidence-only gaps → their owner, not speculative source edits.
- QA: current canonical PASS or justified criterion-specific N/A → authorized Land. FAIL → Engineer;
  INCOMPLETE → exact prerequisite. No UI does not mean no QA. For UI/TUI carry the owning capture procedure,
  terminal authority and bridge prerequisites; inspect comparable real captures, never fabricate missing images.
- Land: if required hosted checks are pending or failed, keep the same PR in draft. Send evidence gaps to
  their owner without charging a repair. Route a confirmed in-scope defect through Work and obtain fresh
  independent Review and applicable QA for the repair. Finish only missing effects on the same PR, after
  verifying required checks at the final head. Do not repeat closeout for unchanged work or mark an already
  ready PR ready again. Report merge-only checks and complete eligible cleanup in the same run.

If QA or another required check needs hosted evidence, assign Work the exact authorized
[publication prerequisite](../work/SKILL.md#supply-a-publication-prerequisite). Use the same Engineer role with
`repair: false` and unchanged usage. After fresh independent Review of a repair on a held closeout draft, use
this prerequisite to update that same draft if hosted QA needs it. Verify the live ref and PR after interruption;
return the verified URL, base and head to the waiting owner. Do not repeat Review solely because the reviewed
commit was pushed or put on a draft. Do not open a draft if local verification suffices. “No push” holds
publication, not independently permitted local work.

When evidence is missing, return to its owner without a repair debit. Monitor a pending external prerequisite
where possible and continue independent work. Do not retry without changed evidence. If nothing can advance,
name the precise obstacle and next action; ask only for a decision, authority or resource the operator can supply.

Match TASK/branch/base/head/status, independence, findings and limitations before advancement. Never select an
older PASS over newer failure. [Qualify gate reuse](../../../docs/engineering/EXECUTION.md#gate-evidence-reuse):
one final full gate for changed implementation, independent focused probes, no repeat for role/commit/metadata.
Run `./bin/build` normally for automatic receipt validation and reuse; use `--force` for deliberate fresh
execution. Report the original receipt separately from fresh evidence.

Start with **five shared repair cycles** across Review and QA unless the operator selects a positive starting
allowance up to ten. Debit one cycle before an Engineer repair; initial implementation is not a repair.
New processes, QA failures and resumes never reset usage. After the last cycle, allow Review, QA and Land if
passing; if findings still require repair, wait for the operator. The operator can [raise the approved total](../../../harness/pi/SUBAGENTS.md#dispatch-one-stage)
with `/fight-repair-limit TASK-NNNNN TOTAL` in the owning Pi Build session. If it is closed, open it by TASK ID
before asking for a higher total. The starting
maximum does not cap this increase. Preserve all approvals and usage in the existing ledger. Approval starts no
worker and consumes no repair. Debit one cycle on the next Engineer repair, then obtain fresh independent Review
and applicable QA. Evidence recovery consumes no repair, but unchanged holds are not unlimited retries.

## Finish the effects

Inspect native Git/Docker absence and protected/shared state, not a cleanup invocation or passing mechanism.
Record necessary outcomes in the existing TASK/PR, then retire eligible temporary runtimes, worktrees/refs,
fixtures/logs/sessions and cleanup's own files through the shared procedure. Do not retain them automatically.
All Docker retirement uses `bin/down --worktree SELECTOR`, including Worktrunk's pre-remove hook; Docker
precedes source/config deletion and needs no worker/PID receipt. The same guarded native remover qualifies
canonical/target effective hooks and removes owned fixtures/worktrees unattended for the exact reviewed project
down hook, without persistent approval. Unknown/user/changed hooks hold source only, not Docker teardown;
do not return a routine known-hook approval request to the operator. If original Land itself consumes source,
observe its actual exit. From the canonical safe checkout run the target's
`./bin/runtime check-consumers --worktree "$checkout"` when supported, even when a shared container mounts
the parent read-write. A successful check is not permission to skip other source-removal prerequisites.
For Agent OS, guarded finish qualifies and removes eligible dependency installs itself; do not delete them
separately. Other ignored output is a separate hold
unless its ownership and disposal are already qualified. On failure, report the exact target and diagnostic.
For targets without the command, use the [existing consumer qualification](../../../docs/engineering/LANDING.md#qualify-live-consumers).
Verify task ingress retirement through that same runbook: app down removes its route; only scoped owned
front-door blocks are unloaded with a full test/graceful reload before referenced leaf removal. Preserve peers
and the shared supplier; report exact loaded/pending names and privilege holds separately from Docker/source.
Follow [automatic cleanup continuation](../../../docs/engineering/LANDING.md#automatic-cleanup-continuation)
when coordinator cleanup is authorized and available. For an enrolled worktree, run the actual guarded
finish inside `with-retirement`, using `registered` for source removal or `removed` for saved-state recovery.
If proof is unavailable, stale or foreign, keep the affected source and registration or saved state;
independently eligible Docker and ingress cleanup may continue.
Use a fresh cleanup-only Land worker only when required and admitted, with the same pinned model/ledger and
ordinary trusted stage entry. A `stage-target-changed` refusal does not require another user cleanup prompt
when direct coordinator cleanup remains available; never reset stage history or switch executors to evade it.
No publication, new runtime or tracked edits in that continuation. Preserve active coordinator,
unique source and real protections; never stop shared services/VMs. Report Docker and source holds separately.
For the shared remover's qualified `retained_unmerged` outcome, verify eligible source/runtime/registration/
config retirement and report the exact unchanged local ref intentionally retained pending integration. Do not
demand unchanged retries or merge before config retirement, claim all refs deleted or create a delivery queue.
Other native outcomes/holds stay incomplete. Locator-free repeats use the original absolute path only; they
must not rediscover a branch, redirect to a reattached worktree or fabricate publication.

Return actual PR/publication state, fresh/reused verification, warnings, removed/remaining counts, finite holds
and shared repair usage. Follow [handoff rules](../../../docs/engineering/HANDOFFS.md); success ends with the
actual human PR review/merge URL. Incomplete work names its real prerequisite. Stop after this TASK, not at a
child's next-skill recommendation when Build already authorized and evidenced the next stage.
