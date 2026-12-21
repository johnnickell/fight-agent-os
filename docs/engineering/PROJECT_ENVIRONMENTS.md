# Run a project TASK locally

Use `fight-project <slug> <action> <TASK-ID>` wherever you are working. In Agent OS, `./bin/project`
accepts the same arguments. Use this command only for the project and TASK you are authorized to run.

## Install once

Put an absolute symlink to the maintained Agent OS checkout on your PATH. This is separate from the Pi
harness installer and needs neither Pi nor a running Agent OS app:

```sh
mkdir -p "$HOME/.local/bin"
ln -s /absolute/fight-agent-os/bin/project "$HOME/.local/bin/fight-project"
fight-project --help
```

In that installation's ignored `var/projects.json`, map each slug to its canonical Git checkout once:

```json
{"project-symfony":"/absolute/project-symfony","example-library":"/absolute/example-library"}
```

Do not put worktrees, hostnames, credentials or Docker resources in the map. For an explicit separate
installation, set `FIGHT_PROJECT_INSTALLATION` to its absolute path. The installation's domain registry
is used by default; `FIGHT_INGRESS_SUPPLIER` can select the original supplier when it is separate.
Neither the map nor an argument changes local DNS, certificates, trust or enrollment.

## Run one command per action

| Command | Result |
|---|---|
| `fight-project project-symfony worktree TASK-00040` | Create or reuse the assigned checkout; no Docker or ingress. |
| `fight-project project-symfony up TASK-00040` | Start the selected Compose services, wait for their readiness and return verified HTTPS URLs when enrolled. |
| `fight-project project-symfony status TASK-00040` | Read service status without allocating or starting anything. |
| `fight-project project-symfony logs TASK-00040` | Read the last 100 lines per service. Handle logs privately. |
| `fight-project project-symfony stop TASK-00040` | Stop services and withdraw live routes. Keep the data and binding for another `up`. |
| `fight-project project-symfony down TASK-00040` | Retire disposable runtime resources and, with the original evidence, retire its binding and remove eligible local source and ref. |

Report the checkout, Compose project, verified `urls`, and completed effects from the final JSON line. If a
step fails, report that line and the native error. Do not guess a hostname, search for another checkout or
fall back to main. Use explicit `--main` for main; its `down` retains persistent data and source. Repeat
an interrupted command on the same project, TASK, installation, supplier and Docker engine. `stop` is the operation to
use when you'll want to restart; don't reopen an unsettled retirement with `up`.

Run `down` from outside the selected worktree. Pass the delivered full OID, exact ready or merged PR, and
absolute surviving outcome path as `FIGHT_PROJECT_RETIRE_OID`, `FIGHT_PROJECT_RETIRE_PR`, and
`FIGHT_PROJECT_RETIRE_OUTCOME` on that invocation. For explicitly owned disposable QA work, use only
`FIGHT_PROJECT_RETIRE_OID` with the existing `qa/task-nnnnn/FULL_OID` ref. The command checks the evidence;
it never publishes. A source hold can leave the runtime safely down. Preserve the reported source and retry
with the original evidence after the hold clears. Do not use another cleanup command to bypass a hold.

## What the project owns

The project supplies its Compose services, health checks and setup, and uses external networks and volumes
for shared or persistent task data. Its user Compose override stays intact. Agent OS uses its existing
[application preparation and runtime](RESOURCE_LIFECYCLE.md#build-and-browse-an-isolated-agent-os-checkout),
including private verification. Generic projects use native Compose; a library without a Compose file can
use Git alone. For enrolled HTTPS, the project declares `https_preview` and any `https_named_app` in
`etc/local-tooling.json`. The existing [domain registry](LOCAL_DOMAINS.md) and supplier must already support
those exact routes. No project is enrolled or upgraded by startup. An existing checkout on an incompatible
Compose identity stays with its original tools. Symfony is an example of the interface, not a migration claim.

Existing `bin/runtime`, `bin/up`, `bin/down`, `bin/qa` and ingress commands still serve native application
preparation, private checks, scoped hooks, Human QA, and existing build and delivery callers. Pi role adoption
is tracked separately in [TASK-00822](../../planning/tasks/00822-TASK.md).
