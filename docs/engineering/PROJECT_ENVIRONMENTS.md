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
completed work and never republishes. A checkout that had no route needs no retirement proof, even if the
parent project is enrolled. If only the unchanged QA ref remains, repeat reports `already_absent`.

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

A saved selection, allocated runtime (even with services stopped), or pending delivery and cleanup stays on
its original installation. Main and standalone Work do not use the pilot selection. If the allocation cannot
be verified or a required registration or installation is missing, Pi leaves the selection and edits untouched.
Restore the named installation or reconcile the exact attempt and runtime, then resume the same session. Do not
tear down to qualify for a new choice. After interrupted decision recording, reopen the exact session: complete
decisions are retained, and uncertain history must be reconciled, not edited.

Projects supply Compose services and health checks, use external storage and networks for shared or persistent
worktree data, and declare enrolled endpoints in `etc/local-tooling.json`. Native Compose preserves user overrides.
The [domain registry](LOCAL_DOMAINS.md) and supplier must already support the routes: no DNS, enrollment, or trust
changes run implicitly. Libraries without Compose can use Git alone. Existing prepared Agent OS runtimes retain
[their application setup, private verification and recovery](RESOURCE_LIFECYCLE.md). The native wrappers, scoped
Worktrunk hook and Human QA keep their existing callers; [TASK-00822](../../planning/tasks/00822-TASK.md) owns Pi
adoption. Symfony illustrates the interface, not a migration claim.

See the [startup and retirement diagram and source trace](project-environments/README.md) for how the command
hands off to Git, Compose, the domain supplier and Worktrunk.
