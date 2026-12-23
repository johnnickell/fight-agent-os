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
   and the canonical project registration before starting a new Build. The only installation switch for
   an existing Build is the pre-allocation procedure below. Changes to workstation defaults are separate.

### Switch a saved Build before its first runtime

Use this only to keep an existing isolated Build on its original checkout when its `fight-project`
installation needs a correction. Ordinary `/skill:build TASK-NNNNN` keeps the saved selection, even
if your PATH changes. A runtime that has already been allocated, including one with all services
stopped, must stay on its original installation. Do not run a teardown to try to qualify for a switch.

1. In the original Pi terminal, wait for the workers and any publication or recovery effects to settle.
   Keep the original project registration, command, session file and `.runs` evidence. Note the original
   Pi working directory, exact session file and TASK. Exit that Pi process before reopening the file;
   do not copy the conversation into a different session. Keep other writers off that checkout while
   confirming the switch.
2. If that session predates this command, use a Harness and matching Build skill that include this procedure.
   For a reviewed checkout, you can prepare a separate profile and private launcher directory with:

   ```sh
   private_home=/absolute/private/fight-switch-home
   mkdir -p "$private_home"
   (cd /absolute/reviewed/fight-agent-os &&
     HOME="$private_home" PI_CODING_AGENT_DIR="$private_home/.pi/agent" ./bin/install-harness)
   ```

   Make the matching Build skill available in that profile from the same reviewed checkout. Do not replace a
   shared profile or launchers. Use the same supported Pi binary and open the exact saved file from Pi's
   original working directory. For example:

   ```sh
   cd /absolute/original/pi-working-directory
   PI_CODING_AGENT_DIR="$private_home/.pi/agent" /absolute/original/pi \
     --session /absolute/original/session.jsonl \
     --skill /absolute/reviewed/fight-agent-os/.pi/skills/build/SKILL.md
   ```

   Keep the original site/model settings available for normal work; the switch itself needs no model turn.
   Do not enter the Build skill before switching if you want to continue with the corrected command.
3. In that session, enter:

   ```text
   /fight-project-switch TASK-NNNNN "/absolute/corrected/fight-project-source"
   ```

   The directory must contain the corrected `bin/project` and this matching runbook. The original slug map
   remains selected unless you add a second absolute directory containing the replacement `var/projects.json`.
   Both maps must identify the same slug and canonical project root. The original ingress supplier stays put.
   Pi asks the lifecycle command to check the exact checkout's native allocation, recovery and Docker evidence
   read-only. Docker and the original ingress registry must be inspectable where applicable.
4. Check the displayed TASK, checkout, branch, HEAD, resolved executables, registration directories and pending
   files. Confirm only if they match the handoff. Pi rechecks after confirmation. The saved choice starts no worker,
   allocation or publication and leaves files, index, approvals, repairs and prior evidence intact. After Pi confirms
   it saved the switch, enter `/skill:build TASK-NNNNN` to continue, now or after reopening the same session.

If saving is interrupted, reopen the exact session with the updated Harness before continuing. A complete decision
selects the corrected command; an incomplete decision with no later entries depending on it keeps the prior selection.
If Pi cannot verify the saved history, reconcile that original session before retrying. Do not edit the history to
force a selection.

A Build can switch once. Repeating the same command after a recorded switch is a no-op. If the corrected installation
later goes missing, restore it at the recorded location before resuming. Do not fall back to PATH, the original
installation, a new Build, or a new worktree. If Pi refuses before recording a decision, follow its stated hold
and continue on the saved installation when the original work is safe to resume.

Projects supply Compose services and health checks, use external storage and networks for shared or persistent
worktree data, and declare enrolled endpoints in `etc/local-tooling.json`. Native Compose preserves user overrides.
The [domain registry](LOCAL_DOMAINS.md) and supplier must already support the routes: no DNS, enrollment, or trust
changes run implicitly. Libraries without Compose can use Git alone. Existing prepared Agent OS runtimes retain
[their application setup, private verification and recovery](RESOURCE_LIFECYCLE.md). The native wrappers, scoped
Worktrunk hook and Human QA keep their existing callers; [TASK-00822](../../planning/tasks/00822-TASK.md) owns Pi
adoption. Symfony illustrates the interface, not a migration claim.

See the [startup and retirement diagram and source trace](project-environments/README.md) for how the command
hands off to Git, Compose, the domain supplier and Worktrunk.
