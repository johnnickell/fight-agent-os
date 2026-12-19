# Canonical application gate

For local TASK work, run [selected verification](#run-the-local-verification-passes) after focused iteration.
Use `./bin/verify --full` when the task requires all passes. `./bin/build` remains available for the full
local application build and its consumers. Do not run both merely to repeat checks.
A pass is not independent technical review, behavioral QA, merge, release or deployment approval.

## Select affected verification passes

Run `./bin/verification-scope --base refs/heads/develop` from the local checkout. It first tries
host PHP CLI (8.3 or newer) and Git. If that cannot read the checkout's Git metadata, it uses the
pinned host PHP CLI. Neither path starts the application stack. The separate local runner,
`./bin/verify`, uses the same selector through the pinned host PHP bootstrap.
For a committed candidate on a native runner, run `php scripts/verification_scope.php --base BASE --head CANDIDATE`
from the repository. Use full commit IDs or fully qualified refs. There is no default base and no fetch.

The JSON names the requested `base_ref`, resolved `base_tip` and `candidate` commits, the actual
`comparison_base` (their unique Git merge base), and the `scope` (`working_tree` or `commit`). Without
`--head`, the selector takes the union of the committed path changes and the local staged, unstaged,
and untracked inputs. It also selects checks for Git-ignored Markdown found by Planning, PHP source found
by the PHP owner, and ignored source in the mounted client and Harness trees. Those files have no Git
baseline. The working-tree selection excludes installed dependencies and build outputs from these source
scans. With `--head`, it ignores checkout changes. Both paths of a rename count.
Deleting a Markdown link target also selects Planning. Changes to symlinks, submodules or other
nonregular Git entries take the conservative path. The committed comparison uses Git's file modes, not
checkout contents, to make that decision.
Before marking Planning unaffected in a working tree, the selector uses the Planning owner's link rules.
A missing local Markdown destination selects Planning even if Git cannot see the deletion. Unchanged valid
links do not select it.

Each key in `passes` (`php`, `frontend`, `pi_harness`, `planning`) has a `selected` boolean and a `reason`.
`passes.frontend.browser_smoke` is one separate decision in the same format, even if both sides changed.
PHP application inputs select PHP and Frontend with browser smoke; PHP test-only inputs select PHP alone.
Frontend inputs that can affect the journeys select Frontend with browser smoke. Test/catalog-only changes
select Frontend without smoke.

| Guidance or control | Passes for a content edit | Why |
|---|---|---|
| `ARCHITECTURE.md` and Markdown under `docs/engineering/` and `docs/design/`, including nested guides, templates and indexes | Pi Harness, except for the shared controls below | Pi intake and skills use these as instructions or source references. For example, Simplify reads `QUALITY.md`, Work and Review use `STANDARDS.md`, and Design Review reads the design standards. The Harness receipt tracks these inputs; the check does not parse every guide or exercise the application it describes. |
| `AGENTS.md`, `README.md`, `BUILD.md`, `EXECUTION.md`, `LOCAL_TOOLING.md`, `RESOURCE_LIFECYCLE.md` and the `docs/engineering/planning-validation/` walkthrough and its assets | All passes, including smoke | These are shared instructions for invoking, preparing or validating the gates across owners. Changing a shared control (including the selector itself) also invalidates every pass's receipt. |
| Recognized planning records and generated views | Planning | The validator checks their structure, generated views and link destinations. Other Markdown under `planning/` does not make a change planning-only. |

For example, changing a Simplify worker, its skill, a TASK and the quality guide selects Pi Harness and
Planning only. No web stack or browser fixture is needed. Adding application changes takes the union of
owners and can add smoke, once. When all changed paths are recognized planning records or generated views,
`planning_only` is true. `./bin/verify` then checks whitespace across committed and pending changes and
runs the offline planning owner. It does not resolve an application runtime, prepare Docker, install
Composer or frontend dependencies, start a database, or prepare ingress or HTTPS. The Planning check
in hosted CI makes the same decision against the verified event candidate and checks its committed whitespace.
Required check names and protection do not change: checks outside scope report “not affected.”

When adding or moving a guide, check who reads, packages or executes it. Keep ordinary agent guidance
in an owned Markdown location. If a guide becomes a shared control or a tool starts consuming its contents,
put the specific rule before the guidance rule in [the shared selector](../../scripts/VerificationScope.php).
Use the selector to check the new path and, for a move, the old one too. Do not extend the prose rule to
scripts, configuration or generated assets alongside a guide. Those keep their own rules or select all
passes as unknown inputs. Local receipts use the same ownership rules; there is no separate CI list.

Invalid invocation exits 2. A valid selection exits 0; this only means a decision was returned, not that
any check passed. Missing or ambiguous history, an untrustworthy path list, or an unknown path yields a
non-null `fallback` reason and selects all passes, including smoke. A consumer must not treat a command or
JSON parsing failure as permission to skip. The selector runs no checks and writes no receipts.
The hosted workflows use it before preparing pass tools. An event that cannot prove the identity of the
current PR candidate fails the check; it never skips passes or qualifies a different revision.

Consumers use the managed API 1 `verification-selection` capability. From the project root, call
`Fight\Tooling\VerificationSelection::report($base, $head, $passes, $owners, $planning, $localInputs)` locally
and in CI. Pass `null` for `$head` locally (include pending changes) and the verified candidate SHA in CI.
Supply a list of pass keys including `planning`, an owner callback returning pass keys for each path, and a
callback recognizing only the project's planning records and generated views. Use an empty owner list for
unknown paths. The optional local inventory callback adds source inputs intentionally ignored by Git, not
installed dependencies or build artifacts. When the report says `planning_only`, use its comparison and
candidate with `VerificationSelection::whitespace($comparison, $candidate, $pending)` and the consumer's
own offline planning command. Each consumer supplies its checks and baseline policy, not another diff or
scope algorithm. For deliberate full verification, select all owning checks. If a runner cannot interpret
the report, it must run conservatively or fail; it must not mark a required check unaffected.

## Run the local verification passes

```sh
./bin/verify --base refs/heads/develop
./bin/verify --full
./bin/verify --base refs/heads/develop --force=frontend
./bin/verify --base refs/heads/develop --exclude=php --exclude=frontend --exclude=browser_smoke
./bin/verify --full --force
```

Use the task's actual comparison ref. A planning-only priority edit can use this command during ordinary
[planning publication](LANDING.md#publish-planning-and-documentation), with no runtime setup. The first
command includes the current staged, unstaged and untracked
changes. `--full` selects all four passes and HTTPS smoke; it still reuses verified evidence. `--force`
invalidates selected receipts before running. `--force=PASS` forces only that selected pass, including smoke
when forcing Frontend and smoke is still selected. Neither option forces an unaffected check. Unknown
selector scope selects everything; a runner error fails the command rather than skipping checks.

With an [operator decision](EXECUTION.md#operator-directed-local-verification-exclusions), repeat `--exclude=PASS`
for each named pass: `planning`, `php`, `frontend`, `browser_smoke` or `pi_harness`. This affects only this
invocation. The runner prints the original selection before reporting each selected exclusion; an unselected
check remains “not affected.” Exclusions never probe prerequisites, invalidate old receipts, reuse them or
write new ones. Unknown names, `--force` with any exclusion and forcing a named excluded pass are errors.
A zero exit applies only to the remaining selection, not to any excluded check.

Each selected pass runs its owning command: `./bin/planning-check`, `./bin/php-pass`, `./bin/client check`,
or `./bin/harness-check`. The runner separately runs `./bin/browser-smoke all` when smoke is selected and
selected Frontend checks did not fail. Excluding Frontend does not exclude smoke: smoke still needs the
checked production bundle, client dependencies and its own HTTPS setup. Excluding smoke leaves selected
Frontend checks in place. A client-only success never counts as an HTTPS result. Prepare only the selected owners' prerequisites explicitly; the runner never starts
services or installs application dependencies. The runner and Planning wrapper use the pinned
host PHP CLI (`./bin/planning-check --setup`). The Planning receipt identifies both the interpreter
and the loaded provider, so a change to either requires a fresh check.
For ordinary isolated TASK checks use [isolated verification preparation](RESOURCE_LIFECYCLE.md#prepare-an-isolated-task-for-private-verification).
Planning-only needs no application stack. Use [Harness setup](../../harness/pi/README.md#verification-and-packaging)
only when Harness is selected or needed by the selected runtime. [Browser prerequisites](BROWSER_SMOKE.md#explicit-prerequisites-and-isolation)
cover the checked bundle and browser tools. Use shared preview only for an obligation that needs the real route;
record its evidence separately from private HTTPS smoke.

The runner lists reasons and reports `ran`, `reused`, or `not affected`. `Not affected` means no check was run
and no receipt was claimed. A selected failure exits nonzero; a Frontend failure blocks its smoke. Receipts and
owning command logs and the runner lock live in `.runs/build/local-verification/` in that checkout. Inputs
include relevant files and permissions, locked and installed dependencies, generated inputs, and the prepared
tool image or live service identity. Planning also checks whether local Markdown link endpoints still exist.
Frontend test and story inputs belong to client checks, not to smoke, even through the local `@fight-systems/react-foundation`
install link. Reuse verifies the
successful receipt, its log and required reports and outputs, including the checked bundle and compiled React
package. A fresh attempt invalidates old success before running and publishes only after success and stable inputs.
Missing or changed artifacts miss; missing prerequisites fail with no reusable result. Logs retain original
warnings; do not treat the receipts as independent acceptance or hosted evidence.

Prepare the selected smoke gateway using its public CA: follow the [private TASK path](BROWSER_SMOKE.md#private-verification-in-a-linked-task)
or, for a routing obligation, the [shared preview path](BROWSER_SMOKE.md#shared-ingress-worktree-or-explicitly-enrolled-main).
Verification probes the browser's exact HTTPS name, address and CA from the `web` service. The selected
smoke gateway must answer a static identity endpoint, and the receipt covers the served TLS certificate.
For a private direct route, verification also checks the gateway's address on the selected Compose network.
A private gateway prepared before this probe was added must be explicitly removed and prepared again.
For a shared route, the receipt also covers the running ingress and front door. Verification neither prepares
nor modifies shared services. It can reuse smoke evidence for the Compose-managed independent front door
and an identifiable loopback Docker listener on the ingress network. On a supported, prepared shared route
whose supplier cannot be identified for reuse, including Herd, verification runs `./bin/browser-smoke all`
freshly. The owner still verifies TLS and fixture readiness, and the runner requires its successful report.
It keeps the log, but neither reads nor writes a reusable success receipt for that run.

See the [source-linked verification flow](local-verification/README.md) for how the selector, owners and
receipts fit together.

Do not run standalone owners or the monolithic build concurrently with selected verification in the same
checkout; they share report and generated-output paths. Keep the runtime stable while verification runs.

## Standalone PHP verification

`./bin/php-pass` runs the same PHP checks as the full build without installing client dependencies, starting
an HTTPS gateway, or running browser checks. It uses the selected checkout’s running Compose `web` tooling
service, so the host needs neither PHP nor Composer. To prepare a fresh or retained registered worktree:

```sh
./bin/runtime setup --verification
./bin/up --worktree "$PWD" --verification --build-only
./bin/composer install --no-interaction --prefer-dist --no-progress
./bin/runtime docker compose up --detach --wait web
./bin/openapi export
./bin/validations export
./bin/php-pass
```

For main, use `./bin/runtime setup` and `./bin/up --build-only` without a verification flag. Starting just `web` also starts its declared PostgreSQL
services; the pass verifies and resets only the guarded test schema. Repeat the exports when their source
contracts change. The pass checks source stability and writes the usual backend reports under
`.runs/build/reports/backend/`. It does not issue a full-build receipt. Replacing backend evidence can cause
the next full build to miss its cache.

The hosted **PHP pass** runs `php scripts/php_pass.php` when selected. It uses native PHP and
PostgreSQL with no container or client setup.

## Standalone client verification

Run `./bin/client setup` and `./bin/client storybook-setup` explicitly, then `./bin/client check`.
No application services, PostgreSQL, or backend setup are needed. On a native GitHub runner, the
[`native-client` action](../../.github/actions/native-client/action.yml) owns the same locked tool preparation,
and the hosted **Frontend pass** invokes `npm run check` from `client/` when selected. In that workflow the
single smoke step consumes `var/client/check/production/` only when the selector also selects smoke.
This directory is separate from the local application's assets in `var/client/build/`.

## Required hosted checks

GitHub requires these four GitHub Actions checks for merges into both `develop` and `main`:
[**PHP pass**](../../.github/workflows/php-pass.yml), [**Frontend pass**](../../.github/workflows/client-checks.yml),
[**Pi Harness pass**](../../.github/workflows/harness-pass.yml), and [**Planning pass**](../../.github/workflows/planning-pass.yml).
An affected job must pass its checks. An unaffected job reports `not affected` and completes successfully,
without running the pass. A failed or missing required check blocks merge. The name and reporting app must
match the requirement; a result on a different commit does not prove the candidate passed.

Each job checks out GitHub's event commit with full history. A pull request must supply valid base and source SHAs,
and the checkout must be the event commit with exactly two parents. The second parent must equal the event source.
The first parent must equal or descend from the event base. In both cases, the job uses two read-only GitHub
lookups: the open pull request must confirm the exact event merge, target repository and branch, and source
repository, branch, and SHA; a separate lookup must confirm that the named target branch tip equals the first
parent. The pull request summary's base SHA is not used as the branch tip. If evidence is missing or disagrees,
the job fails before selection. It never replaces the event checkout.

A push to `develop` or `main` uses `before` only when it is an ancestor of the pushed commit. The selector must
report the exact comparison before a job can log `not affected` and skip its pass setup and checks. Unknown
path scope on a verified candidate, including a push without usable comparison history, runs the checks
conservatively. A failed selector or invalid report fails the job. Jobs use fresh check results on native runners.

The workflows run for opened, synchronized, reopened, and edited pull requests. `edited` covers
base changes even when the source commit does not move. If GitHub still supplies the old merge
after a base change, that run fails; a separate run on the new merge is needed to verify it.
Other PR edits also request checks.
There is no path filter, including for drafts and PRs into temporary qualification bases.

**Frontend pass** owns the only hosted smoke invocation, even when both PHP and frontend inputs change.
Only the smoke prerequisites add native PHP/FPM, PostgreSQL, Nginx, and Mailpit to that job. The old hosted
**Build / build** may still appear as a non-required job until retirement reaches the branch. See
[TASK-00620](../../planning/tasks/00620-TASK.md) for pilot evidence and
[TASK-00621](../../planning/tasks/00621-TASK.md) for the cutover and its verification status.

## Automatic build reuse

`./bin/build` and native `php scripts/build.php` accept `--force`. With no option, the gate checks the latest
`var/build.json` and reuses its existing `.runs/build/<run>/receipt.json` only when all inputs and evidence match.
The small JSON file stores the input fingerprint, opaque component digests, exit code and original receipt/evidence digests. It is an
ignored cache pointer, not another acceptance report. Old receipts without these fields require a fresh run.

The fingerprint covers sorted project paths, file bytes, permissions and symlink targets plus their resolved
contents, including `vendor/` and `client/node_modules/`. It excludes `.git/`, `.runs/`, `var/`, the generated
`graphify-out/` navigation index, IDE state, `.DS_Store`, legacy `client/dist/` and `public/build/`, and the two
legacy frontend cache directories
(`client/node_modules/.cache/` and `.vite-temp/`) left by earlier tooling. Current OpenAPI and validation exports
under `var/` are fingerprinted explicitly. The checked client bundle used by smoke and `packages/react/dist/`
are validated as outputs, not as gate inputs. The package output exclusion also applies through the local npm
link. Missing inputs, unreadable or special files and cyclic links
disable caching; they are never silently omitted. Ordinary Markdown records under `planning/` are excluded from
the application fingerprint: tasks, tickets, epics, progress notes and generated planning views do not rebuild
unchanged application inputs. Every invocation first runs a fresh, read-only planning check, including cache hits.
Invalid planning fails the command before application phases. Planning must remain unchanged during validation
and the subsequent cache check or full build. A planning-only failure preserves the previous application receipt,
but never reports the current command as successful; `--force` invalidates it immediately.

Governing planning inputs still invalidate application reuse: `planning/CONVENTIONS.md`, everything under
`planning/agents/` and `planning/adr/`, `*_TEMPLATE.md`, files named `AGENTS.md`, `CLAUDE.md` or `SKILL.md`,
all non-Markdown files and all symlinks. Code, dependencies, build tooling, skills, root agent instructions and
documentation outside `planning/` remain fingerprinted. Commit/index bookkeeping alone does not invalidate reuse.
Planning validation checks structure and consistency; a changed requirement still needs the appropriate human
or agent assessment of whether the implementation satisfies it. A cache hit does not accept new requirements.
Administrative-only evidence assessment remains available under [execution standards](EXECUTION.md#gate-evidence-reuse).

Output names the cache-miss category: missing/old pointer, changed project/dependency/instruction contents,
generated inputs, invalid original receipt, changed retained evidence, unstable inputs or explicit force.
Reasons expose no secret input values. Planning, fingerprinting, evidence validation and stability rechecks
report elapsed seconds; full builds also report each phase duration. Full receipts retain the miss reason and cache-operation timings.
An older cache format requires one fresh build.

Cache inputs are source and dependency contents, including generated application inputs. Database contents,
schema and server identity, container/image identity, installed runtime tools and inherited environment values
are not fingerprinted or queried for cache reuse. Changing Pi roles or recreating a runtime does not invalidate
an otherwise qualifying receipt. Tests that run freshly retain their normal database target guards and cleanup.
Use `--force` when fresh execution is explicitly required.

The existing exclusive gate lock covers checking, invalidation, execution and publication. Before any real run,
the old cache pointer is removed so failures and interruptions cannot revive an older success. A forced attempt
removes it immediately after acquiring the lock, before fingerprinting starts. A successful run
must have matching before/after source snapshots and input fingerprints. Only after its receipt is complete is
the new pointer atomically published. Input identity that cannot be established disables caching and emits a
warning while the normal full gate still runs. Identity becoming unknown or changed during a qualified run fails
that run. `--force` follows the same receipt, stability and publication rules.

A hit verifies the original successful receipt, every recorded phase exit, retained snapshots/logs, the complete
report tree and required generated application/check outputs. This includes both the packed-consumer report and
the actual compiled React package at `packages/react/dist/`, the same path the build uses in native and
container runs. Missing or altered evidence causes a miss. The gate rechecks inputs before returning success,
prints the original receipt and keeps its warnings in the original logs. It reports fresh planning validation
separately from reused application phases, leaves the original receipt
unchanged and grants no independent review, QA, merge or deployment verdict. Removing
`.runs/build` or `var/build.json` simply loses reuse. Keep the selected original evidence while it is consumed.
CI does not restore local success pointers or share acceptance between environments.

## TASK runtime binding

Follow the [explicit Compose lifecycle](RESOURCE_LIFECYCLE.md): `bin/up` selects main, while
`bin/up --worktree SELECTOR` selects a registered disposable project. Owning wrappers inside a linked checkout
use that checkout's project; main never infers task mode from a feature branch or stale locator. Later roles
reuse the same native project/source/settings, not another setup stack. No resource receipt, PID or worker
registration gates the command. The gate itself never initializes or replaces a runtime. Ordinary isolated
verification uses the project's private tooling and direct browser route. A real shared preview still requires
its independently prepared supplier and route; ordinary main startup retains its direct localhost TLS setup.

## Explicit setup

Docker Compose, locked Composer dependencies, the pinned frontend installation and private metadata exports must
already exist. Setup may contact registries; acceptance never installs, updates, audits, exports or formats:

```sh
./bin/runtime setup       # Explicit service-secret preparation; inside a worktree selects only that checkout
./bin/up --build-only
./bin/composer install --no-interaction --prefer-dist --no-progress
./bin/client setup
./bin/client build
# After configuring independent application keys, explicitly enroll TLS once:
./bin/https setup
./bin/database start
./bin/database migrate   # Explicit approved schema before traffic; up only checks currency
./bin/up
./bin/openapi export
./bin/validations export
# Ordinary direct main: use only the public CA from existing explicit TLS setup.
./bin/browser-smoke setup --ca "$(mkcert -CAROOT)/rootCA.pem"
./bin/build
```

Host wrappers check free space (20 GiB reserve plus 4 GiB allowance by default) and Docker availability before
expensive allocation. `FIGHT_STORAGE_RESERVE_BYTES` and `FIGHT_STORAGE_ALLOCATION_BYTES` are host-shell settings,
not Compose `.env` policy. Insufficient/unavailable observation refuses allocation, never prunes shared storage.
Ordinary builds use the native shared builder/cache; task image tags are distinct. Shared bases/caches are
not task-exclusive and require separate explicit maintenance. A dedicated task builder, if created, is removed
by the same task teardown. Follow the [shared resource procedure](RESOURCE_LIFECYCLE.md) for explicit project
selection, actual effects and finite temporary-output lifetime. No per-stage source copies or
readiness proof archives. Independent acceptance, actual publication and worker exits remain separate facts.

`./bin/up` prepares ignored cache mounts and builds/starts the full declared main application stack, preserving
main PostgreSQL and SeaweedFS data. The `web` service is tooling only. [Runtime setup](PLANNING_RUNTIME.md)
owns explicit mounted-secret preparation; startup checks existing migrations before admitting gateway traffic. Its explicit `.env`/localhost certificate preflight and verified root/CSRF readiness remain
independent of shared ingress; normal URL is `https://localhost:18443`. Main loads no generated proxy override.
Full development preview with `./bin/up --worktree SELECTOR` instead requires shared ingress and actual-name
TLS leaves, reporting missing prerequisites without a fallback or readiness claim.
Use up again after environment or image/configuration changes. It never installs dependencies, starts shared
ingress or enrolls trust. [Shared ingress operations](LOCAL_INGRESS.md) now provides the explicit supplier
commands and main opt-in; its live TLS/full-stack qualification and independent acceptance remain incomplete.
Never silently refresh a service inside acceptance.
`./bin/client setup` validates an existing install receipt, runtime and installed dependency versions first.
A matching installation is reused without npm installation or cache-directory replacement, including while
`web` is running. Receipt validation is staleness detection, not a complete dependency-content integrity check.
If installation is missing or stale, setup refuses replacement while this checkout's `web` or `composer`
containers are active, including starting, paused and one-off commands. Finish active checks and one-off
commands, then use:

```sh
./bin/runtime docker compose stop web
./bin/client setup
./bin/up --worktree "$PWD"  # Inside a linked worktree; main uses ./bin/up
```

Install before starting tooling in a fresh worktree. Tool caches now live under `.runs/cache/client/`;
Storybook uses `CACHE_DIR`, and Vitest/Vite load configuration natively without writing into `node_modules`.
The Compose and focused client wrappers no longer create or mount `.cache` or `.vite-temp` inside dependencies.
When adopting this change in an existing worktree, rerun `./bin/runtime setup` before recreating `web` so its
generated Compose override also loses the old mounts. Existing installation secrets are retained.
Old macOS deny-delete ACLs can survive container teardown; they require a separately authorized, exact-path
permission repair before a necessary reinstall. Setup does not remove those ACLs, delete directories by hand,
or restart shared Docker. Preserve a valid installation whenever possible.
Do not replace dependencies beneath a live gate. A stopped web service or missing tooling setup
fails with an explicit setup instruction; the build wrapper does not compare Compose configuration hashes.
Export OpenAPI/validation metadata again after their source contracts change; checks only compare freshness.

The CLI and FPM Dockerfiles copy non-secret PHP configuration and loader code with explicit `0644` permissions.
This keeps them readable by the selected runtime UID even when host checkout files are `0600`. Rebuild affected
images and explicitly recreate affected services after adopting Dockerfile changes. `task.env` and mounted
secret files retain their private permissions; do not change them to repair image configuration.

Critical browser smoke also requires the selected project's initially empty disposable Mailpit, the CLI image's
matching FPM binary/OpenSSL/NSS tools, and explicit [browser gateway setup](BROWSER_SMOKE.md) using the existing
public CA. Ordinary direct main automatically prepares a private project-local production Nginx at the browser
origin `https://localhost:18443`, without changing its file-mounted development gateway, reading shared-ingress
configuration, publishing a port or touching development data. Retire only that fixture after checks with
`./bin/browser-smoke setup --remove-direct`. Ordinary isolated TASK checks use the [private browser route](BROWSER_SMOKE.md#private-verification-in-a-linked-task).
For shared preview instead run ordinary `bin/up --worktree
/absolute/selected/checkout`, then `./bin/browser-smoke setup --ca /absolute/existing/public/rootCA.pem`;
this selects only their real gateway's isolated FPM supplier. Their journeys retain the existing external front
door and verified shared ingress. Exact setup, capable OpenSSL selection, safe direct qualification and cleanup
are in [browser smoke](BROWSER_SMOKE.md). Local smoke uses only its explicitly prepared gateway. Native CI
uses pinned runner-native Nginx and Mailpit, native FPM, and a disposable localhost CA/leaf. The same PHP
setup command supports a focused smoke run without the full gate; it owns its native processes and cleans up
after the command returns. Neither mode enrolls global trust.

The CLI image includes Node 24.22.1/npm 11.19.1 from the same digest as `bin/client`, Chromium 149.0.7827.0 from
its pinned Playwright 1.61.0 image, Debian browser libraries/fonts, PHP and Xdebug 3.5.0. Browser binaries are copied
at image setup, not downloaded at runtime. The PHP image is larger; the focused frontend wrapper retains its
separate Node/browser environments and requires `./bin/client storybook-setup` before focused browser checks.
Both PHP Dockerfiles compile the same pinned Xdebug source archive from `https://xdebug.org/files/`,
checking its SHA-256 against the publisher's [historical release checksum](https://xdebug.org/download/historical)
before extraction. This avoids PECL's release-metadata lookup, which failed during TASK-00539's hosted setup;
HTTP, checksum and compilation failures still fail setup. When deliberately changing Xdebug, update both
Dockerfiles' version and publisher-verified checksum together and qualify CLI coverage and FPM loading.
No Docker CLI or daemon socket is added to PHP. The October security candidate uses a human-authorized
catalog-only `skipLibCheck` exception; see [runtime security qualification](SECURITY_RUNTIME_UPDATES.md).
Application declaration validation and source strictness remain enabled. Passing focused checks does not
replace this gate or establish independent acceptance.

`./bin/composer` explicitly runs the maintenance-profile `composer` service as the calling host UID/GID, reusing the project's explicitly built web image. It inherits
web's root protection, dropped capabilities, resource limits and ignored cache mounts, but resolves `/app`
as a writable bind mount and publishes no port.
The profile excludes it from ordinary startup; only explicit maintenance may change source/dependencies.
A command-line `--volume ...:/app:rw` is not a substitute: Compose can retain the inherited read-only flag.
Runtime wrappers default to your local `UID:GID` so the web service can write host-owned ignored caches/reports
on Linux without DAC-bypass capabilities. Set `FIGHT_AGENT_OS_USER` in the shell or installation environment
file only when a different owner is needed; it is part of service identity.
Do not switch identities over existing private/root-owned caches without explicitly
reconciling their ownership; setup never recursively changes historical reports or permissions. Ordinary web
execution still mounts source, locks and dependencies read-only. Host-side edits remain visible during development.

## One PHP-owned phase graph

The local host wrapper checks that `web` is running and admits storage, then delegates
with `docker compose exec -T web php scripts/build.php`. This full application build runs the following
PHP-owned phases in order:

1. Authoritative `php -n scripts/planning_portfolio.php` in the build's own PHP runtime, without `--write`,
   before application cache lookup on every invocation. The standalone host wrapper runs the same check
   in its own prepared Docker image; build does not invoke that wrapper.
2. On an application cache miss, Composer version and strict manifest/lock validation, with network access disabled for Composer.
3. PHP syntax/namespace checks, locked Fight Common PHPCS, PHPStan level 7, Deptrac and Rector dry-run.
4. OpenAPI and public-validation artifact freshness through their owning PHP scripts.
5. The [backend coverage phase](BACKEND_TESTS.md): Unit tests and the Unit-only coverage check run before any
   database setup. If both pass, the guarded test-schema reset verifies the configured and connected PostgreSQL
   target, then migrations run. Integration, Functional and Postgres run once each without coverage. After a
   successful setup reset, guarded cleanup runs even if a later step fails.
6. Installed frontend lock/runtime validation and versions, then non-mutating formatting, shared React compilation
   and packed-consumer checks.
7. Both strict TypeScript projects (catalog-only `skipLibCheck`; application declarations still checked),
   zero-warning lint, and one V8-instrumented Vitest execution. TypeScript and type-aware lint use the shared
   React declarations generated in step 6.
8. Scratch production build/artifact inspection, static Storybook build/artifact inspection, Chromium story/a11y
   checks, and static catalog captures/resource checks. Only the capture phase overlaps work: the two widths
   of one story use separate contexts in one browser, then both close before the next story. No backend,
   Vitest or browser-story phase overlaps another phase or a database reset.
9. [Critical browser smoke](BROWSER_SMOKE.md): five isolated real Nginx/FPM HTTPS platform scenarios, guarded
   test-schema/catcher cleanup, private browser-only trust of the prepared public CA, credential-safe diagnostics
   and focused source stability. The report identifies the private direct or shared preview envelope actually used.
10. Final index/status/content/executable-mode comparison against the starting tracked and unignored files.

Each mandatory command executes once. Steps 6–8 are one shared `npm run check` pass; step 9 reads that
pass's inspected bundle and manifest without invoking the build again.
For Pi changes, run the separate [Harness and subagent engine checks](../../harness/pi/README.md#verification-and-packaging).
The full local application build does not run or provision those suites; `./bin/verify --full` includes them.
The complete frontend policy/exclusions remain in [client guidance](../../client/README.md#focused-frontend-quality-gate).
No percentage-only frontend threshold is invented. Backend coverage requires all owned unit-testable lines
(including Adapter behavior) to be covered by Unit tests. The other suites have no coverage quotas.
Canonical and focused PHPStan use an explicit `512M` PHP memory allowance for cold-cache analysis; the web
container retains its `2 GiB` memory ceiling. Analysis level, paths and exclusions are unchanged.

The gate fails fast and propagates the failing exit status. It checks source stability on failure as well as success;
missing snapshots/evidence or a source/index/status change fails without restoring or discarding anyone's work.
Source hashes detect changes that status alone would miss in an already-dirty checkout. Do not edit or stage files
while the gate is running. One local gate lock prevents overlapping canonical runs; backend coverage shares its own
lock with its focused command. Do not run independent test resets or PostgreSQL tests concurrently against that
same test database, and do not run focused frontend commands concurrently against these report directories.
Catalog capture concurrency is fixed at two, not configurable worker fan-out. Captures retain independent
storage/pages and unique screenshot paths; results are appended in story/width order. A failed pair stops
further scheduling after both contexts settle/close. SIGINT/SIGTERM closes the owned browser and records the
interruption, leaving a nonzero/incomplete gate, never a pass. SIGKILL/engine loss still requires reconciliation.

## Runtime boundaries and outputs

The web service has a read-only root, dropped capabilities, no-new-privileges, 2 CPU/2 GiB/256 PID ceilings,
256 MiB temporary storage and 256 MiB shared memory. Compose's `init: true` puts the engine-provided init at
PID 1 to reap orphaned Node/build/browser children after normal checks, rather than accumulating zombies across
repeated gate runs. The maintenance service inherits this boundary. Enabling init on an existing service requires
the explicit `./bin/up` refresh above; restarting the old container alone does not apply changed configuration.
No PID ceiling is raised, and acceptance never restarts the service to recover its budget.
Only ignored `.runs/` and `var/` are writable under the source mount. The dedicated guarded
PostgreSQL test service is disposable; development data is not migrated
or reset. Normal backend completion/failure after a successful reset cleans the guarded test schema again. Focused
PostgreSQL iteration therefore needs `./bin/database test-reset` after coverage cleanup.

Frontend processes receive a minimal environment without application/database/provider secrets, an isolated HOME,
offline npm and telemetry disabled. Native setup may explicitly select `FIGHT_BUILD_TOOL_PATH` (the qualified
Node/npm directories plus system tools) and `PLAYWRIGHT_BROWSERS_PATH` (the installed browser directory).
Only these path values cross into the sanitized environment; the ambient runner PATH, HOME and credentials do not.
Unset values retain local defaults `/usr/local/bin:/usr/bin:/bin` and `/ms-playwright`.
The local service retains its ordinary Compose network for PostgreSQL and local browser
servers: it is **not a hostile-code sandbox or an OS-enforced network-none frontend container**. Checks use installed
local resources, not registry/provider calls; browser captures reject observed external requests. The focused
frontend wrapper still supplies network-none containers. Managed execution isolation remains TASK-00138's separate
boundary. Do not treat this trusted development gate as qualification of arbitrary candidate code.

Each run retains `.runs/build/<UTC-start>-<pid>/receipt.json`, numbered combined stdout/stderr phase logs and
`before.json`/`after.json`. The receipt records PHP/Xdebug/package versions, commands, exit codes, durations,
source stability and hashes of final owning-tool summaries. A failed or interrupted run is not a receipt of success;
retain failed evidence rather than accepting a previous report. Abrupt termination/engine loss cannot guarantee
cleanup: reconcile remaining processes before retry, then the guarded phase resets its own test state.

The build report parent and each new run directory use `0755`; only their selected top-level JSON snapshots,
receipt and phase logs use `0644`, independent of the writer's umask. This lets a non-root Linux host collect
success/failure evidence even from an existing root-running web service. With an explicit web UID/GID,
new evidence is owned by that selected user. Tool `home/` stays private (`0700`); no recursive
permission change or upload includes it or unrelated scratch. Existing historical run permissions are unchanged.
These diagnostics must remain free of secrets; host readability is not permission to publish arbitrary logs.

Coverage/count/exclusion details remain in `.runs/build/reports/backend/` and
`.runs/build/reports/client/coverage/`. Generated production-check assets live in `var/client/check/production/`,
never replacing live `var/client/build/`; catalog output and captures stay under `.runs/build/reports/client/`.
Disposable tool caches live under `.runs/cache/`. Retain active/required evidence only while its consumers need
it; record final outcomes in existing TASK/PR and retire task-owned temporary output through the shared procedure.
Application-generated JSON and TLS state live under `var/`, never `.runs/`.
Do not delete another TASK's evidence. No gate checks test the gate, tools, configuration or seeded violations.

Warnings are preserved, not suppressed. PHP/tool/test warning failures remain mandatory; existing disclosed
Sass/Bootstrap deprecations and browser-only Storybook warnings are not silently reclassified as errors or hidden.
Report them with counts, actual coverage gaps and unavailable verification. Hosted evidence is optional unless
an accepted requirement makes it mandatory; a local container pass is not native hosted proof.

## Runner-native CI setup

The [PHP setup action](../../.github/actions/native-php/action.yml) prepares PHP 8.5, Xdebug, locked Composer
dependencies and private OpenAPI and validation exports. Its native PostgreSQL fixture uses a non-superuser
role and guarded test database on loopback. CI does not create a developer stack. The
[client setup action](../../.github/actions/native-client/action.yml) selects Node and npm from `client/package.json`,
records the locked installation, and provisions Playwright's Chromium and Ubuntu dependencies. Browser smoke
uses the production assets inspected by the same Frontend job; it does not build them again. The
[browser smoke runbook](BROWSER_SMOKE.md#explicit-prerequisites-and-isolation) explains the native suppliers,
disposable TLS and fixture cleanup.
