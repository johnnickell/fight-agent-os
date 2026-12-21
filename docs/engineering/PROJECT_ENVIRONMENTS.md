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

Run task `down` from outside its checkout. Pass the delivered full OID, exact ready or merged PR and surviving
outcome file as `FIGHT_PROJECT_RETIRE_OID`, `FIGHT_PROJECT_RETIRE_PR` and `FIGHT_PROJECT_RETIRE_OUTCOME`.
For disposable QA, pass only the OID of the existing `qa/task-nnnnn/FULL_OID` ref. A source hold can leave
services safely down. Keep the original evidence and repeat `down` when the hold clears; don't bypass it.
If only the unchanged QA ref remains, the same `down` reports `already_absent` after native checks. It leaves
that ref intact and reports no checkout or Compose project because it did not select a replacement.

Projects supply Compose services and health checks, use external storage and networks for shared or persistent
worktree data, and declare enrolled endpoints in `etc/local-tooling.json`. Native Compose preserves user overrides.
The [domain registry](LOCAL_DOMAINS.md) and supplier must already support the routes: no DNS, enrollment, or trust
changes run implicitly. Libraries without Compose can use Git alone. Existing prepared Agent OS runtimes retain
[their application setup, private verification and recovery](RESOURCE_LIFECYCLE.md). The native wrappers, scoped
Worktrunk hook and Human QA keep their existing callers; [TASK-00822](../../planning/tasks/00822-TASK.md) owns Pi
adoption. Symfony illustrates the interface, not a migration claim.

See the [startup and retirement diagram and source trace](project-environments/README.md) for how the command
hands off to Git, Compose, the domain supplier and Worktrunk.
