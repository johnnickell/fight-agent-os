# Bundled subagents in Pi

## Component and current qualification

`vendor/pi-subagents/` is the one Fight-maintained MIT-licensed upstream engine, not a submodule, separate
installation, second scheduler or alternate session engine. Its [README](vendor/pi-subagents/README.md) records
upstream 0.23.1/base `50460b5df6934c4237983a504808a04ee0f8a0a0`, attribution and maintained hooks. Fight owns
workflow policy; the engine owns SDK execution and the live Pi view. Automatic worktree management, scheduling,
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
   than assuming a package name proves provenance.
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

Start `pi` in the operator-selected registered checkout:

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
stage. Use the canonical roles below and owning skills `work`, `review`, `qa` and `land`, respectively.
A fresh Review runs separate Standards and Spec workers concurrently; the other roles use one worker.
Keep earlier assessor reasoning out of the ordinary shared request; use the exact comparison subject and evidence.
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
  For a repair, include `- Repair findings: reviewer:SP-01, qa:QA-02` with the actual IDs from the current
  bound reports' opening confirmed defects lists, not IDs inferred from report prose. An older report with
  prose-only markers needs independent reconfirmation, not a rewrite or free fix. Other stages carry unchanged
  usage and `repair: false`. If a current report has confirmed defects, the entire free `request.md` must be
  one `- Independent work: …` line. Do not include instructions to fix those defects; keep shared context in
  the existing `context.md`.

Copy the original `request.md` unchanged when retrying a proven Engineer repair no-start. The coordinator
never enters an operator repair-limit command on their behalf.

Once the worker has settled, the operator can type “Add three repairs,” “Set the total to seven,” or
“Give it three more repairs and continue” in Pi. Additive requests raise the approved total, not the used count.
If the current session does not identify one Build, include its TASK ID: “Add three repairs for TASK-12345.”
Pi can reopen the owning session from the same repository without starting a new Build. Questions, quoted or
model-generated suggestions, and “continue” alone do not authorize an increase.

If a confirmed defect still needs a repair at exhaustion, use the exact commands Pi recommends. For example,
if a Build for TASK-12345 has 8 used and 8 approved:

1. In its owning Pi session, enter `/fight-repair-limit TASK-12345 9`. This sets the **total**, not the amount
   to add, and starts no worker. Use a higher valid total instead if you want more than one repair.
2. Confirm 8 used, 9 approved and 1 available. Then enter `/skill:build TASK-12345` to resume the original
   Build. Only normal admission can spend a repair.

Both input paths require a larger whole-number total that Pi can store exactly. They check the registered
checkout and latest settled attempt before saving approval; the commit and any recorded branch must match.
With older entries that record only the commit, the approval pins the current branch. Adding “and continue”
to a direct request goes through normal Build admission using the saved counts.

A replay does not add the same amount again or repeat a dispatch. If the replay leaves zero available, use the
exact total command and separate resume step above instead of rewording the request. If capacity remains,
resume without another approval. Approval stays in the original saved Build, not a replacement or a fork.
Do not infer counts from stale Markdown. If the count is unknown, do not suggest a total or charge a repair.
Evidence work, Review, QA and Land can still proceed when otherwise eligible. A rejected preflight starts no worker.

