# Behavioral QA and visual evidence

For a versioned release candidate, use [release acceptance](../../.pi/skills/release/references/acceptance.md).
Substitute its release identity, sourced criteria and canonical paths for TASK fields below, retaining target-owned
gates, independence and dispositions. Release QA returns to the release coordinator, not TASK `work`/`land`.
Required package-endpoint scenarios remain required even if release preparation changed only prose.

## Sequence and authority

The local [qa skill](../../.pi/skills/qa/SKILL.md) runs in an explicitly assigned independent session after
technical acceptance and before ordinary landing. Default flow: `work → review → qa → land → human merge`.
The planned managed QA Engineer consumes the same boundaries; a local report is not an implemented runtime gate.
The skill also accepts an already-open PR for pre-merge QA or reruns.

QA does not change implementation, tests, requirements, Planning status or technical review reports. It may run
owned isolated services, exercise application writes against disposable data and write ignored QA artifacts within
the invocation's scope. This includes creating disposable local application settings, test credentials and TLS
keys/certificates for task-owned local services without asking again. Keep them in ignored task-owned storage,
use them only for the test runtime, and remove them with that runtime. Use client-local certificate trust;
do not change host trust stores. External side effects, shared/production data or credentials, credentials for
external services, tool installation and artifact publication require their own authority. Never put secrets
or personal data into commands or evidence. Explicit user restrictions and actual tool/OS denials still apply.
A contributor to the implementation or its submitted acceptance evidence cannot independently pass that work;
builder self-checks are diagnostic only. Independent QA may produce its own verification evidence.

## Applicability

