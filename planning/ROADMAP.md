# Roadmap

The Roadmap owns delivery strategy; the [TASK Board](tasks/BOARD.md) owns executable priority and active work.
EPICs, TICKETs and TASKs retain their accepted requirements, dependencies and evidence. The
[capability inventory](FOUNDATION.md) distinguishes components from complete journeys. Each Project keeps file Planning authority until its verified empty activation.

## Approved blended delivery strategy

After the planning audit, John approved a blended approach rather than requiring terminal delivery before browser
journeys. This reconciliation follows the planning merges available in local `develop` at `a0fede1`, including
[operational observability](epics/00019-EPIC.md) and the [local terminal workspace](tickets/00110-TICKET.md).
It supersedes the global terminal-first ordering, not the accepted terminal outcome or its safety contracts.

Interleave terminal, browser and shared-foundation delivery where real dependencies and useful outcomes justify
it. Browser capabilities may precede or accompany managed execution; terminal capabilities need not wait for a
complete browser product or database Planning cutover merely because they belong to the same application.
Neither interface has blanket precedence. Both consume the same PHP-owned application operations and authority.

- Deliver named user/team outcomes or remove concrete delivery blockers, not infrastructure demonstrations.
- Implement and qualify shared suppliers before their consumers. Do not make an early supplier wait for a
  completed downstream browser, Agent or observability journey just to demonstrate its use.
- Preserve actual identity, current permissions, enrollment, immutable context/Harness inputs, durable effects,
  credential isolation, resource limits and recovery prerequisites. An allocated supplier is not a qualified one.
- Keep optional assistance, later Triage and broader managed-team features from becoming incidental prerequisites
  of earlier outcomes. Resolve any conflicting owner contracts explicitly; this strategy does not remove edges.
- Use existing TASK metadata for execution selection. This amendment changes no statuses, orders or dependencies,
  starts no second TASK and does not make a blocked TASK executable. Any reprioritization belongs in the owning
  records through an authorized planning update, not a competing queue in this document.

### Capability milestones

These are useful delivery outcomes, **not serial phases or a second backlog**. Shared prerequisites determine
which slices can proceed together; each owning record supplies acceptance and remaining scope.

