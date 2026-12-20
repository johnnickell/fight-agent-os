# Pi Skills

This is the fresh project-local home for Fight Agent OS skills:

```text
.pi/skills/<skill-name>/SKILL.md
```

Pi discovers skills here. Each skill has `name` and `description` frontmatter and focused instructions.
Design new capabilities through planning instead of copying the existing Factory suite. Follow this repository's
[planning conventions](../../planning/CONVENTIONS.md) when writing their outputs. Disposable product-design
exploration also follows the shared [design standards](../../docs/design/STANDARDS.md), and independent critique follows the
[design-review standards](../../docs/design/REVIEW.md).

Useful completions end with an explicit, copyable `Next:` command under the [handoff rules](../../docs/engineering/HANDOFFS.md).
Engineering routes through work/review repair loops, QA and land according to actual evidence. For a selected
Wayfinder map, favor finishing its decisions/grills and all approved EPICs, then all TICKET decompositions, then
all TASK decompositions before implementation selection. Recommendations preserve human decisions and do not
automatically invoke the next skill.

Installing Pi, providers, third-party skills, and terminal extensions is a separate setup step. No account
configuration or global skill installation is changed by this scaffold.

[Build](build/SKILL.md) is the local Team Lead coordinator: invoke `/skill:build TASK-NNNNN` for the exact TASK.
If you start from a TICKET, follow the [Build entry instructions](build/SKILL.md#bound-one-delivery) to identify
a recommended TASK. A TICKET reference alone cannot start stage setup or dispatch. Build uses the [bundled SDK engine](../../harness/pi/SUBAGENTS.md#all-role-build-default)
to start fresh Engineer, independent Review, applicable QA and authorized Land sessions. Land handles the
non-force push, ready PR and applicable screenshot uploads. Review and QA share the repair allowance; switching
stages does not reset it. The handoff is human review and merge on GitHub. If the installed Harness lacks the SDK
stage tool, dispatch waits for a deliberate update at a [safe boundary](../../harness/pi/WORKFLOW.md#safe-boundary-adoption).
Local context separation does not provide managed identity, sandboxing or Pi Durable execution.
Build is the single owner of [per-role model selection and local defaults](build/SKILL.md#pin-models-then-launch-fresh-roles),
independent of its coordinator's model. Explicit invocation and target-bound role choices take precedence; exact
selections are verified and pinned per delivery. Existing active children keep their selection. These are local
defaults, not implemented managed Agent profile configuration.
The read-only [next skill](next/SKILL.md) now recommends `build` by default for implementation and confirmed
repairs; evidence-only, QA, delivery and planning handoffs retain their appropriate stage commands.
It uses Board sections, Wayfinder inventory and current handoffs within a bounded read budget. Closed maps
and task histories are not reread to navigate; missing handoffs are reported for owner reconciliation.
Receiving workflow instructions and full execution context load when that workflow is invoked.
Both resolve [target project context](../../docs/engineering/PROJECT_CONTEXT.md) from the invocation checkout
and its instructions/bindings. Shared skill links stay with the provider; planning, standards, runtime, gates
and completion rules come from the target. `build` passes that context to every fresh role, so a bound consumer
does not need the same project substitutions repeated in each request.

[Sync](sync/SKILL.md) is the explicit accepted-work coordinator: `/skill:sync TASK-NNNNN`, with an optional
absolute `--checkout` for an already selected checkout. It requires current independent acceptance and the same
existing open PR, merges `origin/develop` through fresh Engineer, then automatically delegates verified delivery
to fresh Land through the same SDK tool used by Build, with an explicit `sync` PR subject.
Intent-preserving code conflicts alone do not require Review/QA again; defects, new behavior and failed checks
stop the fast path. Original reports remain unchanged. Skill discovery does not update an installed Harness.
The [SDK role flow](../../docs/engineering/sync/README.md#shared-sdk-stages) shows current ownership.
Independent Review and applicable QA are still required for changes to Sync itself.

[Writing for Agents](writing-for-agents/SKILL.md) supports skill/instruction authoring now.
[Graphify](graphify/SKILL.md) queries derived source relationships and scopes explicit maintenance; installing this
skill does not install its CLI or refresh a graph. The [skill assessment](../../docs/engineering/SKILL_GAPS.md)
tracks remaining capabilities. Future managed identities and phase order follow [Team roles](../../docs/engineering/TEAM.md).

During Work, [PHP backend engineering](php-backend-engineering/SKILL.md) guides use-case and adapter decisions. [React UI engineering](react-ui-engineering/SKILL.md) guides production component design, performance and accessibility. Both use the current assignment's authority.

Use [`/skill:audit-code`](audit-code/SKILL.md) to assess a named code boundary against accepted standards.
This replaces the old `audit` name without an alias. It does not explain slow runs, retries or time spent.
Update explicit invocations and skill path filters, and see [safe-boundary adoption](../../harness/pi/WORKFLOW.md#safe-boundary-adoption)
if you use a separately installed Harness.

Use [`/skill:retro`](retro/SKILL.md) to check whether work solved an earlier problem, or to revisit a TASK,
release or timezone-qualified date range. [Audit Runs](audit-runs/SKILL.md) explains execution and effort;
Retro checks the outcome against the original expectation. Both use authorized evidence and can offer
proposals without editing records or starting a writer.

Other read-only engineering skills include [architecture](architecture/SKILL.md) for design options, [security-audit](security-audit/SKILL.md) for trust
boundaries, and [adopt](adopt/SKILL.md) for Agent OS alignment choices. [Fix](fix/SKILL.md) diagnoses bugs and prepares
a tracking handoff; `work` owns repair. None substitutes for independent `review`.

[Compare](compare/SKILL.md) provides peer-project synthesis and a polished offline HTML report, distinct from
the single-boundary `audit-code` assessment, provider-focused adopt, cleanup proposals and independent review. Invoke `/skill:compare`
or `/skill:compare --projects project-slim,project-yii`; selection and settings follow the owning
[scope contract](../../docs/engineering/COMPARISON_SCOPE.md). Request PDF and/or Desktop delivery separately and
explicitly. The skill uses native reads and a static layout, not a comparison engine. It writes only ignored
report output and requested copies, never compared source or planning records. Workflow selection is `scratch`,
not source repair or acceptance. A fresh Harness containing its registration is required; existing hosts remain
unchanged until deliberate safe-boundary adoption.

The local Pi suite also provides [what](what/SKILL.md) to re-explain a confusing answer,
[ask](ask/SKILL.md) for grounded project questions, [ci](ci/SKILL.md) for build diagnosis,
[handoff](handoff/SKILL.md) for concise continuation, [learn](learn/SKILL.md) for lessons, and
[audit-simplify](audit-simplify/SKILL.md) for read-only code, writing and test cleanup proposals.
Use [simplify](simplify/SKILL.md) to clean up and deliver a completed change through Build. Plain-language output is
always expected; `what` helps when an answer misses that standard. A later request can ask for source changes
in the same conversation; use the relevant implementation guidance. These skills live in this repository's `.pi/skills/`;
consumer repositories receive guidance, not copied skills or new global installations. Reload skill discovery
and restart an installed Harness only at a safe session boundary after deliberately updating its source;
updating Markdown alone does not update a running extension's recognized skill list.

[Shared quality checks](../../docs/engineering/QUALITY.md) help `work` catch weak tests while writing them and
keep directly affected docs accurate with detail consulted on demand. `review` owns the detailed architecture,
code, test, instruction and README/CHANGELOG assessment; `audit-code` applies it to its declared sample; `architecture` identifies contract and documentation
impacts. `writing-for-agents` handles authorized instruction reconciliation. These checks preserve each skill's
scope and authority and do not install or automatically run an external cleanup workflow.

[QA](qa/SKILL.md) challenges reviewed TASKs or open PRs through actual UI, API, CLI, library/worker probes or
executable-instruction scenarios and writes canonical
PASS/FAIL/INCOMPLETE/N/A evidence. Use `/skill:qa TASK-NNNNN` or `/skill:qa <PR URL>` in an independent session.
Default flow is `work → review → qa → land → human merge`; `work` consumes QA failures and `land` publishes
suitable evidence. Changed behavior requires applicable QA regardless of UI; pure non-behavioral edits can have
reasoned N/A. Follow the [QA guide's visual-evidence rules](../../docs/engineering/QA.md#visual-evidence) to decide
whether to capture screenshots or compare them. Use relevant requests, outputs and observed state to verify
behavior. This local skill does not provision managed QA Agents or enforce a hosted merge gate.

[Release](release/SKILL.md) coordinates versioned package releases from their observed stage, using each target's
own policy and certifier. It covers docs, release-scoped independent review and applicable QA, branches, human
signing scripts, publication, Packagist and merge-back. Release candidates use a version-owned requirements
packet and independent reports, not borrowed TASK IDs. `/skill:review release 0.5.0` and
`/skill:qa release 0.5.0` are standalone recovery entrypoints. Automatic coordination requires a provider-supported
release dispatcher; the current TASK-only Build launcher is not one. See [release acceptance](release/references/acceptance.md).
Use `/skill:release 0.4.0 status` for a read-only inventory or `/skill:release 0.5.0` to prepare and continue within
the authorized scope. The existing global Pi skills link on the maintainer's machine also exposes this skill in
other repositories; run `/reload` in an active Pi session after updating these files. No new installation is needed
where that link is configured. Release guidance does not enable managed Runner execution or application deployment.
