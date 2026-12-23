# Local task resources

Use native Compose projects, not a second ownership ledger. Main and each registered worktree have explicit,
independent lifecycles. These trusted operator tools are not an OS sandbox and do not confer application or
managed Runner authority. Native session custody and independent-role Harness admission remain separate.

## Explicit commands

```sh
./bin/up                                 # Main checkout's full declared application stack
./bin/down                               # Main down; retain normal persistent data
./bin/up --worktree task-00543            # One registered worktree, disposable isolated stack
./bin/down --worktree task-00543          # Dispose that stack, volumes and private networks
# If several checkouts match, use the exact registered path or full branch:
./bin/down --worktree /absolute/registered/checkout
```

Git's registered-worktree list resolves selectors; never guess a directory from a TASK ID. Worktrunk operates
on that same registration. An ambiguous selector fails before effects. Every isolated project always includes
a deterministic hash of repository/main identity and canonical checkout path, so adding another same-task
checkout cannot rename an existing project. Branch changes do not change a checkout's project.

`bin/up` without a selector always means main, even on a feature branch or when legacy `var/resource-lifecycle.json`
exists. `bin/down` without a selector never disposes task storage. Native tooling wrappers invoked inside a linked
checkout select that checkout's isolated project; in main they use main. From main, explicit focused operations
can use `bin/runtime --worktree /absolute/path docker compose ...`. Library projects use their own actual test
dependency commands rather than inventing this application's stack.

`--build-only` explicitly builds application images without starting services or enrolling TLS. Dependency
installation, schema migrations, exports and certificate setup remain explicit owning commands. Main retains
its `.env` and persistent PostgreSQL volume. Worktree settings have independent keys, credentials, exact origin,
project-local PostgreSQL/SeaweedFS volumes and ignored output, never imported main data. Prepare them through
explicit `bin/runtime setup` inside that selected checkout. Setup also installs and validates the locked
Harness and vendored Pi development dependencies with the Linux Node image, including native tools.
Matching lockfile/runtime receipts and working binaries are reused without installation or image pull.
If replacement is needed, finish active checks and one-off tooling and stop this checkout's web service first.
`./bin/pi-dependencies setup` repairs only these dependencies; `./bin/pi-dependencies check` is read-only
and offline. Ordinary startup never generates secrets or installs dependencies. Task storage is disposable by
definition; shared infrastructure belongs in separate projects.

For explicitly authorized work without a TASK, an unbound linked checkout may use its existing deterministic
`https://<project>.localhost` origin without joining the project's custom-domain registry:

```sh
./bin/runtime setup --unregistered-worktree
./bin/up --worktree /absolute/registered/checkout --unregistered-worktree --build-only
# Install dependencies, build assets and migrate the disposable database as usual.
./bin/https setup --ingress --worktree /absolute/registered/checkout
./bin/up --worktree /absolute/registered/checkout --unregistered-worktree
```

Repeat the explicit flag on every setup/start command; it is not a persisted alternative registration mode.
Main, already bound checkouts, `--task` combinations and existing settings for a different origin are refused.
Ordinary commands retain their TASK registration requirement. This option neither edits domain registration
nor changes DNS, trust or shared services. The existing supplier/front door must already support the exact
`.localhost` name; startup still requires verified HTTPS root/CSRF readiness. Prepare browser smoke normally
with the existing public CA. Teardown uses the same scoped `bin/down --worktree` command.

### Prepare an isolated TASK for private verification

