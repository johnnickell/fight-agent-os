# Execution Standards

These rules govern implementation of one approved TASK.

## Scope and ownership

The TASK and its accepted parents authorize the change. Resolve ambiguous acceptance, blockers, repository identity, destructive operations, and file ownership before writing. Planning decomposition and product-scope expansion require a separate handoff.

Treat pre-existing modifications as unrelated until ownership is proved. Preserve them in place and exclude them from TASK diffs and commits. Put notes, logs, generated evidence, and other scratch under the [ignored scratch layout](SCRATCH.md); use the target’s [worktree allocation rule](LOCAL_TOOLING.md#worktree-layout-support) only for new isolated source. Do not reorganize another owner's evidence to make a checkout tidy.

## Branches and commits

Fresh [Build and Work](../../skills/README.md) use an isolated registered TASK worktree by default.
Reuse an eligible one or create one in the target's documented location. A terminal opened in main does not
select it. The operator must explicitly select main or name an existing worktree to change the default.
Agent OS intake uses the fetched `origin/develop`. Managed assignments use `feature/task-NNNNN` and legacy
assignments may use `feature/task-NNNNN-<slug>`. Preserve established branches and follow the target's rules.
Verify the TASK, Git registration, branch, base, status and active ownership before implementation. Stop on
conflict or failed allocation. Resume the verified assignment on its own installation and checkout, keeping
its evidence. Never use cleanup, reset, checkout, or force operations against uncertain work.

One TASK normally produces one independently reviewable PR outcome. Stage explicit TASK-owned paths, inspect the staged diff, and keep the implementation commit bounded. A commit grants no push, publication, review, landing, merge, archive, release, or deployment authority.

## Review handoff intake

Resolve the base worktree through Git's common directory and registered-worktree metadata. The canonical handoff is `<base-worktree>/.runs/reviews/<TASK-ID>/review.md` ([review standards](REVIEW.md)); numbered siblings, if present, are historical and never select the current verdict.

For first implementation, a missing report is normal. When correcting Review findings, read the canonical
report and match its TASK, branch, reviewed base/head, status, findings and verdict to the snapshot being
corrected. A maintainer's new edit to an [open PR](../../skills/build/SKILL.md#revise-an-open-pr) starts from
verified publication, not a historical review. Use matching old reports as context; obtain independent
Review for the new candidate.

Version 3 is the current format; version-2 canonical reports remain usable if their identity and recorded snapshot match. If the branch has moved, trace the intervening changes rather than guessing that findings still apply.

Reject unreadable, ambiguous or inapplicable evidence and name its concrete recovery owner/action. Original
acceptance may remain applicable through [behavior-preserving integration](LANDING.md#reconcile-an-advancing-base),
including code conflict resolution. Missing provenance is not permission to rewrite reports or require Review/QA
solely for overlap. A `revise` report supplies correction
input; after `accept`, satisfy [QA applicability](QA.md#applicability) before ordinary landing. Landing can
reconcile a moving base under [landing standards](LANDING.md) without pretending the old report names new OIDs.

Route confirmed defects to Work. Report hosted CI independently from local verification.
Land owns TASK completion, ready PR publication and eligible cleanup under [landing standards](LANDING.md#verify-and-publish).

## QA handoff intake

Read `<base-worktree>/.runs/qa/<TASK-ID>/qa.md` when present using [QA standards](QA.md). Match its subject and
requirements to current work, inspect linked evidence, and revalidate each confirmed finding before repairing.
A current QA FAIL can invalidate an older technical accept; it does not require QA to rewrite the review first.
Preserve QA finding IDs and record dispositions in implementation evidence. Reproduce confirmed bugs and add the
required failing regression before repair where technically possible. Out-of-scope findings require a scope decision.

INCOMPLETE is a prerequisite/evidence handoff unless it also contains a confirmed defect; do not manufacture source
changes to fix missing browser access or unavailable test data. After material repairs, run the applicable gates,
obtain independent technical review and repeat affected QA. The implementer neither edits QA verdicts nor marks its
own repaired behavior independently passed. Mechanical changes may reuse evidence only through the existing bridge.

## Verification and evidence

### Choose checks for the deliverable

At authoring and intake, match checks to what the TASK changes, including each part of a mixed change.
Before adding a criterion or check, identify a realistic failure, its consequence and what the check would
establish beyond the available evidence. If it adds no meaningful assurance, leave it out. Choose the
smallest check that answers the open question. Apply the [QA scenario scope](QA.md#scenario-scope).

Reuse applicable observations at their actual scope. Separate results may cover separate requirements without
proving a combined run. Check changed inputs that invalidate evidence or an untested interaction with a concrete
consequence. State what remains untested. An optional suggestion stays advisory across roles; missing proof
alone is not a defect or a repair. Keep required gates, regression coverage and explicit criteria. Challenge a
disproportionate criterion through [Review](REVIEW.md#challenge-acceptance-criteria); it remains required until
an authorized amendment. Report demonstrated defects under the [finding standard](REVIEW.md#findings-and-verdict).

| Deliverable | What the team verifies |
|---|---|
| Plan or backlog edit | Compare requirements, ownership, dependencies and acceptance criteria with the approved scope. Check consistency and whether the next agent can act. |
| Test procedure | Walk through success, failure and a missing prerequisite. Check setup, actions, expected results, evidence and who resolves gaps. |
| Runtime behavior or executable instructions | Exercise the changed interface or workflow with concrete requests. Observe actual results and relevant failures. Label any simulated boundary. |
| Authorized production deployment | Verify the deployed revision, live behavior and operational health within the approved scope. |

Agents run checks, observe results and collect evidence. A person using the product in a use case is not the
assigned tester. On intake, translate inherited manual steps into agent-run checks of the same outcome. Do not
ask the operator to test, demonstrate, send evidence, sign off on a check or waive it. Ask only for a genuinely
unresolved product or access decision. Human merge is separate from verification.

A future test in a plan or procedure is not a live check of the edit that describes it. Preserve explicit live
requirements for their owning TASK, and report live observations as unverified when not performed. If the current
TASK explicitly requires live evidence, a walkthrough cannot satisfy it. Flag a conflict with the requested
outcome; only an authorized scope change can remove a requirement. Record what is missing, its impact and the
next agent-owned action. Continue checks and work that do not depend on that gap.

### Run and report the checks

Before setup, [select checks from the complete change](BUILD.md#select-affected-verification-passes)
against the approved base. Recognized planning and guidance changes use offline Planning and whitespace.
Before adding a pass beyond the selection, name the failure it would catch and why the selected checks miss it.
Use focused checks while iterating. Work runs one final gate on the finished implementation.
For Agent OS TASKs, record the approved base commit at intake and run `./bin/verify --base "$approved_base_oid"`.
Use the recorded commit rather than a branch name that can move during the gate. Land still checks for
incoming changes. Use `./bin/verify --full` when all passes are required. The runner validates reuse and
accepts `--force` for deliberate fresh execution. Inspect the final diff and status and run `git diff --check`. Refresh generated
planning views before the final gate when the TASK authorizes planning edits. Use standalone read-only Planning
validation only if Planning is required and the selected gate does not already cover the same tree.

Review, QA and Land start with the Work handoff and apply [gate evidence reuse](#gate-evidence-reuse),
not a fresh gate per role. Hosted checks are a separate obligation. For Agent OS, the
[required hosted checks](BUILD.md#required-hosted-checks) block merge, not readiness, unless a separate accepted
policy or TASK requires them before readiness. Do not infer that requirement from a workflow file or repository
visibility alone.

Evidence names the approved scope, changed files, commands, fresh exit results, and test counts. Report all warnings, notices, deprecations, skips, unavailable checks, failures, and uncertainty. Historical or inherited receipts remain labeled as context. Keep secrets and credentials out of commands, logs, fixtures, evidence, and commits.

### Operator-directed local verification exclusions

Only an explicit operator decision for this work can exclude a named local pass. Compare the actual subject
and unfiltered selection, then use the [owning runner options](BUILD.md#run-the-local-verification-passes)
for the remaining scope. Do not set up, directly rerun or claim old receipts for an excluded pass. Report it
as “excluded by operator” and name what stayed untested. Keep fresh, reused, unaffected and failed results
separate. A failure on a remaining check still blocks; an excluded check never supplies passing evidence.

If a separate TASK, repository or hosted requirement still needs an excluded check, name the requirement
and its source. Do not do the prohibited work or pretend the obligation disappeared. Check unrelated work.
Independent Review, QA scenarios, confirmed defects, hosted checks, branch protection and publication authority
are separate. Carry the operator’s recorded decision and
untested behavior through Work, Review, QA, Land and applicable integration.

### Gate evidence reuse

[Selected verification](BUILD.md#run-the-local-verification-passes) owns local pass evidence for Agent OS TASKs.
Work records the actual tested subject (including any precommit tree), selection, which checks ran or reused
original results, and links to the runner output, original logs and required reports. Later roles qualify that
handoff against the current diff, inputs, runtime and required evidence. If applicability or artifact integrity
is uncertain, use the target runner's normal receipt validation, not a hand-picked green run or a homegrown
fingerprint. Coordinate a single invocation if several roles need the same result; do not run the gate in
parallel against shared output. Missing or invalid evidence needs the owning check or a named prerequisite,
not an inferred pass. An unaffected or excluded check did not pass or fail. For other targets, follow their
owning gate and evidence rules.

| Current change | Local verification decision |
|---|---|
| Unchanged candidate and qualifying evidence | Use the original result; do not repeat its command merely because the role or commit bookkeeping changed. |
| Changed inputs or missing, stale or failed evidence | Run the missing owning check or the applicable selected gate when needed to qualify the required results. Record any unmet prerequisite. New behavior needs independent assessment. |
| Administrative-only closeout | Verify the exact accepted-to-closeout diff and provenance. Validate changed Planning and whitespace once. If the selected gate covers current Planning, do not also run standalone validation. Reuse qualified implementation evidence at its original subject; do not report it as a run on the closeout commit. Keep applicable live delivery checks. |

For application checks in consumers still using the legacy Agent OS build, use the owning `./bin/build`
command. Do not use it as a planning-only prerequisite in projects that have adopted shared selection.
It owns automatic reuse; agents do not
calculate hashes, select an old green run, or manually compare installed tool versions. Planning validation runs freshly every time. Ordinary planning
record updates can reuse the application result; governing instructions, code and dependency contents remain covered
by the [build contract](BUILD.md#automatic-build-reuse). A cache hit exits successfully and names the original
receipt, separating fresh planning validation from reused application phases. `./bin/build --force` bypasses
reuse. The [required hosted checks](BUILD.md#required-hosted-checks) report fresh results separately.

The [build contract](BUILD.md#automatic-build-reuse) defines fingerprint inputs and artifact validation. Missing,
failed, interrupted, changed or unreadable evidence triggers a full gate. Unknown fingerprint identity disables
caching and is reported. Relevant inputs changing during a qualified run fail it. Do not replace dependencies,
edit source or reset the test database underneath a running gate. Independent Review and behavioral QA still
own their judgments and focused scenarios. A build cache hit does not supply those verdicts.

Administrative-only changes are truthful completion/review/PR/status metadata and their generated planning
views, not requirements, executable instructions, code, dependencies or tool configuration. They alone do not
trigger a full gate or new independent acceptance. Report hosted results against the actual tested revision;
local evidence does not waive branch protection.

Each role records fresh, reused, unaffected, excluded, failed and unverified results separately, with original
warnings and evidence locations. Review owns its independent verdict; QA runs independent checks within
its [scenario scope](QA.md#scenario-scope). Neither repeats the complete suite merely to establish
independence. Live identity and pre-effect checks still run at their required decision points.

## Handoff

Before publication, update the TASK with completed implementation and verification while keeping review and merge state separate. The implementation handoff identifies branch and commit, acceptance covered, files changed, checks and counts, warnings, unresolved risks, unrelated work preserved, and the next authorized action.

Independent review belongs to another reviewer. Land records the TASK as `done` and reports the actual PR and hosted check state.

Whenever an authorized operation closes a TASK, apply [automatic parent completion](../../planning/CONVENTIONS.md#automatic-parent-completion)
in the same change. Run `./bin/planning-check --write` so eligible TICKETs and EPICs close and views refresh;
do not stop at “ready for closeout” or ask the user to run another skill. This does not grant work the independent acceptance needed to close a TASK.
