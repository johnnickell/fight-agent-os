# PHP engineering checks

Follow the [engineering standards](STANDARDS.md#architecture). Use the checks below to review the changed slice;
a passing command is not evidence that all PHP conventions are met. Start a clean checkout with the
[standalone PHP setup](BUILD.md#standalone-php-verification) through the metadata exports. Run from that
checkout with its locked Composer dependencies and `web` tooling service. No HTTPS or main database is needed
for style, dependency analysis or Unit coverage.

| Rule | Command and inputs | What the result means |
|---|---|---|
| Fight formatting | `./bin/backend-analysis style` runs PHPCS with [the project ruleset](../../phpcs.xml) and the locked Fight Common standard. It checks PHP under `bootstrap`, `config` (including bindings and routes), `database`, `etc`, `public`, `scripts`, `src`, `tests`, and the listed root PHP configuration files. Vendor, dependency installs, generated output and scratch are excluded. | Zero means the scanned files pass; a nonzero result names sniffs and files. Compare `git ls-files '*.php'` with the ruleset when adding a source root. The Pi observation PHP gap below is not generated output. |
| Dependency direction | `./bin/architecture` runs [Deptrac](../../deptrac.php) on `src`, `config`, `bootstrap`, `public` and `scripts`. `./bin/architecture src/Application/Workspace/CommandHandler/Project` narrows the source to that directory. Vendor is not scanned as source; referenced suppliers are classified. | Require zero violations, uncovered dependencies, warnings and errors. The scan does not cover tests, migrations, `etc`, Harness PHP or dynamic service lookups. It does not certify supplier internals or DDD ownership. |
| 100% executable lines per class from Unit alone | Run the PHPUnit command below. [phpunit.xml](../../phpunit.xml) includes uncovered `src` PHP and disables coverage-ignore annotations. `--testsuite Unit` selects `tests/Unit` only. | PHPUnit's success means the tests passed, not that every class meets 100%. Inspect each class's `coveredstatements` versus `statements`, and inspect file/line records for executable code outside a reported class. No executable lines is not a coverage gap. Tooling, generated configuration, tests and vendor are outside `src`. Keep any justified runtime-only exclusions explicit; do not silently borrow them from the combined gate. |

```sh
./bin/runtime docker compose exec -T -e XDEBUG_MODE=coverage web \
  php vendor/bin/phpunit --testsuite Unit --coverage-clover var/unit-coverage.xml --coverage-html var/unit-coverage
```

The XML and browsable line report are written to the selected runtime's `var/` (container path `/app/var/`).
`./bin/build` (or `./bin/backend-tests`) also enforces Unit-only coverage. It writes
`.runs/build/reports/backend/unit-coverage.json` with required lines, gaps and
[explicit exclusions](../../scripts/backend_coverage.php) by file and line. Integration, Functional and Postgres
run separately and cannot fill a Unit coverage gap. Use raw Clover class totals to review what the policy excludes;
a global percentage alone does not demonstrate per-class results. Missing Xdebug, a failed test run or a missing
report means unverified.

## Dependency matrix

Deptrac permits each owned layer to use itself and PHP internals. Its other permitted targets are:

| From | To |
|---|---|
| Domain | Fight Common; Fight AccessControl Domain |
| Application | Owned Domain; Fight Common; Fight AccessControl Domain/Application; PSR interfaces |
| Adapter | Owned Domain/Application; Fight Common; Fight AccessControl Domain/Application/Adapter; PSR interfaces; classified third-party infrastructure |
| Composition | Owned Domain/Application/Adapter and the suppliers allowed to Adapter |

PSR interfaces are identified from Composer's optimized class map and verified as interfaces. Concrete `Psr\`
types, such as `Psr\Log\NullLogger`, are infrastructure and are not allowed in Application. Keep new third-party
namespaces explicit in Deptrac. For upstream packages, use their own rules and preserve their dependency direction;
this application gate does not scan their source. To see the rule fail, in an otherwise clean disposable checkout
add a temporary, unused `App\Application` class with constructor parameters typed `Psr\Log\LoggerInterface` and
`Psr\Log\NullLogger`. Scan its directory with `./bin/architecture DIRECTORY`. Expect a violation for `NullLogger`,
not `LoggerInterface`; remove the temporary file before any other verification. This is a static check, not a runtime probe.

## Review the Workspace Project slice

At the proposed commit, run the applicable checks and cite the source or test for each judgment. Record
**aligned**, **gap**, **scoped exception** or **unverified**; do not copy the table as an independent verdict.

| Rule | Trace and known boundary |
|---|---|
| Maintained PHP and scaffolding | Application scaffolding is in the default PHPCS scan, including the Docker PHP secret loader. Gap: separately run `./bin/runtime docker compose exec -T web php vendor/bin/phpcs -s --report=summary harness/pi/src/observation`. The five owned Pi observation scripts (`run-stage.php`, `stage-observation.php`, `stage-discovery.php`, `process-birth.php`, `session-file-birth.php`) have existing drift. Migrate that Harness code, with its runtime checks, before adding it to the application gate. New scripts should prefer PHP when it is the practical choice; shell wrappers that select the runtime before PHP is available are not PHP formatting inputs. |
| SOLID, DDD, CQRS and ownership | Trace [`Project`](../../src/Domain/Workspace/Project/Project.php), its ID, values, repository and messages in the same aggregate directory. `RegisterProjectHandler` coordinates state and required audit through the injected transaction and emits the event after commit. `PostgresProjectRepository` owns current-state persistence, not application coordination. Use this trace to review responsibilities, not just folders. |
| Namespace pilot | [TASK-00692](../../planning/tasks/00692-TASK.md) places the four Workspace Project command handlers and their Unit scenarios under `Application/Workspace/CommandHandler/Project` and `tests/Unit/Application/Workspace/CommandHandler/Project`. This is a scoped exception to the shared aggregate-first **Application** rule, not a rename of Domain, query handlers, Views, audit ports or other contexts. `config/application/project.php` and `config/application/project-reconciliation.php` register the moved classes on the same bus. The moved FQCNs are internal; commands, queries, events and provider service behavior are unchanged. |
| Properties, injection and helpers | Read `RegisterProjectAction` and `RegisterProjectHandler`: their services have private typed constructor dependencies. `Project` keeps its state private and readonly. Callers use typed reads; Checkout asks the Project whether an observed source is a claim or the upstream rather than inspecting source fields. Persistence, audit and Views map typed values into their own representations. The explicit `RegisterProject`/`ProjectRegistered` arrays and HTTP Data/Responder JSON are unchanged. This applies to the Project aggregate only; it does not change visibility conventions for passive records or extend the namespace pilot. Check helper use case by case: prefer the owning Fight class or imported `use function` for a matching namespaced helper, not a new wrapper. |
| HTTP admission and response | Follow `config/routes/01-api-v1.php` to `RegisterProjectAction::handle()`: OpenAPI POST, `RequiresPermission('REGISTER_PROJECTS')`, `JsonBody` and `Validation` are declared on the Action/class. API middleware admits and validates the request; `ProjectWorkspaceAdmission` checks Workspace scope. The Action generates `ProjectId`, executes one void Command, then calls `RegisterProjectResponder::respond()` for 201 and `data.project_id`. Run the Postgres `ProjectRegistrationTest` cases through `./bin/backend-tests`, which prepares and cleans the guarded test schema, or use their existing result from `./bin/build`. The existing cases cover real creation/read recovery, invalid input, admission and required-audit rollback. |
| Console and MCP applicability | `BootstrapWorkspaceCommand` is a separate trusted-operator entry; it generates its own typed ID and dispatches through the configured bus. `BootstrapSuperAdminCommand` is the [first-admin exception](SUPER_ADMIN_BOOTSTRAP.md), not evidence that protected HTTP Actions can skip permission. There is no MCP Project-registration entry in this slice. |
| Tests | The moved Unit tests assert stored identity, audit/event ordering, no event on audit failure, rejection of mismatched intent and transition outcomes. `tests/Unit/Workspace/ProjectApplicationTest.php` still holds query and message round-trip cases; `tests/Unit/Http/ProjectActionsTest.php` and `tests/Unit/Workspace/ProjectDomainTest.php` retain their existing non-mirrored paths. Review the Unit report for line gaps and use behavioral assertions for meaningful branches. About 10 Integration cases per 100 Unit cases and 10 Functional per 100 Integration cases are guidance, not gates. Count the Postgres integration suite only once. |
