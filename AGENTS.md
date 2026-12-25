# Fight Agent OS

## Work routing

For “What's next?”, `next`, or an unqualified `/ask-matt`, go straight to the [Board](planning/tasks/BOARD.md)
before general project orientation. Read its current human decision and active work; otherwise select the first
executable ready TASK in Board order. Use the [Wayfinder index](planning/wayfinder/README.md) for map status and current frontier pointers.
Follow [lightweight work routing](planning/CONVENTIONS.md#lightweight-work-routing) for validation,
bounded evidence reads and planning handoffs. Recommend and stop; load execution guidance when work is invoked.
This routing path does not require reading README, architecture, full project context, task history or receiving skills.

## Deliver a TASK

Use the [shared skills](skills/README.md) from the target repository for the Symfony database
change first, then for new Builds after that PR opens. Keep existing Pi Builds on their original installation.

## Project guidance

Write every human-facing answer, plan, report and PR description in plain language. Follow the
[shared writing rules](docs/engineering/QUALITY.md#plain-language-output): answer first, explain necessary
technical terms, remove repetition, and preserve facts, qualifications and exact commands.

Keep verification proportional to the changed behavior. Each added check must cover a concrete risk that
existing checks do not already cover. Do not duplicate dependency installation, validation, test suites or
release lanes for unchanged inputs. Reuse qualifying build evidence; run dependency preparation only on a
cache miss. Validate tooling with its owning commands, without adding tests of wrappers, checks or release
machinery. Avoid tests that pass only with favorable scheduling, sleeps, or tight wall-clock limits.
Investigate flaky failures. Replace a flaky test with deterministic coverage, or remove it and record the
coverage lost. Do not hide flakes with retries or longer timeouts, or accept a warm rerun as proof that a
clean build works. Expand release certification only for an explicitly approved compatibility requirement.

For execution or substantive planning changes, load the applicable guidance below. The read-only routing
path above takes precedence over broad orientation reads; it does not waive engineering or delivery rules.

For Docker preparation and teardown, isolated worktrees and guarded source removal, follow
[local tooling](docs/engineering/LOCAL_TOOLING.md).

Read [README.md](README.md), [ARCHITECTURE.md](ARCHITECTURE.md), and [planning/CONVENTIONS.md](planning/CONVENTIONS.md).
Use [planning/tasks/BOARD.md](planning/tasks/BOARD.md) for executable work and
[planning/FOUNDATION.md](planning/FOUNDATION.md) for the starting scope and unfinished integrations.

- This is a fresh, independent project. Do not import existing Factory workflows, historical plans, or approvals
- Planning uses EPIC → TICKET → TASK. Grilling writes an EPIC; decomposition is a separate operation
- Propose TASKs only for named product outcomes or concrete delivery blockers; defer speculative features and infrastructure demonstrations under planning/CONVENTIONS.md
- Follow repository terminology when using external planning skills. Do not silently map a TASK to a TICKET
- Use `.pi/skills/writing-for-agents/SKILL.md` when authoring skills or agent-facing instructions
- Maintain portable instructions in `skills/<name>/SKILL.md` once. Keep Pi-specific behavior in `.pi/skills/`
- Never pin Pi to a version number. For Pi integrations, qualify the currently installed supported APIs and behavior;
  record the tested version as evidence, not an equality gate or future compatibility guarantee. Missing capabilities
  block the affected behavior; preserve historical version receipts and unrelated dependency/model pins.
- Use bounded native discovery and file access under the installed [workflow rule](harness/pi/WORKFLOW_RULE.md).
  Load mandatory governing/selected-skill instructions directly; no evaluator enrollment or screening is required
- For PHP implementation, planning or assessment, read the shared [architecture contract](docs/engineering/STANDARDS.md#architecture):
  aggregate-first ownership, Project vocabulary, registered handlers, adapter admission, typed creation/results,
  transaction/audit and application breaking-change/data rules. ADRs retain rationale and explicit amendments;
  current code is not an alternative authority. Qualify suppliers and keep target versus implementation distinct
- For console entry points, bus pipelines and shared container services, follow [shared services and dispatch](docs/engineering/STANDARDS.md#shared-services-and-bus-dispatch)
- Use final classes and readonly properties by default, with Doctrine entity exceptions; readonly value objects
- Use multiline docblocks, capitalized active-verb summaries without periods, and inheritDoc for inherited behavior
- Keep PHP properties camelCase and HTTP JSON/database fields snake_case; follow Fight helper conventions where available
- Write testable code, then tests. For bugs, reproduce and add a failing regression test before repairing
- Test owned application behavior and important integration contracts; never add product-suite tests for architecture, dependency rules, container/configuration wiring, migrations, generated files, wrappers, build/planning/static-analysis mechanisms, or test infrastructure
- Validate tooling and infrastructure with their owning tools; do not write product tests proving that Deptrac, PHPStan or other quality tools work. Focused mutation analysis of application behavior is allowed
- Use the [PHP engineering checks](docs/engineering/PHP_CHECKS.md) to measure Fight style, dependency direction and Unit-only coverage, and to review the rules those tools cannot prove
- Require 100% unit-test line coverage of owned unit-testable production behavior, measured from Unit tests alone; follow [test quality and suite balance](docs/engineering/QUALITY.md#test-shape-and-suite-balance). Report enforcement gaps honestly rather than treating combined coverage as compliance
- Select verification from the complete change before setup. Recognized planning-only changes use offline
  planning validation and whitespace checks, not Docker, dependencies, a database or ingress. Use repository
  `./bin/*` wrappers for selected application checks. Focus iteration, then run the [local verification command](docs/engineering/EXECUTION.md#verification-and-evidence). Report fresh, reused and unaffected checks separately; use `--force` for deliberate fresh execution. Follow [gate evidence reuse](docs/engineering/EXECUTION.md#gate-evidence-reuse) for boundaries and evidence reporting
- Surface warnings and incomplete verification. Do not label inherited receipts as fresh application evidence
- Land closes accepted TASKs and applicable current Board/Roadmap/README/docs during delivery, validates the exact live PR and completes eligible owned local Git/Docker/storage cleanup. No persistent delivery markers/queue or routine post-merge planning maintenance; historical acceptance/publication remain evidence. Planning checks/refresh stay offline
- Explicit `/skill:sync TASK-NNNNN` coordinates accepted-work integration through fresh Engineer then Land,
  using existing dispatch and the [advancing-base boundary](docs/engineering/LANDING.md#reconcile-an-advancing-base).
  Preserve original Review/QA reports; code overlap alone needs no new acceptance. New behavior/defect repair
  retains normal independent acceptance. Sync updates only the same existing open PR, never rebases or force-pushes
- Before task publication, record completed implementation and verification; keep formal review and merge status separate. Follow the [authored routing boundary](planning/CONVENTIONS.md#authored-routing-boundary): keep acceptance/delivery journals in owning records, not the Board
- Fresh Build and Work default to an isolated TASK worktree. Main requires explicit `--checkout`; resume and
  trusted stages retain their assigned checkout. Follow the [branch and checkout rules](docs/engineering/EXECUTION.md#branches-and-commits)
- Prefer the simplest native-tool workflow; delete unnecessary machinery instead of adding compatibility/proof/recovery layers
- Maintainability is the primary project goal. For integrations, identify surviving callers and delete superseded
  implementations, redundant adapters and obsolete tests/docs after replacement verification. Keep required live
  paths; do not accumulate compatibility layers or equate an arbitrary deletion count with maintainability.
- Reuse one native Compose project per registered worktree across roles; follow [explicit main/worktree commands](docs/engineering/RESOURCE_LIFECYCLE.md), not resource/PID/worker receipts. Main data stays persistent; task DB/storage is disposable. Docker teardown precedes Worktrunk source removal. Routine owned cleanup is standing authority:
  completed, failed or cancelled tasks must not accumulate temporary worktrees, runtimes, fixtures, logs, sessions
  or cleanup archives. Keep evidence only while needed and record final outcomes in the existing TASK/PR. Preserve
  unique work, active consumers, unknown/shared/durable data and genuine protections; a narrow hold cannot block
  independent effects. The shared guarded Worktrunk remover handles the exact reviewed repository down hook
  unattended; do not request routine user approval or persist trust. Unknown/user/changed hooks hold source only
- Preserve source projects and unrelated local work. Commit and publish only within the authorized scope
- Keep main application-generated files and runtime state under ignored `var/`; use the isolated checkout's selected runtime for task output. Application runtime must never depend on `.runs/`.
- Keep execution scratch and surviving evidence in canonical `.runs/`. For new isolated source use the target's [worktree allocation rule](docs/engineering/LOCAL_TOOLING.md#worktree-layout-support); never move a registered checkout to apply the default.
- Keep Markdown authoritative until an approved, verified database cutover; no automatic removal or archiving

## Learnings

- Generate Doctrine migration versions with `doctrine-migrations generate` or `diff` so new names carry their real generation timestamp; never invent future dates. When correcting an older version, use a verifiable historical timestamp and account for databases that already recorded the old version. TASK-00012/00013 migrations were named October 1/2 before those dates; their introduction commits on September 25 provide verifiable correction times.
- Generate UUIDs using the owning package's ID factory or a UUID library, including in fixtures and examples; never improvise UUID literals. This is a convention, not a reason to add product tests of tooling or naming.
