# Fight terminal for Pi

The package supplies the Fight welcome/compact header, session-local workflow binding, grouped usage footer,
and a bundled upstream SDK-agent engine with live conversations in Pi. It is not the
managed Runner or an execution sandbox. Use native Pi file and shell tools; no evaluator enrollment, credentials,
screening prompts or provider preflight is required.

Explicit [`/skill:sync TASK-NNNNN`](../../.pi/skills/sync/SKILL.md) selects accepted-work coordination with
`skill: sync` / `effect: coordination`, binding fresh Engineer and Land sessions through `fight_build_stage`.
Sync requires current independent acceptance and an existing open PR. The [all-role SDK default](SUBAGENTS.md#all-role-build-default) is the sole fresh Build execution route,
without a selector flag. Build uses the requested TASK, verified checkout and supported engine capabilities, not the saved workflow selection;
missing prerequisites hold rather than selecting process fallback. This source cutover does not migrate active
hosts or predeclare final independent acceptance/actual delivery. Skill discovery
does not update a separately installed Harness; adopt reviewed source explicitly at a safe boundary.

[Workflow and Jev retirement](WORKFLOW.md) describes surviving consumers, retained state and safe-boundary
adoption. The installed [workflow rule](WORKFLOW_RULE.md) applies in every participating project; targets need
no copy. Inspect `/fight-workflow` or `fight_workflow_status` for skill/effect/subject/checkout, not file permission.
The independent [deterministic tool policy](TOOL_POLICY.md) is activated only by explicit operator selection.
It restricts its documented shell routes, not native file access or SDK OS calls.

Native automatic/manual compaction and exact-session resume use Pi's session history, not Jev or a parallel
checkpoint store. Follow [verified continuation](COMPACTION.md) to retain required facts and revalidate current
operation prerequisites; missing evidence and uncertain effects pause only the work that depends on them.
To change when Pi checks for automatic compaction, see the [fixed reserve opt-in](COMPACTION.md#opt-in-to-a-fixed-260000-token-reserve).
The runbook records tested capabilities, separate measurements and unqualified paths, not guaranteed recall.

## Prerequisites

Install only what the selected path needs. Nothing here installs tools or changes global settings automatically.

| Path | Prerequisites |
|---|---|
| Native Pi + Fight | Supported installed Pi APIs and its required Node runtime; qualify capabilities, never an exact Pi version |
| Workflow worktree/ref removal | [Worktrunk](https://worktrunk.dev/) and the target's [resource lifecycle](../../docs/engineering/RESOURCE_LIFECYCLE.md) |
| Application checks/logs | Docker Compose and the target's prepared stack; logs inspect existing verified sources, never provision them |
| Compact shell output | Optional RTK on PATH with a working `rtk rewrite` command |
| Sync stages | The same bundled SDK engine as Build, with Git and authenticated GitHub CLI for exact PR checks. |

## RTK and graph navigation

The packaged RTK extension uses Pi's native `tool_call` hook and the installed RTK rewrite registry.
Supported bash commands are rewritten automatically; unsupported commands, native file tools and repository
wrappers retain their execution paths. No separate RTK Pi hook is needed alongside this package. Missing or
failing RTK warns once and leaves commands native. Rewrites that turn shell assignments into RTK commands
are rejected: the original script runs unchanged and RTK remains available for subsequent commands.
`rtk proxy COMMAND` requests raw output; use `rtk proxy bash -c 'script'` when a script must execute unchanged.
Keep RTK enabled by default. `RTK_DISABLED=1 pi` is an operator-requested session opt-out, not an agent recovery
step. Explicit `--fight-tool-policy` selection disables the optimizer so approved script arguments remain
exact. RTK changes output presentation, not permissions.
Use `rtk gain` to inspect actual recorded savings. No RTK installation, filter trust or global settings change
runs automatically. The integration follows the [upstream Pi hook](https://github.com/rtk-ai/rtk/tree/develop/hooks/pi)
and is qualified against installed capabilities rather than a pinned Pi version.

The installed workflow guidance directs agents to query existing Graphify graphs before broad source discovery,
verify findings against current files and notify you when relevant graph coverage is stale. The notice includes
the actual project's refresh command. Structural `graphify update` does not refresh document semantics;
semantic maintenance stays an explicit scoped Graphify skill operation. No graph rebuilding or hooks run on startup.

## Install

From the reviewed repository root, run `./bin/install-harness` and then
`./bin/install-harness --check`. This [personal installation](#managed-personal-installation)
lets other Pi sessions finish on their original Harness while new processes load the selected copy.
Follow the [bundled-agent profile and standalone-companion migration](SUBAGENTS.md#select-the-supported-profile)
before launching. Never load two engines.

For development from a mutable checkout, use a separate Pi profile with no installed Fight package.
Run `npm --prefix harness/pi ci --ignore-scripts --legacy-peer-deps --no-audit --no-fund`, then
`pi install ./harness/pi`. For repository-only use, choose `pi install --local ./harness/pi` instead.
A local install loads this directory without copying it; removing/moving the checkout requires explicit removal
of the stale declaration and selection of the new reviewed path. Running sessions remain unchanged. Installation
does not select a model/workflow, alter credentials/trust, install skills or authorize publication. Normal Pi
package/project trust still applies. The package is private; no npm publication is needed.

The Harness routes loaded audit and retrospective skills to inspection. Use `/skill:audit-code` for source
conformance and `/skill:audit-runs` to explain execution from [authorized run evidence](RUN_INVENTORY.md).
Use `/skill:retro` to check whether work solved a problem, or revisit a TASK, release or date range.
Use [`/skill:audit-simplify`](https://github.com/johnnickell/fight-agent-os/blob/develop/.pi/skills/audit-simplify/SKILL.md) for read-only cleanup suggestions.
These skills do not change records or start a writer. An old `simplify` inspection resumes as inspection.
A new [`/skill:simplify`](https://github.com/johnnickell/fight-agent-os/blob/develop/.pi/skills/simplify/SKILL.md) request cleans up a completed change through
Build, either updating the same open PR or delivering a linked follow-up after a merge. The old `audit`
route has no alias.

Remove only the intended declaration with `pi remove /absolute/path/to/harness/pi`. Preserve sessions, transcripts,
account settings, shared OpenRouter configuration and all historical evaluator receipts/accounting liabilities.
No evaluator-state migration or deletion runs on startup, reload, installation or removal.

## Follow a subagent in Pi

Start `pi` in the checkout you want, using Pi's normal options to start or resume a session. No terminal
or multiplexer integration is required. When the subagent list is visible, press ↓ at an empty prompt
to focus it. Use the arrows to select a child and Enter to open its live conversation. Esc returns
to the list; press Esc again to return to the prompt. A viewer that's already open stays on its child
through completion. This works for Build and Sync workers as well as ordinary subagents. Opening or closing
the viewer does not send a command, interrupt a worker or change Review/QA evidence.

## Save matching Pi and agnoster themes

Use Python 3.10+ and zsh with Oh My Zsh's agnoster theme. The palette files use agnoster's existing
`AGNOSTER_*` settings; use a truecolor terminal and a Powerline-compatible font. No terminal app API or
third-party Python dependency is needed.

From the repository root, use the same `PI_CODING_AGENT_DIR` as Pi. Copy the theme files to your personal
theme directory so Pi can find them even when it starts outside this checkout. Do not overwrite a
customized copy; inspect it before replacing it. If Pi loads the same palettes from the package,
[filter out the package's theme copies](https://pi.dev/docs/latest/packages#select-package-resources) to avoid duplicate names.

```sh
agent="${PI_CODING_AGENT_DIR:-$HOME/.pi/agent}"
mkdir -p "$agent/themes" "$HOME/.local/bin" "${XDG_CONFIG_HOME:-$HOME/.config}/fight-theme"
cp -n harness/pi/themes/fight-*.json "$agent/themes/"
ln -s "$PWD/harness/pi/bin/fight-theme" "$HOME/.local/bin/fight-theme"
```

Put `~/.local/bin` on `PATH`. If you already have a `fight-theme` wrapper, point it at the reviewed
`harness/pi/bin/fight-theme`; no virtual environment is needed. In `.zshrc`, after Oh My Zsh loads
agnoster, add the hook using an absolute path:

```zsh
source '/absolute/checkout/harness/pi/agnoster/fight-theme.zsh'
```

Open a new interactive zsh and run `fight-theme tokyo-night-day` (or another palette below). The command
updates only the `theme` field in Pi's user `settings.json` and the shell selection in
`${XDG_CONFIG_HOME:-$HOME/.config}/fight-theme/agnoster`. The hook uses the config directory it read at
shell startup. An unknown palette or invalid settings fail before either write. If the command reports
a write error after one save, inspect both settings and rerun; it does not roll back the first write.
New Pi and agnoster sessions use the saved defaults. To preview Pi only, use `pi --use-theme fight-tokyo-night-day`
if supported by your Pi. Remove the shell hook and choose another theme in Pi's settings to stop using the defaults.

### Palette names

| `fight-theme` name | Pi theme | agnoster palette file |
|---|---|---|
| `catppuccin` | `fight-catppuccin` | [`fight-catppuccin.zsh`](agnoster/fight-catppuccin.zsh) |
| `catppuccin-latte` | `fight-catppuccin-latte` | [`fight-catppuccin-latte.zsh`](agnoster/fight-catppuccin-latte.zsh) |
| `tokyo-night` | `fight-tokyo-night` | [`fight-tokyo-night.zsh`](agnoster/fight-tokyo-night.zsh) |
| `tokyo-night-day` | `fight-tokyo-night-day` | [`fight-tokyo-night-day.zsh`](agnoster/fight-tokyo-night-day.zsh) |
| `dracula` | `fight-dracula` | [`fight-dracula.zsh`](agnoster/fight-dracula.zsh) |
| `nord` | `fight-nord` | [`fight-nord.zsh`](agnoster/fight-nord.zsh) |
| `gruvbox-dark` | `fight-gruvbox-dark` | [`fight-gruvbox-dark.zsh`](agnoster/fight-gruvbox-dark.zsh) |
| `gruvbox-light` | `fight-gruvbox-light` | [`fight-gruvbox-light.zsh`](agnoster/fight-gruvbox-light.zsh) |
| `one-dark` | `fight-one-dark` | [`fight-one-dark.zsh`](agnoster/fight-one-dark.zsh) |
| `one-light` | `fight-one-light` | [`fight-one-light.zsh`](agnoster/fight-one-light.zsh) |
| `solarized` | `fight-solarized` | [`fight-solarized.zsh`](agnoster/fight-solarized.zsh) |
| `solarized-light` | `fight-solarized-light` | [`fight-solarized-light.zsh`](agnoster/fight-solarized-light.zsh) |
| `kanagawa` | `fight-kanagawa` | [`fight-kanagawa.zsh`](agnoster/fight-kanagawa.zsh) |
| `kanagawa-lotus` | `fight-kanagawa-lotus` | [`fight-kanagawa-lotus.zsh`](agnoster/fight-kanagawa-lotus.zsh) |
| `rose-pine` | `fight-rose-pine` | [`fight-rose-pine.zsh`](agnoster/fight-rose-pine.zsh) |
| `rose-pine-dawn` | `fight-rose-pine-dawn` | [`fight-rose-pine-dawn.zsh`](agnoster/fight-rose-pine-dawn.zsh) |
| `vesper` | `fight-vesper` | [`fight-vesper.zsh`](agnoster/fight-vesper.zsh) |

The Fight palettes are adapted from [Herdr’s named palettes][herdr-palette-inventory]
([Apache 2.0][herdr-palette-license]). The settings of that app and other terminal tools are independent.

[herdr-palette-inventory]: https://github.com/ogulcancelik/herdr/blob/2ecf19a92fc3a7fff75b6ce3655ef04f4625ec01/src/config/theme.rs#L4-L23
[herdr-palette-license]: https://github.com/ogulcancelik/herdr/blob/2ecf19a92fc3a7fff75b6ce3655ef04f4625ec01/LICENSE

### Managed personal installation

Run these commands as your normal user with Node 22+, npm, Git and Pi. Use the same
`PI_CODING_AGENT_DIR` as your terminal if you have a custom profile. The default is `~/.pi/agent`.
The commands on your PATH belong to one profile. The installer refuses other package sources,
duplicate registrations and unrelated launchers. Inspect `pi list` before reconciling a conflict.

```sh
./bin/install-harness
./bin/install-harness --check
export PATH="$HOME/.local/bin:$PATH" # current shell if needed
pi list
```

Each release lives under the selected agent directory in `fight-harness/releases/<sha256>/`.
The digest covers the npm package files, executable bits and dependency lock. The installer stages
a copy with locked dependencies, checks it and selects the exact directory in personal Pi settings.
It preserves package filters and unrelated settings, and points `fight-local` and
[`fight-run-cleanup`](RUN_CLEANUP.md) in `~/.local/bin` to the same copy. The previous npm installation stays in place for existing users.
Avoid running the old global npm installation command over these links.

`--check` compares the checkout, installed bytes, launchers and registration without changing them.
Exit 0 means they match. Exit 1 means the selected installation differs. Exit 2 means inspection
or installation failed. On a reported lock, check for a concurrent installer or Pi settings writer
before retrying. If interrupted, inspect the exact reported path before clearing an abandoned lock.

On upgrade, the installer removes the old `fight-workspace` symlink only if it uses the exact absolute
path the installer wrote and resolves directly to the executable in an intact, installer-sealed release.
It leaves relative links, redirects, other files with that name, earlier release contents and running
sessions alone. Use `pi` directly after upgrading.

### Update, remove and recover the installation

Run the same installer from a reviewed checkout to switch versions. Running Pi processes retain
their loaded code and physical resource paths. Workers started from a versioned Harness keep
the parent process's release even if you install an update before launching the worker.
For the first migration, finish any legacy workflows that might still launch workers. The old
engine can read the updated settings when it starts a worker.

Start a new Pi process for the new release.
An explicit resource reload or reopening a saved conversation can select the new version.
Let active work finish before either action. Follow [workflow adoption](WORKFLOW.md#safe-boundary-adoption)
for separately managed skills and in-flight work. The installer does not change the Pi CLI or project skills.

To roll back, run the installer from the earlier reviewed checkout. Matching retained copies are
reused. A failed dependency install leaves the old selection intact. If verification reports a modified
copy, preserve it for inspection. The installer never repairs an installed release in place.

Run `./bin/install-harness --prune` separately when Pi clients and other consumers of old copies
have exited. Only this optional cleanup checks for running Pi clients. It retains the selected release,
changed or unrecognized copies and the legacy npm package. Keep copies needed for offline rollback.
For removal, inspect `pi list` and use `pi remove` with the exact personal source. Remove only the
confirmed owned links and unused copies. Preserve sessions and personal settings.

| Failure | Recovery |
|---|---|
| Missing/filtered/duplicate Harness | Inspect `pi list`, exact resource paths and filters; select one reviewed complete package, then fully restart |
| Unexpected prefix ownership or npm collision | Stop for the owner; never force-overwrite |
| Unknown actual session file | Inspect its prior selected store privately; do not guess newest/continue/fork |
| `fight-terminal` still resolves | It is an older/separate installation; inspect exact prefix and ownership |

## Module path migration

The manifest loads capability-named `*-extension.ts` entries exactly once, including `workflow-extension.ts`.
The retired `jev-extension.ts`, `file-screening-integration.ts`, `screening-bootstrap.mjs`, enrollment UI and
`src/jev/` have no compatibility shim. Replace any explicit retired entry/filter with the complete package or
`workflow-extension.ts` in the intended scope only. A broad `src/*.ts` glob is unsupported. Header-only loading
uses `src/header-extension.ts`, not the old `src/extension.ts`. If an explicit entry or filter names
`src/native-observation-extension.ts`, remove it or replace it with `src/bash-stage-renderer-extension.ts`
if you still want Bash stage rows. Use the complete package for the bundled subagent streams. After changing
an explicit entry or filter, start a new Pi process at a [safe boundary](WORKFLOW.md#safe-boundary-adoption).

## Appearance

Default `auto` shows the approved F welcome, then one compact identity at first Agent activity. Resumed sessions
start compact. `/fight-header auto|port|wordmark|compact|ascii|off` changes this session only; `off` restores Pi's
header. `--fight-header` wins over `FIGHT_PI_HEADER`. Unknown choices warn; invalid startup choices use `auto`.
Narrow/dumb/NO_COLOR terminals use ASCII. Active theme colors remain authoritative. No header renders in JSON,
print or RPC. Native image reads need only a path and preserve Pi's format/truncation behavior.

The workflow extension installs the TUI-only grouped footer through public Pi APIs: session usage/context,
model/thinking, directory/branch and extension statuses. It changes presentation, not accounting or Codex polling;
last installed footer wins and shutdown restores Pi's footer. API-unavailable native decorations are not recreated.

## Scoped run inventory

The [read-only inventory](RUN_INVENTORY.md) joins approved run, stage, review, QA, CI and usage evidence.
It reports observed work and gaps without loading Pi transcripts or requiring a model. The Pi report
and recommendations that use this inventory are separate.

## Verification and packaging

Run the standalone pass from the checkout you want to verify:

```sh
./bin/harness-check setup    # Build just the checkout's Harness tooling image
./bin/pi-dependencies setup  # Prepare locked Linux dependencies for this checkout
./bin/harness-check          # Verify offline; no image pull or dependency install
```

This does not need `./bin/runtime setup`, `./bin/up`, application settings, domain enrollment, or an
application service. In a linked checkout, `setup` records ownership before building the Harness image.
You can run `./bin/runtime setup` later to prepare the application in the same allocation, or run
`./bin/down --worktree /absolute/registered/checkout` directly to remove the tooling image without
removing the checkout. See [cleanup recovery](../../docs/engineering/LOCAL_TOOLING.md#resume-interrupted-agent-os-cleanup)
if the build was interrupted or an older image has no ownership record.

The check mounts the Harness and its dependencies read-only in a temporary network-none container. Its
private scratch holds test fixtures, Git state, npm cache, and a disposable package archive. The Docker check and dependency commands share one container name per checkout,
so a concurrent command in that checkout is rejected until the container
is removed. Other checkouts can run independently. Dependency setup reuses valid installations; finish
one-off tooling and stop this checkout's web service before replacing stale dependencies. The existing
`./bin/runtime setup` also prepares these dependencies if you already use the application runtime.

The separate GitHub Harness qualification job uses Node 24, npm, Git and tar
on the runner, with no Docker commands. For the same direct invocation, use a checkout prepared for the OS where checks execute.
Do not share host-installed `node_modules` with a Docker run; the native optional modules differ by platform.

```sh
node harness/pi/scripts/dependencies.mjs setup
CI=1 sh harness/pi/scripts/check.sh
```

The pass checks dependency readiness, runs `npm --prefix harness/pi test` and
`npm --prefix harness/pi/vendor/pi-subagents run check` (lint, types and tests), then verifies a real local
`npm pack --ignore-scripts` archive. The archive check covers runtime entry points, agents, profiles,
runbooks, both licenses and the bundled engine's tintinweb attribution. It rejects tests, check scripts and
`node_modules` in the archive. There is no package installation or publication. The normal `./bin/build`
application gate remains separate and unchanged.

Use the separate [installed Pi and SDK probes](WORKFLOW.md#direct-qualification) for extension loading,
session lifecycle, native tools and stage bindings. Interactive stream navigation and live-provider runs
also need separate qualification. The routine pass disables the engine's live e2e mode; scripted model
responses do not qualify live providers, genuine Build dispatch, native visuals or independent acceptance.
Record tested Pi capabilities and versions as evidence, not pins or future compatibility promises.

## Local project names

The packaged `fight-local` command uses this machine's explicitly configured supplier
(`FIGHT_INGRESS_SUPPLIER`, otherwise the user config `fight/local-ingress.json` under
`XDG_CONFIG_HOME` or `~/.config`). Configure that pointer with the reviewed supplier's
`bin/local-domain install`. There are no author-specific paths or DockerProxy requirements.
The supplier owns canonical `var/local-ingress/hosts.json`; installed package copies
never carry a duplicate registry. `fight-local plan --project-root /absolute/app
--namespace local.example.com --primary` previews enrollment; `fight-local apply`
requires the printed plan path. Repository `bin/up --worktree PATH --task TASK-NNNNN`
maintains bindings only for already enrolled projects. `fight-local` uses the package's Node runtime
and calls the supplier's own `bin/local-domain`. Trust and scoped OS DNS enrollment remain explicit.

Future local browser Project creation should call this same supplier registration
operation. Hosted Project creation may offer a reviewed local command; it cannot
write the user's workstation registry directly. This package supplies the local
command, not hosted enrollment or a remote shell bridge.