| Outcome | Existing owners | Delivery boundary |
|---|---|---|
| Humans can access and operate the application | [Web foundation](epics/00003-EPIC.md), [authenticated shell](epics/00004-EPIC.md), [local installation](tickets/00023-TICKET.md) | Complete invitation/authentication and current-authority journeys with qualified operation; a React shell or identity component alone is not this milestone. |
| A repository has usable, authoritative Planning context | [Registered Planning](epics/00005-EPIC.md), [Harness and browser Planning Agents](epics/00006-EPIC.md) | Registration, context and versioned resources feed their real consumers. Deterministic Planning and protected Agent assistance retain separate prerequisites. Choose the prefix in setup and activate an empty board explicitly. |
| Human-operated Pi work becomes safer and easier to inspect | [Harness protection](epics/00006-EPIC.md#approved-incremental-harness-protection-and-retrieval--2026-10-07), [terminal workspace](tickets/00110-TICKET.md) | Deliver bounded local controls, screening and the independent local activity/log pane without claiming managed enrollment, isolation or full observability. |
| One approved TASK reaches durable Awaiting review | [Execution](epics/00007-EPIC.md), [startup and recovery](tickets/00032-TICKET.md), [managed team](epics/00014-EPIC.md) | Authorized start/inspect, recoverable preparation, distinct Lead/Engineer sessions, protected evidence and parallel/recovery qualification. This remains the first managed implementation proof, not a requirement to finish before browser work. |
| Reviewed work reaches a human PR handoff | [Review and delivery](epics/00008-EPIC.md) | Extend the same Workflow through independent Senior Engineer review, QA and Release Manager landing. Local skills do not prove managed role delivery; release/deployment remain separately scoped. |
| Operators can diagnose live and historical failures | [Operational observability](epics/00019-EPIC.md) | Deliver shared early diagnostic/runtime suppliers incrementally; complete native authorized Logs, verified archives, recovery and composed workload qualification before claiming the full outcome. Do not gate the independent local terminal log pane on this journey. |
| Humans can create projects and maintain instructions safely | [Project creation](epics/00009-EPIC.md), [instruction editing](epics/00010-EPIC.md) | Follow their own registration, physical custody, conditional mutation and publication dependencies; direct human operations do not acquire mandatory AI or coding-Workflow prerequisites. |

Memory, Triage/hotfix routing, project-specific releases, email change, Feature Flags, template authoring and the
AccessControl reference-consumer handoff remain accepted destinations in the EPIC table below. They proceed
through their own records; blending delivery neither cancels them nor makes their complete journeys blanket gates
for the milestones above. Personal daily workflows remain outside this software-factory project.

### Decisions and qualification still required

The audit exposed shared contract gaps, not permission to weaken them. The following is a source-linked risk
summary, not a complete list of holds or an instruction to implement these records out of Board order.

| Boundary | Owning records and next required evidence/decision |
|---|---|
| Agent creation, Team binding and initial authority | [TASK-00253](tasks/00253-TASK.md), [TASK-00258](tasks/00258-TASK.md): accept and qualify supported package/application composition; sequential calls or nested transactions do not establish the required guarantees. |
| Initial templates and later Triage input | [TASK-00299](tasks/00299-TASK.md), [Triage owner](tasks/00200-TASK.md): reconcile initial-catalog readiness with independently supplied Triage content. The existing hold remains until its owner contract is amended or satisfied. |
| Protected host, broker and real session lifecycle | [TASK-00350](tasks/00350-TASK.md), [delegation](tasks/00264-TASK.md): map reusable operational suppliers and prove authority, contribution and fresh-session enforcement without a circular dependency on completed managed delegation. |
| New-repository database authority | [TASK-00422](tasks/00422-TASK.md), [TASK-00425](tasks/00425-TASK.md), [Planning authority owner](tickets/00028-TICKET.md): qualify new-Project initialization separately from the existing-Project activation operation. |
| Human filesystem/Git effects and scheduling | [Save/Delete](tasks/00432-TASK.md), [fast-forward](tasks/00442-TASK.md), [scheduled synchronization](tasks/00443-TASK.md): settle protected transport, physical exclusion/conditional effects and actual current actor/delegation. Metadata fences alone do not prove filesystem isolation. |
| Recovery and operational qualification | [Real cutover](tasks/00104-TASK.md), [Agent restoration qualification](tasks/00233-TASK.md), [observability qualification](tasks/00487-TASK.md): retain each owner's actual restore, independent-witness, resource and failure evidence. Restart persistence or a small synthetic probe does not certify recovery. |

Missing contracts need an owner decision or supported upstream capability; missing enrollment needs the named
human action; missing runtime evidence needs qualification of the accepted contract. Keep these distinctions
visible instead of treating every `needs-info` record as ordinary implementation work. Do not reopen closed
Wayfinder decisions merely because their downstream delivery remains unimplemented.

## Near-term delivery sequence

### Simplify before expanding

The operator approved this sequence. Continue the [first hosted delivery](#parallel-foundation-work)
in parallel. It does not depend on migrating every workstation. Use the [Board](tasks/BOARD.md) for
selection and the original Build for work already underway.

1. [TASK-00821](tasks/00821-TASK.md) qualified the project command on shared OrbStack for its
   approved scope. Live qualification of separate repositories sharing one enrolled zone remains deferred.
2. [TASK-00772](tasks/00772-TASK.md) qualified the shared tooling in Symfony and Laravel under the
   amended pilot scope. Symfony's combined enrolled retirement and resource-bearing ordinary delivery remain
   with [Symfony TASK-00042](https://github.com/johnnickell/project-symfony/blob/develop/planning/tasks/00042-TASK.md).
   Keep stable promotion separate.
   [TASK-00822](tasks/00822-TASK.md) qualified Pi's installed command and shared runbook without
   activating the cutover on existing installations.
3. [TASK-00773](tasks/00773-TASK.md) qualified the shared command, managed installation, Pi Harness
   and consumer handoff. The five consumer adoptions remain separate.
   - [Fight Common TASK-00342](https://github.com/johnnickell/fight-common/blob/develop/planning/tasks/00342-TASK.md)
     and [Slim TASK-00066](https://github.com/johnnickell/project-slim/blob/develop/planning/tasks/00066-TASK.md)
     continue on their original allocations. Common can finish its own delivery; Slim continues its
     application verification and independent acceptance before publication.
   - Apply the first-wave findings before releasing CodeIgniter TASK-00043, Yii TASK-00048 and Fight
     AccessControl TASK-00264. Keep the shared cleanup, offline planning and application checks in the
     existing adoption records; reuse supplier proof where the behavior is unchanged.
   - Symfony TASK-00049, Laravel TASK-00049 and Fight Systems TASK-00007 remain separate follow-ups.
     Do not move existing allocations to adopt the new installation.
   - [TASK-00838](tasks/00838-TASK.md) gives managed previews an optional relay identity so Yii
     TASK-00048 can recognize HTTPS at the application without duplicating Docker discovery.
   - [TASK-00839](tasks/00839-TASK.md) makes independent QA responsible for preparing and retiring
     authorized disposable fixtures, including temporary HTTPS bindings in existing namespaces.
   - [TASK-00840](tasks/00840-TASK.md) lets each project register multiple named apps and opt in
     to private HTTPS tools. Main and each isolated checkout can use their own Mailpit and Horizon when provided.

Consider [repair counts](tasks/00805-TASK.md) and [chargeable intent](tasks/00807-TASK.md) together
at stage admission. Preserve the [separate operator decision](tasks/00806-TASK.md) about limit changes.
Defer TASK-00804 and TASK-00808 through TASK-00815. Reassess remaining gaps against the installed
workflow before doing more instruction cleanup. Preserve open decisions and retire proven duplicates.

[TASK-00837](tasks/00837-TASK.md) applies the simplicity principle to verification. Add a check
only when it covers a realistic failure with a consequence that existing evidence leaves unresolved.
This guidance can proceed independently of the starter rollout.

### Reduce the Pi harness

Keep [the lifecycle cutover](tasks/00822-TASK.md) focused on the installed project command.
Pi harness reductions can ship independently of starter rollout and hosted Planning.
Use the Board for selection and apply the [Review finding standard](../docs/engineering/REVIEW.md#findings-and-verdict)
when deciding what needs repair.

Aim to remove 5,000–10,000 production lines across the initiative. Treat that range as an estimate.
Count replacement code wherever it moves. Report tests, prose and assets separately. Preserve
needed behavior even if the estimate changes. Use [run audits and retrospectives](tasks/00823-TASK.md)
to check whether repeated decisions and unnecessary repairs decline without losing real defects.

### Shared worktree cleanup

[TASK-00821](tasks/00821-TASK.md) provides `bin/project <project-slug> <action> <TASK-ID>` in Agent OS.
The [runbook](../docs/engineering/PROJECT_ENVIRONMENTS.md) explains how to install that same implementation
as `fight-project` for use anywhere. Projects declare their Compose services, readiness, storage and
endpoints. Retain local delegates only for existing callers. Keep the [managed PHP tooling](../docs/engineering/LOCAL_TOOLING.md#shared-php-tooling-api-1)
and verify starter commands without Python. Libraries retain their own data policies.

Resolve slugs to canonical checkouts in ignored `var/projects.json`. Let the existing
[ingress registry](../docs/engineering/LOCAL_DOMAINS.md) own hostnames and checkout bindings.
Support a website and catalog together, separate repositories sharing a zone, and libraries without
ingress. Git and Compose supply current state. Never infer project identity from a hostname.

Use `worktree` for source alone, `up` for application services and verified URLs, `status` and `logs`
for inspection, and `stop` to pause. One task `down` retires owned routes and disposable Docker
resources before Worktrunk removes eligible source and refs. Protect unique work, active consumers
and durable data. On failure, report the failed step and resume with the same command. Main requires
explicit `--main` and keeps its source and data. Planning-only delivery needs no application stack.

Keep host binds as the default. The [mount pilot](research/00774-mount-pilot.md) isolated one cleanup
benefit for generated assets but left other binds in place, hid assets from ordinary host tools and did
not establish a repeatable speed advantage.

Keep local operation independent of hosted Planning. A future database can supply Project identity
while the workstation resolves its own paths. MCP can call the same command and return its result.
Existing run history stays with its [separate cleanup effort](tasks/00751-TASK.md).

### Carry operator decisions through Build

Workflow history helps locate work; it does not decide whether an operator request can proceed.
Apply that rule to the follow-ups below and reassess which changes the simpler harness still needs.

**Agents own verification for every TASK, starting now.** They run checks, collect evidence and resolve
gaps. The operator can choose to preview a result. No task depends on the operator testing it, submitting
proof or granting a waiver.

- [Finish unpublished delivery](tasks/00763-TASK.md) when Land left local commits and an upstream planning
  change interrupted publication. Preserve completed work and continue only the steps that remain.

The default starting total stays five. [Choosing a total at startup](tasks/00758-TASK.md) is separate from raising it mid-run.
Use the [Board](tasks/BOARD.md) to select the remaining work.

For interrupted delivery, [resume the original Build](../.pi/skills/build/SKILL.md#continue-a-retained-land-closeout)
before deciding what remains. An unavailable check should delay only the actions that depend on it.

### Parallel foundation work

**First hosted delivery.** Follow the [approved pilot scope](tickets/00028-TICKET.md#first-hosted-delivery).
Start human Project access and Planning alongside mail qualification and staging. Use local Pi to deliver
one task from the hosted board. Keep the full Agent runtime, managed prototype storage and archive search
off this path. Rehearse on staging and prove production restore before the operator switches Agent OS.
Historical run cleanup and starter adoption can proceed independently.

**December 13 priority.** Deliver external workspaces and fresh hosted Planning alongside the existing
codebase improvements. The [Board](tasks/BOARD.md) owns ordering, eligibility and active work. These outcomes
can overlap as dependencies clear. Use [native Pi subagent streams](../harness/pi/README.md#follow-a-subagent-in-pi)
instead of the retired terminal layout.
Keep application logs in existing project tools, separate from Pi. Measure fresh local builds against ten minutes separately from
[hosted verification](tasks/00620-TASK.md). Preserve independent Review, QA and human merge.

1. **Separate workspaces.** [Both layout readers are accepted](tasks/00720-TASK.md), as is
   [fresh sibling allocation for opted-in targets](tasks/00721-TASK.md). Preserve existing paths. Before wider
   rollout, pilot with Slim, compare cleanup and concurrent startup, then qualify each consumer.
   Keep canonical `.runs` for coordination, independent results and recovery. [New writes follow that layout](tasks/00724-TASK.md)
   in the accepted implementation. [The historical inventory and disposable rehearsal](tasks/00725-TASK.md) left
   existing evidence in place. Never bulk move active state.
2. **Build Planning and staging in parallel.** Qualify [access](tasks/00498-TASK.md), [artifact and queue semantics](tickets/00026-TICKET.md)
   and [work selection](tickets/00027-TICKET.md). Choose the [Project prefix](tasks/00726-TASK.md) in production web setup.
   Start each Project at 00001 with [project-qualified TASK keys](tasks/00727-TASK.md) and Project context on EPICs
   and TICKETs. Follow [hosting](tickets/00122-TICKET.md) and [recovery](tickets/00124-TICKET.md) dependencies.
   Resolve existing packaging, mail and operator holds explicitly. Local demonstrations do not certify staging.
3. **Start empty.** The [authority contract](tickets/00028-TICKET.md) supersedes legacy import plans. Qualify the
   [file-skill bridge](tasks/00730-TASK.md), [document retirement](tasks/00729-TASK.md) and [staging proof](tasks/00728-TASK.md).
   The [human switch](tasks/00104-TASK.md) activates this Project first and retires old planning documents through a
   reviewed change. Keep history in Git and preserve durable guidance. No historical import or counter carryover.
   Select any remaining work anew in the hosted queue. Record the switch outside the retired backlog.
4. **Connect the custom harness immediately afterward.** Prepare contracts before activation. Use the hosted
   [Planning tools](tasks/00731-TASK.md), then [run coordination and handoffs](tasks/00732-TASK.md) and
   [private memory and trusted skills](tasks/00733-TASK.md). Preserve these outcome descriptions in the handoff
   to the new operator. Create fresh hosted work only by deliberate selection. Do not require the full MCP suite
   for cutover. Keep file-based skills available while hosted tools qualify.

Agent OS and the [Symfony starter](tasks/00598-TASK.md) qualified the same packed frontend for sign-in,
authorized administration and a host-owned page. Select subsequent framework adoptions according to consumer need.

### Continuous engineering improvement

Start the [manual Pi audit loop](epics/00034-EPIC.md) alongside the priorities above. The operator starts each
audit and selects improvements. Auditors explain what happened and recommend work. They never change the
instructions they are evaluating.

1. Use [audit-code](tasks/00735-TASK.md) for static assessment and the [audit-runs report](tasks/00738-TASK.md)
   to explain successes, failures and incomplete work. Audit Runs uses the [scoped run inventory](tasks/00737-TASK.md)
   to account for interventions, repeated checks, time and usage. Both use the [shared findings handoff](tasks/00736-TASK.md).
2. [Measure one CI improvement](tasks/00739-TASK.md) before scaling the team. Confirm that a faster result
   still detects a known failure. Use [compare](tasks/00740-TASK.md) to identify transferable practices and
   [retro](tasks/00741-TASK.md) to revisit a problem, TASK, release or period.
3. Start with a single auditor. Use [bounded explorers](tasks/00742-TASK.md) for distinct questions when the
   extra time and usage are justified. Use [Writing for Agents](../.pi/skills/writing-for-agents/SKILL.md#batch-selected-assessment-findings)
   to plan only the selected recommendations in their owning repositories. Keep implementation separate.
   Revisit scheduling after the manual loop proves useful and production identity, memory and
   access controls are ready for a separate decision.

**Aim for a 10× improvement every year.** Use a [monthly, operator-led retro](tasks/00744-TASK.md) to
check the previous change, find the next constraint and propose one measurable experiment. Pilot accepted
user outcomes per active human hour on a fixed mix of work. Count recovery and failed attempts. Compare
with the prior year and credit gains only within agreed quality, elapsed time and cost limits. Report
the measured result even when it falls short. Keep scheduling a separate decision.

**Turn settled decisions into software.** Use audit-runs to find expensive or inconsistent decisions
that recur. Ask the owner to resolve ambiguous cases with examples. Once the rule is clear, give one
tool responsibility for applying it and explaining its result. Keep judgment for exceptions. For example,
verification scope can select suites from changed inputs and run the full set when impact is unknown.
Use retro to check whether the change saved effort and reduced variation without missing defects.

The [synthetic Build audit](tasks/00654-TASK.md) showed that an auditor could explain a retry from retained evidence and leave a missing reason unknown. Before considering live collection, name a separate consumer, qualify [private evidence operations](tickets/00094-TICKET.md), and agree on access, retention and deletion across backups. Keep transcript bodies out of [ordinary phase activity](tasks/00386-TASK.md). The operator selects each task for execution.

## Current planning handoff

**Shared frontend and skeleton adoption:** [EPIC-00027](epics/00027-EPIC.md) covers the shared
React/TypeScript/Bootstrap library, branding, and table/URL behavior. The first human-account package is
available on public npm as [`@fight-systems/react-foundation@0.1.0`](https://www.npmjs.com/package/@fight-systems/react-foundation/v/0.1.0)
and is qualified in Agent OS. Each receiving skeleton still needs its own Access Control qualification;
the earlier Symfony check covered a packed candidate, not the published release. The Board owns executable
order. Later Agent provisioning and EPIC-00018's comprehensive reference handoff remain separate.

**TASK-00570 area-F acceptance checkpoint:** [The accepted TASK](tasks/00570-TASK.md#accepted-implementation-checkpoint--2026-11-06)
records independent Review version 3 ACCEPT and documentation QA version 2 PASS on
`226a054cef9812f84b674c1b73b990e5cbf96887` (26 passed / 0 failed / 0 incomplete / 1 visual/HTTPS N/A).
R1/R2 are resolved; all 97 unfinished execution/delivery records are accounted for (79 corrected / 18 justified
unchanged), with six terminal records preserved. TASK-00571 receives canonical coverage. Managed execution,
review/release implementation, actual suppliers and whole-portfolio acceptance remain separate. Publication and
eligible cleanup are pending at this checkpoint; current outcomes are in canonical ignored
`.runs/tasks/TASK-00570/runs/land.md` and the TASK PR. Human merge remains separate; priorities are unchanged.

**TASK-00569 area-E acceptance checkpoint:** [The accepted TASK](tasks/00569-TASK.md#accepted-implementation-checkpoint--2026-11-06)
records independent Review version 3 ACCEPT and documentation QA PASS on
`3bd959f2168fc41ec0f4900e71557f1eaa9928b3` (26 passed / 0 failed / 0 incomplete / 1 visual/browser/TLS N/A).
All 111 unfinished EPIC-00006/00011 records are accounted for (87 corrected / 24 justified unchanged), with
28 terminal exclusions preserved, including completed TASK-00555. Canonical coverage remains for TASK-00571;
feature implementation, supplier/authority holds and whole-portfolio acceptance remain separate. Publication/final
delivery verification and eligible cleanup are pending at this checkpoint; current outcomes are in canonical ignored
`.runs/tasks/TASK-00569/runs/land.md` and the TASK PR. Human merge remains separate; no post-merge planning chore.

**TASK-00568 area-D acceptance checkpoint:** [The accepted TASK](tasks/00568-TASK.md#accepted-implementation-checkpoint--2026-11-06)
records independent Review version 3 ACCEPT and complete documentation QA PASS on
`fa28fd79eee6b7ce11d13a2d80901177bd16c04c` (27 passed / 0 failed / 0 incomplete / 1 visual-TLS N/A).
All 63 unfinished EPIC-00014/00017 records are accounted for (53 corrected / 10 justified unchanged);
TASK-00571 still consumes canonical coverage. Feature implementation, actual supplier holds and whole-portfolio
acceptance remain separate. Publication and eligible cleanup are pending at this checkpoint; current outcomes are
in canonical ignored `.runs/tasks/TASK-00568/runs/land.md` and the TASK PR. Human merge remains separate.

**TASK-00567 area-C acceptance checkpoint:** [The accepted TASK](tasks/00567-TASK.md#accepted-implementation-checkpoint--2026-11-06)
records independent Review version 3 ACCEPT and documentation QA PASS on
`125b4a85a1fe39457bb370f195d922cb89d30feb` (27 passed / 0 failed / 0 incomplete / 1 visual-TLS N/A).
All 57 unfinished EPIC-00009/00010 records are accounted for (44 corrected / 13 justified unchanged);
TASK-00571 receives canonical coverage. Feature implementation, supplier holds and whole-portfolio acceptance
remain separate. Publication and eligible cleanup are pending at this checkpoint; current outcomes are in
canonical ignored `.runs/tasks/TASK-00567/runs/land.md` and the TASK PR. Human merge remains separate.

**TASK-00565 area-A acceptance — 2026-11-05:** [the accepted checkpoint](tasks/00565-TASK.md#accepted-implementation-checkpoint--2026-11-05)
records independent Review ACCEPT and nonvisual QA PASS on clean `37613562`, mechanically integrated as
`4642f018`; R1/R2 are resolved. Exhaustive coverage, TASK-00571's evidence handoff, completed history and the
Lifecycle readiness repair remain. The integrated normal gate freshly passes all 25 phase rows
(`20261105T215954Z-11835`), not reused application execution. The filesystem locking limitation remains
unrepaired. Publication/final delivery checks and eligible cleanup are pending at this checkpoint; actual results
are in canonical ignored `.runs/tasks/TASK-00565/runs/land-receipt.md` and the TASK PR. Human merge is separate;
no sibling/source/supplier/Feature acceptance is inferred. Other priorities/dependencies remain unchanged.
The architecture-decomposition checkpoint below is historical; routing stays with the Board.

**TASK-00585 accepted repair checkpoint — 2026-11-05:** [the TASK](tasks/00585-TASK.md#accepted-implementation-checkpoint--2026-11-05)
records independent Review ACCEPT and visual/behavioral QA PASS on `3d324c7e` (10 groups; QA-01 resolved),
with a mechanical advancing-base bridge. Publication/capture access and eligible cleanup are pending at this
checkpoint; actual results are in canonical ignored `.runs/tasks/TASK-00585/runs/land/receipt.md` and its
implementation PR, not historical planning PR #215. The bounded input/admission/compact-display/timeout repair
does not establish original incident attribution, correct existing summary-count debt, guarantee descendant
shutdown or deliver TASK-00561's all-role SDK cutover. Human merge and any global rollout remain separate.

**TASK-00566 area-B acceptance checkpoint:** [The accepted TASK](tasks/00566-TASK.md#accepted-implementation-checkpoint--2026-11-05)
records independent Review ACCEPT and documentation QA PASS on `7c9666af4dde06e05c8505c56cb00685c58ce7ab`.
EPIC-00005's 50 unfinished planning records are corrected, three completed records preserved and no archived
descendants found. TASK-00571 receives canonical area coverage; other areas/source delivery remain separate.
Publication and eligible cleanup are pending at this checkpoint; current outcomes are in canonical ignored
`.runs/tasks/TASK-00566/runs/land.md` and the TASK PR. Human merge remains separate.

**TASK-00564 acceptance checkpoint:** Independent Review ACCEPT and nonvisual QA PASS cover candidate
`c160a31ba985978633c904e8493c091c8a35d785`. Publication and final delivery checks were pending at this checkpoint;
current results are in canonical ignored `.runs/tasks/TASK-00564/runs/land.md` and the TASK PR. Other EPIC slices
remain separate. The approved-planning narrative below records its original checkpoint, not current TASK status.

**Completed architecture correction — EPIC-00023:** All six TICKETs are done. The [owning EPIC](epics/00023-EPIC.md#progress)
records the accepted work and its limits. The planning summary below is historical and records the
approved whole-PHP-application correction and all-unfinished-plan reconciliation. Grill and the full six-TICKET
split are complete: [TICKET-00131](tickets/00131-TICKET.md) through [TICKET-00136](tickets/00136-TICKET.md) own guidance,
portfolio plans, canonical transaction/audit adoption, Project CQRS, remaining identity/security/delivery and shared
safe errors. TICKET-00131's single-TASK decomposition is approved and written as [TASK-00564](tasks/00564-TASK.md),
with no blockers and explicitly approved `order: 1` ahead of currently ready PHP feature work. TICKET-00132's
seven-area decomposition is approved and written as [TASK-00565](tasks/00565-TASK.md) through
[TASK-00571](tasks/00571-TASK.md), orders `2`–`8`: six independent area corrections after TASK-00564, then actual
operations/architecture correction with final combined coverage after those six. The owning TICKET records area
coverage. TICKET-00133 covers two independent integration slices: Common DBAL and explicit Role audit. See the
[owning TICKET](tickets/00133-TICKET.md#decisions-and-progress) for their state. TICKET-00134's two cutovers are
approved/written as [TASK-00574](tasks/00574-TASK.md) (Workspace/bootstrap/reference ownership, order `11`, after
TASK-00564) and [TASK-00575](tasks/00575-TASK.md) (Project creation/inspection, order `12`, after TASK-00574), with no
blanket DBAL/Role-audit or portfolio gate. TICKET-00135's six corrections are approved/written as
[TASK-00576](tasks/00576-TASK.md) through [TASK-00581](tasks/00581-TASK.md), orders `13`–`18`: Console, HTTP invitations,
directory/catalog/Role operations, authentication/sessions/CSRF, activation/passwords and credential recovery/mail.
The adopted supplier baseline and remaining qualification are in the [owning TICKET](tickets/00135-TICKET.md#adopted-supplier-and-remaining-qualification); see the Board for current status. TASK-00577 consumes TASK-00576's policy. TICKET-00136's single end-to-end safe-error cutover is approved/written as
[TASK-00582](tasks/00582-TASK.md), order `19`, ready-for-agent behind TASK-00564 only, owning dependency qualification,
HTTP/Console failure presentation, affected clients and removal together. Grill, all six TICKETs and their nineteen
TASKs are now fully planned; no decomposition remains for this EPIC. Other TASK priorities remain unchanged.
The [current Board](tasks/BOARD.md) owns work selection; this historical summary does not establish supplier
availability beyond what the completed TASKs verified.

**TASK-00560 accepted Engineer checkpoint — 2026-11-05:** [the TASK](tasks/00560-TASK.md#accepted-implementation-checkpoint--2026-11-05)
records independent Review ACCEPT and QA PASS on `c60eb6b` and a verified mechanical integration. Publication and
final delivery checks remain pending at this checkpoint; current results are in
`.runs/tasks/TASK-00560/runs/land/receipt.md`. TASK-00561 retains the independent-stage cutover.

**TASK-00563 accepted LOGS checkpoint — 2026-11-04:** [the TASK](tasks/00563-TASK.md#accepted-implementation-checkpoint--2026-11-04)
records independent Review ACCEPT and visual/behavioral QA PASS on amended candidate `9d9d952`, including the
explicit Sol/high QA/Land defaults and sole-owner caller documentation. Publication/capture access and eligible
cleanup are pending at this checkpoint; actual outcomes are in canonical ignored
`.runs/tasks/TASK-00563/runs/land-delivery.md` and the TASK PR. Main/two-worktree tooling observation passed;
full worktree HTTPS/auth startup and everyday package rollout remain unclaimed. The following original planning
checkpoint retains its historical dependency/authorization statements, not today's TASK-00563 stage.

**Approved local Build/Herdr follow-on — 2026-11-02:** [TICKET-00130](tickets/00130-TICKET.md) requirements and
TASK decomposition are approved: [TASK-00560](tasks/00560-TASK.md) delivers upstream Engineer execution;
[TASK-00561](tasks/00561-TASK.md) completes independent stage cutover and launcher retirement after TASK-00560;
[TASK-00562](tasks/00562-TASK.md) delivers AGENTS browsing/simple pane names; [TASK-00563](tasks/00563-TASK.md)
delivers stack-wide LOGS with Main/Follow and service filters. TASK-00560/00562/00563 wait for accepted/integrated
TASK-00544 and TASK-00554. TASK-00544 has independent Review ACCEPT and bounded QA PASS on its accepted
candidate; publication and cleanup are pending at this checkpoint, with current results in
`.runs/build/TASK-00544/20261102-build-01/land-01/result.md` and [PR #202](https://github.com/johnnickell/fight-agent-os/pull/202).
No installation or implementation starts from this planning handoff. New TASKs are unranked,
existing Board priority is unchanged, and no unrelated map phase is marked complete. Execution selection remains
with the Board after prerequisites are satisfied.

John authorized prioritized upstream subagent adoption on 2026-11-01:
[TICKET-00129](tickets/00129-TICKET.md) / [TASK-00554](tasks/00554-TASK.md) has independent Review ACCEPT
and bounded QA PASS on its accepted candidate. Publication and cleanup were pending at closeout; current results
are in `.runs/tasks/TASK-00554/runs/land/receipt.md` and the TASK PR. [TASK-00544](tasks/00544-TASK.md) retains its separate existing-monitor repair scope.
[TASK-00555](tasks/00555-TASK.md#accepted-implementation-checkpoint--2026-11-04) has independent Review ACCEPT
and behavioral QA PASS for its conditional native-first MCP evaluation. Publication and cleanup were pending at
that checkpoint; current results are in `.runs/tasks/TASK-00555/runs/land/receipt.md` and its TASK PR. Live Fight
integration prerequisites remain unverified. This priority does not cancel unrelated active resource work.

**TASK-00553 accepted supplier checkpoint:** independent Review and QA accept the candidate recorded in
[TASK-00553](tasks/00553-TASK.md#accepted-implementation-checkpoint--2026-11-01). Publication and cleanup
are separate; actual outcomes are in `.runs/tasks/TASK-00553/runs/land/receipt.md` and its PR. [TASK-00543](tasks/00543-TASK.md#accepted-implementation-checkpoint--2026-11-02)
has independent Review ACCEPT and QA PASS on its integrated candidate; publication and final delivery checks
are separate, with current results in `.runs/tasks/TASK-00543/runs/land/receipt.md` and its TASK PR. Older
references below to TASK-00543 being unstarted are historical checkpoints.

**TASK-00548 accepted implementation checkpoint:** [accepted simplification](tasks/00548-TASK.md#accepted-implementation-checkpoint--2026-10-31)
has independent Review ACCEPT and nonvisual QA PASS on `a7e062a` plus the exact owner-authorized ignore,
committed as `15bf30f`; the complete 24-phase gate is qualified reused evidence. Publication and eligible cleanup
are pending at this checkpoint; exact PR/delivery/cleanup results are in canonical ignored
`.runs/tasks/TASK-00548/runs/land/receipt.md` and the TASK PR. Main/current source/ref, private legacy history and
unknown/shared resources remain held. Acceptance is not completed cleanup or human merge; earlier checkpoints
retain their history. TASK-00543/00544 remain unstarted; generated Board eligibility owns execution selection.

**TASK-00546 accepted repair checkpoint:** [TASK-00546](tasks/00546-TASK.md#accepted-repair-closeout-checkpoint--2026-10-31)
has independent Review ACCEPT and affected nonvisual QA PASS on candidate `369664f`. Publication and cleanup
were pending at this checkpoint; actual results and holds are in the canonical ignored TASK Land handoff and
[PR #186](https://github.com/johnnickell/fight-agent-os/pull/186). Human merge remains separate.

**TASK-00546 accepted implementation checkpoint — historical:** [TASK-00546](tasks/00546-TASK.md#accepted-implementation-checkpoint--2026-10-31) has independent Review ACCEPT and nonvisual QA PASS on candidate `6c47704`. Publication and cleanup were pending at this checkpoint; current results are in the canonical ignored TASK Land handoff. Human review/merge remains separate.

**TASK-00546 repair cycle 2 — historical checkpoint:** [R3/R4/R5 repair](tasks/00546-TASK.md#repair-cycle-2--r3r4r5-2026-10-31)
restores shared storage-effect prerequisites, original protected-image policy and truthful cache-inventory outcomes.
Focused owning checks and the new 24-phase final gate pass (`20261031T034831Z-22913`). Gate PASS is not
upstream READY: canonical Work handoff owns current-source observation status, external proof and affected holds.
SAME runtime/receipt/history and existing legacy holds are protected. Renewed independent Review/nonvisual QA
follow the committed Work handoff; no acceptance, retirement or publication. Allowance: 5 effective / 2 consumed /
3 remaining. Canonical ignored Work handoff owns current proof and exact dispositions.

**TASK-00546 integration — historical checkpoint:** [standing Land readiness](tasks/00546-TASK.md#integration-and-standing-land-readiness--2026-10-31)
combines accepted TASK-00547's lifecycle with recoverable storage and executable preservation/capability checks.
Original runtime/receipt/history are reused; the final combined-source 24-phase gate passed
(`20261031T023423Z-15117`). External preservation and bounded real cleanup/resume are qualified; original
capability/ACL and historical resource holds remain explicit. Independent Review/QA remain pending.
Canonical ignored Work handoff owns current proof/affected holds;
allowance stays 5 effective / 1 consumed / 4 remaining, without another routine disposal-approval step.

**TASK-00546 repair cycle 1 — historical checkpoint:** [R1/R2 owning repair](tasks/00546-TASK.md#repair-cycle-1--r1r2-2026-10-29)
passes focused endpoint-alias/effective-Compose-input regressions, but its one final changed-source gate failed in
`ActivationApiTest::testRateBoundary` (429 expected, 500 received). Work verification is incomplete; coordinator
intake owns the out-of-scope gate failure. Renewed independent Review and nonvisual QA remain pending. Scope/order/dependencies and
predecessor protections are unchanged; shared allowance is 5 effective / 1 consumed / 4 remaining. Canonical
ignored Work handoff/resource companion retain current evidence. No independent acceptance or publication.

**TASK-00546 Work2 historical checkpoint — not current review readiness:**
[TASK-00546](tasks/00546-TASK.md#work2-implementation-checkpoint--2026-10-29) implements bounded recoverable
storage, host reserve/retention admission and same-helper disposable-runtime retirement. Focused direct
helper/runtime/Build-caller evidence is retained; the frozen-source 24-phase local gate passed with a complete
source/input/artifact bridge. Independent Review/QA are next from the committed Work handoff. Scope/order/dependencies and prior TASK limits are unchanged. No acceptance, publication,
fleet or physical-reclaim claim. Current evidence is canonical ignored `.runs/tasks/TASK-00546/runs/work-handoff.md`.

**TASK-00546 Work1 historical checkpoint — not current Work readiness:**
[TASK-00546](tasks/00546-TASK.md#current-work-checkpoint--incomplete-2026-10-29) has a partial executor visibility
repair with a 15-case controlled matrix and a bounded fresh worker probe, not full implementation acceptance.
Cache-to-source recoverability remains uncorroborated; the unqualified reclamation/admission draft was withdrawn.
Automatic reclamation, executable retention/reserve and lifecycle/caller work remain unfinished. Build owns
prerequisite recovery/Work continuation via canonical ignored `.runs/tasks/TASK-00546/runs/work-handoff.md`;
no final gate or independent stages have run. Historical ownership is still not required for positively
recoverable artifacts; scope and protections are unchanged. TASK-00545's accepted source is integrated and its
ownership hold is resolved. TASK-00543 depends on TASK-00546; TASK-00544 follows transitively. TASK-00542's
limits/evidence remain separate. No cleanup or physical-reclaim claim. The following closeouts are historical.

**TASK-00545 acceptance checkpoint — 2026-10-29:** [TASK-00545](tasks/00545-TASK.md#accepted-implementation-checkpoint--2026-10-29)
received independent Review ACCEPT and scoped nonvisual QA PASS for candidate `946949e9240b3b16db7bde7425d93da3589b0fb8`.
Publication and eligible cleanup are pending at this checkpoint; actual results and finite actions are in
canonical `.runs/tasks/TASK-00545/runs/land-handoff.md`. Acceptance is not merge or fleet qualification.
The TASK-00542 checkpoints below remain separate, preserved history.

**Accepted H closeout checkpoint — 2026-10-29:**
[TASK-00542](tasks/00542-TASK.md#accepted-h-closeout-checkpoint--2026-10-29) records independent Review11
ACCEPT and QA12 PASS; R10 is resolved. Done records implementation acceptance, not completed delivery.
Repaired publication/checks and eligible cleanup are pending at this frozen checkpoint; actual results and finite
next actions are in canonical ignored `.runs/tasks/TASK-00542/runs/primary-land16-handoff.md` and
[PR #181](https://github.com/johnnickell/fight-agent-os/pull/181). NEW repair6 resources remain obligations;
original retirements are never replayed, the old partial stays immutable. P1/P2/F1/current effects keep full
delivery INCOMPLETE; no all-disk-clean, foreign-preservation, physical-reclaim or integrated-fleet runtime PASS.
Shared allowance is 6/6 consumed, none remaining. John owns merge without a post-merge chore.
TASK-00543/00544 remain unstarted; generated eligibility does not waive cleanup-first effects. TASK-00545 is
separate. Earlier checkpoints below retain original facts and allowances, not current acceptance/readiness.

The following R10 repair paragraph is a preserved checkpoint, not current acceptance/readiness.

**Current repair — R10:** [TASK-00542](tasks/00542-TASK.md#current-repair--r10-directory-metadata) is reopened
for Review10's confirmed macOS directory-xattr defect. Same-helper native metadata-only/no-follow repair needs
fresh final verification, independent Review and affected QA. Sixth/final cycle is consumed (6/6; none remaining).
Fresh isolated verification is authorized with original provenance, never retired-runtime recreation; ignored
`.runs/tasks/TASK-00542/runs/repair-6/handoff.md` owns evidence/resources/finite later recovery. Real source,
private data and partial Land15 copy stay protected. P1/P2/F1 remain separate holds, no real apply/publication,
full delivery or foreign-preservation PASS. TASK-00543/00544 remain unstarted; TASK-00545 stays separate.
Earlier checkpoints below retain original facts/allowances, not current R10 acceptance/readiness.

**Accepted F closeout checkpoint — 2026-10-29:**
[TASK-00542](tasks/00542-TASK.md#accepted-f-closeout-checkpoint--2026-10-29) records independent Review9
ACCEPT and QA11 PASS on repaired F; R9 is resolved. Done records accepted implementation, not full delivery.
Repaired publication/checks and eligible primary cleanup are pending at this frozen checkpoint; actual results
and finite next actions are in canonical ignored `.runs/tasks/TASK-00542/runs/primary-land14-handoff.md` and
[PR #181](https://github.com/johnnickell/fight-agent-os/pull/181). P1/P2 holds and F1 strict preservation FAIL
remain, with 5/5 repairs exhausted. No all-disk-clean, integrated-fleet runtime PASS, future growth cap, queue
or post-merge chore. John owns merge. TASK-00543/00544 remain unstarted; generated eligibility does not waive
outstanding cleanup-first effects. TASK-00545 is separate future work, not a dependency.

The following R9 repair and D acceptance paragraphs are preserved checkpoints, not current stage instructions.

**Current repair — R9:** [TASK-00542](tasks/00542-TASK.md#current-repair--r9-excluded-link-readers) is reopened
for the confirmed excluded read-only LINK capability gap. Final cycle5 is consumed (5/5; none remaining).
New local verification, independent Review and affected QA are required; canonical ignored
`.runs/tasks/TASK-00542/runs/repair-5/handoff.md` owns repair evidence. P1/P2/F1 remain separate holds; no
real apply/publication, requirement expansion or TASK-00545 dependency. Prior D acceptance is historical.

**Current accepted candidate — 2026-10-29:** [TASK-00542](tasks/00542-TASK.md#current-accepted-candidate--2026-10-29)
records independent Review7 ACCEPT and QA10 PASS on repaired D; QA-02 is resolved. Done records accepted
implementation, not full delivery. Repaired publication/checks and eligible cleanup are pending at this frozen
checkpoint; actual results and finite consumer/authority holds are in canonical ignored
`.runs/tasks/TASK-00542/runs/primary-land12-handoff.md` and [PR #181](https://github.com/johnnickell/fight-agent-os/pull/181).
No all-disk-clean, integrated-fleet runtime PASS or future growth-cap claim. John owns merge without a delivery
queue or post-merge Board chore. TASK-00543/00544 remain unstarted; generated eligibility does not waive the
outstanding cleanup-first effects. TASK-00545 remains separate future work, not a dependency.

The revision and Review4/QA8 checkpoints immediately below are preserved history, not current stage instructions.

**Current revision:** [TASK-00542](tasks/00542-TASK.md#current-repair--qa-02) remains in-progress for canonical
QA9 QA-02. The original owned-root fixture is recovered through the repaired helper; final verification and
independent Review/affected QA are required. Earlier acceptance is historical. Real delivery resources and
primary runtime stay protected; TASK-00543/00544 stay unstarted
and blocked. No delivery queue or post-merge chore is introduced.

**Accepted implementation checkpoint — 2026-10-28:** [TASK-00542](tasks/00542-TASK.md#land-acceptance-checkpoint--2026-10-28)
has independent Review4 ACCEPT and QA8 PASS for candidate `90f6bdd83acb51c22793477398332f702c078116` under 1A/2A.
Primary publication and safe eligible cleanup are pending at this frozen checkpoint; actual delivery results and
remaining actions are in canonical ignored `.runs/tasks/TASK-00542/runs/primary-land10-handoff.md`. Acceptance
is not all-resource retirement, human merge or integrated-fleet PASS. No persistent merge queue or post-merge
Board chore is added. TASK-00543/00544 are unstarted; the Board's generated eligibility remains authoritative.

**Planning update — 2026-10-28 (historical checkpoint):** John approved standalone [TASK-00545](tasks/00545-TASK.md) for retained-checkout
report protection; implementation is unstarted and existing priority/dependency/active ownership is unchanged.
TASK-00542 retains its separate active session and standalone Docker case. PR #179 is verified merged at
`1ccba352f7bbf0bee09139719050d915cec7f2ba` and locally integrated; its base-integration prerequisite is satisfied
here. See [TASK-00540's reconciliation](tasks/00540-TASK.md#delivery-reconciliation--pr-179). The October 27
paragraph below is preserved as its planning checkpoint, not a current merge request or implementation-state
observation. This planning change does not repair or accept either bug.

The following original priority checkpoint preserves its then-current implementation/acceptance observations;
the sequence remains approved, while today's TASK-00542 acceptance is recorded above.

**Current approved priority — 2026-10-27:** John selected [TASK-00542](tasks/00542-TASK.md) ->
[TASK-00543](tasks/00543-TASK.md) -> [TASK-00544](tasks/00544-TASK.md), `order: 1`:
current active-repository disposable-storage cleanup qualification, exact local worktree testing runtimes,
then continuous installed workspace child/log following. Explicit blockers enforce the cleanup-first sequence;
TASK-00542 retains completed TASK-00540 as predecessor, with PR #179 integration required before implementation
starts on base. PR #179 is integrated; TASK-00542 Engineer work started October 28 in its selected isolated
checkout. Its updated scope records the eight-project inventory, authorized isolated secondary fixes/PRs
without extra TASKs, and complete removal of delivery-marker bookkeeping. Acceptance/integration remain
pending and later TASKs are unstarted.
TASK-00540 stays done with its existing reports/delivery provenance unchanged. TASK-00539 moves to `order: 2`;
all other orders/active ownership remain unchanged. Use the [Board](tasks/BOARD.md)
for actual eligibility. Secondary fixes must follow each owning project's instructions and verified default;
John retains every merge. Local skills do not deliver
managed TASK-00140 or browser execution authority.

**Previous priority checkpoint — 2026-10-26 (historical):** [TASK-00539](tasks/00539-TASK.md), `order: 1`, is the maintainer-approved
bounded invitation API throttle-clock repair. Its plan is included in TASK-00537's PR #171; implementation has
not started. TASK-00537 records accepted implementation as done, not merge or deployment; its current delivery
and cleanup result remains in the [Land checkpoint](tasks/00537-TASK.md#current-land-closeout--2026-10-26) and
durable receipt. Preserve other TASK priorities/dependencies and use the Board for actual active/ready routing.

[EPIC-00021](epics/00021-EPIC.md#approved-epic-and-remaining-planning-handoff) is approved/written and its
[existing-owner requirements are reconciled](wayfinder/research/private-production-owner-reconciliation.md).
Its [five-TICKET split](epics/00021-EPIC.md#approved-ticket-decomposition-and-current-handoff) is accepted/written as
TICKET-00121–00125. TICKET-00089's lifecycle/settings delta is accepted/written as TASK-00520/00521, and
TICKET-00121's artifact/CI split as TASK-00522/00523, and TICKET-00122's staging/operations/production split as
TASK-00524–00526. TICKET-00123's mail split is accepted as TASK-00527/00528, reusing TASK-00284's shared Resend
transport with its qualification holds retained. TICKET-00124's recovery split is accepted as TASK-00529/00530.
TICKET-00125's release split is accepted as TASK-00532/00533, completing this map's selected planning phases.
TASK-00531 is unrelated work allocated elsewhere. The lifecycle remains its existing owner's responsibility, not a
qualified supplier or deployment feature.
Generated child/frontier structure is not proof of semantic coverage, implementation acceptance or runtime
qualification. Use the accepted coverage/handoffs in the owning records:

| Scope | Current planning handoff |
|---|---|
| Land cleanup and delivery handoffs | [TASK-00534](tasks/00534-TASK.md) recorded accepted implementation candidate A, applicable QA PASS, a mechanical advancing-base bridge and fresh local verification in its [current Land closeout](tasks/00534-TASK.md#current-land-closeout--2026-10-25). Delivery, human review/merge and deployment remain separate; current delivery/cleanup results are in its durable TASK receipt. [EPIC-00020's completed decomposition](epics/00020-EPIC.md#completed-planning-and-approved-top-priority) remains accepted as TASK-00515–00519; its remaining TASK-00517–00519 follow at `order: 2`, with dependencies preserved. This supersedes the original EPIC top-priority selection. Read the Board for current eligibility. Planning completion is not implementation or rollout evidence. |
| Private first-production rollout, EPIC-00021 | [Approved map handoff](wayfinder/private-production-rollout-map.md#approved-first-production-planning-handoff): all eleven decisions are Closed and the sole new deployment EPIC is written. Existing provider/Planning requirements are reconciled and the five-TICKET split is accepted/written as TICKET-00121–00125. TICKET-00089's lifecycle/settings additions are accepted as TASK-00520/00521, with TASK-00344 consuming TASK-00520. TICKET-00121's CalVer production artifact/CI split is accepted as TASK-00522/00523. TICKET-00122's environment split is accepted as TASK-00524–00526. TICKET-00123's mail split is accepted as TASK-00527/00528; TASK-00524 now consumes TASK-00284's shared real transport. TICKET-00124's staging/managed-production recovery split is accepted as TASK-00529/00530. TICKET-00125's release split is accepted as TASK-00532/00533. All selected map planning phases are complete. [PR #161](https://github.com/johnnickell/fight-agent-os/pull/161) is the planning publication, pending human review/merge; see the [current publication handoff](wayfinder/private-production-rollout-map.md#current-planning-publication) for verification limits. `/skill:next` remains read-only Board-based execution selection. No implementation/spending authority or Board reprioritization; all actual qualification holds remain. Optional expansion and legacy retirement remain excluded. |
| Original vision, EPIC-00005–00010 | [Vision map frontier and coverage](wayfinder/complete-agent-os-vision-map.md#frontier): original planning phases complete; accepted requirements and unresolved supplier contracts remain with their records. |
| Local Pi workspace, TICKET-00110 | [Approved native Pi + Herdr decomposition](tickets/00110-TICKET.md#approved-herdr-native-workspace-and-task-decomposition--2026-10-23): TASK-00510 and TASK-00511 are done. [TASK-00512](tasks/00512-TASK.md#current-land-closeout--2026-10-25) adds verified worktree logs and final RPC-entry migration; its complete implementation has independent Review acceptance and current QA PASS. Its delivery is published in [PR #162](https://github.com/johnnickell/fight-agent-os/pull/162); final delivery evidence and human review/merge remain separate. Existing Board priorities, non-blocking TASK-00507, explicit runtime bindings and separate provisioning/full observability remain unchanged. |
| Operational observability, EPIC-00019 | [Completed map planning](epics/00019-EPIC.md#approved-installation-task-decomposition-and-completed-map-planning): seven TICKETs and thirty-seven TASKs, TASK-00451–00487; early suppliers are mapped, not runtime-qualified. |
| Visual Workflow policy editor | [TASK-00493](tasks/00493-TASK.md): bounded plan under TICKET-00097; exact supported stage graph and policy-management contracts still need resolution. No new Wayfinder map or priority change. |
| Other accepted destinations | [Wayfinder inventory](wayfinder/README.md) and each EPIC's own coverage/handoff retain their authority. Map closure and historical selected-slice approvals are not substitutes for current implementation evidence. |

For execution, read the Board's **Active Work** first, then its **Ready Frontier** under
[lightweight routing](CONVENTIONS.md#lightweight-work-routing). Do not copy an active TASK or a supposed next
winner into this Roadmap. TASK-00138's completed boundary qualification is not implemented orchestration;
[TASK-00139](tasks/00139-TASK.md), [TASK-00140](tasks/00140-TASK.md), [TASK-00141](tasks/00141-TASK.md) and
[TASK-00142](tasks/00142-TASK.md) retain their actual shared-foundation dependencies, not a promise of four
consecutive executable steps. Historical worktree paths and pre-merge branch snapshots are not current routes.

Next: `/skill:next` from the current checkout for read-only Board-based selection. It does not invoke implementation,
change priorities, clear a hold or grant publication, enrollment, provider, Git, scheduler or cutover authority.

## Planning publication checkpoint

For this planning-only update, John authorized pushing for GitHub CI after the local `./bin/build` stopped
before application checks because the isolated worktree had no running Compose web service. Local planning
validation passed with 623 records / 517 active; link, metadata/generated-view preservation and whitespace
checks passed. The PR workflow runs the canonical gate; its result and human review remain pending at this
checkpoint. This scoped publication exception does not waive implementation gates, claim a local build pass,
clear any TASK hold or grant merge/runtime authority.

## Historical strategy and retained contracts

John approved terminal-first sequencing on 2026-09-26; the
[recorded execution amendment](epics/00007-EPIC.md#approved-terminal-first-sequence--2026-09-26) remains historical
approval. The blended strategy above supersedes its global interface ordering. Its protected operator authority,
revision-bound Markdown inputs, shared Workflow engine and explicit cutover requirements remain intact.

The October 6 [tool-mediated strategy](../docs/engineering/TOOL_MEDIATED_EXECUTION.md) replaced the first
Engineer-root VM profile: scoped files/notes and distinct role sessions, then fixed permission-gated checks in a
qualified restricted environment. The file-only prototype is not production readiness or a completed Workflow.
The [terminal execution contract](../docs/engineering/TERMINAL_EXECUTION.md) retains those implementation boundaries.

The October 7 [incremental Harness milestone](epics/00006-EPIC.md#approved-incremental-harness-protection-and-retrieval--2026-10-07)
records the original delivery of deterministic controls and Jev screening. The
[November 5 amendment](epics/00006-EPIC.md#approved-native-pi-compaction-and-jev-retirement--2026-11-05)
uses native Pi for [compaction and verified resume](tickets/00040-TICKET.md), retains the
[180k/210k/240k timing tiers](tickets/00041-TICKET.md), and plans [local Jev retirement](tasks/00586-TASK.md).
The separate [general judgments](tickets/00042-TICKET.md), [authorized analysis](tickets/00043-TICKET.md),
[change quality](tickets/00044-TICKET.md) and [PHPUnit usefulness](tickets/00045-TICKET.md) plans retain their
recorded scope and evidence. Any future dependence on the local Jev integration needs a supplier decision.

Detailed decomposition approvals, supplier mappings and publication checkpoints remain in their owning
EPICs/TICKETs and Wayfinder maps rather than being duplicated here. Historical terminal-first priority statements
in those checkpoints describe the approval at that time; current global sequencing is governed above. Accepted
scope exclusions, supplier direction and independent qualification gates are not superseded by that change.
The [external architecture study](research/atomic-lessons.md) remains evidence, not an imported runtime.

## EPIC status

<!-- planning:epics -->
| EPIC ID | Title | Target | Status |
|---|---|---|---|
| [EPIC-00001](epics/00001-EPIC.md) | Establish project-local planning skills | foundation | done |
| [EPIC-00002](epics/00002-EPIC.md) | Establish project-local execution and design skills | foundation | done |
| [EPIC-00003](epics/00003-EPIC.md) | Establish the web application architecture foundation | foundation | done |
| [EPIC-00004](epics/00004-EPIC.md) | Deliver the invite-only authenticated application shell | foundation | done |
| [EPIC-00005](epics/00005-EPIC.md) | Deliver the registered Planning workspace | registered-planning-workspace | ready-for-agent |
| [EPIC-00006](epics/00006-EPIC.md) | Deliver browser Planning Agents and the trusted Harness | browser-planning-agents-harness | ready-for-agent |
| [EPIC-00007](epics/00007-EPIC.md) | Coordinate one TASK through implementation | coordinator-builder-awaiting-review | ready-for-agent |
| [EPIC-00008](epics/00008-EPIC.md) | Complete independent review and PR publication | review-publish-pr-handoff | in-progress |
| [EPIC-00009](epics/00009-EPIC.md) | Create and register new projects | deterministic-project-creation | ready-for-agent |
| [EPIC-00010](epics/00010-EPIC.md) | Edit Project instructions safely | project-instruction-editing | ready-for-agent |
| [EPIC-00011](epics/00011-EPIC.md) | Deliver durable scoped Agent memory | durable-agent-memory | ready-for-agent |
| [EPIC-00012](epics/00012-EPIC.md) | Introduce TASK Triage and the direct hotfix route | task-triage-hotfix-routing | ready-for-agent |
| [EPIC-00013](epics/00013-EPIC.md) | Support release TASKs and project-specific release Workflows | project-specific-release-workflows | ready-for-agent |
| [EPIC-00014](epics/00014-EPIC.md) | Deliver the working managed Agent team | working-managed-agent-team | ready-for-agent |
| [EPIC-00015](epics/00015-EPIC.md) | Deliver mailbox-confirmed human email change | human-email-address-change | ready-for-agent |
| [EPIC-00016](epics/00016-EPIC.md) | Deliver usable Feature Flags management and enforcement | feature-flags-lifecycle | ready-for-agent |
| [EPIC-00017](epics/00017-EPIC.md) | Author versioned Agent templates with human-approved AI assistance | browser-agent-template-authoring | ready-for-agent |
| [EPIC-00018](epics/00018-EPIC.md) | Publish the qualified Agent OS AccessControl reference-consumer handoff | accesscontrol-reference-consumer-handoff | ready-for-agent |
| [EPIC-00019](epics/00019-EPIC.md) | Diagnose Agent OS operations and managed runs with live and archived logs | operational-diagnosis | ready-for-agent |
| [EPIC-00020](epics/00020-EPIC.md) | Keep delivery handoffs synchronized through Land | land-owned-delivery-handoff-synchronization | done |
| [EPIC-00021](epics/00021-EPIC.md) | Deploy and recover private Fight Agent OS in staging and production | first-private-production | ready-for-agent |
| [EPIC-00022](epics/00022-EPIC.md) | Make feature architecture reviewable with Python diagrams | feature-architecture-review | done |
| [EPIC-00023](epics/00023-EPIC.md) | Adopt canonical Fight contracts and refactor Agent OS around Project-owned CQRS | maintainable-project-owned-cqrs | done |
| [EPIC-00024](epics/00024-EPIC.md) | Sync an accepted TASK with its updated base and refresh its PR | accepted-task-base-synchronization | done |
| [EPIC-00025](epics/00025-EPIC.md) | Serve the browser application from root URLs with managed access defaults | root-browser-urls | done |
| [EPIC-00026](epics/00026-EPIC.md) | Compare related projects and recommend evidence-backed alignment work | local-project-comparison | done |
| [EPIC-00027](epics/00027-EPIC.md) | Release a shared React and Bootstrap frontend for the application suite | shared-frontend-first-release | ready-for-agent |
| [EPIC-00028](epics/00028-EPIC.md) | Run four independently cached verification passes with PHP-native tooling | php-native-verification | done |
| [EPIC-00029](epics/00029-EPIC.md) | Agent OS audit fixes | unassigned | done |
| [EPIC-00030](epics/00030-EPIC.md) | Build and prove the Fight React design system | unassigned | ready-for-agent |
| [EPIC-00031](epics/00031-EPIC.md) | Match Fight Pi and agnoster themes to Herdr | herdr-companion-themes | done |
| [EPIC-00032](epics/00032-EPIC.md) | Make Fight appearance easy to change and keep | coordinated-appearance-defaults | ready-for-agent |
| [EPIC-00033](epics/00033-EPIC.md) | Finish isolated work without disturbing the main development stack | external-worktree-layout | done |
| [EPIC-00034](epics/00034-EPIC.md) | Improve engineering work through operator-led audits and retrospectives | continuous-engineering-improvement | done |
<!-- /planning:epics -->

## Planning Frontier

This generated view keeps requirement decomposition visible without changing executable TASK priority on the
[TASK Board](tasks/BOARD.md). Non-terminal EPICs and TICKETs remain listed until they receive their next-level
records. [Automatic parent completion](CONVENTIONS.md#automatic-parent-completion) closes eligible parents in
the same operation that completes their children.

<!-- planning:frontier -->
### EPICs without TICKETs

| EPIC ID | Title | Status |
|---|---|---|
| None | — | — |

### TICKETs without TASKs

| TICKET ID | Title | Parent EPIC | Status |
|---|---|---|---|
| [TICKET-00165](tickets/00165-TICKET.md) | Research Ghostty, Bash, Vim, and other theme targets | [EPIC-00032](epics/00032-EPIC.md) | ready-for-agent |
<!-- /planning:frontier -->
