# Review Standards

Review is an independent attempt to disprove a TASK's acceptance claims. It reports findings and evidence; implementation, publication, and merge are separate.

For a versioned release candidate, use [release acceptance](../../.pi/skills/release/references/acceptance.md).
It substitutes a sourced release packet, version-4 header and version-owned canonical path for TASK fields below;
ordinary TASK reports remain version 3. Apply the target's substantive criteria and gates, retain independence,
and return findings to the release coordinator rather than TASK `work`/`land`. A missing TASK alone is not a blocker;
an explicit target policy or incompatible report consumer requires its named resolution.

## Target and independence

Read the TASK, its accepted decisions, the diff against the identified base, current status, and claimed tests.
[Match verification to the deliverable](EXECUTION.md#choose-checks-for-the-deliverable); distinguish future tests
specified by the change from checks that the team must perform now. Disclose whether the reviewer authored, directed, repaired, or supplied evidence for the implementation. A material contributor cannot independently accept it. Include staged, unstaged, and untracked target changes in the reviewed scope; a clean committed target is preferable for a landing handoff.

A review of an integrated branch challenges the new base and effective diff, not just the old patch. Original
acceptance can remain applicable through behavior-preserving integration under
[landing standards](LANDING.md#reconcile-an-advancing-base), including intent-preserving code conflict resolution.
Changed OIDs or code overlap alone require no new Review/QA. Sync preserves original report bytes/subjects and
records integration/gate evidence separately; it cannot accept new behavior or override a newer failure. Concrete
defects/new implementation retain normal independent acceptance; missing evidence routes to its actual owner.

## Two named passes

For a new TASK review, resolve one comparison base, candidate, effective diff, instructions and evidence. Start
**two independent agents concurrently**: Standards applies ST-01–05; Spec applies SP-01–05 and maps each TASK
criterion to evidence and [challenges criteria that do not serve the outcome](#challenge-acceptance-criteria).
Each has a fresh context and private evidence directory. Neither sees Engineer's conversation
or the other's assessment, edits source, repeats the full build or writes to a shared mutable fixture. A green build
is not semantic review. Use one logical [SDK Review stage](../../harness/pi/SUBAGENTS.md#dispatch-one-stage) in
Build or standalone TASK Review. Non-TASK and versioned release assessments follow their own guidance.

Once both assessments have settled on that subject, the designated Reviewer publishes one canonical report through
the bound dispatch. The publication preserves both assessments and their identities unchanged. Both passes must
accept under the [verdict rule](#findings-and-verdict). Missing or interrupted results cannot replace the canonical report. Preserve
the valid peer's result on same-subject recovery; a changed subject requires both passes. Work supplies outcome
evidence, not independent approval. See the [paired Review flow and source trace](review/review-pair-view.md).

| Spec ID | Question to disprove |
|---|---|
| SP-01 | Does the delivered use case satisfy each accepted outcome and stay inside its scope? |
| SP-02 | Are validation, rejection and authorization accounted for at all exposed entry paths, including target/ownership checks where applicable? |
| SP-03 | Do commands, queries, events, state changes and external side effects match the use-case contract? |
| SP-04 | Are failure, compatibility, recovery and security/secret-safety requirements met where applicable? |
| SP-05 | Do tests, direct checks and fresh verification actually establish every claimed acceptance outcome and limitation? |

| Standards ID | Question to disprove |
|---|---|
| ST-01 | Are Domain knowledge, package ownership, Application coordination, dependency direction and injection placed correctly? |
| ST-02 | Do HTTP/other adapters preserve transport scope, safe Views, mapping and server authority rather than recreate policy? |
| ST-03 | Are naming, PHP style, documentation and applicable local conventions followed? |
| ST-04 | Do tests prove meaningful owned behavior and important integration contracts at proportionate seams without testing tooling? |
| ST-05 | Are planning, delivery, verification, warnings, resource hygiene and review/merge boundaries accurate? |

For a breaking change, follow the target’s commitments. Apply the [Agent OS compatibility rule](STANDARDS.md#application-compatibility-and-data)
to its harness and tooling. Standards checks remaining adapters against actual callers. Spec checks
the agreed cutover, data preservation and recovery for supported work. A compatibility finding
must name the affected consumer or binding contract and show the impact. An older implementation
or fixture alone does not justify a fallback. Challenge obsolete criteria through the existing process.

Standards owns conformance to adopted engineering rules and test design (ST-04): meaningful seams,
independent expectations and coverage of owned behavior. Test smells need contract counterchecks, including
legitimate interactions and replacement coverage. Spec owns acceptance criteria and evidence adequacy
(SP-05): whether the observations establish the promised outcomes, not a second test-design audit. Use the
[quality checks](QUALITY.md) under the applicable IDs. QA owns independent, applicable behavioral probes;
Review may run a focused reproduction to support a finding but does not supply the QA verdict.

For a material class-ownership, dependency-direction or runtime-flow change, apply the
[PR diagram guidance](LANDING.md#architecture-diagrams-in-pr-descriptions). Compare the view in the target's
declared format, its editable source and feature traces with the **exact reviewed base/head diff and implementation**.
For Agent OS, inspect the Python source and maintained PNG; for Mermaid, inspect the rendered block and its
maintained source. Check that the artifact links agree and that the claimed source revision matches the
represented code (or has an evidenced unchanged-source bridge to head). Check arrows, ownership, omissions
and uncertainty.
Record the view as `accurate`, `inaccurate`, `incomplete` or `unavailable`, with file/method/configuration or
revision-linked evidence and limits. These describe the view, not new review verdicts: assess defects or missing
required evidence under the existing Spec/Standards IDs and verdict rules. A valid render or included image is
not correctness or acceptance proof. A non-material change needs no unhelpful diagram; record inapplicability
briefly rather than treating omission as a failure. If inline display fails, inspect the repository image link;
if the view remains inaccessible, record what is unverified and the needed evidence action rather than guessing.

Assess [QA applicability](QA.md#applicability) in the handoff after technical acceptance. Identify changed
observable contracts and any approved adversarial scope under the [QA scope rule](QA.md#scenario-scope), or
give criterion-specific reasons that no behavioral exercise applies. Label suggested checks as advisory.
No UI is not a reason to skip QA. Review and QA retain separate verdicts; QA need not repeat the structural
quality assessment.

For **each** ID record `Pass`, `Fail`, `Unverified`, or `N/A`, with an exact location, command/result or traceable evidence and any limitation. `N/A` needs a reason grounded in scope; silence or missing proof is not N/A. `Unverified` means evidence needed for the assessment is missing, not that a defect has been demonstrated. `Fail` needs a demonstrated violation. Account for all TASK criteria even when a checklist category contains several. A documentation-only change need not invent runtime paths or product tests; direct inspection, links, planning validation and an applicable gate receipt can establish its claims.

Check server authority, secret handling, success/rejection/failure, persistence/transaction effects and protocol compatibility only where relevant, without inventing new policy or endpoints. Follow [engineering standards](STANDARDS.md) and the [ownership ADR](../../planning/adr/0001-application-ownership-and-orchestration.md); a passing dependency checker cannot prove package or business-policy ownership. Inspect actual diff and directly affected consumers, not unrelated debt. Challenge unsupported claims at the narrowest useful boundary; qualify existing gate evidence under the [reuse policy](EXECUTION.md#gate-evidence-reuse) before deciding a fresh complete run is necessary. Surface actual counts, warnings, skips and unverified areas. Do not fix implementation or change planning status while reviewing.

## Challenge acceptance criteria

Spec checks whether each acceptance criterion reasonably expresses the intended outcome. Challenge criteria
that are disproportionate, contradictory, technically infeasible, unnecessarily prescriptive, depend on
unrelated environment conditions, or promise more than the supported environment can guarantee.

Cite the exact clause and explain the problem, intended outcome and actual risk. Give concrete evidence,
propose replacement wording that preserves the outcome, and refer any needed clarification to the coordinator
or operator. Keep this separate from a defect in the candidate. Until an amendment is approved, the existing
requirement stays in force: do not waive it, send Engineer a repair, debit the allowance or impose a speculative
check because of the challenge. Continue independent work that does not depend on the decision. For an
approved amendment, follow [Build's scope-change and fresh independent reassessment process](../../.pi/skills/build/SKILL.md#adopt-an-approved-task-scope-change).
A demonstrated defect still blocks under the [normal proof rule](#findings-and-verdict).

## Planning-reference checks for Review and QA

Start from the effective diff against the identified base and any reported artifact moves outside Git, not just
the last commit. Apply each check whose trigger matches:

- **TASK edit, including a completion note:** Verify added or changed links, anchors and artifact paths against
  their intended targets. Verify evidence the current acceptance claim relies on, even if its citation is unchanged.
- **Moved, renamed or removed file, heading or artifact path:** Search the repository for references to the old
  target, including in unchanged documents. Check the actual destination or applicable
  [scratch relocation manifest](SCRATCH.md#relocation-and-verification). Distinguish current navigation from
  historical citations, template placeholders and unavailable evidence.
- **Changed repository-wide path convention or commissioned portfolio-wide audit:** State the trigger and audit
  all planning references, including archived records, Wayfinder notes, templates and generated views. Check
  the intended targets of Markdown links, anchors and artifact paths in prose or code spans, including absolute paths.

Qualify repository-wide Planning evidence under [Execution](EXECUTION.md#gate-evidence-reuse); when the selected
gate covered the same tree, do not run standalone Planning validation. A pass does not prove that a reference
leads to its intended target or that cited evidence is available. In each independent report, state the scope,
references checked and evidence limits. Report a broken current handoff or missing evidence needed for acceptance as a finding.
Report unrelated pre-existing issues separately without blocking the candidate on them. Do not repair planning
records or rewrite historical evidence or independent receipts as part of these checks.

## Local gate and optional hosted checks

Apply [Execution's verification decision](EXECUTION.md#gate-evidence-reuse) to the Work handoff and the TASK
criteria. When the TASK changes CI behavior, assess that behavior and record concrete gaps in the evidence
Review needs. Record observed hosted runs against their tested revisions, including failures. A demonstrated
in-scope defect still blocks. Under [landing rules](LANDING.md#verify-and-publish), hosted checks hold readiness
only when explicitly required there; branch protection enforces required checks at merge.

Each assessor verifies any [operator-directed local exclusions](EXECUTION.md#operator-directed-local-verification-exclusions)
against the current subject. Preserve earlier evidence and confirmed findings. On an evidence-only hold followed
by a decision, both assessors reconsider the remaining obligations on the same candidate without rerunning
excluded passes or charging a repair. Name each exclusion and what was untested. If an independent requirement
still needs the missing evidence, cite its source and keep it open. Report any remaining failed check separately.

## Findings and verdict

For each finding give a stable ID, severity (`critical`, `high`, `medium`, `low`), exact candidate and location,
affected actor and criterion, expected result and its basis, observed result, impact and repeatable steps.

| Finding | Proof and next action |
|---|---|
| Behavioral defect | Trace a supported actor or input from the actual caller through the changed path to an observable regression or unmet TASK outcome on this candidate. Check the guard most likely to prevent it and show why it does not. Run or verify the failure; retain the setup, inputs, actions, runnable probe or exact reusable reference, and sanitized output. |
| Adopted standard violation | Cite the exact applicable rule, why it applies, offending lines and repeatable inspection or check. It may block without a runtime failure. A shipped instruction that directs the wrong action can violate a rule; harmless wording drift, design preference or a relabeled behavioral claim does not qualify. |
| Required verification failed or missing | Name the existing obligation, attempt, result, missing observation and evidence owner. Hold that check open and send it to that owner without charging a repair. Keep independent failed checks separate; two partial results do not make one pass. |
| Hypothesis, preference or unsupported scenario | Mark advisory or withdraw. A hypothetical future caller, unreachable race, wording preference or missing optional test cannot hold delivery, become a required check, reach QA as a blocker or charge a repair. |

For a race, show supported operations that can overlap, how you controlled the order and which observable
contract failed. A deterministic pause between reachable steps is valid. An invented state, bypassed lock or
permitted retry is not proof of a defect. If a claim depends on an earlier report or legacy record, verify that a
supported producer can yield that history and replay the current rejection. A hand-built history alone is not proof.
Use the narrowest convincing boundary; leave candidate source unchanged and retire disposable fixtures once no role
needs them. The operator does not run the check. A temporary reproduction is not a permanent test by default.

Give each plausible claim that could change the verdict a fresh attempt to clear it before calling it a blocker.
Try the strongest plausible counterexample, such as the caller taking a different branch, a guard rejecting the
input or a rule not applying. Record the countercheck and result. For meaningful claims ruled out, record the ID
and what cleared it in the assessment body so later roles do not repeat the same investigation.

Before assigning repair or asking for more repairs, Build checks the recorded evidence against that counterexample.
If the blocker still lacks support, send the finding IDs and concrete objection to the originating pass via
[`reviewRetry`](../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery) on the unchanged subject. Reassessment
spends no repair, even at the limit. The pass substantiates, downgrades or withdraws each challenged ID. Keep the
intact peer assessment independent and preserve unrelated findings and verification gaps. Carry withdrawals through
resume and QA; reopen only with changed evidence that answers what ruled the claim out. Build does not edit or
override the verdict.

List only demonstrated in-scope defects that require an Engineer fix in `confirmed_defects`. Once the proof holds,
Build routes those IDs to Work under ordinary repair accounting. When both passes find the same defect, retain
both citations and request one repair. Keep evidence gaps, advisories and cleared claims out of the list.

`accept` requires **Pass on every applicable Spec and Standards criterion**, every TASK criterion accounted for,
and no technical blockers. A confirmed in-scope defect or missing evidence required at Review means `revise`.
Do not count N/A as Pass or defer evidence Review actually needs.

If only a separately owned, subsequent QA or hosted CI check has not run, assess the implementation on the
available technical evidence. Record the outstanding check, affected criterion and owner in the handoff, not
as a Pass for the check or as a Review blocker. [Build](../../.pi/skills/build/SKILL.md#advance-by-evidence)
keeps the obligation open at the QA, readiness or merge boundary that requires it. A Review verdict does not
satisfy those checks, approve a PR or authorize merge.

## Durable handoff

Publish the complete report at `<base-worktree>/.runs/reviews/<TASK-ID>/review.md`; chat is only a pointer. Resolve the base via Git's common directory and registered worktrees, and keep the ignored report directory within that base without following symlinks. Existing numbered `review-<NNNNN>.md` files are historical evidence: preserve them, but do not create new sequence entries. Each bound TASK reviewer submits its own assessment. The designated publisher authorizes the dispatch to combine
the exact settled assessments, with one atomic replacement and read-back of the canonical report. Keep earlier
canonical bytes in the attempt's existing prior-report backup. If writing or read-back fails, report an incomplete
handoff, not an actionable chat-only verdict.

New reports use this small header:

```yaml
---
review_handoff_version: 3
task: TASK-NNNNN
target_branch: feature/task-00130-example
base_commit: <full Git OID>
head_commit: <full Git OID>
target_status: clean
verdict: accept
confirmed_defects: []
---
```

`target_status` is `clean` or the full `git status --porcelain=v1 --untracked-files=all` snapshot (use a YAML block scalar for multiple lines). For dirty reviews, identify each reviewed file version by path, state and digest or retained patch so a later session can detect drift; identify any selected ignored evidence even when Git status is clean. Include reviewer relationship, exact target/base, separate Spec and Standards tables with all stable IDs, TASK-criterion-to-evidence mapping, findings (or `None`), fresh commands/results, limitations, risks, and final verdict in the body. Include the next action and its owner, distinguishing implementation repair,
hosted evidence collection, independent evidence review, and ordinary landing. Read the canonical report back before handoff.

Older version-2 reports remain valid handoffs; read their canonical file and verify its declared branch, base/head, status, verdict, and any recorded snapshot against the target. Keep existing immutable history untouched. Only the canonical `review.md` supplies the latest verdict; never pick an older numbered file to override it.
