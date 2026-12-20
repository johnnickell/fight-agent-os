---
name: qa
description: Challenge a reviewed TASK, PR or release candidate with adversarial behavioral probes and applicable visual evidence; report defects without repairing source.
---

# QA

Resolve [project context](../../../docs/engineering/PROJECT_CONTEXT.md), target instructions and
[QA standards](../../../docs/engineering/QA.md). Follow the
[native workflow rule](../../../harness/pi/WORKFLOW_RULE.md); provider policy never replaces target-owned gates.
For `release <version>`, `release react-foundation <version>` or an assigned release PR, first use
[release acceptance](../release/references/acceptance.md), substituting its subject, criteria and canonical paths.
Include required release scenarios and return to that coordinator; TASK routing below does not apply to releases.

1. **Frame independently.** Read TASK/parent/requirements, changed behavior and canonical technical review.
   Resolve PR identity from actual base/head/diff, not recent history. Verify cwd/origin/source/runtime against
   the reviewed subject and any proven bridge. Disclose contributions: implementers cannot independently pass
   their work. Publish initial INCOMPLETE at canonical base `.runs/qa/<TASK-ID>/qa.md` before runtime probes so
   interruption cannot leave an old PASS looking current. QA writes only its owned reports/evidence, not source/tests.
   In a TASK handoff, carry forward each separate verification failure or gap; do not combine partial results into
   a pass. A [withdrawn or advisory Review finding](../../../docs/engineering/REVIEW.md#findings-and-verdict)
   is not a blocker or a new required scenario. A newly observed reachable failure needs its own reproducible
   evidence; do not revive the old theory. Apply the same proof rule to a replay involving earlier report bytes:
   verify the supported producer of the history and replay the rejection on the subject. A hand-built history alone
   is not a demonstrated failure.
   On [evidence recovery](../../../docs/engineering/QA.md#recover-missing-evidence), retain the prior report before
   replacing it. Reassess the underlying requirement, not the previous demand for a particular tester or method.
   For a [scope reconciliation](../../../docs/engineering/QA.md#operator-directed-scenario-exclusions), verify the
   exclusion and unchanged subject against the prior report. Preserve that report before replacing it, qualify
   applicable prior results, and assess the remaining scope without running the excluded scenario.
2. **Select proportionate scenarios.** [Match verification to the current deliverable](../../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable).
   Separate procedure walkthroughs from any required live observation. Apply standards' applicability/adversarial guidance: intended use plus
   likely/high-impact failures and forbidden effects, with independently derived expectations. No UI does not mean
   no QA. A planning-only edit does not need the future application's scenarios or runtime. When an applicable
   scenario needs a runtime, reuse Work's Compose project/native state under the shared
   [resource procedure](../../../docs/engineering/RESOURCE_LIFECYCLE.md).
   Use [isolated verification](../../../docs/engineering/RESOURCE_LIFECYCLE.md#prepare-an-isolated-task-for-private-verification)
   for ordinary isolated checks. If the scenario needs real shared routing, exercise the explicit preview
   and report that route separately; a private smoke receipt cannot satisfy it.
   Missing identity/prerequisites are INCOMPLETE, never another stack or shared/production fallback. Authorized
   disposable settings/credentials/terminals need no repeated permission. No global installation or shared stop.
3. **Exercise the scoped change.** For changed behavior use the real browser/API/CLI/PTY/library/worker interface
   or exercise executable guidance through its entrypoints. Do not use source-only claims or replayed logs as live proof.
   For stale or missing evidence, run fresh focused checks yourself or use an Engineering fixture you can verify. [Qualify gate reuse](../../../docs/engineering/EXECUTION.md#gate-evidence-reuse) while still
   running independent focused probes. Use the target's
   [verification command](../../../docs/engineering/EXECUTION.md#verification-and-evidence) and distinguish
   fresh, reused, unaffected, failed and excluded checks. For an [operator-directed local pass exclusion](../../../docs/engineering/EXECUTION.md#operator-directed-local-verification-exclusions),
   do not prepare or rerun that pass; report what it left untested. This does not exclude a QA scenario. Exercise
   the remaining independently required behavior, and name any conflict rather than claiming a pass. Disposable probes, aliases,
   endpoints and sessions have finite `finally`
   teardown; keep necessary evidence outside disposable source only while roles need it. For visual work follow
   the standards and [terminal capture procedure](../../../docs/engineering/TERMINAL_CAPTURE.md), preflight the
   bridge and inspect every comparable Before/After image. Missing required images remain a limitation/prerequisite,
   never fabricated evidence or a request for the user to manually take every screenshot. Logs stay human-only
   unless separately supplied for this authorized investigation. QA owns verification, including interactive
   probes in a disposable terminal. Report missing capabilities as INCOMPLETE rather than handing tests to the operator.
   When the target requires hosted results, use `gh` to identify and watch the required run for the exact
   candidate. Verify the workflow, event, tested checkout (including any synthetic merge revision), relevant
   jobs and result under target policy. A prior green run or the PR's aggregate status is not proof. If the
   head changes, reconcile the subject before deciding. If a forge lookup is unavailable but the local subject
   is verified, collect the authorized local evidence and report the required hosted result as pending. Return a
   missing draft, access or run to the coordinator as a prerequisite, not a product defect or permission to publish.
4. **Judge without repairing.** Confirm defects; distinguish product failures from environment/tool prerequisites.
   Use PASS/FAIL/INCOMPLETE/criterion-specific N/A accurately. Count authorized skips separately and disclose
   untested behavior in the handoff. Give findings stable IDs, severity, criterion,
   exact steps, expected/actual effects and evidence for Work. Revalidate prior findings on repair, qualifying
   unchanged evidence rather than blindly rerunning suites. Recheck final source/runtime/PR head: drift prevents
   a current PASS. Missing technical acceptance leaves readiness INCOMPLETE, even if diagnostic probes pass.
5. **Publish and stop.** Use the [report template](../../../docs/engineering/QA_REPORT_TEMPLATE.md), preserve needed
   run evidence and atomically replace/read back the canonical report. Default to local-only evidence: prepare
   inspected sanitized captures, scenario captions and exact paths/provenance for authorized Land to upload using
   the shared [GitHub-native attachment method](../land/SKILL.md#github-native-artifact-attachments), preferably
   `gh pr edit --attach` for PR-body evidence. A QA invocation or existing PR grants no publication authority.
   Only a separately explicit evidence-publication authorization permits QA to upload/update its authorized
   destination using that same method and its partial-upload/access checks; otherwise report publication pending.
   Return disposition, exact subject/report path, fresh/reused evidence, warnings and limits. Existing TASK/PR
   receives necessary outcomes before final temporary disposal; do not create a permanent fixture/source archive.

Follow [handoff rules](../../../docs/engineering/HANDOFFS.md): confirmed defects to Work, missing acceptance to
Review, other INCOMPLETE to the agent who can resolve the exact prerequisite plus QA resume, and satisfied QA
to authorized Land. Stop before
source/test repair, TASK edits, commits, unauthorized publication, approval or merge. Technical ACCEPT is not QA PASS.

## Interactive evidence

Exercise the actual interface with a disposable fixture. Record the exact candidate, inputs, observations and
resulting state from the same attempt. Compare relevant input origins in an actual terminal when provenance
matters. State which parts used a controlled provider, terminal driver or test service; driver input is not human input. Those fixtures do not establish live-provider behavior, production publication or operator authorization.
