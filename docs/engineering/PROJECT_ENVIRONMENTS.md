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

Report the checkout, Compose project, verified `urls` and `completed` steps from the final JSON line. On failure
include the native error or hold. Don't probe for another checkout, guess a hostname, or fall back to main.
Use explicit `--main` for main; its `down` keeps persistent data and source. Repeat interrupted work on the same
assignment, installation, supplier and Docker engine.

Run task `down` from outside its checkout. A program calling the command without Pi supplies the delivered
full OID, exact ready or merged PR and surviving outcome via `FIGHT_PROJECT_RETIRE_OID`,
`FIGHT_PROJECT_RETIRE_PR` and `FIGHT_PROJECT_RETIRE_OUTCOME`. For disposable QA it supplies only the OID of the
existing `qa/task-nnnnn/FULL_OID` ref. A source hold can leave services safely down. Keep the original evidence
and repeat `down` when the hold clears; don't bypass it. If only the unchanged QA ref remains, the same `down`
reports `already_absent` and keeps the ref intact. Managed removal checks the effective Worktrunk hooks but
does not rerun the known legacy `bin/down` hook after verifying that the runtime is absent. An unknown,
changed or user hook still holds source removal.

## Use from Pi

Registration is discovery only. To adopt for new Pi assignments, commit `"project_lifecycle": "fight-project"`
in the canonical project's `etc/local-tooling.json` alongside its `project` name. Pi reads the committed
profile, not pending edits, and requires a corresponding slug and installed command. For an adopted Build,
Pi selects source only and carries the binding through the original run and its workers. Use `fight_project` with the necessary action in a bound worker. The tool invokes the
same installed command without assembling shell commands. Use the `urls` returned by `up` for browser work;
a missing URL is a hold for that browser scenario, not permission to construct one. Planning-only verification
uses [Planning](BUILD.md#run-the-local-verification-passes) without application setup, Docker or ingress.
Agent OS's [private verification](RESOURCE_LIFECYCLE.md#prepare-an-isolated-task-for-private-verification)
still owns its tool dependencies and local smoke fixture; those results do not establish shared routing.

For same-PR Sync, verify the original acceptance and use `fight_sync_checkout` before dispatch. Pi keeps
the original Build's lifecycle and verifies the live PR and branch before the command restores source.

Land records the verified delivery outcome in the original handoff outside source, then calls `down` once.
For a bound disposable QA checkout, QA calls `down` with its exact existing `qaCheckout`. Pi supplies any
retirement inputs; do not set them by hand. Report the command result and any held step. On explicit Build
resume, use the original assignment and finish only the outstanding action. Do not probe or use a second finish
command. Keep evidence for unfinished work in the original handoff. Do not repeat a verified publication.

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
   and the canonical project registration before starting a new Build. Do not point the new harness at an
   older session to recover it or migrate any receipt. Changes to workstation defaults are a separate choice.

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
assigned `slug`. Set `https_required: true` if Compose needs an existing binding; the command refuses missing
or mismatched bindings before preparation or Compose interpolation. An unbound optional preview has no route.
Use `${VARIABLE:-}` for an optional hostname in Compose and don't set that variable in `.env`.
Use the existing [domain registry](LOCAL_DOMAINS.md); this command never enrolls a domain or changes DNS or trust.
An isolated allocation retains its selected binding for restart. Separate repositories in the same zone retain
separate Compose projects and lifecycles.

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

Keep disposable generated files in the owned runtime output. QA source removal can retire checkout-local
`vendor`, `client/node_modules` and the two supported Pi dependency roots using the existing safeguards.
Other ignored files still hold QA source removal. Use the original tools for existing prepared Agent OS
[runtimes](RESOURCE_LIFECYCLE.md), legacy allocations and historical database recovery.

See the [startup and retirement diagram and source trace](project-environments/README.md) for how the command
hands off to Git, Compose, the domain supplier and Worktrunk.
