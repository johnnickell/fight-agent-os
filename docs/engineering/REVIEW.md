# Review Standards

Review is an independent attempt to disprove a TASK's acceptance claims. It reports findings and evidence; implementation, publication, and merge are separate.

For a versioned release candidate, use [release acceptance](../../.pi/skills/release/references/acceptance.md).
It substitutes a sourced release packet, version-4 header and version-owned canonical path for TASK fields below;
ordinary TASK reports remain version 3. Apply the target's substantive criteria and gates, retain independence,
and return findings to the release coordinator rather than TASK `work`/`land`. A missing TASK alone is not a blocker;
an explicit target policy or incompatible report consumer requires its named resolution.

## Target and independence

Read the TASK, its accepted decisions, the diff against the identified base, current status, and claimed tests. Disclose whether the reviewer authored, directed, repaired, or supplied evidence for the implementation. A material contributor cannot independently accept it. Include staged, unstaged, and untracked target changes in the reviewed scope; a clean committed target is preferable for a landing handoff.

A review of an integrated branch challenges the new base and effective diff, not just the old patch. Original
acceptance can remain applicable through behavior-preserving integration under
[landing standards](LANDING.md#reconcile-an-advancing-base), including intent-preserving code conflict resolution.
Changed OIDs or code overlap alone require no new Review/QA. Sync preserves original report bytes/subjects and
records integration/gate evidence separately; it cannot accept new behavior or override a newer failure. Concrete
defects/new implementation retain normal independent acceptance; missing evidence routes to its actual owner.

## Two named passes

Independently challenge the exact TASK, accepted decisions, exclusions, effective diff and claimed evidence in **Spec** and **Standards** passes. One independent reviewer may perform both passes; they are not two independent agents. Review owns this detailed assessment; work supplies TASK outcome evidence without duplicating the full matrix. Builder self-checks are never independent approval. Preserve the criterion IDs below across revision rounds; map each TASK acceptance criterion to at least one applicable ID and cite the specific requirement and observed evidence. Do not substitute a green build for semantic review.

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

Use the scoped [quality checks](QUALITY.md) to challenge tests under ST-04/SP-05, instruction and human-documentation
accuracy under ST-03, and code quality under the applicable ownership/behavior IDs. Test smells require contract
counterchecks, including legitimate interactions and replacement coverage. A stale descriptive claim and a code
violation of an accepted instruction require different corrections. These checks refine the existing IDs; they
do not add a score, independent verdict, edit authority or automatic cleanup pass.

For a material class-ownership, dependency-direction or runtime-flow change, apply the
[PR diagram guidance](LANDING.md#architecture-diagrams-in-pr-descriptions). Compare the applicable view,
canonical Python, PNG and feature traces with the **exact reviewed base/head diff and implementation**. Check
that artifact links agree, their claimed source revision matches the represented code (or has an evidenced
unchanged-source bridge to head), and important arrows, ownership, omissions and uncertainty are honest.
Record the view as `accurate`, `inaccurate`, `incomplete` or `unavailable`, with file/method/configuration or
revision-linked evidence and limits. These describe the view, not new review verdicts: assess defects or missing
required evidence under the existing Spec/Standards IDs and verdict rules. A valid render or included image is
not correctness or acceptance proof. A non-material change needs no unhelpful diagram; record inapplicability
briefly rather than treating omission as a failure. If inline display fails, inspect the repository image link;
if the view remains inaccessible, record what is unverified and the needed evidence action rather than guessing.

Assess [QA applicability](QA.md#applicability) in the handoff after technical acceptance. Identify changed
observable contracts and useful adversarial scenarios for independent QA, or give criterion-specific reasons
that no behavioral exercise applies. No UI is not a reason to skip QA. Technical review and behavioral QA retain
separate verdicts; QA need not repeat the structural quality assessment.

For **each** ID record `Pass`, `Fail`, `Unverified`, or `N/A`, with an exact location, command/result or traceable evidence and any limitation. `N/A` needs a reason grounded in scope; silence or missing proof is not N/A. `Unverified` means necessary evidence is missing, not that a defect has been demonstrated. `Fail` needs a demonstrated violation. Account for all TASK criteria even when a checklist category contains several. A documentation-only change need not invent runtime paths or product tests; direct inspection, links, planning validation and an applicable gate receipt can establish its claims.

Check server authority, secret handling, success/rejection/failure, persistence/transaction effects and protocol compatibility only where relevant, without inventing new policy or endpoints. Follow [engineering standards](STANDARDS.md) and the [ownership ADR](../../planning/adr/0001-application-ownership-and-orchestration.md); a passing dependency checker cannot prove package or business-policy ownership. Inspect actual diff and directly affected consumers, not unrelated debt. Challenge unsupported claims at the narrowest useful boundary; qualify existing gate evidence under the [reuse policy](EXECUTION.md#gate-evidence-reuse) before deciding a fresh complete run is necessary. Surface actual counts, warnings, skips and unverified areas. Do not fix implementation or change planning status while reviewing.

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

Keep the repository-wide `./bin/planning-check`. A pass does not prove that a reference leads to its intended
target or that cited evidence is available. In each independent report, state the scope, references checked
and evidence limits. Report a broken current handoff or missing evidence needed for acceptance as a finding.
Report unrelated pre-existing issues separately without blocking the candidate on them. Do not repair planning
records or rewrite historical evidence or independent receipts as part of these checks.

## Local gate and optional hosted checks

The mandatory verification gate is the target repository's canonical local command, normally `./bin/build`.
A successful local gate plus sufficient acceptance evidence can support independent acceptance without a hosted
run. Run `./bin/build` normally; the command validates automatic reuse. Apply
[gate evidence reuse](EXECUTION.md#gate-evidence-reuse) when reporting the original receipt and its limits. Independence requires a separate judgment,
not another complete suite. Missing or invalid evidence remains Unverified until recovered or freshly verified. Hosted CI is required only when an accepted repository policy or TASK explicitly designates it as an
acceptance gate. Cite that requirement before treating a missing hosted run as `Unverified` or blocking acceptance.
A workflow file, repository visibility, previous CI usage, or the ability to query GitHub does not create a gate.

When hosted CI is optional, report it as not run, unavailable, pending, or observed, as appropriate. Its absence
alone does not lower the review verdict or require publication, extra permission, or a replacement pipeline.
If an optional run reveals an actual implementation defect, assess that defect on its evidence; optional status
does not excuse broken behavior. Keep actual hosting/branch-protection requirements separate from technical
acceptance: local acceptance cannot waive a required merge check. Unknown hosting configuration is not proof
that merge is allowed, but does not invent a hosted acceptance requirement either.

An existing explicit hosted criterion remains binding until the user authorizes its amendment. Record that
policy decision in the owning planning records and reassess acceptance independently; never relabel an absent
run as passed or rewrite historical review evidence. Establish the scope of required proof under the
[acceptance-candidate and closeout contract](LANDING.md#acceptance-candidate-and-administrative-closeout).
A literal-final-head acceptance prerequisite cannot silently become a delivery-only check. The following
hosted-evidence path applies only where the requirement remains explicit.

## Findings and verdict

A blocking finding is a traceable acceptance, correctness, security, data-integrity, scope, or evidence defect. Give severity (`critical`, `high`, `medium`, `low`), affected criterion, reproducible evidence, expected versus observed behavior, and correction. Separate non-blocking improvements from unproved residual risks. `accept` requires **Pass on every applicable Spec and Standards criterion**, every TASK acceptance criterion accounted for, and no blockers; any Fail or Unverified requires `revise`. Do not average away a missing requirement or score a N/A as a pass. Findings must identify which pass/ID and TASK criterion they affect. An independent review does not approve a PR or authorize merge.

## Missing hosted evidence and focused continuation

This continuation establishes initial independent acceptance when required hosted proof was missing. It does
not apply to administrative closeout after acceptance; land owns that delivery verification below.

Distinguish an implementation correction from an external evidence action. When the only unresolved acceptance
items are required hosted checks, record `revise`, keep those items `Unverified`, and state **Awaiting hosted
verification; no implementation correction identified**. Identify the missing checks, the criteria they satisfy,
and the next action. Do not invent a hosted requirement when the TASK or repository does not require one.

Inspect the actual CI triggers. If a PR is needed to produce the evidence, route to the authorized draft-publication
path in [landing standards](LANDING.md#draft-publication-to-obtain-hosted-evidence), not back to `work` for an
empty repair pass. The canonical report must establish that every other applicable requirement passes; a pending
hosted check cannot conceal a code defect, missing local verification, or unrelated uncertainty. The reviewer
remains read-only and does not grant publication authority.

On continuation, an independent reviewer verifies the original report's identity and independence, the current
diff and intervening changes, and the new hosted evidence. Record the run URL, event, PR head/base, actual tested
commit, required job conclusions and warnings. A PR merge commit is distinct from its source head: establish
which reviewed head and base it integrates, and require additional evidence if the accepted contract requires a
literal source-head run. Never substitute a branch name, an old green run, or a skipped required job for proof.

For unchanged reviewed content, retain the previous findings and clearly identified inherited checks; inspect
the missing evidence without repeating the entire code review or local gate solely because CI is now available.
Apply the existing advancing-base rules when relevant; genuinely new behavior requires review of the
affected implementation and interactions. Replace the complete canonical report atomically with the current
assessment. Only change to `accept` when all required evidence passes. A code failure routes to `work`; a queued,
missing, cancelled or infrastructure-failed run stays an evidence action, with its actual cause and next step.
Do not repeatedly poll an unchanged external state or create empty commits to retrigger it.

After accepted candidate A, route administrative closeout B to land's [final delivery verification](LANDING.md#verify-and-publish).
Land verifies the administrative diff and required run provenance, records delivery results in its ignored
receipt and PR body, and marks the PR ready when the publication requirements are satisfied. Pending delivery
neither rescinds A's acceptance nor requires a delivery-only `revise` report. No additional independent review
or canonical review update is required solely for administrative closeout, changed commit IDs or newly available
delivery CI results. Preserve the distinction between A's independent acceptance and B's delivery evidence.
Genuinely new implementation requires independent review; defects first route to `work` for repair. Missing
integration applicability holds its affected route for concrete evidence, not a new review solely for code overlap.
These rules do not waive initial acceptance or required final-head checks.

## Durable handoff

Publish the complete report at `<base-worktree>/.runs/reviews/<TASK-ID>/review.md`; chat is only a pointer. Resolve the base via Git's common directory and registered worktrees, and keep the ignored report directory within that base without following symlinks. Existing numbered `review-<NNNNN>.md` files are historical evidence: preserve them, but do not create new sequence entries. Replace only the canonical report, using a temporary file in the same directory and atomic rename. If writing or read-back fails, report an incomplete handoff and do not return an actionable chat-only verdict.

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
---
```

`target_status` is `clean` or the full `git status --porcelain=v1 --untracked-files=all` snapshot (use a YAML block scalar for multiple lines). For dirty reviews, identify each reviewed file version by path, state and digest or retained patch so a later session can detect drift; identify any selected ignored evidence even when Git status is clean. Include reviewer relationship, exact target/base, separate Spec and Standards tables with all stable IDs, TASK-criterion-to-evidence mapping, findings (or `None`), fresh commands/results, limitations, risks, and final verdict in the body. Include the next action and its owner, distinguishing implementation repair,
hosted evidence collection, independent evidence review, and ordinary landing. Read the canonical report back before handoff.

Older version-2 reports remain valid handoffs; read their canonical file and verify its declared branch, base/head, status, verdict, and any recorded snapshot against the target. Keep existing immutable history untouched. Only the canonical `review.md` supplies the latest verdict; never pick an older numbered file to override it.