[Sync](../../.pi/skills/sync/SKILL.md) reuses applicable independent QA for accepted input work under
[advancing-base policy](LANDING.md#reconcile-an-advancing-base). Intent-preserving integration, including code
conflicts, does not routinely launch QA or rewrite its original report. A newer FAIL or incomplete required
scenario still blocks advancement. New behavior/defect repair retains normal independent acceptance and
applicable affected QA. Sync's own implementation is new behavior and requires normal Review/QA.

After technical acceptance, route behavior-affecting changes to QA before ordinary landing. A UI is not required:
APIs, commands, libraries/domain logic, workers, integrations, operational tooling and executable instructions
can all expose observable contracts. Review owns structural/code/test quality; QA tries to find where the reviewed
change fails in use. A green build or thorough technical review does not substitute for that exercise.

[Match verification to the deliverable](EXECUTION.md#choose-checks-for-the-deliverable). Check a backlog rewrite
for consistency and usable handoffs, and walk through any changed procedures; do not require the future live
runs for the rewrite. For executable instructions, exercise concrete workflow decisions and observe relevant
results. Retain any explicit live criterion that applies to the current TASK.

Select scenarios under the [scope rule below](#scenario-scope). Pure spelling, formatting or historical-record
changes with no behavioral consequence can have criterion-specific N/A reasons recorded in the
technical handoff or canonical QA report. Consider runnable commands and workflow/skill decisions before calling
documentation N/A. Missing applicability assessment routes to `qa` to assess it; absence of UI, small diff size,
passing unit tests or missing tools are not N/A reasons. Landing verifies the stated reasons against the scope.

Do not silently drop a required scenario to obtain PASS. A narrowed diagnostic run cannot establish complete TASK
QA unless remaining required scenarios have applicable prior evidence or authorized exclusions. Distinguish
visual-evidence N/A from overall behavioral-QA N/A: an API can pass QA without screenshots.

## Recover missing evidence

QA owns the observation. Qualify current evidence against the criterion and candidate; if it is stale or absent,
exercise the actual interface or use an alternative probe. Ask Engineering for a reproducible fixture if needed;
QA still runs the check and judges the result independently. Record the exact limitation, behavior left unverified,
and next agent-owned action if the required observation remains unavailable. Continue other scenarios.

When resuming an INCOMPLETE report based on a demand for personal testing, preserve it unchanged in
[report history](#canonical-handoff-and-evidence-storage). Reassess the underlying outcome on the current
candidate, qualify existing proof and run any missing required probe. Publish a new current verdict: a covered
outcome needs neither a personal replay nor a testing waiver. A real missing observation remains INCOMPLETE;
a demonstrated failure is FAIL and goes to Work. Document any advice separately from both.

## Operator-directed scenario exclusions

An operator can exclude a specific scenario within their authority. For example, “skip the incomplete test and
move on please” identifies QA-07 when it is the only incomplete scenario in the current report. Ask which check
only when the reference is ambiguous. Silence, a quote in evidence, or a pause or ban on testing is not an
exclusion. Carry any separate testing restriction as written. Do not ask the operator to run or waive a check
to resolve an agent's verification prerequisite.

Record the operator's actual words, TASK, branch, candidate, current report, scenario ID and behavior left
untested. If a requirement outside the operator's authority still needs the check, cite it and keep the gap
blocking. An exclusion never erases a confirmed defect or another required gap.

Independent QA verifies the decision and subject against the handoff and current evidence. Retain the prior
report unchanged under [canonical report storage](#canonical-handoff-and-evidence-storage) before replacing it.
Check which prior results still apply and assess the remaining scope without rerunning the excluded scenario.
Report the scenario as **SKIPPED BY DIRECTION**, not PASS or N/A; count it separately. QA may publish PASS for
the remaining scope only with current technical acceptance and sufficient evidence for all remaining required
scenarios. State the untested behavior in the QA handoff for Land to disclose in the PR. The exclusion does not
ban unrelated verification or carry acceptance to changed behavior.

## Subject and runtime

Read the TASK, parent and current canonical technical review under [review standards](REVIEW.md). Identify repository,
TASK/requirements revision, branch, full baseline and implementation commits, working-tree state, review identity
and any accepted reconciliation bridge. For PR intake, verify base/head from the hosting service and resolve the
TASK from its record/body. Missing or ambiguous identity is INCOMPLETE, not permission to guess a TASK.

For executable scenarios, prove that the running process uses the identified source: inspect its owned launch command, checkout/mount or
image provenance and relevant build output. A URL, page appearance, browser cache or successful health check alone
does not prove which revision is running. Record service/port identity, dependency/build context, test data,
browser/terminal dimensions and tool versions where available. Pre-existing dirty changes affecting behavior or
an unproven deployed build prevent a reviewed-subject PASS. Use a separately owned checkout for baseline captures;
do not rewind the user's current checkout. Keep secrets out of environment inspection output.

Use target-owned wrappers and existing qualified tooling. Check resource ownership and port collisions before
startup; do not repoint shared services at another checkout. QA owns setup and retirement when a required
scenario needs a disposable fixture, including when an earlier landing removed the runtime. For bound projects,
use the [installed QA fixture procedure](PROJECT_ENVIRONMENTS.md#prepare-and-retire-a-disposable-qa-fixture).
For operator-run QA in Agent OS, [human QA operations](HUMAN_QA.md) documents the separate
`bin/qa up TASK-ID [--ref REVISION]` convenience layer (bounded Work browser qualification recorded; independent acceptance pending). Reuse its exact OID and synthetic
scenario limits; readiness is not acceptance. Include the printed `bin/qa down /absolute/checkout` command in
any retained human-QA handoff. Terminal/browser closure never supplies cleanup or permission to retain an
original engineering environment. Use the shared [scoped ingress process](LOCAL_INGRESS.md#scoped-task-preparation-and-retirement)
for authorized tool-based exact-name setup/retirement; QA up/down never implicitly enrolls it. A verified
full-test/graceful-reload privilege hold retains referenced leaves, not disposable app runtime. Missing
trust/supplier/setup remains a named prerequisite; do not substitute restart or insecure TLS.
Recheck the source/runtime and PR head at completion. If it moved, retain historical results but require new QA
or a documented behavior-preserving bridge before describing the current target as passed.

## Scenario scope

Default to focused verification of the changed contract and nearby regression risks. Check intended use,
ordinary invalid input, applicable permission denials and realistic failure or recovery paths tied to the
change. Keep required project checks and existing regression coverage. Use the smallest set of scenarios
that proves the outcomes; the examples below are not a checklist.

For ordinary error cases, check that the application handles the error and gives the user a useful,
safe explanation. An existing test boundary is enough. A requirement to handle an uncertain commit,
for example, does not require disconnecting a database.

Adversarial testing, forced infrastructure faults, staged races and exhaustive input sweeps are opt-in.
The operator must explicitly request the objective and bounds in the TASK or an amendment.
Do not add these by default in planning. “Be thorough,” a risk note or a suggested scenario does not
opt in. Carry the approved scope through assignment, handoff, repair and resume. Explicit
scope does not expand authorization, provider safeguards or fixture limits, and does not replace the separate
[security review process](../../.pi/skills/security-audit/SKILL.md).

Review identifies changed behavior; QA independently chooses the checks. Suggestions are advisory. Omitting
out-of-scope work or being unable to run an optional check does not require a waiver or extra prompt, hold
delivery or trigger a repair. Report missing required evidence as INCOMPLETE and continue independent work.
Report a demonstrated, reachable defect even if it was unexpected, under the normal
[proof rule](REVIEW.md#findings-and-verdict).

For each check, name the expected observable result and its basis in the requirements or public contract,
not the implementation's current output. Assert rejection and absence of forbidden effects as well as success.
Use isolated test identities for permission checks. Simulate failures only at an existing controlled test
boundary and record its limits. Do not edit the implementation or seed a defect merely to show QA FAIL.

| Surface | Useful exercise and evidence |
|---|---|
| Browser UI | Perform actual navigation, input and submission; inspect relevant loading, empty, success, error and permission states. Try keyboard/focus and narrow viewports where affected; inspect associated network/state effects. |
| API | Send real requests to the identified isolated service with relevant valid and invalid inputs and permitted or denied identities. Check status, headers and response contract plus state, emitted effects and forbidden writes where relevant. Keep sanitized requests/responses and state evidence. |
| CLI / TUI | Invoke real commands; assert output, exit status and effects. Use an actual PTY for interactive input, resizing, cancellation and exit. A redirected transcript does not prove terminal layout. |
| Library / Domain / worker | Use an existing entrypoint or a disposable driver through the real public contract and owned dependency setup. Check returned values, errors, state, retries and effects; no invented HTTP endpoint or production wrapper solely for QA. |
| Tooling / executable documentation | Run the affected owning tool or documented command safely in isolation. For skill/workflow decisions, trace concrete requests for the applicable scope through actual entrypoints and references, recording route, stop boundary and evidence. Label instruction walkthroughs explicitly; they do not prove live agent/tool execution. |

Apply the shared [planning-reference checks for Review and QA](REVIEW.md#planning-reference-checks-for-review-and-qa)
to the effective change. Independently exercise the checks that apply: verify changed citations and evidence
needed for current claims, and search for references to moved, renamed or removed targets even in unchanged
files. Do a full manual audit only when the shared rule calls for it. Record the scope, findings and evidence
limits in the QA report; the automated planning check, Work's walkthrough and Review's findings do not
replace QA's own checks.

For dependency behavior that cannot safely be exercised, use a supported isolated substitute only when it proves
the scoped contract, disclose the substitution, and leave required real-integration behavior INCOMPLETE. Existing
tests may help set up or reproduce a case; merely rerunning the build is not the entire QA investigation.

### Disposable probes

When existing tools do not expose a useful check, write a throwaway script in the ignored run directory that
executes against the reviewed implementation. Retain the script, sanitized invocation, inputs/fixture provenance,
seed when randomized, expected assertions, observed output/exit and relevant state changes so another agent can
reproduce it. Capture its digest with the other evidence. Use the repository's runtime/wrappers and real contracts;
do not rewrite business logic in the probe, patch source/tests, install a new framework or promote it into the
product suite during QA. A confirmed defect goes to `work` for its durable regression and repair.

Bound time, request volume/concurrency and data effects before executing probes. Prefer a few well-chosen cases;
no unbounded fuzzing, load or destructive testing is implied. Use owned disposable data/resources, record cleanup
or retention, and stop on unexpected external effects. Missing authority or prerequisites leave a required
scenario INCOMPLETE with a specific recovery action; they do not authorize modifying shared or production systems.

## Visual evidence

Before preparing capture, identify the accepted criterion and the observable result that would prove it.
Require screenshots only for criteria that judge visible presentation, such as layout, clipping, legibility or
responsive rendering. A UI or TUI change, a wording change, a suggested probe or a report or PR template
cannot make a screenshot required. Review and Land check evidence against the accepted criteria; they do not
add screenshot requirements.

For behavior, use the real interface and check outputs and effects. For example, the repair-limit notice in
[TASK-00799](../../planning/tasks/00799-TASK.md) can be checked with a sanitized transcript from a real
interactive terminal, repair counts and observed command effects. In a browser, perform the interaction and
assert the relevant page or application state. Neither case needs a screenshot waiver or PR image table.
Do not request screen access for a nonvisual check.

For mixed work, collect images only for visual criteria. If required visual proof is unavailable, mark the
affected check INCOMPLETE, name the missing prerequisite and retain the other results. A transcript can still
prove terminal behavior, not layout. Images alone cannot prove behavior.

### Terminal capture authority

An operator invocation of QA, directly or delegated by Build, includes creating dedicated QA terminal sessions,
running the authorized scenarios in them, capturing their exact windows, writing local evidence in the owned
QA run and closing those sessions. Carry this scope into delegated requests and continue without asking for
each image. Explicit operator restrictions and target policy still apply. This covers disposable fixtures and
task-owned terminals, not existing personal sessions, whole-desktop capture, credentials, provider calls,
software installation, OS permission changes or publication. Capture tooling does not expand scenario authority.

On macOS, follow the [Peekaboo terminal capture procedure](TERMINAL_CAPTURE.md) before terminal visual QA.
Use the installed tool and permitted bridge; sandbox and command-policy enforcement remain in force. A skill
cannot grant OS access or override an actual denial. Report the specific unavailable prerequisite rather than
repeatedly requesting screenshot consent already supplied by the QA invocation.

### Capture quality

For browser visual criteria, prefer Playwright when available. Otherwise use an existing supported alternative.
Capture and inspect the relevant state at the required viewport. For terminal visual criteria, use the terminal
capture procedure above where supported. When the criterion requires comparison, capture Before from the recorded
baseline and After from the reviewed implementation. Match scenario, data, viewport/terminal dimensions, theme
and zoom; note intentional differences. Wait for the intended render state (including assets/fonts where relevant)
and capture loading/error states separately when they are part of the contract. Do not hide a genuine transient
defect to make a cleaner screenshot.

Choose readable, well-framed captures: enough page/screen context to orient the reviewer, with a detail capture
when a full-page image makes the change illegible. Keep comparable framing and include the relevant success,
failure or responsive state rather than only a polished initial screen. Inspect every final sanitized image
before citing it for correctness, clipping, legibility and accidental secrets/personal data. Retain captions that
explain the action and visible result; do not alter application content to manufacture visual proof.

For a new screen that requires comparison, capture the real prior state or state "Not present before" when
verified; never invent a Before image. Unavailable baseline or capture tooling is not evidence of absence.

Record capture time, scenario, commit identities, dimensions, artifact references and SHA-256 digests of the
final sanitized artifacts. Keep real failure captures and reproducible steps. Preserve relevant
console/network/process diagnostics without dumping credentials, personal data or unrestricted logs.

## Dispositions and repair routing

| Disposition | Required meaning | Next action |
|---|---|---|
| QA PASS | Independent session, applicable technical acceptance, known current subject (and runtime for executable scenarios) and every scenario still required after authorized exclusions passed with sufficient evidence | Authorized `land`, or human pre-merge handoff for an existing PR |
| QA FAIL | At least one confirmed behavioral defect; report unexecuted scenarios and missing prerequisites separately | Authorized `work` consumes the canonical findings; material repair gets independent review, then affected QA |
| QA INCOMPLETE | No confirmed defect but required scenario, independence, technical acceptance, runtime identity, tool or evidence is missing | Resolve the named prerequisite, then resume QA; missing evidence alone does not authorize source repair |
| QA N/A | No applicable behavioral QA for the scoped change, with criterion-specific reasons | Continue the applicable review/landing path; N/A is not technical acceptance |

FAIL takes precedence when a real defect coexists with missing evidence; INCOMPLETE takes precedence over PASS.
N/A cannot hide unsupported tools or failed startup for behavior that needs QA. Diagnostic checks before technical
acceptance may report FAIL or INCOMPLETE, but never independent PASS. Failed startup is not automatically a product
defect: distinguish an unavailable environment from a demonstrated violation in the approved product scope.

Apply the [finding standard](REVIEW.md#findings-and-verdict) to QA defects and evidence gaps, including the
countercheck and treatment of earlier withdrawals. Use stable `QA-01`-style IDs across reruns of the same finding. `work` revalidates current applicability,
adds the required failing regression for a confirmed bug and repairs within the TASK's authority. New/out-of-scope
work returns to a human. QA provides a handoff, not automatic dispatch or a separate unlimited repair loop.
Technical and QA blocking repairs share any configured Workflow revision-cycle allowance.

A QA blocker prevents accepted landing. A demonstrated technical defect invalidates applicable technical
acceptance; recording new supporting QA artifacts alone does not. QA records that boundary and routes it without
rewriting the technical review. Preserve previous reports; a failed rerun cannot fall back to an older PASS.

## Canonical handoff and evidence storage

Resolve the base worktree from Git's common directory and registered-worktree metadata, as for technical review.
The canonical report is `<base-worktree>/.runs/qa/<TASK-ID>/qa.md`. If the base cannot be established or written,
report an incomplete handoff rather than silently choosing a second canonical location. Reject symlinked output
paths that escape the owned ignored directory. Concurrent runs for one TASK must coordinate a single canonical
writer; do not overwrite another active run's report.

Allocate a unique `runs/<run-id>/` below that TASK directory, containing `qa.md` and captures/diagnostics. Before
runtime work, preserve any existing canonical report in its run history (copy legacy reports into an unused
history path) and atomically publish an INCOMPLETE report for the new run. This makes an interrupted rerun visible.
Use a temporary file in the canonical directory and rename it atomically; verify read-back. On completion, retain
the completed run report and atomically replace the canonical report with it. Report write/read-back failure as
an incomplete handoff even if local scenarios passed. Never select an older history file as the latest verdict.

Use the [QA report template](QA_REPORT_TEMPLATE.md). Include scenario totals and individual results, with explicit
N/A and omissions within scope; implementation and environment identity; independence; findings; captures/digests; prior-evidence
reuse; publication readiness; and the next authorized action. Chat is a pointer to this durable report.

## Publication, freshness and cleanup

`qa` prepares local evidence. `land`, or an explicit evidence-publication request for an existing PR, owns uploads
and PR updates. Local behavioral PASS can precede publication; record publication as pending separately. Before
claiming delivery complete, verify that required evidence is accessible to the intended PR audience. Local file
paths and private or expired links are not usable public GitHub evidence. No supported upload path means pending
publication with an exact human action, not fabricated URLs or committing screenshots to product source.

Follow [Land's visual-evidence guidance](LANDING.md#visual-evidence) for the PR format. Keep behavioral results
and relevant request, output or state evidence in the verification summary. Publish only sanitized artifacts
within the approved audience; an existing PR or QA invocation alone does not authorize posting comments or
uploading private captures.

Apply [gate evidence reuse](EXECUTION.md#gate-evidence-reuse) to the complete suite; QA adds independent
checks within the [scenario scope](#scenario-scope), not an automatic full build. Record fresh scenario execution
separately from reused gate results and preserve the actual tested subject. Mechanical documentation/Board reconciliation can reuse evidence
when effective behavior/runtime and dependencies
are unchanged and the provenance bridge proves this. Material changes rerun affected scenarios; explain why
unaffected evidence remains applicable. Broad reruns need interaction risk or uncertainty, not just a changed OID.
Retain reports/captures outside disposable worktrees. Stop only owned temporary processes and remove only proven
disposable data when authorized. Retire QA-owned fixtures even on failure; preserve other owners' environments
for their own cleanup decisions. Landing cleanup must not remove the only copy of QA evidence or leave required
publication pending while claiming success.

Carry the existing [exact-subject cleanup inventory](LANDING.md#inventory-and-preserve) forward with each
probe's creation provenance before its container disappears: exact mounts, named/anonymous volume identities,
created versus merely used/shared resources, data disposability/discard authority, sizes and retained/held
reasons. Include images/caches and stopped consumers. A receipt grants no discard authority. Use Land's
bounded helper/Build continuation for retirement; unavailable inspection or exact-cache capability is a finite
hold, never a blanket teardown/prune fallback or a silent successful cleanup claim.
