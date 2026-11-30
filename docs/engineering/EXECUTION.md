# Execution Standards

These rules govern implementation of one approved TASK.

## Scope and ownership

The TASK and its accepted parents authorize the change. Resolve ambiguous acceptance, blockers, repository identity, destructive operations, and file ownership before writing. Planning decomposition and product-scope expansion require a separate handoff.

Treat pre-existing modifications as unrelated until ownership is proved. Preserve them in place and exclude them from TASK diffs and commits. Put notes, logs, generated evidence, and other scratch under the [ignored scratch layout](SCRATCH.md); put isolated source worktrees beneath the canonical base checkout at `<repo_path>/.runs/worktrees/<slug>/`. Do not reorganize another owner's evidence to make a checkout tidy.

## Branches and commits

For a new TASK use `feature/task-NNNNN-<slug>` from `develop` in the user-selected main checkout or isolated worktree; preserve an already established branch even if named under the prior `feature/*` convention. Establish branch ancestry and a status baseline before implementation. Never use cleanup, reset, checkout, or force operations against uncertain work.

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

A `revise` verdict does not always require source changes. Before initial acceptance, if the only remaining findings are missing explicitly required hosted
verification, preserve the implementation and report the evidence action. Where CI requires publication, route
to [draft publication](LANDING.md#draft-publication-to-obtain-hosted-evidence) within existing user authority, or
request only the missing publication authority. `work` does not push, create a PR, make empty commits, or repeat
successful checks merely to turn an evidence-only finding into an implementation revision. When evidence arrives,
route to focused independent review; a confirmed implementation failure returns here for repair. If accepted
candidate A already has administrative closeout B, resume [final delivery verification](LANDING.md#verify-and-publish)
through `land`, including when the required proof arrives. Administrative closeout alone needs no independent
review or canonical review update; do not repeat initial draft intake or toggle A's tracked completion checkpoint.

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

Use focused owning checks while iterating. On the finished implementation and in later local roles, use the
target's verification command. For Agent OS TASKs, run `./bin/verify --base refs/heads/develop` (or use the
actual approved base ref); use `./bin/verify --full` when all passes are required. The runner validates reuse
and accepts `--force` for fresh execution. Apply [gate evidence reuse](#gate-evidence-reuse) when reporting
results or assessing administrative-only changes. Hosted CI is optional unless explicitly required by the target's accepted
repository/TASK policy; follow the [verification policy](REVIEW.md#local-gate-and-optional-hosted-checks).
Do not create a publication prerequisite from a workflow file or repository visibility alone. Also inspect the final diff and status and run `git diff --check`. Refresh generated planning views before their read-only checks when the TASK authorizes planning edits.

Evidence names the approved scope, changed files, commands, fresh exit results, and test counts. Report all warnings, notices, deprecations, skips, unavailable checks, failures, and uncertainty. Historical or inherited receipts remain labeled as context. Keep secrets and credentials out of commands, logs, fixtures, evidence, and commits.

### Gate evidence reuse

[Selected verification](BUILD.md#run-the-local-verification-passes) owns local pass evidence for Agent OS TASKs.
Record which selected passes ran or reused verified evidence and their original logs, and which were not
affected. An unaffected pass did not pass or fail. Review, QA and Land still perform their own checks and make
their own decisions. For other targets, follow their owning gate.

For consumers of the legacy Agent OS build, run `./bin/build` normally. It owns automatic reuse; agents do not
calculate hashes, select an old green run, or manually compare installed tool versions. Planning validation runs freshly every time. Ordinary planning
record updates can reuse the application result; governing instructions, code and dependency contents remain covered
by the [build contract](BUILD.md#automatic-build-reuse). A cache hit exits successfully and names the original
receipt, separating fresh planning validation from reused application phases. `./bin/build --force` bypasses reuse. Native CI uses the same behavior
through `php scripts/build.php [--force]`; fresh runners normally have no reusable local receipt.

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
- Required hosted or literal-final-head acceptance/delivery contracts still bind. Reuse does not waive them or
  turn an implementation-candidate run into final-head proof; obtain an authorized requirement amendment when
  needed under the [closeout contract](LANDING.md#acceptance-candidate-and-administrative-closeout).

Each role records what it checked freshly, what it reused, why it remains applicable and what is unverified.
Review owns its independent verdict; QA must still exercise the changed behavior with appropriate adversarial
probes. Neither role repeats the complete suite merely to establish independence. The command reports whether phases ran or a receipt was reused; retain its original subject, warnings and
evidence location. Missing prerequisites require explicit setup, not an inferred pass.

## Handoff

Before publication, update the TASK with completed implementation and verification while keeping review and merge state separate. The implementation handoff identifies branch and commit, acceptance covered, files changed, checks and counts, warnings, unresolved risks, unrelated work preserved, and the next authorized action.

Independent review must be performed by another reviewer. TASK `done` records accepted implementation and all
required acceptance verification, including hosted proof when required; it does not claim successful delivery,
PR publication, merge, deployment, or release. Required final-head delivery checks remain separate only under the
accepted [closeout contract](LANDING.md#acceptance-candidate-and-administrative-closeout); do not reinterpret an
existing literal-head acceptance requirement without an authorized owner amendment.

Whenever an authorized operation closes a TASK, apply [automatic parent completion](../../planning/CONVENTIONS.md#automatic-parent-completion)
in the same change. Run `./bin/planning-check --write` so eligible TICKETs and EPICs close and views refresh;
do not stop at “ready for closeout” or ask the user to run another skill. This does not grant work the independent acceptance needed to close a TASK.
