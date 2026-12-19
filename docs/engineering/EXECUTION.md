# Execution Standards

These rules govern implementation of one approved TASK.

## Scope and ownership

The TASK and its accepted parents authorize the change. Resolve ambiguous acceptance, blockers, repository identity, destructive operations, and file ownership before writing. Planning decomposition and product-scope expansion require a separate handoff.

Treat pre-existing modifications as unrelated until ownership is proved. Preserve them in place and exclude them from TASK diffs and commits. Put notes, logs, generated evidence, and other scratch under the [ignored scratch layout](SCRATCH.md); use the target’s [worktree allocation rule](LOCAL_TOOLING.md#worktree-layout-support) only for new isolated source. Do not reorganize another owner's evidence to make a checkout tidy.

## Branches and commits

Fresh `/skill:build TASK-NNNNN` and `/skill:work TASK-NNNNN` use an isolated registered TASK worktree by
default. Reuse an eligible one or create one in the target's documented location. A terminal opened in main
does not select it; to use main or name an existing worktree, pass `--checkout /absolute/registered/checkout`.
Native Agent OS intake uses the fetched `origin/develop` and `feature/task-NNNNN-<slug>`. Verify the TASK,
Git registration, branch, base, status and active ownership before implementation. Stop on conflict or failed
allocation; never fall back to main. Resume the verified run or trusted assignment without selecting a new
checkout or resetting evidence. Native Build can reopen the verified run from another Pi session. Preserve
established branches in those bindings and respect other targets'
documented rules. Never use cleanup, reset, checkout, or force operations against uncertain work.

One TASK normally produces one independently reviewable PR outcome. Stage explicit TASK-owned paths, inspect the staged diff, and keep the implementation commit bounded. A commit grants no push, publication, review, landing, merge, archive, release, or deployment authority.

## Review handoff intake

Resolve the base worktree through Git's common directory and registered-worktree metadata. The canonical handoff is `<base-worktree>/.runs/reviews/<TASK-ID>/review.md` ([review standards](REVIEW.md)); numbered siblings, if present, are historical and never select the current verdict.

For first implementation, a missing report is normal. For revision, read the canonical report and match its TASK, branch, reviewed base/head, status, findings and verdict to the implementation snapshot being corrected.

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

At authoring and intake, identify what the TASK changes and which observations the current acceptance criteria
require. Check each part of a mixed change, including behavior changed by executable Markdown instructions.
Carry the distinction and evidence into Review, QA and Land.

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

Before setup, select checks from the complete change against the approved base. A recognized planning-only
change requires offline planning validation and whitespace checks, without runtime or application preparation.
Read [the selection and preparation rules](BUILD.md#select-affected-verification-passes). Use focused owning
checks while iterating. On the finished implementation and in later local roles, use the
target's verification command. For Agent OS TASKs, run `./bin/verify --base refs/heads/develop` (or use the
actual approved base ref); use `./bin/verify --full` when all passes are required. The runner validates reuse
and accepts `--force` for fresh execution. Apply [gate evidence reuse](#gate-evidence-reuse) when reporting
results or assessing administrative-only changes. Hosted CI is optional unless explicitly required by the target's accepted
repository/TASK policy; follow the [verification policy](REVIEW.md#local-gate-and-optional-hosted-checks).
Do not create a publication prerequisite from a workflow file or repository visibility alone. Also inspect the final diff and status and run `git diff --check`. Refresh generated planning views before their read-only checks when the TASK authorizes planning edits.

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
are separate. Carry the [recorded decision](../../harness/pi/SUBAGENTS.md#local-verification-decisions) and
untested behavior through Work, Review, QA, Land and applicable integration.

### Gate evidence reuse

[Selected verification](BUILD.md#run-the-local-verification-passes) owns local pass evidence for Agent OS TASKs.
Record which selected passes ran or reused verified evidence and their original logs, and which were not
affected. An unaffected pass did not pass or fail. Review, QA and Land still perform their own checks and make
their own decisions. For other targets, follow their owning gate.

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

- Administrative-only changes are truthful completion/review/PR/status metadata and their generated planning
  views, not requirements, executable instructions, code, dependencies or tool configuration. Inspect the exact
  diff and provenance, run planning validation and `git diff --check`, and perform applicable targeted live
  delivery checks. These changes alone do not trigger a full gate or new independent acceptance. Keep the
  original gate subject accurate, including when that subject was a dirty precommit snapshot.
- Report hosted results against the actual tested revision. Local evidence does not waive branch protection.

Each role records what it checked freshly, what it reused, why it remains applicable and what is unverified.
Review owns its independent verdict; QA must still exercise the changed behavior with appropriate adversarial
probes. Neither role repeats the complete suite merely to establish independence. The command reports whether phases ran or a receipt was reused; retain its original subject, warnings and
evidence location. Missing prerequisites require explicit setup, not an inferred pass.

## Handoff

Before publication, update the TASK with completed implementation and verification while keeping review and merge state separate. The implementation handoff identifies branch and commit, acceptance covered, files changed, checks and counts, warnings, unresolved risks, unrelated work preserved, and the next authorized action.

Independent review belongs to another reviewer. Land records the TASK as `done` and reports the actual PR and hosted check state.

Whenever an authorized operation closes a TASK, apply [automatic parent completion](../../planning/CONVENTIONS.md#automatic-parent-completion)
in the same change. Run `./bin/planning-check --write` so eligible TICKETs and EPICs close and views refresh;
do not stop at “ready for closeout” or ask the user to run another skill. This does not grant work the independent acceptance needed to close a TASK.
