# Bundled subagents and Fight observation

## Component and current qualification

`vendor/pi-subagents/` is the one Fight-maintained MIT-licensed upstream engine, not a submodule, separate
installation, second scheduler or alternate session engine. Its [README](vendor/pi-subagents/README.md) records
upstream 0.23.1/base `50460b5df6934c4237983a504808a04ee0f8a0a0`, attribution and maintained hooks. Fight owns
workflow policy and observation; the engine owns SDK execution. Automatic worktree management, scheduling,
workflows and nesting stay disabled in the supported profile.

TASK-00560's real Engineer/Herdr journey has independent acceptance recorded in its TASK. TASK-00561 extends that
boundary to all four roles and makes SDK execution the sole fresh Build default after bounded independent
bootstrap Review/native QA. Final source still requires fresh independent complete-implementation Review/QA;
actual authorized Land of that same accepted TASK supplies delivery evidence, not a circular precondition.
Controlled copied-install checks alone are not that journey. Sync uses the engine for its accepted-work Engineer and Land roles.
No global package/settings/trust or active session is changed by this source update.

## Select the supported profile

Before starting a deliberately selected new installation:

1. The sole Fight composition entry `src/subagents-extension.ts` passes the shipped `profiles/subagents.json`
   to the generic engine at startup, for both initial discovery and applied settings. Private agent-directory
   settings override these defaults, and project settings override both. Direct generic engine activation selects
   no Fight policy; the manifest replaces the vendor entry rather than loading both.
2. Select **one complete Fight package** in Pi's configured `packages[]`. Inspect `pi list` and direct extension
   paths/filters. Remove only an explicitly replaced standalone `npm:@tintinweb/pi-subagents...` declaration in the
   intended settings scope after affected clients exit. Never load standalone and bundled engines together.
   `pi -e` alone does not make package agents discoverable to the engine. Source-local installs need explicit
   `npm --prefix harness/pi ci --ignore-scripts --legacy-peer-deps --no-audit --no-fund`; copied npm installations
   install declared dependencies. Pi is capability-qualified, never version-equality gated.
3. In upstream `/agents`, confirm worktree isolation/workflows/scheduling/nesting disabled, strict agent files,
   no fallback/default agents and only Fight package agents. Inspect local agent-definition collisions rather
   than assuming a package name proves provenance. Read `/fight-subagents` for passive observation diagnostics.
