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

An operator request to implement or repair an approved TASK and open a PR delegates Build in the same
conversation. `/skill:build TASK-NNNNN` is another way to request it. Coordinate Work, independent Review,
applicable QA and Land, including scoped commits, non-force publication, applicable capture uploads and
ordinary task-owned cleanup. Carry the [request and its limits](../../../docs/engineering/HANDOFFS.md#carry-the-delivery-request)
from Fix or other intake into the run. Do not ask again for settled effects. Never approve, merge, force-push,
release, deploy or continue to another TASK. Honor narrower or corrected instructions; local-only requests do
not enter publication.
If the target needs hosted evidence before readiness, publication authority includes an exact matching draft
for that purpose. No push means no branch publication; other authorized work continues.

Resolve the exact approved TASK before setting up or dispatching a stage. Clarify an ambiguous target instead
of guessing or decomposing a TICKET. The current request sets the scope, not the saved workflow selection.
Identify the deliverable and [translate inherited manual checks at intake](../../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable)
without dropping a required outcome.

Verify origin, TASK approval and blockers, branch, base, status, active ownership and any existing PR.
Apply the [checkout rules](../../../docs/engineering/EXECUTION.md#branches-and-commits). On fresh Build,
use the verified checkout indicated for this request, or reuse or create an eligible isolated TASK checkout
under the target's rules. A previous selection for another TASK does not choose the checkout or block this work.
Use main only with explicit `--checkout /absolute/registered/checkout`. Hold writes if the intended checkout is
unsafe, unresolved or cannot be allocated; never fall back to main. Use the target's documented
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
conflicting or missing evidence before retrying the operation; do not start a replacement Build. Follow
[recovery and ownership](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery). An exact SDK
no-start preserves the candidate, model, `repair` flag and usage. Reverify the refused operation's own
prerequisite before retrying it. For a saved extension, report identity or backup refusal, use the
[one-shot continuation](../../../harness/pi/SUBAGENTS.md#continue-a-refused-stage) in the active Build or
on ordinary resume. Do not send the operator back to repeat a command. A separate assignment neither
inherits nor clears that hold, even when the
same role owns both assignments. For example, while QA reconciles its report backup, Work can supply
the exact hosted subject without source changes or a repair debit. The no-start record grants no publication
or cleanup authority. Do not replay a possibly started assignment. If a verified Work no-start leaves the
forge lookup pending, keep collecting authorized local Review or QA evidence on the verified candidate.
Do not treat the saved branch or PR details as a current forge result. When the lookup returns, verify the
exact subject and retry the original authorized Work. If it was a local edit, keep it editable and carry the
original limits, including no push. If it was only a hosted prerequisite, keep the candidate, existing verdicts
and repair usage unchanged.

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
### Continue a retained Land closeout

If Land settled after committing closeout but delivery did not finish, continue the original Build by TASK ID.
Use Pi’s local commit and publication observations, the original `land.md`, ledger and canonical reports.
Keep the verified commits and checkout. Recheck the exact diff, any active writer and the operator’s request and
limits before acting. If asked to keep an upstream record and renumber an unpublished follow-up, preserve the
upstream record, find the next available ID using the target’s planning rules, update the follow-up and its
references, then refresh and check planning. Record the decision and what changed in the existing handoff.
Do the authorized local work even if publication is uncertain; do not ask again or dispatch an Engineer repair
for administrative reconciliation. Do not classify the collision as a change to the accepted TASK requirements.

Use [the normal acceptance bridge](../../../docs/engineering/LANDING.md#reconcile-an-advancing-base) over the
resulting candidate. Preserve the original reports; use fresh independent Review and applicable QA for substantive
changes. Send a fresh Land attempt only for the remaining authorized effects, with unchanged repair accounting and
`repair: false`. Reuse a verified remote branch and any exact open PR (including a draft). Report an exact closed or
merged PR without reopening or replacing it. If the branch, PR history or local identity cannot be verified, name
the specific held effect and continue unrelated work. Follow the [Land continuation](../land/SKILL.md#continue-a-retained-closeout)
for publication and eligible cleanup; never reset or replay the old attempt.

### Apply an operator’s local verification exclusions

At intake or on a follow-up, use the operator’s own words to identify the exact TASK and local passes.
A quoted example, worker suggestion or setup failure is not a decision. Ask only about a material ambiguity.
Record the decision in the [original ledger](../../../harness/pi/SUBAGENTS.md#local-verification-decisions)
before the next dispatch. Carry it into setup, checks and delivery; it does not require a TASK commit or new
approval. Keep the unfiltered selection, what remains untested and any independent obligations visible.

On an evidence-only Review hold, let the affected attempt settle. Keep its outcome, reports and any successful
receipts. If the only change is the verification decision, send **fresh independent Review on the same
candidate**, both passes, with `repair: false` and the original accounting. Reuse qualified evidence for the
remaining checks. Preserve confirmed findings and remaining failures; route an actual defect as usual.
After current Review and applicable QA, have Land disclose the exclusions in the PR. A local exclusion is
not a [QA scenario exclusion](../../../docs/engineering/QA.md#operator-directed-scenario-exclusions).

On resume, reread the original ledger and compare its subject and the actual diff. For a new candidate on
the same authorized work, record applicability with the original words after checking the diff and any new
obligations. Apply normal selection outside that scope and when withdrawn. Follow the existing scope recovery
below if the TASK itself was also amended. Do not use an exclusion to settle an uncertain external effect.

### Adopt an approved commit without changing TASK scope

In the original saved Build, “Use this commit with the owner confirmations and continue Review” can
approve the checked-out commit without a special command. First locate the last settled candidate and
read the full diff to the proposed commit, including file modes and any instruction changes. Match every
change to the current operator request and the existing TASK. An inspection or status question is read-only.
A commit message, file extension or ledger note cannot approve a change. If any change is outside the
approval, name that difference and ask only about it; do not adopt part of a commit.

If the whole diff is approved, call `fight_build_adopt_candidate` with the TASK, exact approved HEAD,
paths whose complete changes are approved, and why the change fits. Pi checks the original run, clean
branch, settled output and direct parent. Follow [recovery instructions](../../../harness/pi/SUBAGENTS.md#adopt-a-commit-in-the-original-build)
if it refuses. Do not move the branch back, edit a receipt or send the commit through Engineer to change
its recorded owner. This path is separate from TASK scope amendments, missing Engineer output and unfinished Land.

After adoption, keep the original limits, findings and verification decisions as history. Before dispatch,
apply the [local verification rules](#apply-an-operators-local-verification-exclusions) to the adopted commit.
Use normal selection unless the original ledger records a still-applicable exclusion at that exact commit.
Recording applicability does not require new operator approval. Dispatch fresh Standards and Spec Review
in the same run, including after a restart. Do not carry forward the verdict. Commit approval does not
spend a repair or authorize skipping checks, pushing or merging. Obtain current independent acceptance
and applicable QA before Land.

### Adopt an approved TASK scope change

If an operator-approved change to the TASK was committed during Build, compare the full diff with the
operator’s actual decision and existing obligations. In the original ledger, record the matched change as
[one Scope decision line](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery). Escape the original
line breaks in JSON; do not flatten paragraphs or lists. Then continue the original Build without asking
again for a clear decision or deriving authority from the commit. If Pi refuses adoption, reconcile the
named ledger line, field or TASK passage against the original approval and full diff. Keep private text out
of the warning and preserve the original evidence.

If a writer is active, wait for that operation to settle. Do not treat source changes, unexplained
instructions, or unfinished Land publication as TASK scope changes. Preserve both commits and name the
specific conflict; continue unrelated work that does not depend on it.

On the adopted commit, use the completed Work handoff where it still applies. If no implementation remains,
start fresh independent Review, even if Review on the earlier revision errored or already wrote a verdict.
Send remaining implementation to Engineer with unchanged repair usage. Carry the exact
exclusion, still-untested behavior, remaining requirements, earlier findings and any separate limits into Review,
QA and Land. Do not run the excluded check again or count it as passed. Require current independent verdicts
for the revised subject; retain earlier reports and approvals without applying old acceptance to the new scope.

### Revise an open PR

Interpret the operator’s request before choosing an operation. For example, “Explain what would change in
the validation message on this PR. Do not make any changes.” calls for a read-only reply. A proposal or
status request is also read-only: do not call `fight_build_revise`, claim the Build or change Git.
“Update the warning so it appears only if a checkout already exists.” describes the code change, not a
limit on using a checkout. “Revise the validation message on this PR” is also an edit; no special wording
is required. Resolve the exact TASK and PR from current evidence; clarify only material uncertainty.

Keep existing restrictions. If the operator says to leave the checkout retired, do not request restoration
or reuse. Use `retainedOnly` if work is authorized only in a retained checkout. Do not treat a checkout
choice as overriding a restriction. For an authorized edit, call `fight_build_revise` with the TASK, exact
PR URL, verbatim request and any existing limits from earlier turns, including local-only or no-push limits.
Operators may also select revision directly with `/skill:build TASK-NNNNN --revise <request>`; the command
selects local revision work, not explanation or status. Pi does not classify the payload.

When a revision needs restoration or reuse, Pi names that action and shows the full request and exact PR
before claiming the Build. Decline leaves the run and Git unchanged. Confirmation does not withdraw a
limit or authorize publication. Read the original ledger and carry the exact text and limits into the fresh
Engineer assignment and later stages, including after interruption. Dispatch Land only if publication of
this revision is separately within the operator’s request. Revision setup requires a live check of the PR,
branch, published commit and checkout. If local edits overlap the proposed worker assignment, establish
which changes belong to the revision and preserve the rest before dispatch. Preserve the original reports,
role pins and repair ledger. Keep the original branch. If Land removed the checkout, Pi verifies retirement,
the settled Land outcome and the exact live PR and `origin` branch before restoring the published head in an
isolated checkout using the [target layout](../../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support).
Preserve the original checkout record. Repeat the revision request after an interruption to reuse the same
saved replacement. Pi rechecks the checkout and publication before dispatch and admission. After revised Work
settles, a PR lookup outage does not hold eligible independent local assessment on the
[verified revision](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery), whether the checkout
was retained or restored. A Work preflight refusal need not leave a receipt. Setup and hosted work still
need a live PR result.
Changed refs, uncertain retirement or an occupied path hold work. If an
assignment did not bind, resume the original Build on the same subject. Never reset the branch or fall back to main.
Start with fresh Engineer on the published commit, not Land's input, without spending a repair. Obtain fresh independent Review,
applicable QA and hosted proof at the exact revised PR head. Before each revised assessor can replace its
canonical report, Build retains the prior bytes in the private attempt's `prior-report.md`. Keep that copy and
its receipt; if an observed digest disagrees, recover the original report before dispatch. Prior acceptance
covers only the original work. Land updates only that PR with a non-force push and applies ordinary cleanup.
Do not switch branches or PRs or replay settled Land.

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
Keep the old PR, prior report bytes, role pins and repair accounting. Build still checks the approved TASK on
`origin/develop`. Before replacement Land, an unavailable read of either PR holds hosted work, not eligible
independent local assessment on the [verified replacement candidate](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery),
including before the first draft. Keep hosted proof pending. After Work commits the replacement and while
its delivery is still unfinished, non-repair Work on that head supplies only an authorized publication
prerequisite. A later authorized edit to the exact ready replacement PR follows [open PR revision](#revise-an-open-pr).
Work's implementation evidence and Land's closeout on the replacement branch do not change upstream approval.
If the upstream record is closed or superseded, preserve the candidate and resolve the scope with the
maintainer before continuing. If the remote moved, refresh and reconcile the base before retrying. After
interruption, continue after the last verified effect. If a worker was refused before binding and the refusal
settled, use the TASK-only command to recover the run. Pi rechecks the saved attempt and current proof. A refused prerequisite holds only the work that depends on it; other authorized work can
continue on the verified candidate. Preserve unexpected files in the replacement checkout and reconcile them
before the first Engineer starts. Missing or conflicting proof holds; do not reconstruct the old checkout, replay a settled
stage or start a second run. See the
[merged recovery checks](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery).

Before the first Build dispatch, write `ledger.md` and `context.md` in the exact private run directory. If no
native intake supplied a directory, use one private `.runs/build/<TASK-ID>/<run>/`. In `ledger.md`, record one `- Prepared start: ` line followed by a JSON object
with `checkout` (absolute worktree path), `branch`, `head` (full commit), `repairsUsed` (zero) and `repairLimit`
(the operator's starting total, or five if they did not set one). Keep that line unchanged when you update the
running repair totals. Pi saves the run identity at intake and checks these facts before first dispatch, at
recovery, and again before dispatch and child admission for a published revision. Native intake also records
the GitHub repository for publication. In `context.md`, record `origin: ` followed by the resolved URL so an
older run without the intake field can verify the same repository. If the original destination and current
fetch or push destination disagree, hold publication only; keep verified local work and the recorded repair count.
Missing or conflicting facts hold the affected action; restore them only from original evidence, not from current Git, guessed defaults
or a repeated approval. Pi claims the shared task `active` directory for the validated run; do not create,
replace or delete it yourself. One concise `ledger.md` records the operator's request and later scoped changes,
permitted and excluded effects, project/TASK, checkout choice and resolved path, comparison base/head and PR
target branch. Record pinned models, stage/attempt/report/PR locators, shared repairs and incomplete effects there too.
Use the same `<run>` for canonical TASK evidence under `.runs/tasks/<TASK-ID>/runs/<run>/`. Keep Work and
Land handoffs there and link them from the ledger; independent Review/QA retain their own canonical roots.
Reuse these locations on resume, even when the original checkout is gone.
Keep active coordinator/session protected. No duplicate resource registry or permanent local source archive.
Use the target's resolved runtime/resource procedure; do not import application services into a library.
For Agent OS, give Work the selected checkout, comparison ref and verification goal. Use the
[selected gate runbook](../../../docs/engineering/BUILD.md#run-the-local-verification-passes): resolve the
original selection, apply any applicable operator decision, then prepare only missing prerequisites for the
remaining checks. Plan-only selections use the offline Planning and whitespace checks. If no application
checks remain, prepare only the selected standalone owners; do not run application setup. Use the
[isolated verification procedure](../../../docs/engineering/RESOURCE_LIFECYCLE.md#prepare-an-isolated-task-for-private-verification)
for ordinary isolated PHP and HTTPS smoke. Keep a compatible retained runtime in its original mode.
Request shared preview only when the behavior needs real routing; keep its evidence separate from private smoke. For browser work, exercise the requested action at the verified
URL. Review and QA reuse the same project if needed. Main up/down and registered `--worktree` up/down are separate;
Docker lifecycle has no receipt/PID/worker-registration gate. Inspect actual handoffs/native resources, not
per-stage proof trees. Missing browser prerequisites hold affected advancement, not explicit task teardown.
When a remaining check needs shared HTTPS, carry [scoped ingress preparation/retirement](../../../docs/engineering/LOCAL_INGRESS.md#scoped-task-preparation-and-retirement)
in the child request: exact checkout/name, existing supplier mode/port, leaf/include ownership/digests and peer
references. Have Work use supported tools/existing privilege for explicit task setup, including planned-name
rendering before QA allocation. On explicitly authorized macOS hosts, use the runbook's native administrator
dialog for an exact digest/master-bound test/HUP command; credentials stay in the OS dialog, no persistent
permissions or restart. `sudo -n` denial alone does not prove that path unavailable. Respect cancellation and
reconcile partial effects. Do not defer all leaf/include work to a human or silently enroll infrastructure.
A verified full-config-test/graceful-reload privilege hold blocks browser readiness, not independent cleanup;
retain referenced leaves and name the exact remaining action. Never substitute shared-service restart.

### Simplify a completed change

Only a new [simplify request](../simplify/SKILL.md) starts this optional work. It is not a repair or an extra
ordinary Build stage. Carry the exact request, base/head, full change and delivery limits in the existing
run evidence and stage assignments. Native recovery records the cleanup request in the owning session.
Keep facts such as pins and report locations separate from operator decisions. For an ordinary Build, record
`- Request: /skill:build TASK-NNNNN` with the actual ID. Record known restrictions in separate `- Operator limit:`
rows: `no push`, `do not restore a checkout` or `review only`. Stage notes are evidence, not operator decisions;
Pi verifies stage and target facts against native history. Do not record an operator restriction only in a stage note.

If Pi flags a single `Request` or `Original request` row and offers `fight_continue_simplify`, compare the
**whole row** with what the operator actually requested in the owning Build conversation. Call the tool in
this turn only when the prose restates the original decision and adds no restriction. Pi rechecks the same
Build, target and limits. The tool neither accepts a citation nor asks for repeat approval. If Pi switches
sessions to resume unpublished or same-PR work, dispatch only from the owning session. For a verified merge,
continue in the current session with the linked follow-up; the tool does not claim the original Build.

If the operator excluded the effect or the evidence remains unclear, do not call the tool. Ask only about
an effect that remains uncertain. Do not edit the old decision, create a replacement Build or use ordinary
Build to bypass the hold. Preserve the prepared start, reports, pins, repair allowance and all separate limits.

- **Unpublished candidate:** reuse its verified Build, clean checkout and exact settled commit. Start fresh
  Engineer with `repair: false`. Keep the same branch and outstanding obligations. Authorize Land only if the
  original and current publication limits allow it. A new request does not withdraw an earlier no-push limit.
- **Open PR:** use the same-PR revision checks above, including verified restoration if Land retired source.
  An explicit cleanup request supplies scope for ordinary isolated restoration; no repeated approval is needed.
  A restriction on restoration or a different checkout still holds that effect. Verify exact PR and published
  head, not Land's earlier input. Assign fresh Engineer with `repair: false`.
- **Merged PR:** verify the exact repository/PR, original TASK, base, branch, published head and forge merge
  commit. Fetch the intended base and verify it contains the merge; allow squash merges by checking the forge's
  merge commit, not by assuming the PR head is its ancestor. Compare the original landed delta with current
  develop and identify surviving opportunities before allocating source. Never reopen the completed TASK, change
  its branch or replace the historical PR. Start one linked standalone follow-up under the target's planning
  rules. In Agent OS, check live and archived TASK IDs and competing work; add a ready chore linked to the
  original TASK and PR in the new isolated follow-up checkout based on verified `origin/develop`. Leave main
  unchanged. Prepare this Build directly using the new record, checkout and ledger below (native fresh TASK
  checkout selection expects a record already on the base). The operator's cleanup request approves the
  bounded follow-up. Engineer commits the new record with actual cleanup, not as a separate planning PR.
- **Branch, range or current change without a Build:** verify that it is the intended owned change and reconcile
  any dirty or unowned work before writes. Match published subjects to the preceding cases. If confirmed local
  work needs a record, prepare a linked follow-up in the target's isolated layout; never silently include
  unrelated commits or publish to a different branch than the selected subject permits.

Use native recovery when Pi supplies a saved Build. Otherwise resolve the same authority and evidence in
conversation; a model message cannot grant a native session switch or transfer a live lock. If recoverable
work is in another session that Pi cannot reopen, name the exact session and continue there rather than
recreate it. Recheck already observed effects on interruption. Before writing a new follow-up, look for the
same request's linked record, checkout and run; resume that work, not a second TASK. If the last verified
Engineer result is unchanged and clean, stop without review, QA or publication. Retire eligible disposable
source restored or allocated solely for this request through the existing guarded procedure, without a Land
stage. Remove only an unused owned draft record; preserve the earlier checkout and any uncertain or unique work.
If Engineer leaves edits or an uncertain outcome, reconcile them before retrying. No planning-only commit
counts as a cleanup. On a changed candidate require fresh independent Review and applicable QA before Land;
Land handles one ready PR and guarded cleanup. A local-only request stops before Land. Use normal repair
accounting only for actual defects found in acceptance.

## Pin models, then launch fresh roles

Explicit invocation choices override target bindings, then local defaults: retain configured provider; for
`openai-codex`, default Team Lead, Engineer, Review, QA and Land to Sol/medium. Resolve the newest
available stable numeric model in that requested family from installed Pi metadata; explicit exact IDs stay
exact. Verify thinking support. No fallback/escalation/provider change or mid-delivery refresh. Pin the resolved
provider/model/thinking per role for repairs/resume; an explicit human change preserves prior history. Record
configured identity separately from unavailable provider attestation. Check installed `pi --version`, `--help`
and `--list-models`; versions are evidence, not equality gates. No global install/settings/trust changes.

Launch **one logical stage at a time** through
[`fight_build_stage` for every role](../../../harness/pi/SUBAGENTS.md#all-role-build-default), including repairs
and cleanup-only Land. Review runs concurrent Standards and Spec workers inside that stage. This is the default and sole fresh Build route; no execution-selector flag is required.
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
that role's original provider/model/thinking pin and finite timeout to `fight_build_stage`. For Review, supply
`reviewBase` (the exact comparison commit) and the shared subject/evidence packet. Keep findings and prior
assessor reasoning out of the shared request. Pi gives the two passes separate assignments and evidence space.
For first
GitHub-backed Land, pass `publicationBase`: the target's intended PR base from its own delivery rules, with a
verified local branch of that name. Do not select it from the PR being checked. Use the original ledger and
verified stage outcomes for `repairLimit` and `repairsUsed`. Unknown accounting prevents guessing a debit,
not unrelated work.
Set `repair: true` and propose one additional cycle only when `request.md` assigns Engineer to fix confirmed
Review or QA defects on this TASK and candidate. Include a line such as `- Repair findings: reviewer:SP-01, qa:QA-02`
using the exact IDs from the bound report's opening confirmed defects list. Pi checks that list, not the
report body, before reserving one cycle for the assignment. If an older report has only prose markers, have
the independent role reconfirm the findings in a current report. Do not edit it or route the fix as free work.
Evidence gaps, advisories and remaining implementation leave usage unchanged with `repair: false`, even at
the approved total. If a current report also has confirmed defects,
make the entire free `request.md` one `- Independent work: …` line with the separate scope. Put shared
context in the existing `context.md`. Never assign a confirmed fix in that line or combine the two scope forms.
If Pi verifies Engineer never bound, retry the original repair on the same candidate in a fresh attempt. Copy
`request.md` unchanged and use the reserved count, even at exhaustion. Do not replay an uncertain attempt.
See [correcting a legacy debit](../../../harness/pi/SUBAGENTS.md#correct-a-legacy-repair-debit) for evidence-backed
correction in the original Build; it does not raise the total or start a worker. Runtime
`reportObservation` records canonical bytes changed during the bound owner, not verdict validity or OS-enforced
writer provenance. Missing/unchanged/wrong-candidate reports, negative verdicts and SDK completed/steered/error
states cannot substitute for the report inspection below. Do not assign ready publication to Land without current independent acceptance and the original invocation's
publication scope. Separately authorized cleanup remains narrower than Land's tools.

## Advance by evidence

In stage requests, carry the [deliverable and current checks](../../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable),
separate future observations and name the agent responsible for any gap. Do not copy older manual test assignments
into a request or turn an advisory suggestion into a condition of advancement.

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
- Review: current canonical ACCEPT with both bound assessments → applicable independent QA. Incomplete pair →
  recover the affected pass on the same subject. Demonstrated defects → bounded Engineer repair; evidence-only
  gaps → their owner, not source edits. If both passes found one defect, retain both citations in one repair request.
- QA: current canonical PASS or justified criterion-specific N/A → authorized Land. FAIL → Engineer;
  INCOMPLETE → exact prerequisite or independent QA scope reconciliation below. No UI does not mean no QA.
  For UI/TUI carry the owning capture procedure,
  terminal authority and bridge prerequisites; inspect comparable real captures, never fabricate missing images.
- Land: if required hosted checks are pending or failed, keep the same PR in draft. Send evidence gaps to
  their owner without charging a repair. Route a confirmed in-scope defect through Work and obtain fresh
  independent Review and applicable QA for the repair. Finish only missing effects on the same PR, after
  verifying required checks at the final head. Do not repeat closeout for unchanged work or mark an already
  ready PR ready again. Report merge-only checks and complete eligible cleanup in the same run.

If QA or another required check needs hosted evidence, assign Work the exact authorized
[publication prerequisite](../work/SKILL.md#supply-a-publication-prerequisite). Use the same Engineer role with
`repair: false` and unchanged usage. After fresh independent Review of a repair on a verified draft, including
one pinned by a first Land refusal, use this prerequisite to update that same draft if hosted QA needs it.
Verify the live ref and PR after interruption;
return the verified URL, base and head to the waiting owner. Do not repeat Review solely because the reviewed
commit was pushed or put on a draft. Do not open a draft if local verification suffices. “No push” holds
publication, not independently permitted local work.

When evidence is missing, return to its owner without a repair debit. Monitor a pending external prerequisite
where possible and continue independent work. Do not retry without changed evidence. If nothing can advance,
name the precise obstacle and next action; ask only for a decision, authority or resource the operator can supply.

Before sending a repair, check [the proof behind each finding](../../../docs/engineering/REVIEW.md#findings-and-verdict).
For an unsupported blocker, dispatch focused Review on the same candidate with `reviewRetry: { pass, findings }`,
`repair: false` and unchanged usage even at the limit. Name the finding IDs, disputed evidence and exact missing
observation. The pass substantiates, downgrades or withdraws the claim; Build cannot change the verdict. Do not
cycle on an unchanged theory. Carry the latest disposition, all unrelated confirmed findings and each separate
gate failure into QA and resume. Do not combine partial or failed checks into a pass or make a withdrawn finding
a QA prerequisite. If a current required check still fails, hold that check with its evidence owner.

For a [Spec challenge to an acceptance criterion](../../../docs/engineering/REVIEW.md#challenge-acceptance-criteria),
check the exact clause, problem, intended outcome, actual risk, concrete evidence and proposed wording. Resolve
clarification within existing authority or refer the decision to the operator. Until approval, keep the requirement
in force and continue work that does not depend on the decision. The challenge is not an Engineer repair, debit
or speculative check. After approval, follow [the existing scope-change and reassessment process](#adopt-an-approved-task-scope-change).
A demonstrated defect still follows the ordinary repair path.

For a settled QA INCOMPLETE, distinguish an actual evidence gap from a prior demand for an operator test.
Send the original report and underlying criterion to fresh independent QA for
[evidence recovery](../../../docs/engineering/QA.md#recover-missing-evidence) when there is a specific way to
reassess it. Keep the same candidate and repair count. A confirmed defect still routes to Engineer.

For a settled QA INCOMPLETE and a clear [operator-directed exclusion](../../../docs/engineering/QA.md#operator-directed-scenario-exclusions),
record the decision in the existing ledger and carry it, the original report and any separate limits in a fresh
QA request on the same candidate. Dispatch QA normally on the original Build run with `repair: false`, unchanged
repair usage and the original pins. No second approval, manual rerun or Engineer repair is needed for a scope
reconciliation. Build does not edit the QA report or advance to Land on INCOMPLETE. Require the new current
independent disposition. Carry the excluded scenario, untested behavior and separate limits into authorized Land.

Match TASK/branch/base/head/status, independence, findings and limitations before advancement. Never select an
older PASS over newer failure. [Qualify gate reuse](../../../docs/engineering/EXECUTION.md#gate-evidence-reuse):
one final target gate for changed implementation, independent focused probes, no repeat for role/commit/metadata.
For Agent OS, use `./bin/verify --base refs/heads/develop` (or the approved comparison ref), with only
applicable `--exclude=PASS` flags. Use `--full` when the work requires all passes, and a compatible `--force`
option only for deliberate fresh execution. For other targets, use their resolved gate. Report the original
receipt separately from fresh evidence.

Start with **five shared repair cycles** across Review and QA unless the operator sets a different total at
startup, for example, “Allow 15 repairs.” Use a positive safe integer (1 through 9,007,199,254,740,991).
Reject an invalid choice rather than replacing or rounding it. Debit one cycle before an Engineer repair; initial
implementation is not a repair.
New processes, QA failures and resumes never reset usage. At exhaustion, continue eligible evidence work,
Review, QA and Land without another approval. If a confirmed defect still needs a new repair, wait for the
operator. Use Pi’s verified TASK, owner and counts, not an older ledger total or an unsaved chat claim:

1. Show `/fight-repair-limit TASK-NNNNN TOTAL` with the actual TASK and the approved total plus one, or a
   different valid total the operator explicitly requests. Tell them to enter it in the owning Pi session.
   It sets the total and starts no worker. If the count is unknown, verify it first; if no higher safe total
   exists, say so instead of suggesting an invalid command.
2. Show the separate `/skill:build TASK-NNNNN` command with the actual TASK. Enter it after Pi confirms the
   new total, unchanged usage and available repairs. Resume the original Build; do not start a replacement.

Pi still accepts a [direct operator increase](../../../harness/pi/SUBAGENTS.md#dispatch-one-stage). Do not
ask again if Pi already saved an increase with capacity left. If replaying a request leaves zero available,
explain that nothing changed and show the commands above instead of asking for different wording. Examples,
quotations, suggestions, questions and “continue” alone do not authorize an increase. Never enter a command
on the operator’s behalf. If the operator also asked to continue and Pi saved or recognized the approval,
follow normal admission and dispatch only the next eligible step. Admission reserves one cycle for an Engineer
repair. Obtain fresh independent Review and applicable QA afterward. Evidence recovery consumes no repair,
but unchanged holds are not unlimited retries.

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