Use `--verification` for ordinary isolated checks, including on a resumed checkout. It defaults to private
verification for new isolated worktrees and keeps a compatible saved runtime on its original settings.
First [select the checks](BUILD.md#run-the-local-verification-passes). Planning-only never uses this runtime
procedure. If only Planning and Pi Harness need to run, use their standalone preparation and skip all
application commands below. For Frontend without PHP
or smoke, use the [standalone client setup](BUILD.md#standalone-client-verification).

Run from the registered TASK checkout on the existing Docker context. Inspect its exact checkout, Compose
project, runtime path and inventory before preparing.

```sh
checkout=$(git rev-parse --show-toplevel)
./bin/runtime inspect --worktree "$checkout"
./bin/runtime setup --worktree "$checkout" --verification
./bin/up --worktree "$checkout" --verification --build-only
./bin/composer install --no-interaction --prefer-dist --no-progress
```

Setup saves independent secrets and the origin only for a new installation and prepares the locked Pi
dependencies. Build-only builds just the tooling image; neither command starts the application. They report
which runtime they selected:

- **Private verification:** `https://localhost:18443` without reading the workstation domain registry or
  starting shared ingress. Use `--private-verification` instead when a command must refuse any saved shared
  setup without consulting the registry.
- **Retained verification:** keeps the saved origin, Compose project and recovery allocation. An enrolled
  origin requires a read-only check of the original registry and native checkout identity. The old
  `<project>.localhost` origin checks for a conflicting binding, allowing a provably absent registry for an
  unenrolled installation. Neither path creates a binding, changes the original tooling selection or
  prepares a route. Do not replace missing settings, swap in a registry, or convert the saved origin to
  work around a hold. Restore the original settings or registration, or use a separate isolated checkout.
  Exact-path down remains separately available.

Use the project's normal resource limits. For PHP, start `web` and export OpenAPI and validation metadata.
For HTTPS smoke, also prepare the locked client tools and start the owned catcher with `web`. Prepare the
private gateway only for a private runtime. The full sequence
continues below; for PHP alone, use `./bin/runtime docker compose up --detach --wait web` instead and skip
the client, mail and TLS steps. If Pi Harness is selected and its image is missing, run `./bin/harness-check setup`.
No development schema migration, FPM gateway or shared preview is needed.

```sh
./bin/client setup
./bin/client storybook-setup
./bin/runtime docker compose --profile mail up --detach --wait web mailcatcher
./bin/openapi export
./bin/validations export
./bin/runtime docker compose --profile https pull https # only if the pinned gateway image is missing
```

For TLS, follow [private smoke preparation](BROWSER_SMOKE.md#private-verification-in-a-linked-task) for a
private runtime. For retained shared settings, smoke needs the [existing shared gateway and public CA](BROWSER_SMOKE.md#shared-ingress-worktree-or-explicitly-enrolled-main);
verification preparation does not start or restore that gateway. Run the unchanged gate against the actual
comparison ref, for example `./bin/verify --base
refs/heads/develop`. To run every selected check freshly, add `--force`. To select all five regardless of
scope, use `./bin/verify --full --force` instead of `--base`.
Record the private topology, origin and evidence separately from shared preview. The private URL is not
published on the workstation and cannot demonstrate shared routing.

After interruption, inspect the exact project again. Resume with the same setup flag and checkout; do not
replace the recovery state. If private gateway setup stopped partway, use the browser runbook's scoped removal
and prepare it again, or retire the whole allocation. After its final consumer exits, save necessary gate
evidence and run `./bin/down --worktree "$checkout"`. Repeat exact-path down if interrupted; confirm empty
native inventory and retired output. This removes private gateway, database/catcher data and TLS files in
runtime output; the original source, saved installation settings and minimal locator remain. A retired runtime
needs explicit setup again. Down gives no authority to retire a shared route, a domain binding or source.

### Build and browse an isolated Agent OS checkout

Use this shared preview procedure when a browser exercise specifically needs the full development stack
or real shared routing. Use [private verification](#prepare-an-isolated-task-for-private-verification) for
ordinary local checks. When the full stack is needed, Work prepares the selected checkout and hands the same URL and project to Review
and QA. Fresh isolated Agent OS source and private runtime go in the [sibling layout](LOCAL_TOOLING.md#worktree-layout-support);
keep existing registrations and runtime locators in place. Run the following
from the linked checkout. For an enrolled project, use the existing binding or a branch named for the actual TASK.
For other branch names, [bind the checkout to its TASK](LOCAL_DOMAINS.md#repository-startup-and-worktree-environments) before setup. If the work has no TASK, apply
`--unregistered-worktree` to setup and both up commands as described above. Check the existing supplier with
`./bin/ingress status` and follow the [scoped ingress procedure](LOCAL_INGRESS.md#scoped-task-preparation-and-retirement)
for the selected front door. A library uses its own dependency stack. A web project declaring
`https_preview` uses [project worktree previews](#project-worktree-previews).

```sh
checkout=$(git rev-parse --show-toplevel)
./bin/runtime setup
./bin/up --worktree "$checkout" --build-only
./bin/composer install --no-interaction --prefer-dist --no-progress
./bin/client setup
./bin/client build
./bin/database start
./bin/database migrate
./bin/https setup --ingress --worktree "$checkout"
./bin/up --worktree "$checkout"
./bin/openapi export
./bin/validations export
```

Open the HTTPS URL printed after startup in a browser. Exercise the requested page or action and report
what was visible. For automated [browser journeys](BROWSER_SMOKE.md), run `./bin/browser-smoke setup --ca`
with the absolute path to the existing public `var/local-ingress/certs/rootCA.pem` in the canonical checkout.
This switches the selected gateway into test mode. After the scenario or build finishes, repeat the same scoped
up command and reopen the URL before handing a development environment to anyone.
If a prerequisite fails, give its command, error and owner. At handoff, identify the checkout, Compose project,
verified URL and any pending checks. After the final consumer exits, run `./bin/down --worktree "$checkout"`
and retire the exact route and certificate under the scoped ingress procedure.

## Host PHP bootstrap

`bin/runtime`, `bin/up`, `bin/down` and `bin/env PROJECT_BASE` use the pinned host PHP CLI. They do
not need system PHP, Python, Composer dependencies or a running application container. `bin/env` reads
only `PROJECT_BASE` from the invoking checkout or its environment; it does not start Docker. See the
[host runtime diagram and source trace](resource-lifecycle/README.md) for the settings and lifecycle paths.
The first invocation on macOS or Linux (arm64 or x86-64) uses Git, curl, tar and a SHA-256 tool
(`sha256sum` or `shasum`) to download and verify the pinned StaticPHP CLI archive. It caches the executable
under the repository's Git common directory (`fight-runtime-php/`), shared by its registered checkouts.
Later invocations use the executable for that archive's checksum without downloading it. A new pin
uses a separate cache entry; no cache deletion is needed. Docker image updates do not change this cache.
The interim host CLI is PHP 8.5.13 on Apple silicon and on Linux arm64 and x86-64. Intel Macs retain
PHP 8.5.8 because no verified 8.5.13 archive is available. Neither host pin includes the 8.5.14 security
fix. Do not substitute system PHP or treat the host launcher as evidence of the patched application
runtime. Docker, Git, Worktrunk and other native tools remain prerequisites of the operations that call
them. The CLI runs on the host so it sees native Git registration, filesystem ownership, ACLs and active
source consumers.

`bin/https`, `bin/local-domain`, `bin/local-dns`, `bin/ingress`, `bin/planning-check`,
`bin/archive-planning` and `bin/qa` use that same pinned PHP CLI. See the
[versioned provider contract](LOCAL_TOOLING.md#shared-php-tooling-api-1) for installation and rollback.
[Human QA](HUMAN_QA.md) uses the shared installation, ingress, teardown and source removal code. Unlike the
bootstrap-on-first-use wrappers, `bin/qa` requires the CLI to be prepared. Run `sh scripts/runtime-php --version`
from the operator checkout to prepare it explicitly.

## Configuration and readiness

Runtime wrappers default the Compose service owner to the invoking user's UID:GID. A nonempty
`FIGHT_AGENT_OS_USER` in the shell or selected installation environment file overrides that default;
the shell takes precedence. No per-terminal export is needed for ordinary startup.

Compose files, project and env files are selected explicitly, independent of ambient `COMPOSE_FILE`, project
names or auto-loaded overrides. Ordinary main uses only `compose.yaml` and its explicit `.env`; it never loads
`var/main-ingress.yaml` or generated task overrides. For a worktree, use
`bin/runtime --worktree /absolute/checkout inspect` to see its selected runtime. Overrides and private settings
live there; Compose mounts its `output/` at `/app/var`. Legacy runtimes use `<main>/var/worktrees/<project>`
and `<main>/.runs/compose/<project>` for the cache. A sibling runtime uses `compose/` within its selected runtime
as the cache. See [how paths are selected](resource-lifecycle/README.md#worktree-path-and-runtime-selection)
and the [layout contract](LOCAL_TOOLING.md#worktree-layout-support). Source mounts and build contexts point to
the registered checkout. Tooling mounts the native Git common directory read-only at its actual absolute
path so registered-worktree `.git` locators work inside the container; no metadata copy or write mount is added.
Application boot never depends on execution evidence under `.runs/`.

Full startup enables declared application TLS and mail services, not the Composer maintenance job. The
[Planning runtime](PLANNING_RUNTIME.md) adds private durable SeaweedFS, service-specific mounted secrets,
explicit `bin/runtime setup` and a read-only migration-currency preflight. `web` is tooling only, not an HTTP
server. Nginx/FPM is the sole application path. Mailpit has no host port; an enrolled primary or TASK runtime
can explicitly offer its [private inbox through shared HTTPS](LOCAL_INGRESS.md#mailpit-inboxes). Expensive wrappers check host space (20 GiB reserve plus
4 GiB allowance by default) and daemon availability; configure `FIGHT_STORAGE_RESERVE_BYTES` and
`FIGHT_STORAGE_ALLOCATION_BYTES` explicitly. Existing service CPU/memory/PID limits remain in Compose. No new
aggregate quota/ownership system or global prune is introduced.

Ordinary main startup reuses [local HTTPS](LOCAL_HTTPS.md)'s explicit `.env`, independent keys and existing
localhost leaf/key preflight. It starts the full declared stack, validates/reloads Nginx and verifies root/CSRF
readiness at **https://localhost:18443** before printing that URL. It does not call shared ingress, change trust,
generate certificates, migrate data or select a proxy based on stale configuration. Main down retains persistent
data. The earlier TASK-00543 main-up failure was a regression, not an acceptable supplier prerequisite.

`bin/integrate` is the explicit post-pull refresh, not a change to ordinary `bin/up`. It updates the selected
branch, prepares stale outputs and runs pending migrations in the selected API before reporting any ready URLs.
See the [local integration flow and source trace](resource-lifecycle/README.md#local-integration-flow).

[TASK-00543](../../planning/tasks/00543-TASK.md#accepted-implementation-checkpoint--2026-11-02) has independent
Review and QA acceptance on its integrated candidate; publication and final delivery checks remain separate.
[TASK-00553](../../planning/tasks/00553-TASK.md)'s shared supplier also has independent Review and QA acceptance
on its recorded candidate. Follow [shared local HTTPS operations](LOCAL_INGRESS.md) for explicit
`bin/ingress setup/up/down/status/remove` and explicit actual-name certificate setup through `bin/https`.
Its [scoped task process](LOCAL_INGRESS.md#scoped-task-preparation-and-retirement) owns tool-based leaf/front-door
preparation and retirement: preserve peers, full-test/gracefully reload with existing privilege, and keep
referenced leaves when reload is held. App teardown and source retirement remain independent of that hold.
Full development startup with `bin/up --worktree SELECTOR` requires that separately operated supplier.
`--verification --build-only` builds tooling only. It reads the domain registry only to validate compatible
retained settings; `--private-verification --build-only` never reads it. `bin/up --shared-ingress` explicitly
opts main into the same topology; ordinary main up never does. The optional existing-Herd mode in that runbook
retains standard browser origins while publishing only a selected high supplier HTTPS port; it never makes
application startup install/reload/stop Herd. Both verified supplier transport and canonical front-door probes
must pass before a ready URL is printed. Only each application's TLS gateway joins
`fight-local-ingress`, using verified HTTPS upstream on 8443; inherited publishing is stripped and private
services remain private. Shared origins are `https://fight-agent-os.localhost` and `https://<project>.localhost`.
An independently operated router can instead use [external-proxy mode](LOCAL_INGRESS.md#external-proxy-front-door),
which publishes no supplier host ports. Application services use bounded `on-failure:3`; exhausted failures and host restart/wake need explicit
operator checks/startup. Maintenance jobs remain one-off. Removed runtimes are never recreated by restart policies.
No custom DNS, trust enrollment, leaf generation or shared infrastructure startup is implicit.

The application gateway owns direct TLS authority and canonical FastCGI Host/scheme/port; arbitrary forwarded
headers stay stripped. The supplier must qualify end-to-end TLS, exact origin, secure cookies, available auth
flows and route removal. Config scaffolding is NOT delivery. Task up fails clearly without the supplier, never
falls back to main, and prints a usable URL only after verified HTTPS root/CSRF readiness. Task down and repeated
teardown work without ingress. Do not claim browser-ready from Compose health alone.

### Project worktree previews

For projects using the [project command](PROJECT_ENVIRONMENTS.md), use its `up` and report the verified URLs
it returns. The steps below are for existing callers that still start and preview through their native wrappers.

Projects with compatible worktree tooling and an `https_preview` profile can use the shared ingress supplier.
The CodeIgniter, Laravel, Slim, Symfony and Yii starter repositories include the profile. Projects cloned
from a starter inherit it and can update its service, network and port for their own Compose setup.
Start the project's exact isolated checkout through its own dependency setup and `bin/up --worktree`.
Use absolute paths for the project's primary and linked checkout, then run these commands from this
repository's ingress-capable checkout:

```sh
./bin/ingress certificate --certificate-action setup --consumer-root "$project_root" --worktree "$checkout"
./bin/ingress preview --consumer-root "$project_root" --worktree "$checkout"
```

Set up and start the ingress supplier separately. In Herd mode, between certificate setup and preview,
rerender the existing owned include with `./bin/ingress herd-config --consumer-root "$project_root"`. Repeat
`--consumer-root` for all projects that need to remain routed and carry forward any existing explicit
`--include-worktree` selections. Inspect, install, syntax-check and reload the owned Herd include as usual.
Preview checks the exact-name HTTPS root through the selected front door before printing its URL.
For enrolled startup, [pass the binding returned by `local-domain ensure`](ingress-preview/README.md#require-the-enrolled-binding)
to require the same checkout and hostname at preview time.

The preview adds a TLS gateway and a private relay to the selected Compose project. Shared ingress
verifies TLS to the gateway. The gateway sends HTTP through a Unix socket to the relay, which connects
only through the selected checkout's private Compose bridge. The preview reserves the `fight-https-preview`
and `fight-preview-relay` service keys, including in inactive profiles. It refuses those service keys and
any visible `fight-ingress` network key before writing preview files. Compose can hide unused network
declarations from that first check. Before recreating either proxy, preview checks that the merged
`fight-ingress` definition is exactly the external `fight-local-ingress` network with no extra settings.
It also checks that the gateway joins only that network and the relay only the selected private bridge.
The preview recovers when the same backend container restarts; after Compose replaces that container, rerun
the preview command to select the new one.
See the [request path and source traces](ingress-preview/README.md). The project's own
`bin/down --worktree "$checkout"` stops the gateway, relay and runtime together. A rejected merged model
can leave generated files but does not recreate either proxy. An unsuccessful readiness check can leave the
selected preview running for diagnosis; stop it through the same `bin/down` command. The supplier, shared
network and certificate trust have their own lifecycle.
Remove an unneeded preview leaf explicitly with `certificate --certificate-action remove` while the
project worktree is still registered.


## Retire runtime, then finish the task

For an assignment using the [project command](PROJECT_ENVIRONMENTS.md), use its task `down` with the original
retirement evidence. It owns shutdown, binding retirement and Worktrunk removal; do not replay those steps
by hand. The procedure below is for existing native callers and saved operations. For manual Worktrunk
use, Agent OS's pre-remove hook still runs scoped `bin/down --worktree SELECTOR`. Managed cleanup has
already performed that teardown and does not rerun the hook.
For a [registered recovery allocation](LOCAL_TOOLING.md#resume-interrupted-agent-os-cleanup), task down saves intent
outside generated configuration, then stops and removes the exact observed containers and removes their eligible
project volumes, networks and image tags. A new or changed object from a pending operation needs
[proof of that command](LOCAL_TOOLING.md#resume-interrupted-agent-os-cleanup) as well as its allocation label.
A replacement or unobserved object is not adopted by name.
A reserved builder or backing volume that the record cannot substantiate is held for its owner.

For a legacy installation with its original locator, task down still calls Compose `down --volumes --remove-orphans`
and sweeps the remaining project-labeled resources, task image tags and dedicated reserved builder/backing volume.
An invalid or aliased legacy model is not passed to Compose: task down uses an empty model, continues the native
sweep and reports the metadata hold. Empty Docker inventory does not clear that hold on retry. If the
recovery store is unsafe, a pinned legacy locator and a verified unlabeled inventory can still admit exact
container, volume and network removal. This path requires evidence that no recovery write is present and
leaves output, configuration, task image tags and unqualified builder resources for a later retry. Registered,
recovery-labeled or uncertain resources do not use it. With either path, native removal refuses foreign
volume/network consumers and never removes a shared immutable image ID to force task-tag cleanup. Real
command failures and remaining resources are incomplete results; inventory failure is not absence.

Ordinary stop or down keeps the worktree's saved Mailpit opt-in. For explicit retirement of an enrolled
engineering or qualification worktree, follow the [scoped ingress retirement order](LOCAL_INGRESS.md#scoped-task-preparation-and-retirement):
after down succeeds and the selected route and resources are gone, [retire the exact domain binding](LOCAL_DOMAINS.md#retire-a-worktree-binding)
while the checkout is still registered. Save the exact proof outside disposable source before applying the
removal plan. Use the original supplier's `with-retirement` around the independently guarded cleanup command,
not around an inventory check. If proof is unavailable, stale or foreign, retain the source and registration
or any remaining saved runtime/origin evidence. Record the hold and continue independently eligible cleanup.
A failed inventory does not prove the worktree was unenrolled.

Ordinary builds use Docker's shared builder/cache; downloaded base images and shared build caches are NOT
task-exclusive. Separate operator maintenance can inspect `docker system df -v` and `docker buildx du`, then use
an explicitly selected builder's `docker buildx prune --builder NAME` after reviewing shared consumers and cache
policy. This is never invoked by task down/Land. Do not run machine-wide prune/reset or prune foreign projects.

After the Docker sweep, task down removes the selected disposable output. Registered recovery keeps the
original output identity and retains a replacement or unowned output. The private recovery record survives
until owned Docker resources and output are gone. The selected `locator.json` stays available until remaining
runtime settings have been removed. Keep Build evidence outside the checkout. Do not scan peers, look for a
quiet engine, terminate processes, or infer permission to remove shared resources. The [private Human QA
procedure](HUMAN_QA.md) has separate requirements for private files and source.

[`WorktreeRemoval`](../../scripts/Runtime/WorktreeRemoval.php) checks effective pre/post-remove hooks in both
canonical and target contexts. Only absent hooks or the exact project `pre-remove.runtime` template
`{{ primary_worktree_path }}/bin/down --worktree {{ worktree_path }}` qualify. Unknown or changed hooks
hold source only. Since teardown has already run, Worktrunk does not invoke the known hook again or change
saved approvals. A native permissions or filesystem error is reported, not bypassed.

After independent acceptance, final delivery verification and durable outcomes, Land may call the command
below from the canonical safe checkout for a worktree known not to be enrolled, after scoped down. Neither
`finish` nor the down-only Worktrunk hook automatically removes or verifies the domain binding. If enrollment
is unknown, hold the affected cleanup rather than using plain `finish`.

```sh
./bin/runtime finish --worktree /absolute/checkout --outcome /absolute/surviving/TASK.md \
  --published-oid FULL_OID --pr https://github.com/OWNER/REPO/pull/NUMBER
```

For an enrolled Agent OS worktree, run the same guarded command from the canonical safe checkout **inside**
the original supplier's verification. Use the saved retirement JSON as one argument. The guarded command
must run synchronously and retain the inherited lock descriptor through the effect.

```sh
/absolute/supplier/bin/local-domain with-retirement "$proof_json" registered -- \
  /absolute/safe/checkout/bin/runtime finish --worktree /absolute/checkout \
  --outcome /absolute/surviving/TASK.md --published-oid FULL_OID --pr https://github.com/OWNER/REPO/pull/NUMBER
```

On resume, use `registered` if the original source and registration still qualify, or `removed` for a
remaining guarded effect on saved state after both are gone. Keep the original checkout path and all
independent delivery, source and runtime checks. A standalone `retirement` result only reports the current
phase; `with-retirement` must recheck it while running the effect. If verification or the child fails,
reconcile actual effects before retrying. Keep unverified source, registration and saved state in place.
Other consumers must supply their own guarded command; this procedure does not change Yii tooling.

Finish checks the exact local ref, clean source and published PR. An explicitly requested cleanup may
use a draft at the exact published head; publishing for CI does not request cleanup. A verified merged PR
also qualifies. Worktrunk removes ignored files and dependencies with the checkout, without a separate
purge, and uses `--force-delete` only for the published local branch. It never uses `--force` on the worktree
or removes the remote branch. Save evidence outside source. Main, QA and fixtures keep their own policies.

If source is already gone but configuration remains, repeat through the exact original path. Down can reconcile
recorded Docker resources through a verified recovery allocation, or use a valid legacy `locator.json` for the
old project. A new directory at the original path is not the original allocation. Down reports a source or
registration mismatch and retains the affected paths. Startup and source removal still require their own checks.
On retry, use the exact original locator and current Git state. A surviving delivered ref still needs
live publication proof and its exact local OID. If source, ref and registration are gone, finish removes
only remaining settings. A previously unbound worktree does not need a domain receipt.
After configuration retirement, repeat public down/finish with the **exact original absolute path**. Native
inventory must verify absence without writing replacement configuration. A deterministic project name alone
does not authorize removing surviving resources without matching recovery or legacy locator evidence. Only an absent original
path and registration with no saved state or native resources is already completed; no branch discovery,
deletion or publication is inferred. Unknown short/branch selectors refuse without a locator. Changed/recreated source,
reattached refs and unavailable inventories retain their existing source/delivery guards. If an unregistered
path reappears with no locator, down checks native absence but does not remove surviving resources. Never redirect the original path to another worktree
by surviving ref, recreate source or publish again for cleanup.

If Land's own session consumes source, the owning Build or Sync coordinator observes its real exit before
source retirement from the safe checkout. Docker down itself does not need that exit. There is no post-worker receipt/PID cleanup helper. The
existing coordinator ledger/handoff carries remaining effects and native locators, not another resource record.

## Runtime-free qualification fixtures

A generated local Git fixture with no application runtime must not acquire a fake `bin/down` just to retire
its linked checkout. Its owning caller may explicitly use the same guarded remover with
`runtimeFreeFixture: true`, its canonical
fixture primary, exact linked path and expected OID. This is not delivery or QA-purpose removal and is never
selected automatically because a command is missing. Caller provenance/ownership remains required.

The mode requires no remotes, application down/Compose declarations, generated project configuration/evidence,
project-labeled containers/networks/volumes, task image tags or dedicated builder/backing volume. Native
inventory must succeed. Any declared/configured/live runtime holds removal for its actual owning teardown;
this mode never creates locators/settings or disposes Docker resources. Application/default paths still run
public down first, including when later source or publication qualification fails.

Exact registration/path/ref/OID and canonical ancestry, tracked/untracked/ignored cleanliness, actual consumers,
filesystem protections, installed Worktrunk capabilities and structured native postconditions still apply.
Complete effective pre/post-remove hooks must be absent in both contexts: even an application down hook is not
a runtime-free fixture hook. Only the
qualified linked checkout/ref is removed; its generated standalone primary and surrounding temporary material
need separate ownership/consumer qualification. Repeating a completed removal uses its original absolute path,
never a branch-based redirect. Preserve unknown/changed/active fixture data and failure evidence.

## On-demand human QA

[Human QA operations](HUMAN_QA.md) describes TASK-00556's `bin/qa up/list/down` convenience layer.
Independent Review and behavioral QA accepted the recorded candidate; publication and merge remain separate. Native `qa/task-NNNNN/FULL_OID` refs supply the
small QA-purpose annotation; existing locators cover interruption. It uses the same PHP installation,
Docker teardown and guarded remover. Exact QA ref/OID proof substitutes only for owned QA removal's fixture ancestry
proof, not Land delivery verification. Native non-force retained-ref policy, source guards and shared-resource
protection remain unchanged. Original task cleanup does not wait for future QA; each QA session needs explicit down.

## Direct qualification

Exercise the PHP lifecycle through `bin/runtime`, `bin/up` and `bin/down` on the exact disposable worktree.
Verify its project, resources and locator before and after teardown; check that held source and foreign consumers
stay in place. Record exact commands, postconditions and any incomplete effects. The removed legacy fixture
probe covered the retired implementation, not PHP human QA, `finish` or full-stack HTTPS. Its historical
results remain in [TASK-00543](../../planning/tasks/00543-TASK.md). Validate infrastructure directly, not with
product tests of wrappers, Docker or quality tools.
