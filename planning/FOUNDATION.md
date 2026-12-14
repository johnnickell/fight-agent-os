# Foundation and capability inventory

Snapshot: 2026-09-26 foundation inventory, with the execution strategy amended during TASK-00138 on 2026-10-06.
A completed component is not proof of an end-to-end journey. The [Roadmap](ROADMAP.md) owns sequence; the [Board](tasks/BOARD.md) owns
executable priority. Historical gate receipts remain historical.

| Capability | Current evidence | Remaining boundary |
|---|---|---|
| Slim/PHP, Composer dependencies, Domain/Application/Adapter ownership | `src/`, `composer.lock`, ownership ADR and completed TASK-00010 | Later framework decisions require an observed need |
| PostgreSQL and managed migrations | Guarded development/test services, repositories, grant/session persistence; TASK-00012–00016 complete | Full database Planning and runtime Workflow persistence remain unfinished |
| API/security foundation | Versioned JSend, input validation, correlated sanitized failures and CSRF code; TASK-00017–00020 complete | TASK-00117 adds the matched-Action JWT/current-permission gate and real safe `/api/v1/me` server query; independent acceptance is pending. Full authenticated browser journeys and UI remain in their TASKs; do not infer completion from this early gate |
| Local Pi skills | `.pi/skills/` inventory includes planning/work/review/land, Graphify, Writing for Agents and audit/fix/architecture/adopt/security-audit | Skill instructions and bounded source walkthroughs are present; full Pi-session invocation is unverified and CLI installation remains separate |
| Browser experience | React/TypeScript shell with the permission-aware Dashboard at `/`, strict public boot config, Docker-pinned frontend checks; TASK-00026 accepted locally; typed API/CSRF service in TASK-00027 independently accepted with scoped non-visual QA; TASK-00029's original neutral production components and Storybook evidence have independent technical and scoped browser QA acceptance; TASK-00050's accepted semantic theme and local appearance selector are implemented pending independent review | The shell mounts real public invitation activation at `/activate` and canonical login at `/login`, pending independent acceptance; refresh/current-session logout are implemented pending independent Review/QA; bounded multi-tab credential continuity at `/login` is implemented pending independent Review/QA; TASK-00049 connects typed `/me` principal restoration pending independent Review/QA; TASK-00051 now lifts that sole graph into responsive root/protected routing and truthful future account/admin seams (independent Review/QA pending); TASK-00028's injected-loader cache, guard/action and safe navigation foundation has independent review and scoped behavioral/browser QA acceptance. Other authentication journeys, dashboard content and complete browser Planning/observability remain planned; TASK-00117 supplies the server read pending independent acceptance |
| Registered Planning | TASK-00574 covers Workspace bootstrap and exceptional references; TASK-00575 covers Project creation, inspection and conflict preview. [TASK-00079](tasks/00079-TASK.md) covers confirmed checkout links and Worktree designation. [TASK-00080](tasks/00080-TASK.md) covers manual checkout reconfirmation, source changes and Project archive/restore, with independent Review and behavioral QA. | Dashboard filesystem use, explicit Project access writers, downstream Project active-state enforcement, verified import and database cutover remain planned. Markdown remains authoritative. |
| Wayfinder creation and reads | [TASK-00085](tasks/00085-TASK.md) adds Project-scoped previews, creates and reads. Separate PostgreSQL event streams back maps and tickets created through the API. | Editing, lifecycle and import/cutover remain planned. Existing Markdown records keep their authority. |
| Managed Harness and SDLC team | EPIC-00006, team-template requirements; installable `harness/pi` terminal identity | Presentation does not imply managed Agent execution |
| Isolated TASK execution | October 6 [tool-mediated strategy](../docs/engineering/TOOL_MEDIATED_EXECUTION.md) replaces the first root-VM profile; bounded two-session file/notes/correction prototype demonstrated, no candidate execution | Production authorization, file/message capabilities, restricted checks/protected results, accounting and recovery remain unimplemented/unqualified; historical VM receipts do not certify the new profile |
| Independent review, QA and delivery | Local review/QA/land guidance; EPIC-00008, completed local TICKET-00033, managed TICKET-00083 and local coordination TICKET-00084 | Managed review/QA/publication phases remain planned; local skill completion does not close that scope; release/deployment need separate runbooks and implementation |
| Verification | Current `scripts/build.php`: read-only Composer/planning/metadata freshness, syntax/style/types/dependencies/Rector, one guarded all-suite backend coverage phase, frontend coverage/production/catalog/browser checks and source stability | TASK-00033 has current independent technical acceptance and scoped tooling/CLI QA PASS at `36d9a9c`, resolving LAND-01/R1/R2/R3 with actual clean native Linux wrapper install/write, cold-cache analysis, repeated normal-use reaping, receipt privacy/access and guarded cleanup/development-preservation evidence. Historical prepared-runtime acceptance is not substituted. TASK and TICKET-00013 close together; PR #69 publication/final verification remain pending at this checkpoint, with human merge separate. Combined coverage and automated browser observations are not universal accessibility certification |

