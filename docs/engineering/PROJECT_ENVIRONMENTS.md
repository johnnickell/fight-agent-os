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
reports `already_absent` and keeps the ref intact.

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

Adopt at a [safe boundary](../../harness/pi/WORKFLOW.md#safe-boundary-adoption). Projects awaiting adoption
retain their [target setup and legacy cleanup route](LANDING.md#automatic-cleanup-continuation), even when registered.
To roll back for new assignments, remove the declaration. Keep the installation and registration available to
existing runs until they finish on their original path. Never retry a failed selected command through the legacy
path. Do not rewrite run history or move a registered checkout.

Projects supply Compose services and health checks, use external storage and networks for shared or persistent
worktree data, and declare enrolled endpoints in `etc/local-tooling.json`. Native Compose preserves user overrides.
The [domain registry](LOCAL_DOMAINS.md) and supplier must already support the routes: no DNS, enrollment, or trust
changes run implicitly. Libraries without Compose can use Git alone. Existing prepared Agent OS runtimes retain
[their application setup, private verification and recovery](RESOURCE_LIFECYCLE.md). The native wrappers, scoped
Worktrunk hook and Human QA keep their existing callers; [TASK-00822](../../planning/tasks/00822-TASK.md) owns Pi
adoption. Symfony illustrates the interface, not a migration claim.

See the [startup and retirement diagram and source trace](project-environments/README.md) for how the command
hands off to Git, Compose, the domain supplier and Worktrunk.