4. Restart only the intended client at a safe boundary. Preserve operator credentials, account settings, existing
   sessions and historical receipts. Applying this candidate to a shared everyday installation is a separate
   explicit operator action, not a Work/Build side effect. See [installation/recovery](README.md#install).

Ordinary subordinate profiles remain `fight-engineer`, `fight-explorer`, `fight-review-assistant` and
`fight-qa-assistant`. They inherit the selected model and default to medium thinking without workflow promotion.
Review/QA assistants supply advice only, never canonical acceptance. `fight-engineer` becomes an actual Work
owner only through trusted binding. New `fight-reviewer`, `fight-qa` and `fight-land` profiles stop when unbound; tools/profile names alone
cannot grant independence or publication authority. Native tool availability is not OS confinement.

All profiles use the engine's unscoped extension selector `agent-os-pi`, append governing instructions, use fresh
contexts and disable raw transcript output. The deterministic tool policy, if separately selected, refuses
Agent delegation at its tool boundary; SDK/extension OS calls are not sandboxed by that policy.

## Bounded Audit Runs

Use the ordinary single auditor for private saved runs and small questions. The team is an opt-in experiment
for **approved shareable excerpts**, not permission to copy private transcripts or follow new source paths.
In a native Pi terminal with the Fight package loaded, select `/skill:audit-runs` and say you are preparing a
team packet and that Pi should wait. Then enter one of these commands yourself:

```text
/fight-audit-runs team /absolute/packet.json
/fight-audit-runs single /absolute/packet.json
/fight-audit-runs cancel
/fight-audit-runs show
```

`single` is the matched comparison on the same packet, not a replacement for the full single-auditor skill.
A stage-bound or deterministic-policy session cannot use this command. There is no model-callable dispatcher.
A new parent turn, settings change or shutdown also stops the audit. Do not retry unsettled workers.
When synthesis cannot finish, the partial report keeps completed explorers' observations and citation labels.
These are unreconciled observations, not accepted conclusions.

Supply one regular JSON file of at most 16 KiB. Choose one to four distinct questions or run partitions.
Give each up to 12 uniquely labeled excerpts. Include revisions and selection limits in the scope. Only the
operator reads or selects the packet; source labels are not opened by workers. Example:

```json
{
  "scope": "Synthetic Build run with a wrong-revision retry and a repeated check",
  "budget": {"seconds": 90, "calls": 4, "outputTokens": 16384},
  "assignments": [
    {"question": "Why did the retry happen?", "evidence": [{"ref": "run A, event 2", "excerpt": "Wrong revision. Retried on the correct revision and passed."}]},
    {"question": "What was repeated?", "evidence": [{"ref": "run A, event 7", "excerpt": "Repeated the same passing gate for three minutes after a comment-only change."}]}
  ]
}
```

The engine uses the shipped `fight-explorer` definition in fresh evidence-only sessions. Explorers receive
only their assignment. The citation reviewer and coordinator receive the packet and relevant handoffs to
check duplicates, conflicting claims and missing coverage. No child gets parent prompts or history, tools,
workflow authority, or a saved child conversation. This is not an OS sandbox.

Pi displays the report in the owning terminal and keeps new reports as session entries outside model context.
In that session, `/fight-audit-runs show` opens the latest saved report on the current branch, including older
reports saved as custom messages. Use the arrow or page keys to scroll and Escape to close. This does not
start a model turn, contact a worker, or copy the report to a new session. Reopen the original saved Pi session
to recover after exit. A no-session launch, or a Pi session that has not yet had a user or assistant message,
may hold records only in memory. See the [team report flow](docs/audit-runs/README.md) for
how the extension delivers partial and final reports.

The exact pins are `openai-codex/gpt-6.2-sol` at high for synthesis and citation review and
`openai-codex/gpt-6.1-terra` at medium for exploration. If an exact model, the shipped profile or required
engine hooks are unavailable, the command does not substitute anything. One provider request per child, no
request retries, at most four concurrent explorers, and a shared 1–600 second deadline. A team needs one call
per assignment plus two for reconciliation and synthesis, all reserved up front; single needs one. Divide the
chosen output budget (up to 24,576 tokens) evenly over those calls, at least 512 each. Input is bounded by
packet and per-request serialized context size (64 KiB), not by a provider tokenizer. The report shows actual
Pi usage, including input and cache tokens where recorded, across explorers, review and synthesis. Count only
observed samples and keep estimated cost separate from charges. A cancelled or missing worker may have unknown
usage. Observed routing is Pi's assistant-message identity, not independent backend attestation.

The [private installed SDK exercise](tests/native/audit-team.mjs) intercepts the transport and checks request
routing, cancellation, citations, coverage and accounting on the same synthetic inputs. It cannot qualify live
model accuracy, elapsed time or charges. Before recommending a team, use both modes on the same approved
cases with live routing, score cited facts and omissions against the evidence, and compare elapsed time and total
usage including coordination. Keep single-auditor operation if the team does not improve the result enough to
justify its overhead.

<a id="all-role-build-bootstrap"></a>

## All-role Build default

**`fight_build_stage`** is the default and sole fresh Build execution route for Engineer, Reviewer, QA and Land
owners through the same engine. No execution-selector flag or process fallback remains; the bootstrap
`--fight-build-stages sdk` flag and route-readiness state are removed, without a compatibility alias.
The historical bootstrap anchor above preserves evidence links, not old runnable instructions.
Build uses the requested TASK run and a verified checkout. The engine must support trusted stage startup.
SDK workers cannot dispatch nested stages. The displayed selection does not admit or prevent dispatch.

[TASK-00561's approved staged qualification](../../planning/tasks/00561-TASK.md#approved-staged-qualification--2026-11-07)
separates bounded bootstrap acceptance, this final source cutover, fresh complete-implementation Review/QA and
actual authorized same-TASK Land delivery. Bounded ACCEPT/PASS cannot authorize ordinary Land or TASK closure.
Active copied hosts retain their original loaded implementation until deliberate safe-boundary adoption;
source changes do not migrate them. Sync binds fresh Engineer and Land stages to the accepted TASK and existing PR under its [own protocol](../../.pi/skills/sync/SKILL.md#sdk-request-and-recovery).

### Prepare a fresh native host

Keep the current coordinator/shared installation untouched. Under the canonical TASK scratch, explicitly create
a private **copied** candidate installation (not a symlink back to disposable source). For example, from the
selected source checkout, with absolute task-owned values:

```sh
npm install --prefix "$private_prefix" --install-links --ignore-scripts --legacy-peer-deps --no-audit --no-fund "$PWD/harness/pi"
```

Inspect that `$private_prefix/node_modules/@fight/agent-os-pi` is a real copy. Prepare the private Pi directory
with `settings.json` containing `packages: ["/absolute/private-prefix/node_modules/@fight/agent-os-pi"]`, the actual
provider skill directory in `skills`. Build stores each worker session under its stage attempt’s `sessions/`
directory. The coordinator uses its normal Pi session settings. Resolve provider authentication
through the existing supported operator/SDK path; never copy credential files into the private directory or logs.
Unavailable auth holds real qualification, not permission to use a faux provider as real acceptance.

Start native Pi in an owned Herdr terminal, in the operator-selected registered checkout:

```sh
PI_CODING_AGENT_DIR="$private_agent_dir" pi \
  --provider "$coordinator_provider" --model "$coordinator_model" --thinking "$coordinator_thinking"
```

For controlled qualification, the agent drives the disposable host and collects dispatch, tool and file
observations there. Use controlled providers and publication targets; report their limits. Do not change the
shared installation or use test input as authority for a real external effect. In ordinary use, the requested
Build identifies the TASK. Fresh Agent OS Build defaults to a registered isolated checkout.

Before continuing an earlier journey, reconcile its original worker liveness and remote/local effects; a fresh
host is not proof that old effects stopped. Carry the original authorization, reports, pinned identities, single
Compose locator and repair usage forward. Continuing an existing run does not replay completed external
operations or widen its delivery scope.

### Dispatch one stage

Build prepares and reads back a fresh canonical `.runs/build/<TASK-ID>/<run>/<attempt>/request.md` under its
[owning request rules](../../.pi/skills/build/SKILL.md). Every request names absolute target/skill/context/evidence
paths, exact candidate, permitted effects, pinned model and existing runtime. Each call executes one logical
stage. A fresh Review runs separate Standards and Spec workers concurrently; the other roles use one worker.
The coordinator chooses the next action from the settled result. A prerequisite assignment reuses its owning
role without a repair debit or replacement acceptance. Review and QA never inherit Engineer conversation.
Land receives current independent acceptance and the original invocation's exact publication or cleanup-only
scope. Advice-only helpers are not substitutions for these fresh owners.

Call `fight_build_stage` with:

- `task`; canonical `role: engineer|reviewer|qa|land`; exact canonical registered `checkout`; current full `head`;
  fresh absolute `attempt` containing `request.md`;
- target canonical evidence `base`, current exact `branch`, absolute target `record` and task-owned Build `context`;
- for first GitHub-backed Build Land, `publicationBase`: the intended PR base branch resolved from the target's
  delivery rules, not from the PR lookup. The branch must exist locally; a revision uses the original PR binding;
- for Reviewer, `reviewBase`: the exact comparison commit. Pi starts Standards and Spec concurrently in
  separate private directories, using the same model pin and snapshot. At least two background slots are
  required for a new pair. One designated reviewer authorizes atomic publication of the settled pair;
  neither pass can remove the other's findings or override its verdict;
- exact original per-role `provider`, `model`, `thinking`; finite `timeout` seconds, at most 21600;
- `repairLimit` and `repairsUsed` from Pi's verified Build counts when shown, otherwise from the existing ledger
  and verified recovery evidence. The first dispatch uses the operator's prepared starting total, or five if
  none was set. It must be a positive safe integer (1 through 9,007,199,254,740,991); do not round or
  substitute an invalid total. Only an Engineer repair sets `repair: true`. Its first dispatch reserves one
  repair; a verified no-start can retry the exact assignment on the same candidate without another debit.
  Current bound reports must still confirm the named findings, but they need not be the original reports.
  See the [Build rules](../../.pi/skills/build/SKILL.md#pin-models-then-launch-fresh-roles). Other stages carry unchanged
  usage and `repair: false`. If a current report has confirmed defects, the entire free `request.md` must be
  one `- Independent work: …` line. Do not include instructions to fix those defects; keep shared context in
  the existing `context.md`.

Once the worker has settled, the operator can enter `/fight-repair-limit TASK-NNNNN TOTAL` in the owning
Pi Build session. If it is closed, open Pi in the same repository and enter `/skill:build TASK-NNNNN` first.
Enter a whole number larger than the current approved total that Pi can store exactly. The command
checks the registered checkout against the latest settled attempt before recording approval. The commit and any
recorded branch must match. Older entries without a branch can still qualify on the recorded commit; the approval
then pins the current branch. The command shows the used, approved and available counts and starts no worker.
Use the recorded approval for the same candidate and context, not a guess from stale Markdown. If the
count is unknown, do not charge a repair; continue independent actions that do not need that count. The approval belongs to the original saved Build session, not another run or a fork.
A rejected preflight launches no worker.

If an older Engineer attempt did not record its output commit and the checkout no longer matches its input,
the command defers approval. If the original terminal is closed, reopen the same Build by TASK ID; Pi admits
only the Review retry on the verified Build branch. Run ordinary independent Review of the current candidate with
the last settled stage’s `repairLimit`, unchanged `repairsUsed`, and `repair: false`. If Review fails before
binding to the candidate, no increase is recorded: retry Review on the Build branch at the same total and usage.
Once Review binds and settles on the current candidate, enter `/fight-repair-limit` again. An earlier increase
recorded against the unverified Engineer output or the unbound attempt stays in history but does not apply to
the retry. Approval does not require a positive Review verdict and is not permission to skip independent acceptance.

[PROJECT_CONTEXT](../../docs/engineering/PROJECT_CONTEXT.md) resolves target facts; the host does not impose Agent
OS planning paths/status words/branch prefixes on another target. It requires matching registered repository,
base/checkout, exact branch/head/context/record and the engine's `beforeSessionStart`/`boundRootSession`
capabilities. The actual worker SessionManager owns its assignment; sibling sessions cannot borrow it.

The tool claims `dispatch.lock` before calling the one upstream manager. Its awaited setup runs after factories
but before extension binding, `session_start` and prompting. It verifies actual fresh session/root/checkout,
model/thinking, task-private storage, loaded Fight extensions and inherited native governing instructions, then
binds the actual role/skill/TASK/checkout/attempt/effects. The input handler verifies that binding, not the
selection cache, before recording worker admission. An unbound child is not an independent stage owner.

### Correct a legacy repair debit

In the original Pi session, compare the charged attempt's unchanged `request.md`, SDK outcome and earlier
assessment history. If they prove the assignment was ordinary work, enter
`/fight-repair-correct TASK-NNNNN ATTEMPT REASON`, using the attempt directory name and a reason that names the
work and evidence. Correct one proven charge at a time. If the first attempt never started, Pi checks the
original reservation and the exact retry that completed. Either directory name identifies the same charge;
keep both requests and SDK receipts. Pi recognizes a narrow form of original implementation scope, for example
`- Independent work: Finish remaining implementation.` or
`Finish remaining implementation from the original request; no independent defect correction.`
The second form can include a help-text-only detail such as `Only update the help text for the supplier command.`
A label or exclusion attached to other instructions is not proof. Keep contradictory, unclear or unrecognized
requests charged. Pi checks the original bytes; never add a declaration to an old request. A reason cannot
make an ambiguous assignment explicit. An earlier assessment neither proves nor rules out ordinary work.
Pi appends the attempt, evidence and adjusted usage,
reports used, approved and available, and changes no original files or approvals. No worker starts. If proof
is unavailable, a worker is active, or an admission is unresolved, keep the charge intact and continue separate
authorized work using the verified count. A fork cannot correct the original Build.

### Standalone TASK Review

The [Review skill](../../.pi/skills/review/SKILL.md) uses the same boundary. Prepare a private, unique
`.runs/build/<TASK-ID>/<run>/context.md` and a fresh `<attempt>/request.md` below it with the shared subject,
resolved target instructions and evidence. Call `fight_build_stage` as `reviewer` with `standaloneReview: true`,
`reviewBase`, `repair: false`, `repairsUsed: 0` and `repairLimit: 1` (no repair allowance is consumed or created).
Do not prepare a Build ledger or replace an active Build's report; the same TASK ownership lock prevents concurrent
writers. Use the original Pi session and context to retry. Standalone Review neither dispatches other roles nor
accepts a different subject. Release/PR-only assessments do not use this TASK route.

### Outcomes, reports and recovery

The tool returns `sdk-outcome.json` identity/lifecycle metadata, not worker dialogue. It consumes its own engine
completion notification. `acceptance` is always false. Role pins and the shared repair usage persist in Build's
existing session checkpoints; changed pins/target, allowance reset or unresolved prior execution refuse dispatch.
`/skill:build TASK-NNNNN` locates the run by its intake or SDK outcomes. If the history lives in a different
session, Pi can open that evidence owner. A later question or request about another TASK does not invalidate
the original run.

For an incomplete Review, read the logical attempt's `reviewPair` evidence. Retry via a fresh attempt on the
same subject: Pi reuses the intact settled assessment, never the worker's conversation. If the reviewer needs
focused reassessment of an unsupported blocker, set `reviewRetry: { pass, findings }` naming the pass and finding
IDs with the missing proof; keep the common request free of either worker's reasoning. Pi gives only that pass
its own prior assessment and the challenge. Keep `repair: false` and unchanged usage, including at the limit.
Read the current canonical report and confirm the decision before QA or Land. Older canonical bytes are preserved
but do not substitute for a missing current result. See the [proof rule](../../docs/engineering/REVIEW.md#findings-and-verdict).

If Pi reserved a single run and paused on a prerequisite before preparing it, use the same TASK-only
command. Pi checks the original session, intake and untouched directory. Shell history alone does not
prevent continuing in the original scope. Check for existing TASK work before creating anything. Keep
the selected checkout or follow the project's isolated checkout rules if none was selected. Partial
preparation or missing evidence for that run requires reconciliation.

If the coordinator stopped before choosing a checkout in a consumer project, the original Pi session may
still name one with `/skill:build TASK-NNNNN --checkout /absolute/registered/checkout`. Pi verifies that the
original selection was unbound and that the recorded reservation directory is empty and unchanged since
creation. Prior tool calls alone do not prevent selection. Finish initial preparation under the same
reservation with the original scope and allowance. Missing history, prior preparation or an existing binding
prevents this first selection. Never remove evidence to make a run look empty.

A prepared run without SDK outcomes needs its saved intake, context and the original [prepared start facts](../../.pi/skills/build/SKILL.md#bound-one-delivery)
in `ledger.md`. Pi checks those facts against Git on recovery and against the first stage request before
launching a worker. For a run with outcomes, Pi checks that the receipts and session history agree and the
recorded candidate matches the registered checkout, except for a verified retained Land closeout, an adopted TASK
scope commit or the legacy Review-only path above. Pi shows used, approved and available repairs independently
of whether publication can be verified. Recovery spends none and preserves the original history, findings,
role pins and approvals. Read the original ledger and current reports before choosing the next step. A TASK
without Build evidence starts normally; a known run missing preparation facts does not.

For a committed TASK scope change before Land, record the operator’s actual decision in the **original**
`ledger.md` after checking the full diff. Do not record a decision based only on the changed TASK, a commit
message, or a quoted example. Use one line beginning `- Scope decision: ` followed by a JSON object with
`from` (full prior candidate), `head` (full scope commit), `decision` (the operator’s words on one line), and
`edits` (ordered `{ "before": "…", "after": "…" }` replacements). Use JSON-escaped newlines for multiple
lines. Each `before` must be a non-empty, unique passage in the TASK body; `after` can be empty. Record only
passages explained by the decision, not a blanket replacement of the file. Keep the original preparation
facts and all prior evidence unchanged.

Use the TASK-only Build command from the repository. Pi checks the saved run and its lock, original branch,
clean checkout, direct parent, exact record path, unchanged frontmatter and exact resulting TASK text. It
appends the verified adoption once to the original Pi history without a new approval or repair debit. If no
implementation remains, send the adopted commit straight to fresh independent Review. Otherwise send only
remaining work to Engineer. Prior report bytes are retained before replacement; the coordinator must still
read actual current verdicts before advancing. Source edits and publication or cleanup uncertainty do not go
through this path. Resolve a missing or conflicting decision from original evidence, not by editing receipts
or starting a new Build.

Pi checks adopted scope before dispatch and again before binding the SDK worker. A branch or HEAD mismatch
at that binding check is a scope refusal, not a new candidate. When a settled refusal proves the worker never
bound, preserve the attempt and its reservation. Verify the failed prerequisite, including the exact original
branch and HEAD in the clean checkout, before retrying. Keep the same role, `repair` flag, usage and approved
total, even at the limit.
For first Land, these checks stay in place across successive proven non-starts, even if the refusal reason changes.
Pi checks the earlier Land history and outcome files as well as the latest prerequisite. A later Engineer candidate
must still descend from the adopted scope commit and have fresh independent acceptance. If a prior Land start
cannot be ruled out, reconcile publication and cleanup instead of using the scope retry.

Native Build can reserve the shared task `active` directory at intake. Direct dispatch verifies the requested run
before claiming it. Check for a conflicting writer to that TASK, not the conversation’s last selection. After a
crash, verify the reported owner and SDK attempt have stopped, reconcile uncertain effects, and clear only a
confirmed stale lock. Missing or conflicting evidence holds the stage that needs it, not unrelated local work.

Review/QA report locations derive from the resolved **canonical base**, not model-selected output paths. Only
actual independent owners write them under their owning skills. `reportObservation` records path/digest, changed
bytes, bound session and assigned candidate. This is **not** a parsed verdict, proof of writer identity against
hostile local code, or proof that the report covers that candidate. Build must read the report and verify full
TASK/branch/base/head/status, independence, Spec/Standards, scenarios, findings and limits. Missing, unchanged,
wrong-candidate, REVISE, FAIL or INCOMPLETE reports do not advance; no older PASS overrides newer failure. SDK
completed/steered/error labels, process exits and pane state never supply acceptance. Native tools are trusted-local
responsibilities, not filesystem/OS isolation.

### Local verification decisions

In the existing private `ledger.md`, append one `- Local verification decision: ` line followed by a JSON
object with `task`, `branch`, full candidate `head`, verbatim `decision` (JSON-escape line breaks), `passes`
(an array of names accepted by [`bin/verify`](../../docs/engineering/BUILD.md#run-the-local-verification-passes)),
and `untested` (the behavior that will not be checked). The latest line for that TASK and branch applies only
at its exact `head`. A withdrawal uses the operator's actual words, `passes: []` and `untested: ""`.
Do not change earlier lines or edit attempt/assessment receipts. A record carries authority already given by
the operator; the Harness checks format and scope, not the intent behind arbitrary text in a file.

For a changed candidate, compare the actual diff against the approved intent and record the applicability
check in the ledger. If still applicable, append a line for the new `head` with the original words. If not,
use normal selection. Sync can carry it into its own existing ledger only after reconciling the original
Build decision, exact same PR and integration diff. Do not import exclusions from another TASK, branch or
unrelated change. No stored project setting or extra approval is needed.

Use the original Build continuation. A settled evidence-only hold goes to fresh Review (both assessments),
not Engineer, on the same candidate and repair count. Pi binds the decision to the stage and Review inputs;
assessors retain the previous report before replacing it. Later roles verify the current reports, remaining
obligations and exact publication scope. This is not a mechanism to waive independent acceptance.

A settled QA INCOMPLETE can return to fresh independent QA after an
[operator-directed exclusion](../../docs/engineering/QA.md#operator-directed-scenario-exclusions). Use the
[standard Build continuation](../../.pi/skills/build/SKILL.md#advance-by-evidence): put the bound decision and
prior report in the next QA request, not a new dispatch flag or a replacement verdict written by Build. The QA
owner preserves the old report and reconciles the same candidate's remaining scope. This is evidence recovery,
not a repair or permission to advance to Land without current acceptance.

Timeout, caller cancellation, settings change and parent shutdown/reload request cancellation and allow ten
seconds for the original promise **and** actual streaming session to settle. Monotonic grace measurement avoids
wall-clock jumps. Missing/replaced records, unsettled execution or possibly-started exceptions remain uncertain;
old terminal status alone is not quiescence. Reload restores the unresolved-attempt hold. Inspect the original
execution, reports, Git/remote PR and cleanup effects before any replacement; do not replay publication or
switch execution routes to recover output. There is no automatic reconciliation/acceptance command or alternate scheduler.

When admission could not verify extensions, a prior report or its backup, check the named prerequisite on the
original run and candidate. Pi checks that the current host loads the required extensions for that role. If the
host lacks them, follow [safe-boundary adoption](WORKFLOW.md#safe-boundary-adoption). The independent report owner
reconciles any conflict in the canonical report; the coordinator must not rewrite a verdict. The coordinator checks
attempt storage: verify the exact backup path is vacant or that the retained bytes match the saved digest. Preserve
existing evidence. Pi rechecks these facts before dispatch. Once verified, use a fresh attempt at the same stage
and candidate, with the original repair flag and no extra debit. Reconcile any attempt that might have started
before retrying. Once the retry settles, read its new result and continue the original authorized scope.
For an exact verified draft with a clean retained candidate, a Land refusal before binding holds Land, not
authorized independent Review or QA. Pi keeps the refused Land attempt in the same history while assessors
run. A later Land retry still checks the original prerequisite and live PR custody. This does not change
readiness, cleanup, replacement intake, or assessor report rules.
See the [recovery flow and source trace](build-admission-recovery/README.md).

A completed Build Land records the same-repository open GitHub PR URL, base branch, branch and published
head in the settled outcome. First Land checks the independently resolved base and any recorded or already
open PR before binding the child, then again at settlement. The head may equal Land's input or follow it.
If cleanup retired both the worktree and local branch, settlement matches the exact open PR head to the
local `origin` tracking ref left by publication and checks the commit's ancestry. No new ref or worktree
is created. A verified closeout draft keeps its PR binding while Build investigates missing evidence or repairs
an authorized, confirmed defect. Recovery distinguishes the published head from a newer settled local repair.
For hosted QA, Build may assign the authorized non-repair Work prerequisite on the independently reviewed
candidate. After a bound settlement, including a lost response, recovery can observe the same draft at that
candidate only when the live Git ref and PR agree. This is not acceptance or readiness. Land still verifies
fresh independent acceptance and required hosted proof on the final head.
On restart, the matching Pi history and SDK outcome carry the verified head. Build rechecks
local commit ancestry and the exact open PR; it does not need the deleted branch or the tracking ref to
survive. A retained local branch must still match and must not be registered to another worktree.
If the original checkout is gone and the PR is still open, Build reports the verified publication without
selecting a checkout or starting a stage. Partially removed source, a reattached branch or conflicting proof
holds. Reconcile competing evidence before writes. A status request never recreates source or replays Land.

When a bound Land attempt settled on a retained checkout without verified publication, resume the original Build
by TASK ID. Its local output is separate from publishing or accepting it. Pi checks matched receipts and Git
ancestry; for older `stage-publication-unverified` outcomes it uses the exact local closeout OID in the original
canonical `land.md` and the repository in the original context. Do not amend SDK outcomes or reset the run. If an
old handoff is unclear, trace its evidence and native Git history before recording the verified OID in that same
handoff. Do not substitute the current HEAD or an open-PR lookup for that proof.

Pi checks the exact origin refs and branch PR history, not just the current open list. An unavailable or conflicting
observation holds publication, not edits or independent assessment that do not depend on it. Recheck any new local
commits against the operator’s request and the original independent reports. Follow [Build’s retained closeout
procedure](../../.pi/skills/build/SKILL.md#continue-a-retained-land-closeout) and pass only the outstanding effects
to Land with the same checkout, branch, base and repair counts. Land preflight and worker admission recheck the
candidate and publication; if they changed, reconcile the specific effect before dispatching again.

To revise an open PR, locate the original run and verify the PR URL, branch, published head and pending edits.
The TASK-only Build command displays verified status in the current session without reserving the Build or
writing to its history. An open status viewer does not hold a revision. In a Pi terminal that supports session
switching, `/skill:build TASK-NNNNN --revise <request>` claims the verified run for writing, reopens it from
another session if needed and delivers the request there after rechecking the evidence. An actual competing
writer holds the revision, not status or unrelated work.
For an ordinary request, the coordinator interprets the intent and selects `fight_build_revise` only for a
clear edit to the exact PR. See [open-PR revision](../../.pi/skills/build/SKILL.md#revise-an-open-pr)
for read-only requests, existing limits and the local checkout decision. Pi does not infer authority from
words in the edit. If the original checkout is retired,
Build compares the live PR with the exact `origin` branch and restores that branch at the published head in
one isolated checkout. The original session records the replacement before Git allocation. A repeat revision
request reuses it after checking registration, ownership and the exact candidate. On the verified clean
published head, request fresh Engineer without a repair debit. If the last Engineer settled there without a commit,
inspect the staged, unstaged, deleted and untracked files. Continue from them only when the operator confirms
that they belong to the revision. Older outcomes lack file fingerprints; do not guess ownership. Pi checks the
confirmed content again before dispatch and admission and never moves or discards files.

Pi rechecks the matching run evidence and exact PR before dispatch and before binding the worker. If the PR
changed, reconcile its current state before retrying an attempt that never bound. Do not replay Land or start a
replacement Build. Review and applicable QA assess the revised commit independently; verify hosted checks against
the exact revised head of that PR.
All **open-PR** revision stages stay on the original branch. Before admitting a revised Review or QA owner, Build retains
any existing canonical report bytes as `prior-report.md` in the new attempt and records their digest and source
in `priorReport`. Where the old run observed a report digest, the bytes must match it. If the bytes are missing
or conflict with that observation, the coordinator must recover the original evidence before replacement. Copies
are historical evidence, not verdicts for the revised commit.

If the original Land receipt predates publication evidence, Pi verifies the settled attempt and matches the
registered checkout and branch to a single open, same-repository PR for the TASK. Its exact head must descend
from Land's input, and the base must match any recorded base. Pi cannot tell from the old receipt what Land
published. Recovery can show the verified PR head and changes since Land's input. The coordinator can inspect
the full diff if the summary is insufficient.
This does not accept the changes or start a revision. Pending edits are not publication evidence. Resolve
conflicting history, a changed PR or uncertain execution before repeating the affected operation. See the
[publication and recovery flow](docs/pi-build-publication/README.md). Preserve the lock of any live writer.

For a retired checkout and a **merged PR**, Build ties the hosted repository, base, PR head and merge commit
back to the original Land receipt. With no saved publication, it checks the administrative commits in order
from Land's input. The status and PR link may have been recorded separately. If that history is ambiguous,
Build holds rather than treating the later merged head as Land's closeout. It fetches `origin/develop` under
the task lock and verifies that the merge is included and that
its revised, runnable TASK record is still current. Before saving a replacement, Build checks the original
branch locally and at live `origin`. Either ref may be absent or at the proved Land closeout or exact merged
PR head. Build leaves both refs untouched. A local registration in another worktree, a different head, or an
unverified remote stops recovery. Build names the remote ref or any competing open PR it finds; preserve
that work and reconcile the original branch before retrying the same Build. A TASK still marked done stays
closed. If you use `--revise` for a verified merged PR, Pi gives the TASK-only command instead of asking
you to recover an open PR. An unrelated or unverified merge, a closed-unmerged PR, no approved revision,
or conflicting targets do not start work.

Pi keeps the owning session and writes one replacement checkpoint before creating the Git worktree. If Pi
asks what to do with a missing working directory, choose **Continue** in the invoking repository; forking
loses custody of the original intake. An old `--checkout` records where the original Build ran, not a limit on
an approved replacement. If a path is named for the replacement, it must match the verified target. The
checkpoint binds the revised TASK, current base and replacement branch. Re-entry checks the saved preparation
and reuses it instead of creating another checkout.
If the first replacement Engineer settles without binding, fix the named conflict and run the TASK-only
command again. Pi checks the original dispatch, receipt, and current proof before starting a fresh attempt.
If a later bound, non-repair Engineer errors during publication preparation, Pi can retain the last verified
implementation when the local subject is unchanged and the live ref and draft reconcile. A failed lookup,
conflicting effect or unsettled worker is not proof that an operation can be replayed.
Preparation checks the original Land receipt and matches the prepared start to that exact Build run, not
a settled Sync for the same TASK. Every replacement stage preflight and SDK admission rechecks that evidence,
the lock, exact merged PR, absence of a competing open PR, upstream TASK revision and replacement target.
It repeats the live original-branch check and compares local `origin/develop` to the live remote. A stale
tracking ref holds until refreshed and reconciled. A verified base advance with the same TASK is not an upstream revision. Work's evidence and
Land's authorized closeout on the replacement branch do not supersede upstream approval. A closed or changed upstream record holds the next dispatch without discarding
saved work. A conflicting recorded open-PR subject also holds, even if the original checkout is gone.
Keep the merged PR and its acceptance as history. Use unchanged repair accounting and role pins, fresh
Engineer and independent Review, applicable QA, and one new PR to `develop` through Land. Follow the
[Build skill](../../.pi/skills/build/SKILL.md#bound-one-delivery) for operator restrictions and delivery scope.

If an older host recorded an uncertain Land attempt after verified cleanup, inspect the original worker and
canonical ledger first. Confirm the exact PR and remote head, the completed cleanup and the absence of
outstanding commands or task consumers. Once the original Pi process has exited, its in-process SDK worker
cannot resume. Record the original attempt, host exit and verified effects in the existing ledger. Start a
fresh native coordinator from the canonical checkout and select Sync for the same TASK and PR. Keep the
original outcome, role pins, repair usage and independent reports. A fresh session by itself does not
establish that the previous worker stopped. If ownership, exit or effects are uncertain, keep the hold.

Reader closure remains passive; upstream runtime shutdown/reload can abort/dispose workers.

### Opt-in Build Engineer

This anchor preserves existing links to TASK-00560's historical Engineer-only qualification. Its accepted real
journey and original receipts remain in [TASK-00560](../../planning/tasks/00560-TASK.md). The current copied source
uses the all-role default above; do not pass its removed Engineer-only flag/tool to the new package. Earlier
0.22.1/source `fc089c4b7ab0f1185453b2e53027997c1f637e38`, Pi 1.4.0 and Herdr 0.9.5 are historical observation receipts.
The original 0.23.0/Pi 1.5.0 missing-hook probe remains evidence in TASK-00560, not a current API limitation or
version gate. John approved the bundled component on 2026-11-04; its supported local setup/root hooks are in
[the engine RPC contract](vendor/pi-subagents/docs/rpc.md). No external fork or upstream publication is required.

### Build Engineer prerequisite — TASK-00560 held

Historical locator for TASK-00560's 2026-11-03 missing-capability evidence: read the
[original hold at revision 03241436](https://github.com/johnnickell/fight-agent-os/blob/0324143618496c3cf26bdd3e315243a47934dbc9/harness/pi/SUBAGENTS.md#build-engineer-prerequisite--task-00560-held).
The later bundled hooks and accepted Engineer journey superseded that hold. Its old setup instructions are
not current commands; use the all-role default above for this candidate. This reference does not clear
TASK-00561's remaining final-assessment or actual-delivery requirements.

## Supported observation boundary

The passive bridge resolves actual manager records with exact native-root custody, stable record/session objects,
registered worktrees and no nested/workflow ownership. Foreign/rootless/replaced records remain refused. Event/tool
input is only a lookup candidate. Foreground resume, which has no upstream started event, waits for an actual
record run transition; its display attempt is fresh without executing/recreating the SDK session.

At most eight records are sampled once a second. The activity history shows finalized assistant messages and
provider-supplied reasoning summaries when Pi exposes them for OpenAI Responses or Codex. Tool events and idle
heartbeats stay out of the output history. Raw reasoning, tool arguments, tool results and transcript files stay
outside the observation bridge. The reader recovers early and final output from the live session. Transport
coalescing preserves recent output and terminal state. Slow legitimate session initialization produces a
finite delayed diagnostic while retaining only that same owned record; five seconds is not an execution deadline.
Record replacement, actual terminal absence or shutdown still detaches it. Execution owns cancellation/deadlines.

AGENTS automatically follows a newer already-terminal SDK stage even when it completed between polls. A genuine
explicit history choice or pin stays selected. Preferences preserve automatic-versus-explicit intent through
reader recreation; recreating a companion must not silently pin an automatically followed completed stage.
Selection changes reset frozen output and carry only verified existing worktree/log context. Lost custody removes
log authority. Native daemon exit/disconnect becomes unavailable; it never replaces or replays a worker.

Existing eight-child history retirement preserves selected/pinned terminal entries, active SDK work and connected
process monitors. Capacity refusal detaches display only. SDK outcomes remain distinct from real process exits.
Closing/reopening readers is passive; reopening after native runtime reload requires new context/custody.
No pane output enters the model, and missing display cannot establish execution success.

## Owning qualification and retirement inventory

Run with new canonical task-private evidence and an explicit private copied package:

```sh
node --test harness/pi/tests/build-stages.test.mjs harness/pi/tests/subagents.test.mjs harness/pi/tests/registered-children.test.mjs
# Historical, single-reviewer SDK fixture; use a copied pre-pair package.
node harness/pi/tests/native/build-stages.mjs "$PI_SDK_MODULES" "$stage_evidence" "$older_harness"
FIGHT_QUALIFICATION_HARNESS="$installed_harness" node harness/pi/tests/native/module-loading.mjs "$PI_SDK_MODULES" "$loading_evidence"
```

The historical copied SDK probe includes same-PR publication, a conflicting integration, and recovery after
lost push acknowledgement against a disposable remote. It does not drive the current Review pair. Follow
[TASK-00781's verification scenarios](../../planning/tasks/00781-TASK.md#verification-and-evidence) for that boundary.

For changes to the legacy process monitor's startup or early cancellation, run
`node harness/pi/tests/native/stage-shutdown.mjs` with Node and 64-bit PHP 8.2+ CLI (`pcntl` and `posix`) on
`PATH`. It checks missing Pi, a missing interpreter, a genuine exit 127 from an inert executable, and
cancellation before Pi can execute. It starts no Pi session or provider turn. The routine Harness pass does
not replace this diagnostic or the other historical process, portable startup and installed observation checks
recorded in [TASK-00617](../../planning/tasks/00617-TASK.md).

The module-loading probe leaves private/project subagent settings absent and checks the emitted defaults against
those shipped in the copied package; no settings pre-seeding may hide missing composition injection. The wrapper
is the engine's one registration, not an additional Fight registration. The all-role probe exercises actual
copied engine/SDK/Fight initialization and seven fresh controlled role/repair
sessions, a normal model/tool pipeline, canonical negative/incomplete fixture reports, per-role pins, unbound
siblings, provider errors, timeout and reload holds. It never writes real TASK acceptance or performs publication.
Controlled launcher fixtures are **not** genuine operator selection, real provider Work, independent Review/QA,
Herdr capture or the required all-role delivery journey. Record source/install/model identity and limitations.
Use real native/installed interaction and inspected comparable captures for applicable changed boundaries, then
normal `./bin/build` and independent Review/applicable QA. Bootstrap native captures retain their original subject;
changed final defaults/admission need final-source qualification. Missing evidence leaves TASK-00561 incomplete.

| Path | Actual current caller / retirement decision |
|---|---|
| `src/build-stages-extension.ts`, `src/build/{stages,authority,history}.mjs` | Manifest and sole fresh Build default; one engine, no scheduling/acceptance replacement |
| Former Engineer-only extension/module and two native probes | Replaced by qualified copied all-role source/probe; removed, without compatibility wrappers |
| Bootstrap flag, `stageRoutes`, `selectStageRoute` / `stageRouteSelected`, `selected` dispatch option and opt-in checks/docs | Superseded Build-only selector removed; default/unbound/subordinate/capability checks replace it |
| Former provider process launcher and its inventory probe | Removed after Sync adopted the shared SDK route. |
| `src/observation/run-stage.php`, `stage-observation.php`, `stage-discovery.php`, process-birth/custodian/stage-presentation and owning checks | Existing process custody and native qualification; role/alias fixtures retain shared vocabulary contracts |
| `session-file-birth.php` and native session custody | Shared native parent/session-file witness, not process-only launch code |
| Native custody/observer and `workspace/registered-children.mjs`, Herdr activity/logs | Shared passive path for both routes, not replaced launchers |

No release-version dispatch is added: the release protocol explicitly uses independent standalone sessions when
its version-owned dispatcher is unavailable. The TASK-only tool cannot supply release authority. Prior explicit-socket
JavaScript readers were retired by TASK-00554; its historical 657/657 observation run and later recovery/repair
receipts remain with that TASK, not fresh all-role qualification. Final complete-implementation assessment and
actual same-TASK delivery remain separate obligations. Ordinary installation/adoption is always explicit;
retaining shared custody does not retain a permanent Build process alternative.
