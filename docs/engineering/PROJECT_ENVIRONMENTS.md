# Run a project TASK locally

Use `fight-project <slug> <action> <TASK-ID>` from any repository. In Agent OS, `./bin/project`
accepts the same arguments. Link the shared commands from a reviewed Agent OS checkout. Use a separate
command directory if you keep a legacy Pi installation for in-flight work.

```sh
fight_os=/absolute/reviewed/fight-agent-os
fight_bin="$HOME/.local/share/fight/bin"
mkdir -p "$fight_bin"
ln -s "$fight_os/bin/project" "$fight_bin/fight-project"
ln -s "$fight_os/bin/fight-local" "$fight_bin/fight-local"
ln -s "$fight_os/bin/fight-run-cleanup" "$fight_bin/fight-run-cleanup"
export PATH="$fight_bin:$PATH"
fight-project --help
fight-local --help
fight-run-cleanup --help
```

`fight-local` requires Node to select your [local domain supplier](LOCAL_DOMAINS.md#install-and-enroll).
`fight-run-cleanup` requires Python 3.11 or newer. See the [run cleanup guide](RUN_CLEANUP.md).
If a PHP-backed command
reports a missing host CLI, run `sh scripts/runtime-php --version` from the selected checkout.

In the Agent OS installation's ignored `var/projects.json`, list each canonical Git root once:

```json
{"project-symfony":"/absolute/project-symfony","example-library":"/absolute/example-library"}
```

Store only slugs and canonical roots. To select a separate installation, set `FIGHT_PROJECT_INSTALLATION`;
if it uses a separate existing domain supplier, set `FIGHT_INGRESS_SUPPLIER` to that supplier's path.

| Command | Result |
|---|---|
| `fight-project project-symfony worktree TASK-00040` | Create or reuse the assigned checkout; no Docker or ingress setup. |
| `fight-project project-symfony up TASK-00040` | Start services, wait for readiness, and report verified HTTPS URLs when enrolled. |
| `fight-project project-symfony status TASK-00040` | Read service status without allocating or starting anything. |
| `fight-project project-symfony logs TASK-00040` | Read recent service logs. Handle logs privately. |
| `fight-project project-symfony stop TASK-00040` | Stop services and withdraw live routes. Keep the checkout, binding, grants and volumes, but not memory-backed (`tmpfs`) contents. |
| `fight-project project-symfony down TASK-00040` | Withdraw live routes and remove disposable resources. With qualifying retirement evidence, retire the binding and its grants, then remove eligible source. |
| `fight-project project-symfony exec TASK-00040 api php --version` | Run a command in the selected running service, without a terminal. Pass input, output and exit status through unchanged. |
| `fight-project project-symfony output TASK-00040` | Report the selected host output directory as `runtime_output` in JSON. Do not create it. |

Report the checkout, Compose project, verified `urls` and `completed` steps from the final JSON line. On failure
include the native error or hold. Don't probe for another checkout, guess a hostname, or fall back to main.
Use explicit `--main` for main; its `down` keeps persistent data and source. Repeat interrupted work on the same
assignment, installation, supplier and Docker engine.

Run task `down` from outside its checkout. It shuts down the selected Compose project first. It withdraws
only that checkout’s routes, then uses Worktrunk to remove the clean published checkout, including ignored
files and dependencies, and its local branch. It removes the remaining task settings. It does not wait for
other projects or scan their mounts or processes. External storage, main and the remote branch stay intact.
The reviewed legacy down hook has already done its job; the command skips it after checking the effective
hooks. An unknown, changed or user hook still holds source removal.

For explicit published cleanup from the command line, supply the exact published OID, open or verified merged PR, and
an outcome file outside the checkout via `FIGHT_PROJECT_RETIRE_OID`, `FIGHT_PROJECT_RETIRE_PR` and
`FIGHT_PROJECT_RETIRE_OUTCOME`. An open draft qualifies only when cleanup is explicitly requested; creating
a draft for CI is not a cleanup request. For disposable QA, supply only the OID of its existing
`qa/task-nnnnn/FULL_OID` ref. QA uses non-force branch removal and retains unexpected ignored files.
Cancellation does not authorize removing unpublished source.

If a native operation fails, report that operation and repeat the same `down` with the same inputs. It skips
completed work and never republishes. If only the unchanged QA ref remains, repeat reports `already_absent`.

### Execute application checks

Project wrappers use `exec` and `output` with the selected project and TASK (or explicit `--main`). They
reuse the same Compose files and environment without starting services, running preparation, or moving
an allocation. Keep application commands in the project. For an older allocation, use a separately
qualified executable for **only** `exec` and `output` if it works against the unchanged selection; keep
using the saved executable for lifecycle and recovery. Never retry a lifecycle action with another executable.

### Remove only the disposable runtime

For an isolated Build with settled workers and no pending publication or retirement, its owner can run
`fight-project SLUG down TASK-NNNNN --runtime-only` with the **saved executable and registration**, from
outside the checkout. Set `FIGHT_PROJECT_ROOT`, `FIGHT_PROJECT_CHECKOUT` and `FIGHT_PROJECT_BRANCH` to the
original assignment and keep the saved ingress supplier. Do not supply retirement inputs. Main, QA and
prepared standalone runtimes do not use this option.

This runs the same scoped Docker teardown. It removes the selected services and live routes, disposable
storage and generated runtime output, but keeps the existing hostname binding, source, index, local ref,
and Build evidence. Wait for `unallocated` in the result before resuming. If blocked or interrupted, keep
this installation and repeat the same operation. If the saved release lacks `--runtime-only`, keep the
allocation on that release: plain `down` without eligible source evidence is not a substitute, even when
it reports `runtime_absent`.

## Use from Pi

For an existing adopted Build, Pi reads the canonical project's committed lifecycle declaration and carries
the binding through the original run and its workers. Use `fight_project` with the necessary action in a
bound worker. The tool invokes the
same installed command without assembling shell commands. Use the `urls` returned by `up` for browser work;
a missing URL is a hold for that browser scenario, not permission to construct one. Planning-only verification
uses [Planning](BUILD.md#run-the-local-verification-passes) without application setup, Docker or ingress.
Agent OS's [private verification](RESOURCE_LIFECYCLE.md#prepare-an-isolated-task-for-private-verification)
still owns its tool dependencies and local smoke fixture; those results do not establish shared routing.

For same-PR Sync, verify the original acceptance and use `fight_sync_checkout` before dispatch. Pi keeps
the original Build's lifecycle and verifies the live PR and branch before the command restores source.

Land records the verified delivery outcome in the original handoff outside source, then calls `down` once.
For bound QA, follow [the disposable fixture procedure](#prepare-and-retire-a-disposable-qa-fixture).

On explicit Build resume, use the original assignment and finish only the outstanding action. Do not probe
or use a second finish command. Keep evidence for unfinished work in the original handoff. Do not repeat a
verified publication.

A registered project without the declaration keeps its own repository commands. Pi holds managed lifecycle
until the project commits the declaration and has a working registered `fight-project` installation.
Removing the declaration affects fresh assignments only. Keep the installation and registration available to
in-flight runs. Never retry a failed command through another executor.

## Test ingress in a disposable fixture

Use this path for enrollment, registry migration, rendering or routing changes. Use ordinary private
verification for application checks and the existing bound QA procedure below for an established preview.
This fixture takes committed Git source only; it does not move or start the original Build checkout.

On macOS with OrbStack isolated machines and `jq`, select the absolute `bin/project` path in the reviewed
fixture tooling checkout (the candidate for this Build, or a separate verified installation for a saved
Build). Check its help before starting: both `--ingress-fixture` forms must be present. If not, stop; do not
fall back to the launcher on PATH. This selection is only for disposable fixtures; keep the original
lifecycle executor, PATH and installation defaults unchanged.

Pass the exact candidate supplier checkout to start a new Linux guest with its own Docker engine,
candidate renderer, loopback listeners, fixture-only `.fixture.example` resolver and CA. No workstation
paths, Docker socket, trust or ports are shared. The existing supplier reserves a fixed project and
network and its generator watches Docker events across the engine. No existing engine or context is a fallback.

```sh
fixture_project=/absolute/qualified-fight-agent-os/bin/project
fixture_help=$("$fixture_project" --help) &&
  printf '%s\n' "$fixture_help" | grep -F -- '--ingress-fixture new SUPPLIER-CHECKOUT' &&
  printf '%s\n' "$fixture_help" | grep -F -- '--ingress-fixture FIXTURE-ID' &&
  "$fixture_project" --ingress-fixture new "$candidate_supplier"
```

Record the returned machine ID in the existing Work or QA handoff, even if setup later fails. Attach a
consumer at its exact committed source; use an approved disposable project with a matching TASK record,
local tooling profile and declared HTTPS backend. `attach` enrolls a private zone and issues the leaf.
Use `--main` instead of a TASK to bind only the disposable copy's primary checkout. To test a peer, use
another slug and attach its own copy to the same fixture.

```sh
"$fixture_project" --ingress-fixture "$id" attach "$slug" "$consumer_checkout" "$task"
"$fixture_project" --ingress-fixture "$id" project "$slug" up "$task"
"$fixture_project" --ingress-fixture "$id" curl "$returned_url"
```

Run `project`, `local-domain` and `ingress` through the same launcher and ID. For domain plans use the
fixture root `/home/fight/SLUG` and the exact linked path returned by `attach`, not the original checkout. Use only the URLs returned by startup; resolve them inside the guest and verify TLS with the
fixture's CA. Run URL clients in the guest, not through workstation DNS or browser trust. `project stop`
withdraws the selected preview for a restart without shutting down a peer. The original assignment's
bound `fight_project` tool still owns lifecycle on the original assignment; never use it to substitute for
a fixture operation or supply publication/retirement inputs for the original source.

Retire on success or failed setup with `"$fixture_project" --ingress-fixture "$id" retire`. Native deletion of
that exact isolated guest retires all of its source copies, Docker resources, registry, DNS and CA, including
partial setup. Repeat the same command after interruption; only confirmed absence is a successful repeat.
If startup stopped before it printed the ID, recover the ID of the printed machine name with `orbctl info`,
then use that ID. Missing isolation, host tools or a working guest package source is a hold, not authority
to prepare a shared preview.

## Prepare and retire a disposable QA fixture

QA owns the fixture from setup to retirement. Skip setup if the scenario needs no runtime or matching
independent evidence already covers it. If setup is needed, use the authority already granted by the TASK and
operator. Record the reviewed commit, fixture path, saved project installation and supplier in the existing QA
report outside the checkout before setup. On resume, verify those identities and finish only the outstanding work.

1. **Register the reviewed source.** In the bound project, use its [worktree layout](LOCAL_TOOLING.md#worktree-layout-support)
   with the slot `qa-task-nnnnn-FULL_OID` and branch `qa/task-nnnnn/FULL_OID`. Use the actual lowercase
   TASK ID and the full reviewed commit ID. Reuse only the clean, exact registered fixture owned by this QA run.
   If no fixture is registered there, verify that the exact slot is vacant, unaliased and unregistered,
   and that any effective checkout hooks are safe for this scope. From outside the fixture:

   - If the ref is unused, create the branch and register the checkout:

     ```sh
     git -C "$root" worktree add -b "$qa_branch" "$qa_checkout" "$reviewed_oid"
     ```

   - If this QA run's verified retirement left the branch behind, use the existing QA report to confirm
     ownership and the original slot. Verify that `refs/heads/$qa_branch` still points to `reviewed_oid` and
     that no worktree has the branch registered. Attach it to its original slot:

     ```sh
     git -C "$root" worktree add "$qa_checkout" "$qa_branch"
     ```

   Here `root` is the bound canonical project root, `qa_branch` and `qa_checkout` are the branch and absolute
   path above, and `reviewed_oid` is the full reviewed commit. Confirm Git lists that exact path, branch and
   commit before use. Hold setup if the path or ref is foreign, ambiguous, occupied by another checkout or
   changed, or if Git refuses the operation. Do not reset or force anything, or alter reviewed files.
2. **Bind HTTPS only if needed and authorized.** Use [lookup](LOCAL_DOMAINS.md#look-up-one-existing-checkout-binding)
   on the saved supplier with `--project-root "$root" --worktree "$qa_checkout"`. Reuse a matching owned binding.
   For an unbound checkout in an already trusted enrollment, use the [domain plan and apply commands](LOCAL_DOMAINS.md#install-and-enroll)
   with `--project-root "$root" --worktree "$qa_checkout" --task "$task"` on the plan (where `task` is the
   uppercase TASK ID). Omit `--namespace` so the plan uses the existing enrollment. Verify the plan selects
   only that checkout in the expected namespace, then apply the exact returned plan path. Do not enroll a new
   namespace or change shared DNS, trust, certificates, gateway settings or peer services.
3. **Start and observe.** Use the project's existing fixture-local preparation if needed. For each
   `fight-project SLUG ACTION TASK-ID` call, set `FIGHT_PROJECT_CHECKOUT="$qa_checkout"` and
   `FIGHT_PROJECT_BRANCH="$qa_branch"` for that command only. Use the same selection for `up`, `status`,
   `logs`, `stop` and `down`. In Pi, use `fight_project` with `qaCheckout` set to the absolute fixture path instead.
   Open the exact `urls` returned by `up` in the browser and record the destinations and relevant result.
   Readiness is not a browser observation. Missing authority, supplier capability, trusted namespace or
   returned URL leaves the affected scenario INCOMPLETE. Name the smallest missing prerequisite and continue
   independent checks without substituting a shared environment or changing implementation.
4. **Retire on success or failure, including failed setup.** Preserve evidence outside the fixture. Keep
   generated files in the fixture's runtime output when supported. If setup or startup wrote disposable
   settings or dependencies into source, stop the fixture before removing only files verified as created
   for that fixture. Leave unknown or changed files in place. Run `down` from outside with the same selection.
   For the CLI, supply only `FIGHT_PROJECT_RETIRE_OID="$reviewed_oid"` as retirement evidence. In Pi,
   let the tool supply it. Verify retirement of the runtime, binding and checkout.
   If interrupted, check the recorded outcome and repeat `down` only for unfinished teardown with the original
   path and saved installation, even if source has already gone. Record completed steps and any held step in
   the existing QA report. Do not use another executor or bypass a cleanup hold.

## Cut over at a safe boundary

1. Leave running Pi hosts alone. Finish their Builds, including any pending Land or Sync actions, on the
   original installation. Keep its Pi binary, profile, harness package and skills, command, project map,
   saved sessions and `.runs` evidence available. Check the actual worker, Git ref and PR before repeating
   an interrupted effect.
2. If an old host exited, go to its original working directory and reopen the exact saved session using the
   original profile and binary:

   ```sh
   PI_CODING_AGENT_DIR=/absolute/original/pi-profile /absolute/original/pi --session /absolute/original/session.jsonl
   ```

   A session file does not select the package version. Verify the profile still loads the original package
   and skills before entering `/skill:build TASK-NNNNN` for that saved Build. If the original installation
   or operation outcome cannot be verified, hold the affected action; do not start a replacement Build.
3. For new assignments, start a fresh coding session in the target repository and follow
   [Start a TASK](../../skills/README.md). Use the [shared installation](#run-a-project-task-locally)
   and verify the canonical project registration before allocating a worktree.

### Select the installation for isolated Builds

The tooling owner can select a qualified installation once in `var/project-installations.json`, beside the
existing `var/projects.json` in the launcher’s registration directory. On resume, Pi reads that file from
**the saved** registration directory, not from PATH. For a pilot only:

```json
{
  "pilots": {
    "project-symfony": {"source": "/absolute/qualified/fight-agent-os"}
  }
}
```

`source` contains the executable `bin/project` and its matching runbook. To use a separate existing project
map, add `"registration": "/absolute/registration-directory"` to the same entry. Both maps must resolve the
same slug and canonical root. The ingress supplier does not move. An optional `"default": {"source": "…"}`
uses the same fields for isolated Builds without a pilot entry. With neither entry, nothing changes.
Keep the original launcher on PATH during a pilot, even if it predates `--registration`. The pilot uses the
candidate's native lookup; non-pilot projects without a managed default, main and standalone Work keep the
original launcher. A newer directory or changed PATH is not a resume decision.
Before enabling the candidate, check that it reports the same slug and root with each applicable map:

```sh
FIGHT_PROJECT_INSTALLATION=/absolute/registration-directory \
  /absolute/qualified/fight-agent-os/bin/project --registration /absolute/canonical/project
```

Wait for an existing Build’s workers to settle. In the exact owning session, enter `/skill:build TASK-NNNNN`
once. If Pi was closed, reopen its original session file from its original directory, using a matching harness
and Build skill. Do not change the package of a live host or copy the conversation. Older installed harnesses
keep their supported procedure until upgraded. Pi checks the saved assignment, settled work and lifecycle
state without allocating anything. When eligible it records the command and reason in the existing session
and continues the same Build with the same pending files, index, scope and repairs. No switch command or
confirmation is needed. The next worker receives that command and its matching runbook.

A current allocation (even with services stopped), incomplete operation or pending retirement stays on its
owning installation. Previous selections and completed runtime operations remain history, not a reason to keep
using an older installation. After verified [runtime-only teardown](#remove-only-the-disposable-runtime), ordinary
resume can select the latest qualified installation. An unchanged choice adds no history. Main and standalone
Work do not use the pilot selection. If allocation, registration or the saved installation cannot be verified,
restore the missing prerequisite and resume the same session. After an interrupted selection write, reopen the
exact session: complete decisions are retained, and uncertain history must be reconciled, not edited.

## Adopt the command in a project

Own the Compose files, services and health checks in the project. Use default Compose names for owned images,
volumes and networks. Declare shared storage and networks external. New isolated TASK volumes are disposable
on `down` for both delivery and QA. Main `down` keeps its volumes and source. Save any captured Mailpit
messages you need before `stop` unless the inbox stores them durably. Libraries without Compose can use Git alone.

### Supply selected inputs to Compose

Use the `environment` map in `etc/local-tooling.json` for Compose interpolation. Start names with
the upper-case `project` name (hyphens become underscores) and an underscore. Values can use:

| Placeholder | Exact selected value |
|---|---|
| `{project}` | Compose project name |
| `{checkout}` | Checkout directory |
| `{git_common}` | Git common directory; bind it read-only at the same absolute path if worktree Git commands need it |
| `{runtime_output}` | Checkout `var/` for main, or `output/` in the selected isolated runtime directory |
| `{primary_host}`, `{named_host:SLUG}` | Bare hostnames from the exact binding, or empty when not selected |
| `{named_host}` | Bare hostname of the first assigned app for existing single-app consumers |

`up` creates a declared output directory as the host user. Inspection does not create it. Declare bind mounts
in Compose with `create_host_path: false`, and use `FIGHT_AGENT_OS_DEFAULT_USER` for the host UID and GID
when a service writes checkout files. Keep secrets out of `environment`. Values override ambient variables
with the same names. If an input is missing, correct the selected project’s declaration and repeat the same action.

For shared HTTPS, declare `https_preview` with a backend `service`, private Compose `network` key and HTTP
`port`. Declare each [assigned app](LOCAL_DOMAINS.md#assign-a-named-app-in-the-zone-owners-checkout) in
`https_named_apps` with those fields and its `slug`. The old `https_named_app` object still works for one app;
use only one form. Each app has its own Compose service. Set `https_required: true` if startup needs an existing
binding. `up` refuses a mismatched declaration before preparation or Compose interpolation. An unbound optional
preview has no route. Gateways and relays stay in the same Compose allocation and use `-app-SLUG` to distinguish app routes.

For managed private tools, give each provided tool its own backend under `https_tools`. For example:

```json
{
  "https_tools": {
    "mailpit": {"service":"mailcatcher","network":"private","port":8025},
    "horizon": {"service":"queue-dashboard","network":"private","port":8080}
  }
}
```

These are project-owned HTTP endpoints. Declare the target port with Compose `expose`, not `ports`. Serve
Mailpit at the inbox origin (including `/readyz` and WebSocket refresh), and let the dashboard's root open
or redirect to its dashboard on the same origin. The tool grants are separate from the app assignments:
[Mailpit](LOCAL_DOMAINS.md#opt-in-to-a-mailpit-inbox) uses `--mailpit on`; Horizon uses
[`--tool horizon --tool-state on`](LOCAL_DOMAINS.md#opt-in-to-a-named-https-tool). With an existing grant,
`fight-project SLUG up --main` or `fight-project SLUG up TASK-NNNNN` activates the matching tool automatically
and returns its verified URL. A declaration without a current grant does not expose a tool. `stop` withdraws
routes without changing grants. A subsequent `up` restores only the declared, still-granted tools.
Use the [matching ingress supplier and front door](LOCAL_INGRESS.md#named-browser-tools). The command does not
configure DNS or trust, grant access, or publish a tool port.

`status` and `logs` use the selected Compose project without resolving HTTPS bindings or running application
preparation. Use `${VARIABLE:-}` for hostname inputs so Compose can read the model without a binding, and
require the hostname at application startup if needed. Don't set those variables in `.env`.

Use the existing [domain registry](LOCAL_DOMAINS.md); this command never enrolls a domain or changes DNS or trust.
An isolated allocation retains its selected binding for restart. `stop` and `down` can shut down an allocation
that was started unbound, even if startup now requires HTTPS. They still check the original allocation and
honor the existing route and source retirement checks. Separate repositories in the same zone retain separate
Compose projects and lifecycles.

### Recognize HTTPS behind a preview relay

Set `"relay_identity": true` on `https_preview` or on individual entries in `https_named_apps`.
The single-app `https_named_app` declaration uses the same flag and slug-based path as a list entry.
Only enrolled app routes started by managed `fight-project up` write a record. The flag defaults to false;
private tools and standalone legacy preview commands do not write records. For example, a primary `web`
service on the `private` network could declare:

```json
{"https_preview":{"service":"web","network":"private","port":8080,"relay_identity":true}}
```

Pass `{runtime_output}` through the project’s `environment` map and mount only that route’s directory in
its backend. For example, with `EXAMPLE_RUNTIME_OUTPUT` mapped to `{runtime_output}`:

```yaml
volumes:
  - type: bind
    source: ${EXAMPLE_RUNTIME_OUTPUT}/preview-identity/primary
    target: /run/preview-identity
    read_only: true
    bind:
      create_host_path: false
```

Under the selected `{runtime_output}`, the primary record is `preview-identity/primary/relay.json`.
For an assigned app with slug `admin`, it is `preview-identity/app-admin/relay.json`; use the declared slug,
not the list position, service name or hostname. Mount only that app's directory, not the file, so
replacements and removals are visible without restarting the backend. Do not expose it through the web
server. `up` creates opted-in directories before Compose starts. Initial backend health and readiness
checks must work without the file: the relay does not exist yet. An unbound optional preview never gets a record.

The directory contains `relay.json` when the selected relay is ready for requests. It contains only the
bound hostname, the relay’s IPv4 address on the backend’s private Compose bridge, and the Docker DNS name
unique to that relay container. Illustrative values:

```json
{"host":"example.localhost","relay_ip":"192.0.2.23","relay_dns":"4da207be8b39"}
```

In the backend, read and validate the file for each request before deciding its scheme. Treat the request as
coming from HTTPS only if its host matches `host`, its immediate socket peer matches `relay_ip`, and a current
Docker DNS lookup of `relay_dns` on that bridge returns only that same address. Use an exact DNS name without
search suffixes; do not use forwarded peer or scheme headers as evidence. A missing, unreadable, malformed,
mismatched or unresolvable record establishes no HTTPS, nor does direct HTTP from another peer. Do not cache
the record or DNS result across requests. This interface needs no Docker socket, credentials or other runtime
settings in the backend.

Managed `up` clears old records for the whole selected checkout, including apps no longer declared, before
starting the backends. It writes a fresh record before starting each opted-in route's gateway. A failed
activation or live check removes that route's new record. A selected sibling that has not restarted yet may
still answer at its old URL with no record. Each recreated relay gets a new DNS name even if its hostname or
IP stays the same. Managed `stop` and `down` remove all records for the selected checkout before stopping
services. If a relay disappears outside the managed commands, a file can remain on disk; it is not evidence
without the live peer and DNS checks. Other checkouts' routes and records are untouched.

For Yii TASK-00048, use the primary declaration, mount and illustrative record above. Pin the verified Agent
OS revision that contains this contract: use that revision's absolute `bin/project` and set
`FIGHT_INGRESS_SUPPLIER` to the same physical checkout containing the matching supplier and renderer.
For a fresh qualification, use that revision for both inputs to the
[disposable ingress fixture](#test-ingress-in-a-disposable-fixture). A command found on PATH or an older
single-app fixture pass does not qualify the combined revision. Do not switch an in-flight Build's executor.

### Prepare the application and check readiness

Prefer Compose health checks and dependency ordering. Add only the commands the project still needs to
`etc/local-tooling.json`:

- `startup`: optional argument list run in the checkout before the supplier reads the Compose model. Prepare
  generated files or check prerequisites here; do not start containers. Slim can keep its existing actionable
  `vendor/autoload.php` check.
- `readiness`: optional argument list run after Compose `up --wait`, before shared ingress. Check or initialize
  the running backend here. An error leaves the selected runtime available for inspection and retry.

Both commands inherit the selected environment and receive the selected Compose command prefix as trailing
arguments. Compose reads the checkout's optional `.env` on each invocation. If `startup` creates it, the
hook's next `"$@" config` sees it on the first run. Keep the selected Compose file list unchanged during
preparation. In `readiness`, `"$@" exec -T …` uses the running services. Do not allocate another runtime. Use one-shot Compose services and `service_completed_successfully` when an
install or migration must finish before a dependent service starts. Verify the backend in `readiness`, not the
not-yet-activated shared HTTPS URL. The command verifies and returns that URL afterward.

Keep disposable generated files in the owned runtime output. Managed QA retains unexpected ignored source
files. The separate [private Human QA procedure](RESOURCE_LIFECYCLE.md) owns its dependency retirement.
Use the original tools for existing prepared Agent OS runtimes, legacy allocations and historical database recovery.

See the [startup and retirement diagram and source trace](project-environments/README.md) for how the command
hands off to Git, Compose, the domain supplier and Worktrunk.
