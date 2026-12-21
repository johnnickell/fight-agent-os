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

Install from a [reviewed local checkout](#install-or-update-from-a-checkout) or an
[exact npm release](#install-or-update-one-exact-release). To test source without selecting it, use
[mutable checkout development](#mutable-checkout-development). These paths do not grant trust, permissions,
credentials or managed Agent access. For the registered personal package, follow the [bundled-agent profile and
standalone-companion migration](SUBAGENTS.md#select-the-supported-profile) before launching. Never load two engines.

The Harness routes loaded audit and retrospective skills to inspection. Use `/skill:audit-code` for source
conformance and `/skill:audit-runs` to explain execution from [authorized run evidence](RUN_INVENTORY.md).
Use `/skill:retro` to check whether work solved a problem, or revisit a TASK, release or date range.
Use [`/skill:audit-simplify`](https://github.com/johnnickell/fight-agent-os/blob/develop/.pi/skills/audit-simplify/SKILL.md) for read-only cleanup suggestions.
These skills do not change records or start a writer. An old `simplify` inspection resumes as inspection.
A new [`/skill:simplify`](https://github.com/johnnickell/fight-agent-os/blob/develop/.pi/skills/simplify/SKILL.md) request cleans up a completed change through
Build, either updating the same open PR or delivering a linked follow-up after a merge. The old `audit`
route has no alias.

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

Run as your normal user on macOS or Linux with npm, Node 22+ and a Pi that supports that Node runtime and
can load this package. Leave `PI_CODING_AGENT_DIR` unset for the default (`~/.pi/agent`), or set it to the
same absolute path, `~`, or `~/…` path for the installer and Pi. The installer rejects relative paths and
file URLs; use the corresponding absolute path instead. Do not override the profile with Pi's `--agent-dir`
at launch. The launchers in `~/.local/bin` point to one selected profile. Do not run installation commands
as part of a repository setup script. Installation and selection are explicit personal operations.

#### Install or update from a checkout

After pulling reviewed changes, run these commands from the repository root:

```sh
./bin/install-harness          # Prepare and select this checkout for new Pi sessions
./bin/install-harness --check  # Verify the current selection without updating it
./bin/install-harness inspect  # Show what is selected and where it came from
```

The bare command prepares the files npm would ship, installs their locked runtime dependencies and probes
Pi before switching the profile and its launchers. Dependency preparation may reach the npm registry; it never
publishes the package. The command reuses a matching, verified copy and leaves older copies in place. A failed
preparation or Pi probe leaves the previous selection in use. If a prior checkout installer selected a snapshot,
`inspect` identifies it as `legacy-checkout-snapshot`. Run the bare command to migrate it; do not edit Pi settings
or add a release receipt. An exact release with damaged or missing evidence is not a legacy snapshot.

A `checkout-snapshot` reports its content ID, package version, source commit and whether Harness source had local
edits at preparation. It has no registry provenance. `--check` works offline and succeeds only if the files npm
would ship and the runtime lock match the selected snapshot, its installed files are intact, and it is registered
with matching launchers. A changed shipped file counts even if the package version is unchanged; unrelated planning
edits do not count. If the checkout differs or a launcher is missing, run the bare command. If the installed copy
is damaged or a launcher belongs to something else, inspect that state before changing anything; the installer
will not overwrite a damaged retained copy or a foreign launcher.

#### Install or update one exact release

The release identity is `@fight/agent-os-pi` on `https://registry.npmjs.org/`, built from `harness/pi` in
[`johnnickell/fight-agent-os`](https://github.com/johnnickell/fight-agent-os). The npm version is independent of
Pi and Agent OS. This source does not publish the package or claim that it is available on the registry yet.

Obtain the exact stable `version` and `integrity` (`sha512-…`) from the reviewed release information. Compare
them with the package's registry metadata. Work in an empty private directory with no alternate registry
configuration for `@fight`. Do not use a moving tag, range, or an unreviewed digest supplied by a checkout.
The first two commands use [npm view](https://docs.npmjs.com/cli/v11/commands/npm-view) and
[npm pack](https://docs.npmjs.com/cli/v11/commands/npm-pack); the digest check uses
[Node's hash API](https://nodejs.org/api/crypto.html#cryptocreatehashalgorithm-options).

```sh
npm view "@fight/agent-os-pi@$version" version dist.integrity --json --registry=https://registry.npmjs.org/
npm pack "@fight/agent-os-pi@$version" --ignore-scripts --registry=https://registry.npmjs.org/
archive="fight-agent-os-pi-$version.tgz"
actual=$(node -e 'const {createHash}=require("node:crypto"); const fs=require("node:fs"); console.log("sha512-"+createHash("sha512").update(fs.readFileSync(process.argv[1])).digest("base64"))' "$archive")
test "$actual" = "$integrity" &&
  tar -xOf "$archive" package/bin/agent-os-harness > ./agent-os-harness.mjs &&
  node ./agent-os-harness.mjs install "$version" "$integrity" "$archive"
```

Stop if retrieval fails, the metadata differs, or the final command fails. The verified archive script invokes
npm **offline** with lifecycle scripts and automatic peer installation disabled. From a separately reviewed
checkout, `./bin/install-harness install "$version" "$integrity" "$archive"` does the same. The archive bundles
just its two locked runtime dependencies;
Pi supplies its own SDK peers. The installer checks the manifest and probes the exact package with the
installed Pi in a temporary profile before changing selection. The probe checks loading and required flags,
not all SDK behaviors, provider access or native terminal visuals. It does not pin a Pi version.

The physical release directory is keyed by the archive digest. The retained archive and file tree are
checked against the receipt; `inspect` reports package, registry, version, archive integrity, installed tree
seal, selection and the actual Pi/Node/platform/architecture load result as JSON. It does not disclose
personal paths or settings. A local receipt is not a registry signature or a guarantee against someone
rewriting their own store. Unrelated settings and launcher names are preserved. Never overwrite an existing
release in place.

#### Start Pi, roll back or recover

```sh
export PATH="$HOME/.local/bin:$PATH" # current shell, if needed
agent-os-harness inspect && pi --no-approve
```

Do not install this package through `pi install npm:…`, `npm install -g`, or project settings. The selected local
package path keeps Pi from reconciling the Harness against npm. `--no-approve` skips trust-gated project
configuration and resources, including project packages, so a project package cannot substitute for the
selected Harness in this launch. Pi still reads any project `sessionDir` setting during startup and loads
context files such as `AGENTS.md` unless you pass `--no-context-files`. See [Pi's project trust rules](https://pi.dev/docs/latest/security#project-trust).
Pi still manages unrelated personal packages normally. With trust-gated project resources enabled,
[Pi's package precedence rules](https://pi.dev/docs/latest/packages#understand-scope-and-identity) apply;
do not treat that as a verified exact launch. The installer does not edit project settings or override Pi trust.

Before updating, use `inspect` to check the selected mode. If it reports `checkout-snapshot`, save its `id`
and use `agent-os-harness select-snapshot "$id"` to return to that retained copy. Migration leaves a
`legacy-checkout-snapshot` in place, but this rollback command cannot select it. For an exact release, use
`agent-os-harness inspect-release "$version" "$integrity"` to inspect it, then
`agent-os-harness select "$version" "$integrity"` to select it. Neither rollback fetches a substitute.
Use the reviewed checkout wrapper if the launcher is missing or predates `select-snapshot`. A missing,
modified or unsupported copy stops the operation. For a verified current checkout snapshot or exact release,
`inspect` reports the selection but exits nonzero and names a missing or mismatched launcher. An intact legacy
copy may lack launchers added since it was installed: `inspect` can exit 0 with `launchersMatch: false`.
Check that field rather than relying on the exit status alone. On failure or interruption, compare the selection
and launchers with `inspect`, `inspect-release` and private `pi list --no-approve`; do not relaunch or retry until
the exact state is known.
On an existing lock, check for a live installer/settings writer before clearing an abandoned lock.

Updates select a new physical path for future loads only. Prior bytes, sessions and history are not removed.
Already running processes keep their code and resource paths; workers from a physical release use their
parent's copy. Let older standalone/npm workflows finish before migration, since their workers may reread
settings. Do not `/reload` or reopen historical work to apply an update to a running session. This is not
session snapshot switching. Historical checkout copies and old launchers with other names are left alone.
For removal, use `pi remove` with the exact personal path reported by `pi list --no-approve`. Remove only
confirmed owned launchers when no longer needed; keep retained releases needed for rollback or active sessions.
No command deletes sessions, transcripts, account preferences or evaluator records.

### Mutable checkout development

Use a separate Pi profile without an installed Harness or a standalone subagent engine. From the canonical
checkout, prepare only its locked runtime dependencies, then explicitly load it for one invocation:

```sh
npm --prefix harness/pi ci --ignore-scripts --legacy-peer-deps --no-audit --no-fund
./bin/install-harness development "$PWD" && pi --no-approve -e "$PWD/harness/pi"
```

The preflight prints `development-mutable`, the checkout commit and whether Harness source has local edits.
It has no release digest; edits can affect later loads. Pi loads the checkout's declared extensions and themes
for this invocation. This does not register the checkout or switch a personal release. The bundled engine can
load as an extension, but it cannot discover the Harness's packaged worker agents through `-e` alone. Use the
[registered package profile](SUBAGENTS.md#select-the-supported-profile) when you need those workers.
If development loading fails, diagnose it; do not treat an installed release as a substitute.
See [Pi's CLI package and resource options](https://pi.dev/docs/latest/cli) and [package commands](https://pi.dev/docs/latest/packages).

## Module path migration

The manifest loads capability-named `*-extension.ts` entries exactly once, including `workflow-extension.ts`.
The retired `jev-extension.ts`, `file-screening-integration.ts`, `screening-bootstrap.mjs`, enrollment UI and
`src/jev/` have no compatibility shim. Replace any explicit retired entry/filter with the complete package or
`workflow-extension.ts` in the intended scope only. A broad `src/*.ts` glob is unsupported. Header-only loading
uses `src/header-extension.ts`, not the old `src/extension.ts`.

Remove explicit extension paths or filters for `src/native-observation-extension.ts` or
`src/bash-stage-renderer-extension.ts`; neither has a replacement. Normal package loading follows the
manifest without a settings change. When reopened in the updated package, old PHP stage calls appear as
ordinary Bash rows, without changing or replaying the saved commands or results. Bash execution and any
separately selected executor are unchanged. Use the complete package and its [subagent viewer](#follow-a-subagent-in-pi)
for current Build and Sync workers. Start a new Pi process at a [safe boundary](WORKFLOW.md#safe-boundary-adoption).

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
runbooks, both licenses, pinned runtime dependencies and the bundled engine's tintinweb attribution. It
rejects development dependencies, tests, check scripts and local configuration. There is no package
installation or publication in that check. Use the checked archive and its own SHA-512 integrity for
separate release qualification; npm pack from an unprepared tree is not a release. The normal `./bin/build`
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