If an older Engineer attempt did not record its output commit and the checkout no longer matches its input,
Pi defers approval. If the original terminal is closed, reopen the same Build by TASK ID; Pi admits
only the Review retry on the verified Build branch. Run ordinary independent Review of the current candidate with
the last settled stage’s `repairLimit`, unchanged `repairsUsed`, and `repair: false`. If Review fails before
binding to the candidate, no increase is recorded: retry Review on the Build branch at the same total and usage.
Once Review binds and settles on the current candidate, request the increase again. An earlier increase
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
focused reassessment under the [finding standard](../../docs/engineering/REVIEW.md#findings-and-verdict), set
`reviewRetry: { pass, findings }` with the originating pass, finding IDs and concrete objection. Keep the common
request free of either worker's reasoning. Pi gives only that pass its own prior assessment and the challenge.
Keep `repair: false` and unchanged usage, including at the limit. Read the current canonical report and its
finding dispositions before repair, QA or Land. Older canonical bytes are preserved but do not substitute for
a missing current result.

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
scope commit, an [approved in-scope commit](#adopt-a-commit-in-the-original-build), or the legacy Review-only path above. Pi shows used, approved and available repairs independently
of whether publication can be verified. Recovery spends none and preserves the original history, findings,
role pins and approvals. Read the original ledger and current reports before choosing the next step. A TASK
without Build evidence starts normally; a known run missing preparation facts does not.

For a committed TASK scope change before Land, record the operator’s actual decision in the **original**
`ledger.md` after checking the full diff. Do not record a decision based only on the changed TASK, a commit
message, or a quoted example. Use one physical line beginning `- Scope decision: ` followed by a JSON object
with `from` (full prior candidate), `head` (full scope commit), `decision` (the exact operator words), and
`edits` (ordered `{ "before": "…", "after": "…" }` replacements). Preserve paragraphs, blank lines and
bullets by encoding the original line breaks as `\n` (LF) or `\r\n` (CRLF) inside the JSON strings. Other
control characters are not allowed in `decision`. Each `before` must be a non-empty, unique passage in the
TASK body at that step; `after` can be empty. Record only
passages explained by the decision, not a blanket replacement of the file. Keep the original preparation
facts and all prior evidence unchanged.

Use the TASK-only Build command from the repository. Pi checks the saved run and its lock, original branch,
clean checkout, direct parent, exact record path, unchanged frontmatter and exact resulting TASK text. It
appends the verified adoption once to the original Pi history without a new approval or repair debit. If no
implementation remains, send the adopted commit straight to fresh independent Review. Otherwise send only
remaining work to Engineer. Prior report bytes are retained before replacement; the coordinator must still
read actual current verdicts before advancing. Source edits and publication or cleanup uncertainty do not go
through this path. For invalid JSON, check the flagged ledger line. For invalid fields or passages, compare
what Pi names with the original approval and the exact TASK diff. Warnings do not quote approval text or
TASK passages. Reconcile from original evidence; do not rewrite receipts or start a new Build.

Pi checks adopted scope before dispatch and again before binding the SDK worker. A branch or HEAD mismatch
at that binding check is a scope refusal, not a new candidate. When a settled refusal proves the worker never
bound, preserve the attempt and its reservation. Verify the failed prerequisite, including the exact original
branch and HEAD in the clean checkout, before retrying. Keep the same role, `repair` flag, usage and approved
total, even at the limit.
For first Land, these checks stay in place across successive proven non-starts, even if the refusal reason changes.
Pi checks the earlier Land history and outcome files as well as the latest prerequisite. A later Engineer candidate
must still descend from the adopted scope commit and have fresh independent acceptance. If a prior Land start
cannot be ruled out, reconcile publication and cleanup instead of using the scope retry.

#### Adopt a commit in the original Build

Use this path for a clean direct child of a known, settled Engineer output before Land, when the current
interactive operator request approves the entire change without amending TASK scope. Follow the
[Build decision procedure](../../.pi/skills/build/references/exceptions.md#adopt-an-approved-commit-without-changing-task-scope)
and call `fight_build_adopt_candidate` in the original saved session. Pi records both commits, the operator’s
words and the reason once in native session history. The tool does not write Git, change the ledger, open a
worker, change repairs or grant delivery authority.

If you restart before dispatch, use `/skill:build TASK-NNNNN` to recover the recorded commit. Repeating the
request does not create another adoption or redo a settled stage. Fresh Review binds both workers to the
adopted commit and retains the earlier report before replacing it. Keep the original Engineer output, role
pins, findings, limits and accounting. Keep earlier [local verification decisions](#local-verification-decisions)
as history. Before dispatch, check their applicability to the adopted commit. Use normal selection unless
an applicable decision has been recorded for that exact HEAD. Read current verdicts and obtain applicable QA
before Land.

On a refusal, preserve the checkout and history. Compare the named paths with the complete approved diff;
for a branch, ancestry or HEAD mismatch, inspect the actual revisions without resetting them. Preserve
pending edits and let an unsettled worker or admission hold reach its own verified outcome. Do not use
adoption to clear a hold, retry a different subject or finish a prior Land attempt.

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

#### Continue a refused stage

In an active Build, after the owner corrects an extension, report identity or backup hold, use
`fight_build_continue_stage` with the TASK ID and the original refusal's absolute attempt path.
Use the same tool on ordinary `/skill:build TASK-NNNNN` resume. Do not ask the operator to enter another
command, select a mode or approve the assignment again. Check the current request and limits first;
continuation does not authorize new work. Do not create a replacement request or edit the original one.

Pi verifies the exact no-start, live candidate and failed prerequisite, then runs the original assignment once
through normal SDK admission. The new receipt links the refusal and the proof checked before dispatch.
An unchanged prerequisite or a restart claim on its own starts nothing. Relay only the specific hold and
its owner: the Pi operator for extension loading, the original independent owner for report identity, or the
Build coordinator for backup storage. Do not restore someone else's verdict. Keep separately authorized
work moving under its own rules. If the continuation itself is refused, stop that retry and reconcile the new
hold. An active worker, uncertain start, partial effects or changed candidate requires reconciliation, not replay.
Older receipts without the original dispatch inputs still use the existing verified fresh-attempt procedure.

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
readiness, cleanup, replacement intake, or assessor report rules. A failed Work lookup before dispatch need
not leave an attempt. Independent local Review or QA can still use a verified retained draft when the checkout
and live Git ref match. For a reopened TASK, Pi checks the recorded merged predecessor, upstream approval,
settled history and live Git refs. Before the first draft, local evidence work can proceed on the clean settled
candidate if there is no replacement ref and no Work attempt that could have supplied the publication. Hosted
work still requires a live lookup. An unreadable forge result is not proof that a PR is absent, current or ready.
Conflicting evidence, unresolved writes or an uncertain start still need reconciliation.
See the [active retained-draft flow and source trace](build-admission-recovery/README.md).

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
Verified readiness does not prove retirement, even if the original checkout is gone. Resume the original
Build by TASK ID. If retirement is pending, continue only the remaining eligible work from the safe checkout.
Follow [Automatic cleanup continuation](https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/LANDING.md#automatic-cleanup-continuation),
preferably in `docs/engineering/LANDING.md` in the checkout that supplied the installed package.
If retirement is verified complete, Build reports status without selecting a checkout or starting a stage.
Neither route recreates retired source or repeats publication. Reconcile conflicting evidence before writes.

When a bound Land attempt settled on a retained checkout without verified publication, resume the original Build
by TASK ID. Its local output is separate from publishing or accepting it. Pi checks matched receipts and Git
ancestry; for older `stage-publication-unverified` outcomes it uses the exact local closeout OID in the original
canonical `land.md` and the repository in the original context. Do not amend SDK outcomes or reset the run. If an
old handoff is unclear, trace its evidence and native Git history before recording the verified OID in that same
handoff. Do not substitute the current HEAD or an open-PR lookup for that proof.

Pi checks the exact origin refs and branch PR history, not just the current open list. A forge outage holds
publication and delivery cleanup. Independent local Review remains available when settled history, the exact
clean retained checkout and the live Git ref still match. Saved publication is not proof of current PR state.
For unfinished publication, follow [Continue a retained Land closeout](https://github.com/johnnickell/fight-agent-os/blob/develop/.pi/skills/build/SKILL.md#continue-a-retained-land-closeout),
preferably in `.pi/skills/build/SKILL.md` in the checkout that supplied the package. Pass only outstanding effects
to Land. If evidence changed, reconcile the specific effect before dispatching again.

To revise an open PR, locate the original run and verify the PR URL, branch, published head and pending edits.
For read-only status, ask for status rather than resuming Build. An open status viewer does not hold a revision.
In a Pi terminal that supports session
switching, `/skill:build TASK-NNNNN --revise <request>` claims the verified run for writing, reopens it from
another session if needed and delivers the request there after rechecking the evidence. An actual competing
writer holds the revision, not status or unrelated work.
For an ordinary request, the coordinator interprets the intent and selects `fight_build_revise` only for a
clear edit to the exact PR. See [open-PR revision](https://github.com/johnnickell/fight-agent-os/blob/257085d269bb23b654524b4b2c23bc6c174ed18c/.pi/skills/build/references/exceptions.md#revise-an-open-pr),
preferably in `.pi/skills/build/references/exceptions.md` in the checkout that supplied the package,
for read-only requests, existing limits and the local checkout decision. Pi does not infer authority from
words in the edit. If the original checkout is retired,
Build compares the live PR with the exact `origin` branch and restores that branch at the published head in
one isolated checkout. The original session records the replacement before Git allocation. A repeat revision
request reuses it after checking registration, ownership and the exact candidate. On the verified clean
published head, request fresh Engineer without a repair debit. If the last Engineer settled there without a commit,
inspect the staged, unstaged, deleted and untracked files. Continue from them only when the operator confirms
that they belong to the revision. Older outcomes lack file fingerprints; do not guess ownership. Pi checks the
confirmed content again before dispatch and admission and never moves or discards files.

Pi rechecks the matching run evidence before dispatch and before binding the worker. Initial restoration and
hosted work need a live read of the exact ready PR. After revised Work has settled, Build may resume and admit
independent local assessment during a PR lookup outage if the original publication, clean revised candidate
and live Git destination and ref still match. This applies to retained and restored checkouts. Work does not
need to leave a refusal receipt. Hosted evidence remains pending. Reconcile changed or uncertain effects rather than treating them
as an outage.
Do not replay Land or start a replacement Build. Review and applicable QA assess the revised commit independently;
verify hosted checks against the exact revised head of that PR.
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
a settled Sync for the same TASK. Before dispatch and SDK admission, Pi rechecks that evidence, the lock,
the upstream TASK revision and the replacement target. It checks the live original branch and compares local
`origin/develop` to the live remote. Setup and hosted work also need live PR checks, including the absence of a
competing open PR. Before replacement Land, independent local assessment can continue on a verified retained
draft if either PR lookup is unavailable: the saved merge and draft binding, clean checkout and live Git refs
must still match. A conflicting or invalid live result holds the action; an unavailable read is not hosted proof.
A stale tracking ref holds until refreshed and reconciled. A verified base advance with the same TASK is not an
upstream revision. Work's evidence and Land's closeout do not supersede upstream approval. A closed or changed
upstream record holds dispatch without discarding saved work.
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

The bundled [fleet list](vendor/pi-subagents/src/ui/fleet-list.ts) and
[conversation viewer](vendor/pi-subagents/src/ui/conversation-viewer.ts) display the live SDK sessions in Pi.
[Follow a subagent](README.md#follow-a-subagent-in-pi) with the keyboard. Viewing and closing do not change
execution or acceptance. The list does not use external panes, observation sockets or a log tail. Build and
Sync keep their stage-owner checks and private evidence independently of what is open in the terminal.

## Owning qualification and retirement inventory

Run with new task-private evidence and a copied package:

```sh
node --test harness/pi/tests/build-stages.test.mjs
# Historical, single-reviewer SDK fixture; use a copied pre-pair package.
node harness/pi/tests/native/build-stages.mjs "$PI_SDK_MODULES" "$stage_evidence" "$older_harness"
FIGHT_QUALIFICATION_HARNESS="$installed_harness" node harness/pi/tests/native/module-loading.mjs "$PI_SDK_MODULES" "$loading_evidence"
```

The historical SDK probe covers private role sessions, publication to a disposable remote and recovery after
lost push acknowledgement. It does not drive the current Review pair; see
[TASK-00781](../../planning/tasks/00781-TASK.md#verification-and-evidence) for that boundary. The
module-loading probe checks shipped defaults without pre-seeding settings. Neither probe is interactive
terminal evidence, a live provider run or independent acceptance.

[TASK-00792](../../planning/tasks/00792-TASK.md) retires the separate workspace launcher, companion panes,
passive observation transport and the process monitor left behind after Sync adopted the SDK route.
Historical verification remains in its original TASK records. The shared SDK engine, role vocabulary and
independent evidence rules remain in effect; no release-version dispatcher or execution fallback was added.
