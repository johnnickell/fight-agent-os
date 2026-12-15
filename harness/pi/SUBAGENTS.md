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
Build requires default-mode authority for the TASK and a verified checkout. A bound path must match exactly.
The engine must support trusted stage startup. SDK subordinates cannot dispatch stages.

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

The **operator** must genuinely select `/skill:build TASK-NNNNN` with the actual TASK. Inspect
`fight_workflow_status` for Build/coordination, the same TASK and default mode. Fresh Agent OS Build selects a registered isolated checkout by
default; a null checkout on another target delegates isolated checkout resolution to Build. Package/tool
availability does not select Build authority. An Engineer, profile, RPC prompt or programmatic
interactive-input fixture cannot promote itself. No automatic active-host `/reload`, user-input synthesis or
shared installation update is allowed. If this session cannot express that genuine selection, commit the
work incomplete and return this precise preparation/continuation to its owning Build.

Before continuing an earlier journey, reconcile its original worker liveness and remote/local effects; a fresh
host is not proof that old effects stopped. Carry the original authorization, reports, pinned identities, single
Compose locator and repair usage forward. The human's fresh Build selection must preserve the existing delivery
scope; it does not authorize another TASK, merge, release or deployment.

### Dispatch one stage

Build prepares and reads back a fresh canonical `.runs/build/<TASK-ID>/<run>/<attempt>/request.md` under its
[owning request rules](../../.pi/skills/build/SKILL.md). Every request names absolute target/skill/context/evidence
paths, exact candidate, permitted effects, pinned model and existing runtime. Review/QA never inherit Engineer
conversation. Land receives current independent acceptance and the original invocation's exact publication or
cleanup-only scope. Advice-only helpers are not substitutions for these fresh owners.

Call `fight_build_stage` with:

- `task`; canonical `role: engineer|reviewer|qa|land`; exact canonical registered `checkout`; current full `head`;
  fresh absolute `attempt` containing `request.md`;
- target canonical evidence `base`, current exact `branch`, absolute target `record` and task-owned Build `context`;
- for first GitHub-backed Build Land, `publicationBase`: the intended PR base branch resolved from the target's
  delivery rules, not from the PR lookup. The branch must exist locally; a revision uses the original PR binding;
- exact original per-role `provider`, `model`, `thinking`; finite `timeout` seconds, at most 21600;
- `repairLimit` and `repairsUsed` from Pi's verified Build counts when shown, otherwise from the existing ledger
  and verified recovery evidence. Only an Engineer repair sets `repair: true` and increments usage. Initial Work,
  assessors and Land carry unchanged usage and `repair: false`.

Once the worker has settled, the operator can enter `/fight-repair-limit TASK-NNNNN TOTAL` in the owning
Pi Build session. If it is closed, open Pi in the same repository and enter `/skill:build TASK-NNNNN` first.
Enter a whole number larger than the current approved total
that Pi can store exactly. The starting maximum of ten does not cap operator-approved extensions. The command
checks the registered checkout against the latest settled attempt before recording approval. The commit and any
recorded branch must match. Older entries without a branch can still qualify on the recorded commit; the approval
then pins the current branch. The command shows the used, approved and available counts and starts no worker.
Enter `continue` in the same terminal. Pi gives the coordinator verified counts from the saved session even if
Markdown still shows the old total. If Pi reports a repair hold, reconcile the owning run and candidate rather
than using a Markdown total or chat claim. The next eligible stage carries the amended total for the same
candidate and context. The approval belongs to the original saved Build session, not another run or a fork.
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
base/checkout, exact branch/head/context/record, actual Build authority and the engine's real
`beforeSessionStart`/`boundRootSession` capabilities. The actual SessionManager owns initialized workflow authority;
SDK siblings cannot borrow it or a native parent's launcher environment. Concurrent sessions never mutate shared `process.env`
to impersonate role authority.

The tool claims `dispatch.lock` before calling the one upstream manager. Its awaited setup runs after factories
but before extension binding, `session_start` and prompting. It verifies actual fresh session/root/checkout,
model/thinking, task-private storage, loaded Fight extensions and inherited native governing instructions, then
binds the actual role/skill/TASK/checkout/attempt/effects. Workflow initializes that role and verifies it at input
before a provider request. An unbound SDK child stays Reviewer regardless of transcript, profile or prompt.

### Outcomes, reports and recovery

The tool returns `sdk-outcome.json` identity/lifecycle metadata, not worker dialogue. It consumes its own engine
completion notification. `acceptance` is always false. Role pins and the shared repair usage persist in Build's
existing session checkpoints; changed pins/target, allowance reset or unresolved prior execution refuse dispatch.
From a new interactive Pi terminal in the same repository, `/skill:build TASK-NNNNN` finds the task’s run
through the native intake or saved SDK outcomes and reopens the original Pi session. This explicit selection
can restore Build after an inspection such as `/skill:ask` without changing the original scope. A fork, trusted
launcher or conflicting assignment cannot use this route to acquire Build authority.