The integrated local security/accessibility baseline is now accepted through
[TASK-00066](tasks/00066-TASK.md) and its completed TICKET-00022 siblings. Five critical browser-platform
scenarios run in the mandatory gate through production Nginx and isolated FPM. This supersedes only the
snapshot's missing integrated-browser evidence, not its historical feature checkpoints or remaining managed
execution, Planning, administration, production enrollment and certification boundaries.

## Accepted direction

The [2026-11-17 shared frontend plan](epics/00027-EPIC.md) adds an earlier application-suite destination:
one React/TypeScript/Bootstrap npm library, white-label human account/admin UI and stateful sortable/paginated
tables with optional search and restorable URL queries. Search is for application-specific queries only;
all Access Control features keep free-text search disabled. No Tailwind. Agent OS and project-symfony, the
first receiving skeleton, [qualified the same packed candidate](tasks/00598-TASK.md). Registry publication,
other framework adoptions and production readiness remain separate. Agent provisioning with one-time HMAC
display is retained for a later release and does not block this first handoff.

This open-source application is a software factory: software to build software. Its planning, agent execution,
review and delivery ambitions concern engineering work; they do not include a general-purpose personal AI
operating system or an Internet homepage. The latter belong to a separate future project, not this roadmap.
Current capabilities and outstanding integrations are distinguished above.

Fight Common and Fight Access Control retain package ownership. The
[shared architecture contract](../docs/engineering/STANDARDS.md#architecture), amended by EPIC-00023, specifies
the aggregate-first Project-owned target; this capability snapshot does not claim source conformity or supplier
availability. Design architecture/interfaces for human maintainers and keep actual corrections with their owners.
Require meaningful 100% unit-only line coverage without imposing TDD on ordinary feature work
or adding tests of generated/configuration/tooling text.

The first managed execution proof remains one approved TASK through Team Lead and Software Engineer to durable
Awaiting review. The next slice adds Senior Engineer, QA Engineer and Release Manager. Explorer stays available
for bounded research; Project Manager owns planning; Hotfix Engineer has a narrowly authorized emergency path.
See [Team roles](../docs/engineering/TEAM.md).

The Runner remains deterministic PHP infrastructure. The selected first profile gives Engineer scoped source/
scratch writes and TASK-only Review/QA reads, with no shell/private engine. Trusted infrastructure owns Git,
permissions, provider access and fixed restricted-container check operations; the Team Lead may request routine
checks automatically within per-run grants derived from administrator-owned standing policy, with no routine
workflow-start confirmation. The [autonomy amendment](../docs/engineering/TERMINAL_AUTHORITY.md#standing-execution-policy--approved-amendment-2026-10-18)
is required future behavior; managed execution remains unimplemented. File/handoff readiness is separate from candidate-check readiness.
The disposable two-session prototype is partial tool/context evidence, not production authorization or OS isolation.
A prompt, worktree or Compose name alone is not a security boundary. Qualify actual capabilities and preserve
independent results, limits and recovery rather than promising zero blast radius.

## Working material and authority

Keep scratch and local verification under ignored `.runs/` subfolders. Use the target's declared
[worktree layout](../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support); never repurpose human checkouts. Planning uses EPIC → TICKET → TASK, with small standalone
chores/bugs allowed. Preserve Markdown until an explicitly approved and verified database cutover. No automatic
archive, project import, release or deployment follows from writing these plans.

## Historical bootstrap evidence

The initial inherited scaffold gate passed with 33 tests / 205 assertions and dependency lanes of 26 tests /
152 assertions; one lane reported five deprecations. These are historical bootstrap observations, not current
application or coverage evidence. Current results belong to the TASK that actually ran the current gate.
