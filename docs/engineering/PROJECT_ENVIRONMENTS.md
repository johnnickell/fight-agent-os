# Run a project TASK locally

Use `fight-project <slug> <action> <TASK-ID>` from any repository. In Agent OS, `./bin/project`
accepts the same arguments. Install once, separately from Pi:

```sh
mkdir -p "$HOME/.local/bin"
ln -s /absolute/fight-agent-os/bin/project "$HOME/.local/bin/fight-project"
fight-project --help
```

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
| `fight-project project-symfony stop TASK-00040` | Withdraw live routes; keep the data, binding and checkout for restart. |
| `fight-project project-symfony down TASK-00040` | Withdraw live routes, remove disposable resources and retire the binding and eligible source. |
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

For explicit published cleanup outside Pi, supply the exact published OID, open or verified merged PR, and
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

Registration is discovery only. To adopt for new Pi assignments, commit `"project_lifecycle": "fight-project"`
in the canonical project's `etc/local-tooling.json` alongside its `project` name. Pi reads the committed
profile, not pending edits, and uses the installed command to resolve the canonical root to its slug. For an
adopted Build, Pi selects source only and carries the binding through the original run and its workers. Use `fight_project` with the necessary action in a bound worker. The tool invokes the
same installed command without assembling shell commands. Use the `urls` returned by `up` for browser work;
a missing URL is a hold for that browser scenario, not permission to construct one. Planning-only verification
uses [Planning](BUILD.md#run-the-local-verification-passes) without application setup, Docker or ingress.
Agent OS's [private verification](RESOURCE_LIFECYCLE.md#prepare-an-isolated-task-for-private-verification)
still owns its tool dependencies and local smoke fixture; those results do not establish shared routing.

For same-PR Sync, verify the original acceptance and use `fight_sync_checkout` before dispatch. Pi keeps
the original Build's lifecycle and verifies the live PR and branch before the command restores source.

Land records the verified delivery outcome in the original handoff outside source, then calls `down` once.
Bound QA passes the absolute `qaCheckout` for `up`, `status`, `logs`, `stop` and `down` on its disposable
registered `qa/task-nnnnn/FULL_OID` checkout at the reviewed commit. Supply that path for every fixture call;
without it, ordinary inspection still selects the original assignment. Pi checks the registered source and
supplies retirement inputs for `down`; do not set them by hand. Repeat interrupted teardown on the same
checkout and saved installation. Report the command result and any held step.

On explicit Build resume, use the original assignment and finish only the outstanding action. Do not probe
or use a second finish command. Keep evidence for unfinished work in the original handoff. Do not repeat a
verified publication.

A registered project without the declaration keeps its own repository commands. Pi holds managed lifecycle
until the project commits the declaration and has a working registered `fight-project` installation.
Removing the declaration affects fresh assignments only. Keep the installation and registration available to
in-flight runs. Never retry a failed command through another executor.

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
3. For fresh assignments, install the matching new harness and shared skills together in a separate Pi
   profile. Put its installed `fight-project` on that profile's PATH and verify `fight-project --help`
   and the canonical project registration before starting a new Build. Workstation defaults and consumer
   upgrades are separate decisions.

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
on `down` for both delivery and QA. Main `down` keeps its volumes and source. `stop` retains the environment,
but tmpfs contents need not survive. Libraries without Compose can use Git alone.

### Supply selected inputs to Compose

Use the `environment` map in `etc/local-tooling.json` for Compose interpolation. Start names with
the upper-case `project` name (hyphens become underscores) and an underscore. Values can use:

| Placeholder | Exact selected value |
|---|---|
| `{project}` | Compose project name |
| `{checkout}` | Checkout directory |
| `{git_common}` | Git common directory; bind it read-only at the same absolute path if worktree Git commands need it |
| `{runtime_output}` | Checkout `var/` for main, or `output/` in the selected isolated runtime directory |
| `{primary_host}`, `{named_host}` | Bare hostnames from the exact binding, or unset when the route is not selected |

`up` creates a declared output directory as the host user. Inspection does not create it. Declare bind mounts
in Compose with `create_host_path: false`, and use `FIGHT_AGENT_OS_DEFAULT_USER` for the host UID and GID
when a service writes checkout files. Keep secrets out of `environment`. Values override ambient variables
with the same names. If an input is missing, correct the selected project’s declaration and repeat the same action.

For shared HTTPS, declare `https_preview` with a backend `service`, private Compose `network` key and HTTP
`port`. For a second service in the same checkout, also declare `https_named_app` with those fields and its
assigned `slug`. Set `https_required: true` if startup needs an existing binding. `up` refuses missing
or mismatched bindings before preparation or Compose interpolation. An unbound optional preview has no route.
`status` and `logs` use the selected Compose project without resolving HTTPS bindings or running application
preparation. Use `${VARIABLE:-}` for hostname inputs so Compose can read the model without a binding, and
require the hostname at application startup if needed. Don't set those variables in `.env`.

Use the existing [domain registry](LOCAL_DOMAINS.md); this command never enrolls a domain or changes DNS or trust.
An isolated allocation retains its selected binding for restart. `stop` and `down` can shut down an allocation
that was started unbound, even if startup now requires HTTPS. They still check the original allocation and
honor the existing route and source retirement checks. Separate repositories in the same zone retain separate
Compose projects and lifecycles.

### Recognize HTTPS behind a preview relay

Set `"relay_identity": true` inside `https_preview`, `https_named_app`, or both. This optional flag applies
only to enrolled previews started by managed `fight-project up`, not to legacy preview commands. Each
route opts in separately. For example, a primary `web` service on the `private` network could declare:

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

Use `preview-identity/named` for the named backend. Mount the directory, not the file, so replacements and
removals are visible without restarting the backend. Do not expose the directory through the web server.
`up` creates an opted-in directory before Compose starts. Initial backend health and readiness checks must
work without the file: the relay does not exist yet. An unbound optional preview never gets a record.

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

Managed `up` clears previous records before startup, then writes a fresh record before activating that route's
HTTPS gateway. A failed route activation or live HTTPS check removes that route’s new record. Each recreate has
a new DNS name even if the hostname or IP stays the same. Managed `stop` and `down` remove the records before
stopping services. If a relay disappears outside the managed commands, a record can remain on disk; it is
not evidence without the live peer and DNS checks. Other checkouts’ routes and records are untouched.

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
