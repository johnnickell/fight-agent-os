# Fight terminal for Pi

The package supplies the Fight welcome/compact header, session-local workflow binding, grouped usage footer,
passive child observation, a bundled upstream SDK-agent engine and optional Herdr companions. It is not the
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
| Native workspace | Herdr interactive pane/CLI context and Node `process.execve`; see [workspace capabilities](WORKSPACE.md#native-pi-in-herdr) |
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
`./bin/install-harness --check`. This [personal installation](#install-the-global-workspace-command)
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

## Native Herdr workspace

Ordinary `pi` remains usable without Herdr and never auto-opens panes. After the separate executable installation
below, run `fight-workspace` in the intended checkout inside Herdr. It starts **one native Pi** and opens owned
human-only **AGENTS** and **LOGS** companions. No model turn, blocking log form or automatic RPC fallback is used.
Pi retains editor/completion/Markdown/dialogs/session and workflow authority; Herdr owns layout/focus/resize only.

AGENTS supports Enter-detail/Esc-back inside its pane. Main stays with the coordinator; Ctrl+Shift+A or
`/fight-agents` opens an explicit bounded child-output viewer in main, with Esc restoring the same editor.
LOGS follows verified existing worktree sources: `f` Follow active, `m` Main pin, `s` Services All/subset, `r` retry.
Missing mappings/stack/custody stay unavailable, never silently fall back to main. No log selection enters
conversation context. `/fight-workspace [open|close]` provides manual open/recovery and companion-only close.
See [workspace ownership, controls and recovery](WORKSPACE.md).

<a id="set-matching-gruvbox-defaults-on-macos"></a>

### Set matching theme defaults on macOS

`fight-theme <palette>` sets saved defaults for Herdr, iTerm2, Oh My Zsh's agnoster prompt, and Pi.
Use any of the 17 names in the [palette table](#match-herdrs-built-in-colors). The command name is
Herdr's name except for Gruvbox Dark: use `fight-theme gruvbox-dark` for Herdr's `gruvbox`.
Set up all four before running the command:

1. Install Python 3.11 or newer, and make a private environment for the command:

   ```sh
   python3 -m venv "$HOME/.local/share/fight-theme"
   "$HOME/.local/share/fight-theme/bin/python" -m pip install 'iterm2>=2.33' tomlkit
   mkdir -p "$HOME/.local/bin" "${XDG_CONFIG_HOME:-$HOME/.config}/fight-theme"
   ```

   Save this wrapper as `$HOME/.local/bin/fight-theme`, replace the checkout path, then run
   `chmod +x "$HOME/.local/bin/fight-theme"`. Ensure `$HOME/.local/bin` is on your `PATH`.

   ```sh
   #!/bin/sh
   exec "$HOME/.local/share/fight-theme/bin/python" '/absolute/checkout/harness/pi/bin/fight-theme' "$@"
   ```

2. In the `.zshrc` that loads Oh My Zsh, keep `ZSH_THEME=agnoster` and add the line below **after**
   Oh My Zsh loads. Use the absolute checkout path and keep the `# fight-theme` marker. Open a new
   interactive zsh after setup or changes to `.zshrc`. The hook supplies `fight-theme` in that shell
   only after agnoster loads. Run it there by name, not by path or from a script.

   ```zsh
   source '/absolute/checkout/harness/pi/agnoster/fight-theme.zsh' # fight-theme
   ```

3. Copy the Pi theme files you plan to use from the same checkout to your Pi agent directory.
   The command checks the selected copy against the checkout; installing the Fight package alone
   is not enough.
   If you use `PI_CODING_AGENT_DIR`, export the same absolute directory for Pi and `fight-theme`
   before copying. Use `export PI_CODING_AGENT_DIR="$HOME/path/to/agent"`, not a literal `~` or a
   relative path. Unset or empty uses `$HOME/.pi/agent`. If you normally launch Pi with `--agent-dir`,
   export that same absolute directory for this setup and for `fight-theme`.

   ```sh
   mkdir -p "${PI_CODING_AGENT_DIR:-$HOME/.pi/agent}/themes"
   cp '/absolute/checkout/harness/pi/themes'/fight-*.json \
     "${PI_CODING_AGENT_DIR:-$HOME/.pi/agent}/themes/"
   ```

   If Pi already loads the themes you copy via the Fight package, [exclude those package copies](https://pi.dev/docs/latest/packages#select-package-resources)
   to avoid duplicate names. In Herdr, select a fixed theme with no custom color overrides. If Pi already
   has an explicit System or Automatic setting, choose a fixed user theme first. The command does not
   turn automatic modes off.
4. In iTerm2, enable its Python API and grant the script permission if requested. Use
   **Settings → Profiles → Colors → Color Presets → Import** for each palette you plan to use:

   - For Gruvbox, use the unchanged upstream [gruvbox-dark.itermcolors][iterm-gruvbox-dark] and
     [gruvbox-light.itermcolors][iterm-gruvbox-light] files.
   - For the other 15, make the `.itermcolors` file from the same Fight checkout. For example,
     run this in a directory where you want to save the file:

     ```sh
     palette=tokyo-night-day
     python3 '/absolute/checkout/harness/pi/bin/fight-theme' --print-iterm-preset "$palette" > "$palette.itermcolors"
     ```

     This only prints a preset. It does not connect to iTerm2 or change settings. The presets use
     the colors from [Fight's existing Pi themes](themes/), adapted from [Herdr's palette][herdr-palette-inventory]
     ([Apache 2.0][herdr-palette-license]). No third-party iTerm2 presets are bundled.

   Keep the exact filename `<palette>.itermcolors`, using the same name as the command. If you
   already imported a different preset with that name, remove or rename it before importing the
   matching file. Fight refuses missing presets and checks every imported color instead of
   substituting a similarly named preset. Choose a regular local profile as the default yourself.
   For that profile, turn off **Use separate colors for light and dark mode**.
   Use **Other Actions → Save Profile as JSON** to find the profile's `Guid`. Export it in the shell
   that will run the command:

   ```sh
   export FIGHT_THEME_ITERM_PROFILE_GUID='paste-the-profile-guid-here'
   ```

   iTerm2 must already be running. The command neither enables its API nor changes its default
   profile. It refuses Dynamic Profiles, a custom preferences folder, and separate color slots:
   the command writes one color set, not both appearance slots.

If you set `HERDR_CONFIG_PATH`, export the same absolute file path for `fight-theme` and Herdr.
The command refuses empty or relative overrides: an empty override does not use the default, and a
relative path depends on where Herdr starts. Without an override, leave `XDG_CONFIG_HOME` unset for
`$HOME/.config/herdr/config.toml`, or export an absolute directory for `$XDG_CONFIG_HOME/herdr/config.toml`.
The command refuses a relative exported `XDG_CONFIG_HOME` even with an absolute Herdr override.
With an exported empty `XDG_CONFIG_HOME` and no override, Herdr can read
`herdr/config.toml` from the launch directory. Unset `XDG_CONFIG_HOME` or use an absolute `HERDR_CONFIG_PATH`
before running `fight-theme`.
A trusted project's `theme` setting or Pi's `--use-theme` flag overrides the saved user default.
For zsh, start with `ZDOTDIR` unset for `$HOME/.zshrc`, or set it to an absolute startup directory
before `.zshrc` loads (for example, in `.zshenv`). Empty and relative `ZDOTDIR` values are refused.
For both tools, leave `XDG_CONFIG_HOME` unset or export an absolute directory before the agnoster
hook loads. The hook reads and remembers `${XDG_CONFIG_HOME:-$HOME/.config}/fight-theme/agnoster`.
`fight-theme` updates that file even if zsh did not export the variable. A relative startup value is
refused. Changing the variable after startup does not move agnoster's selection file; start a new zsh
with the new setup to use a different file. Herdr still uses the environment it inherits, not the
hook's startup value.

Run `fight-theme <palette>` (for example, `fight-theme tokyo-night-day`), then start new sessions normally. No existing sessions are restarted. Open
iTerm2 tabs that inherit the designated profile may recolor. If preflight fails, none of the four
defaults is written. Each settings path, including a symlink, must point to its own intended file.
The command checks all three local settings paths for overlap with the standard zsh startup and logout
files in `$HOME`, `ZDOTDIR`, and `/etc`, including `.zshenv`. It also protects the documented
`$HOME/.local/bin/fight-theme` launcher, the Fight hook, palette files, and the checkout's command
script. It does not run startup files or follow additional files they source. The command also
refuses to replace an existing agnoster selection unless it contains
exactly one supported command palette name followed by a newline. For first use, leave the selection
file absent; if the path points to a different file, fix the link instead of editing that file.
Herdr and Pi settings are checked as TOML and JSON, not by whether they belong to the app.
If a write or readback fails, inspect the per-target report, correct the problem, and rerun the same
command. Changes already made are not rolled back.
To stop using Fight defaults, restore the Herdr, iTerm2 and Pi settings manually, and remove the
zsh hook line.

[iterm-gruvbox-dark]: https://raw.githubusercontent.com/morhetz/gruvbox-contrib/150e9ca30fcd679400dc388c24930e5ec8c98a9f/iterm2/gruvbox-dark.itermcolors
[iterm-gruvbox-light]: https://raw.githubusercontent.com/morhetz/gruvbox-contrib/150e9ca30fcd679400dc388c24930e5ec8c98a9f/iterm2/gruvbox-light.itermcolors

<a id="match-herdrs-gruvbox-colors"></a>

### Match Herdr's built-in colors

Load this version of the Fight package, then choose the pair that matches your Herdr `[theme].name`.
The table covers the named palettes in [Herdr 0.9.5's source inventory][herdr-palette-inventory].
Herdr's `terminal` option inherits terminal colors; there is no matching pair to install. Custom
palettes and palettes added in later Herdr versions are not covered.

| Herdr palette | Pi theme | agnoster palette file |
|---|---|---|
| Catppuccin Mocha (`catppuccin`) | `fight-catppuccin` | [`fight-catppuccin.zsh`](agnoster/fight-catppuccin.zsh) |
| Catppuccin Latte (`catppuccin-latte`) | `fight-catppuccin-latte` | [`fight-catppuccin-latte.zsh`](agnoster/fight-catppuccin-latte.zsh) |
| Tokyo Night (`tokyo-night`) | `fight-tokyo-night` | [`fight-tokyo-night.zsh`](agnoster/fight-tokyo-night.zsh) |
| Tokyo Night Day (`tokyo-night-day`) | `fight-tokyo-night-day` | [`fight-tokyo-night-day.zsh`](agnoster/fight-tokyo-night-day.zsh) |
| Dracula (`dracula`) | `fight-dracula` | [`fight-dracula.zsh`](agnoster/fight-dracula.zsh) |
| Nord (`nord`) | `fight-nord` | [`fight-nord.zsh`](agnoster/fight-nord.zsh) |
| Gruvbox Dark (`gruvbox`) | `fight-gruvbox-dark` | [`fight-gruvbox-dark.zsh`](agnoster/fight-gruvbox-dark.zsh) |
| Gruvbox Light (`gruvbox-light`) | `fight-gruvbox-light` | [`fight-gruvbox-light.zsh`](agnoster/fight-gruvbox-light.zsh) |
| One Dark (`one-dark`) | `fight-one-dark` | [`fight-one-dark.zsh`](agnoster/fight-one-dark.zsh) |
| One Light (`one-light`) | `fight-one-light` | [`fight-one-light.zsh`](agnoster/fight-one-light.zsh) |
| Solarized Dark (`solarized`) | `fight-solarized` | [`fight-solarized.zsh`](agnoster/fight-solarized.zsh) |
| Solarized Light (`solarized-light`) | `fight-solarized-light` | [`fight-solarized-light.zsh`](agnoster/fight-solarized-light.zsh) |
| Kanagawa (`kanagawa`) | `fight-kanagawa` | [`fight-kanagawa.zsh`](agnoster/fight-kanagawa.zsh) |
| Kanagawa Lotus (`kanagawa-lotus`) | `fight-kanagawa-lotus` | [`fight-kanagawa-lotus.zsh`](agnoster/fight-kanagawa-lotus.zsh) |
| Rosé Pine (`rose-pine`) | `fight-rose-pine` | [`fight-rose-pine.zsh`](agnoster/fight-rose-pine.zsh) |
| Rosé Pine Dawn (`rose-pine-dawn`) | `fight-rose-pine-dawn` | [`fight-rose-pine-dawn.zsh`](agnoster/fight-rose-pine-dawn.zsh) |
| Vesper (`vesper`) | `fight-vesper` | [`fight-vesper.zsh`](agnoster/fight-vesper.zsh) |

[herdr-palette-inventory]: https://github.com/ogulcancelik/herdr/blob/2ecf19a92fc3a7fff75b6ce3655ef04f4625ec01/src/config/theme.rs#L4-L23
[herdr-palette-license]: https://github.com/ogulcancelik/herdr/blob/2ecf19a92fc3a7fff75b6ce3655ef04f4625ec01/LICENSE

**Pi.** Start a new Pi session with `pi --use-theme` followed by the theme name from the table.
For example, for Tokyo Night Day:

```sh
pi --use-theme fight-tokyo-night-day
```

`--use-theme` takes precedence over saved user and trusted project theme preferences for that
launch only. It does not save a preference or change any running session. To use your normal look
again, start a separate session with `pi` and omit the flag. Pi then uses its normal settings,
including Automatic if configured. No reload or restart of an existing session is needed.

These commands require a Pi installation that lists `--use-theme` in `pi --help`. If Pi cannot find
the theme, check that the Fight package is loaded and its themes are not filtered out.

If the pane inherits its background from your terminal, use a matching dark or light terminal
background too. Neither Pi nor agnoster reads or changes the Herdr selection. See why
[Fight does not track Herdr palette changes](WORKSPACE.md#herdr-palette-changes-do-not-set-pi-or-agnoster-colors).

**agnoster.** In a zsh shell already running Oh My Zsh's `agnoster`, save your current prompt colors
**once** before trying any Fight palette. Replace the example path with the matching file from the
loaded Fight package's `harness/pi` directory (or the installed package root):

```zsh
fight_agnoster_colors=(
  AGNOSTER_{CONTEXT,DIR,GIT_{CLEAN,DIRTY},BZR_{CLEAN,DIRTY},HG_{NEWFILE,CHANGED,CLEAN}}_{BG,FG}
  AGNOSTER_{VENV,AWS,AWS_PROD,STATUS}_{BG,FG}
  AGNOSTER_STATUS_{RETVAL,ROOT,JOB}_FG
)
fight_agnoster_previous=$(typeset -p -m "(${(j:|:)fight_agnoster_colors})")
source '/absolute/path/to/harness/pi/agnoster/fight-tokyo-night-day.zsh'
```

The next prompt uses the new colors. The files use agnoster's existing `AGNOSTER_*` color settings and
leave its segments, symbols and hooks unchanged. They require zsh and an agnoster version that supports
those settings. Use a truecolor terminal and agnoster's usual Powerline-compatible font. Upstream segments
with hard-coded colors, such as Terraform, are unchanged.

To restore agnoster in the same shell, clear the palette's colors first, then restore the saved
values. That leaves any previously unset colors unset and keeps other prompt settings intact:

```zsh
unset "${fight_agnoster_colors[@]}"
eval "$fight_agnoster_previous"
unset fight_agnoster_colors fight_agnoster_previous
```

Evaluate only the declarations saved from your own shell above. The shell preview needs no dotfile
edits or restarts. To keep the prompt palette in future shells, add the `source` line after Oh My Zsh
loads agnoster in `.zshrc`; remove that line to undo it for future shells. Do not re-source all of
`.zshrc` to preview or restore a live prompt. Ordinary Pi still works outside Herdr.

### Install the global workspace command

Run these commands as your normal user with Node 22+, npm, Git and Pi. Use the same
`PI_CODING_AGENT_DIR` as your terminal if you have a custom profile. The default is `~/.pi/agent`.
The commands on your PATH belong to one profile. The installer refuses other package sources,
duplicate registrations and unrelated launchers. Inspect `pi list` before reconciling a conflict.

```sh
./bin/install-harness
./bin/install-harness --check
export PATH="$HOME/.local/bin:$PATH" # current shell if needed
fight-workspace --help
```

Each release lives under the selected agent directory in `fight-harness/releases/<sha256>/`.
The digest covers the npm package files, executable bits and dependency lock. The installer stages
a copy with locked dependencies, checks it and selects the exact directory in personal Pi settings.
It preserves package filters and unrelated settings, and points `fight-workspace`, `fight-local` and
[`fight-run-cleanup`](RUN_CLEANUP.md) in `~/.local/bin` to the same copy. The previous npm installation stays in place for existing users.
Avoid running the old global npm installation command over these links.

`--check` compares the checkout, installed bytes, launchers and registration without changing them.
Exit 0 means they match. Exit 1 means the selected installation differs. Exit 2 means inspection
or installation failed. On a reported lock, check for a concurrent installer or Pi settings writer
before retrying. If interrupted, inspect the exact reported path before clearing an abandoned lock.

The launcher forwards separate argv values, preserving spaces and literal punctuation. `--session`, `--continue`,
`--resume`, `--no-session` are mutually exclusive. Exact-file `--session` requires an absolute existing JSONL file
with the caller cwd in its header. It never guesses an ID or forks another project's history. Supported forwarding
includes provider/model/thinking/scope, session directory/name, theme/TUI mode, offline/verbose and header choices.
Prompts/@files, mode/print/export, API keys, trust/resource overrides and unknown extension flags are refused before
Pi starts. The one-use startup hook checks exact command owners and observer/opener capabilities; failures leave
native Pi running with a warning, not a second process. This is not malicious-local-process attestation.

### Update, remove and recover the launcher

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
| Missing/incompatible Herdr | Use ordinary Pi; no automatic RPC fallback or installation |
| Unexpected prefix ownership or npm collision | Stop for the owner; never force-overwrite |
| Unknown actual session file | Inspect its prior selected store privately; do not guess newest/continue/fork |
| `fight-terminal` still resolves | It is an older/separate installation; inspect exact prefix and ownership |

## Module path migration

The manifest loads capability-named `*-extension.ts` entries exactly once, including `workflow-extension.ts`.
The retired `jev-extension.ts`, `file-screening-integration.ts`, `screening-bootstrap.mjs`, enrollment UI and
`src/jev/` have no compatibility shim. Replace any explicit retired entry/filter with the complete package or
`workflow-extension.ts` in the intended scope only. A broad `src/*.ts` glob is unsupported. Header-only loading
uses `src/header-extension.ts`, not the old `src/extension.ts`. See [safe-boundary adoption](WORKFLOW.md#safe-boundary-adoption).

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
private scratch holds test fixtures, Git state, npm cache, and a disposable package archive. The packaged
process monitor uses the PHP CLI described above. Linux session-file custody also needs FFI and libc `statx`.
Custody still uses Git. The Docker check and dependency commands share one container name per checkout,
so a concurrent command in that checkout is rejected until the container
is removed. Other checkouts can run independently. Dependency setup reuses valid installations; finish
one-off tooling and stop this checkout's web service before replacing stale dependencies. The existing
`./bin/runtime setup` also prepares these dependencies if you already use the application runtime.

The separate GitHub Harness qualification job uses Node 24, npm, Git, PHP CLI with FFI and tar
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
session lifecycle, native tools and stage bindings. Installed workspace/Herdr behavior and live-provider runs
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
