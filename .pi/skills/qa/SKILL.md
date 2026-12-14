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
2. **Select proportionate scenarios.** Apply standards' applicability/adversarial guidance: intended use plus
   likely/high-impact failures and forbidden effects, with independently derived expectations. No UI does not mean
   no QA. Reuse Work's one Compose project/native state (no Docker worker-registration/receipt gate) under the shared [resource procedure](../../../docs/engineering/RESOURCE_LIFECYCLE.md).
   Missing identity/prerequisites are INCOMPLETE, never another stack or shared/production fallback. Authorized
   disposable settings/credentials/terminals need no repeated permission. No global installation or shared stop.
3. **Exercise actual behavior.** Use the real browser/API/CLI/PTY/library/worker interface, not source-only claims
   or replayed logs. [Qualify gate reuse](../../../docs/engineering/EXECUTION.md#gate-evidence-reuse) while still
   running independent focused probes. Use the target's
   [verification command](../../../docs/engineering/EXECUTION.md#verification-and-evidence) and distinguish
   fresh, reused and unaffected checks. Disposable probes, aliases,
   endpoints and sessions have finite `finally`
   teardown; keep necessary evidence outside disposable source only while roles need it. For visual work follow
   the standards and [terminal capture procedure](../../../docs/engineering/TERMINAL_CAPTURE.md), preflight the
   bridge and inspect every comparable Before/After image. Missing required images remain a limitation/prerequisite,
   never fabricated evidence or a request for the user to manually take every screenshot. Logs stay human-only
   unless separately supplied for this authorized investigation. Use the
   [operator-only evidence checklist](#operator-only-evidence) before asking someone to perform a manual check.
4. **Judge without repairing.** Confirm defects; distinguish product failures from environment/tool prerequisites.
   Use PASS/FAIL/INCOMPLETE/criterion-specific N/A accurately. Give findings stable IDs, severity, criterion,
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
Review, other INCOMPLETE to its exact prerequisite plus QA resume, and satisfied QA to authorized Land. Stop before
source/test repair, TASK edits, commits, unauthorized publication, approval or merge. Technical ACCEPT is not QA PASS.

## Operator-only evidence

Start with the acceptance criterion. Use fresh or qualified existing evidence from the owning automated check
where it covers the criterion. Ask the operator only for what automation cannot supply. A script can corroborate
an outcome, but it cannot prove what happens when an operator types the command in Pi.

Send one checklist before the session:

- **Candidate and setup:** Give the exact commit, checkout and relevant runtime or session identity. State the
  disposable fixture and starting conditions so the operator knows they are checking the right subject.
- **Steps and expected result:** Give the commands to type and in what order. For a disposable Pi refusal, name
  the expected notice and reason, and the state that must remain unchanged: for example, no new Git worktree or
  Build run and no change to main. Separate what should appear on screen from what state checks should prove.
- **What to return:** Ask the operator to confirm they typed the command and report the observed notice before
  it disappears. Request a minimal, sanitized screenshot or transcript excerpt only if the criterion needs it;
  do not request a full session log. Arrange any before-and-after state checks for the same attempt. Collect them
  yourself when you have access; otherwise include the exact checks and the specific results the operator must
  return. Keep the notice and resulting state together so neither needs a second attempt to match it to the other.

Independent Review or QA decides whether the returned evidence satisfies its criteria. If required evidence is
missing, name the gap and its owner; do not infer the notice from saved state or treat scripted input as typed input.