If Pi reserved a single run and paused on a prerequisite before preparing it, use the same TASK-only
command. Pi checks the original session, intake and untouched directory. Shell history alone does not
prevent continuing in the original scope. Check for existing TASK work before creating anything. Keep
the selected checkout or follow the project's isolated checkout rules if none was selected. Partial
preparation, conflicting assignments or missing evidence require reconciliation.

If the coordinator stopped before choosing a checkout in a consumer project, the original Pi session may
still name one with `/skill:build TASK-NNNNN --checkout /absolute/registered/checkout`. Pi verifies that the
original selection was unbound, that the reservation directory is empty and unchanged since creation and
that the session shows no tool that could have started preparation. Finish initial preparation under the
same reservation with the original scope and allowance. Missing history, prior preparation or an existing
binding prevents this first selection. Never remove evidence to make a run look empty.

After unscoped Writing or Land in the owning session, the ordinary TASK-only command can offer to return
to a settled Build. Check the TASK, checkout and repair totals before confirming. Pi rechecks the original
evidence and clean candidate after confirmation. Declining leaves the assignment unchanged. A different
TASK, changed checkout, unsettled worker or publication cannot use this confirmation.

A prepared run without SDK outcomes needs its saved intake, context and the original [prepared start facts](../../.pi/skills/build/SKILL.md#bound-one-delivery)
in `ledger.md`. Pi checks those facts against Git on recovery and against the first stage request before
launching a worker. For a run with outcomes, Pi checks that the receipts and session history agree and the
recorded candidate matches the registered checkout, except for the legacy Review-only path above. Pi shows
used, approved and available repairs. Recovery spends none and preserves the original history, findings,
role pins and approvals. Read the original ledger and current reports before choosing the next step. A TASK
without Build evidence starts normally; a known run missing preparation facts does not.

Native Build claims the shared task `active` directory before switching or starting. If another terminal owns
it, use that terminal. After a crash or an older/manual lock, verify the reported owner and exact SDK attempt
are stopped, reconcile uncertain effects, and clear only the confirmed stale lock. A missing Pi session, changed
checkout, conflicting evidence or multiple runs holds the Build; recover that original evidence instead of
starting over. No session path or checkout argument is needed for a uniquely identified, settled Build.

Review/QA report locations derive from the resolved **canonical base**, not model-selected output paths. Only
actual independent owners write them under their owning skills. `reportObservation` records path/digest, changed
bytes, bound session and assigned candidate. This is **not** a parsed verdict, proof of writer identity against
hostile local code, or proof that the report covers that candidate. Build must read the report and verify full
TASK/branch/base/head/status, independence, Spec/Standards, scenarios, findings and limits. Missing, unchanged,
wrong-candidate, REVISE, FAIL or INCOMPLETE reports do not advance; no older PASS overrides newer failure. SDK
completed/steered/error labels, process exits and pane state never supply acceptance. Native tools are trusted-local
responsibilities, not filesystem/OS isolation.

Timeout, caller cancellation, settings change and parent shutdown/reload request cancellation and allow ten
seconds for the original promise **and** actual streaming session to settle. Monotonic grace measurement avoids
wall-clock jumps. Missing/replaced records, unsettled execution or possibly-started exceptions remain uncertain;
old terminal status alone is not quiescence. Reload restores the unresolved-attempt hold. Inspect the original
execution, reports, Git/remote PR and cleanup effects before any replacement; do not replay publication or
switch execution routes to recover output. There is no automatic reconciliation/acceptance command or alternate scheduler.

When a Build stage was refused because extensions, the prior report or its backup could not be verified, resume with
`/skill:build TASK-NNNNN`. Pi matches the original refusal to the saved run and candidate before checking the
failed prerequisite. The Pi operator owns extension loading: the current process must load the required Fight
extensions for that role without errors. Use [safe-boundary adoption](WORKFLOW.md#safe-boundary-adoption) if
needed. For a prior report, its original independent owner must reconcile the original bytes and their
candidate and session identity; the coordinator must not rewrite a verdict. For a report backup failure, the
owning Build Pi operator must reconcile the exact attempt's storage, not ask the report owner to rewrite it.
Pi checks that an occupied backup path is now free, or that a later failed backup now matches the saved report
digest. Preserve existing evidence. A restart, repeated approval or second dispatch request proves nothing by
itself. Pi holds without dispatch while proof is missing. Once
verified, use a fresh attempt at the same stage and candidate under normal admission, with the original repair
flag and no extra debit. Do not replay an attempt that might have started; reconcile it with the owning Pi session.
See the [recovery flow and source trace](build-admission-recovery/README.md).

A completed Build Land records the same-repository open GitHub PR URL, base branch, branch and published
head in the settled outcome. First Land checks the independently resolved base and any recorded or already
open PR before binding the child, then again at settlement. The head may equal Land's input or follow it.
If cleanup retired both the worktree and local branch, settlement matches the exact open PR head to the
local `origin` tracking ref left by publication and checks the commit's ancestry. No new ref or worktree
is created. On restart, the matching Pi history and SDK outcome carry the verified head. Build rechecks
local commit ancestry and the exact open PR; it does not need the deleted branch or the tracking ref to
survive. A retained local branch must still match and must not be registered to another worktree.
If the original checkout is gone and the PR is still open, Build reports the verified publication without
selecting a checkout or starting a stage. Partially removed source, a reattached branch or conflicting proof
holds. Reconcile the original evidence with its owner; do not recreate source or replay Land.

To revise the open PR, stay in the **owning Pi terminal** and enter
`/skill:build TASK-NNNNN --revise <request>`. Pi shows the PR URL, branch, published commit and pending edits.
Start with a clean checkout unless the last admitted Engineer revision settled on this published head
without a new commit. In that case, Pi can continue from pending edits you explicitly confirm as part of
the same revision. Inspect the staged and unstaged diffs, deletions and untracked files first. Older
attempts have no fingerprint, so Pi cannot establish who made those edits. Cancel if ownership is unclear.
Pi compares the files with the saved fingerprint when available and checks the confirmed contents again
after confirmation, before dispatch and before admission. A mismatch pauses the revision. Pi never moves
or discards files. TASK-only recovery cannot authorize pending edits.

If the original terminal has already exited, enter `/skill:build TASK-NNNNN` in an ordinary Pi terminal in the same
repository first. Then enter the revision request in the reopened session. If that copy of the Harness lacks
this support, follow the [one-time safe-boundary update](WORKFLOW.md#safe-boundary-adoption); do not update a
live run. Pi rechecks the publication and any prepared start before SDK dispatch and again before binding the
fresh Engineer. Recovery and the initial revision spend no repair. Do not replay Land or replace the Build.
If a changed PR stops the Engineer before binding, restore the exact publication proof and use TASK-only
recovery to check it. Then enter a fresh revision request in the owning terminal. This does not replay the
refused attempt or debit a repair. Review and applicable QA must assess the revised commit independently; verify hosted checks against the exact revised head of that PR.
All **open-PR** revision stages stay on the original branch. Before admitting a revised Review or QA owner, Build retains
any existing canonical report bytes as `prior-report.md` in the new attempt and records their digest and source
in `priorReport`. Where the old run observed a report digest, the bytes must match it. If the bytes are missing
or conflict with that observation, the coordinator must recover the original evidence before replacement. Copies
are historical evidence, not verdicts for the revised commit.

If the original Land receipt predates publication evidence, Pi verifies the settled attempt and matches the
registered checkout and branch to a single open, same-repository PR for the TASK. Its exact head must descend
from Land's input, and the base must match any recorded base. Pi cannot tell from the old receipt what Land
published. It shows the exact PR head and a short summary of the committed changes since Land's input and
asks the owner to confirm that starting point for new work. Inspect the full diff yourself if the summary
isn't enough. This does not accept the changes, and TASK-only recovery does not confirm or start a revision.
Pending edits are not publication evidence. If Pi reports conflicting history, a changed PR or uncertain
execution, reconcile that evidence with the original owner before retrying. See the
[publication and recovery flow](docs/pi-build-publication/README.md). If Pi
reports another active owner, use that terminal; do not remove its lock to retry.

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
loses custody of the original intake. If the original selection pinned its checkout, use the exact `--checkout`
command Pi displays to confirm the replacement. The checkpoint binds the revised TASK, current base and
replacement branch. Re-entry checks the saved preparation and reuses it instead of creating another checkout.
If the first replacement Engineer settles without binding, fix the named conflict and run the TASK-only
command again. Pi checks the original dispatch, receipt, and current proof before starting a fresh attempt.
At every replacement stage preflight and SDK admission, Pi checks the lock, original receipt, exact merged
PR, absence of a competing open PR on the original branch, upstream TASK revision and replacement target.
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
node harness/pi/tests/native/build-stages.mjs "$PI_SDK_MODULES" "$stage_evidence" "$installed_harness"
FIGHT_QUALIFICATION_HARNESS="$installed_harness" node harness/pi/tests/native/module-loading.mjs "$PI_SDK_MODULES" "$loading_evidence"
```

The copied SDK probe exercises same-PR publication, a conflicting integration, and recovery after a lost push acknowledgement against a disposable remote.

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
