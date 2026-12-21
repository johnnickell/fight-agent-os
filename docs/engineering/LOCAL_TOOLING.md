# Local tooling across projects

Each repository owns its Docker wrappers, gate and resource configuration. When shared Work, Review, QA or
Land operates on another project, resolve its local instructions and commands first. Do not import Agent OS
services, ingress, schema preparation or an application receipt into a library or starter.

For this repository use [resource lifecycle](RESOURCE_LIFECYCLE.md), [build](BUILD.md) and
[gate evidence reuse](EXECUTION.md#gate-evidence-reuse). The adopted Common, AccessControl, Slim, Symfony,
Laravel, Yii and CodeIgniter implementations expose the same explicit main/worktree command boundary through
their local `docs/engineering/LOCAL_TOOLING.md`; their actual service sets and gates remain project-owned.

## Shared PHP tooling API 1

Agent OS ships the provider under [`scripts/Tooling`](../../scripts/Tooling). The provider runs in CLI PHP
8.4 or 8.5 with JSON, hash and `proc_open`; native runtime commands additionally need POSIX and ctype.
Agent OS's stock wrappers keep their [checkout-local bootstrap](RESOURCE_LIFECYCLE.md#host-php-bootstrap).
The managed installation below supplies the private PHP CLI and provider for the Symfony and Laravel pilots.
It does not install `fight-project`. For assignments using the [project command](PROJECT_ENVIRONMENTS.md),
follow its runbook instead of assembling checkout, Compose and retirement steps. Existing pilot callers and
saved operations use their original native host entry for ownership, reader and mount checks, and retirement.
Do not run that entry in an application container.
Keep container-safe application work on the project's approved PHP paths. Git, Docker, Worktrunk and `lsof`
are required only where the operation uses them. Planning uses Git and works offline after setup without
application dependencies, Docker, system PHP or Python. Missing requirements stop the affected command.

### Install and select an exact provider

Use the Agent OS candidate handoff or release record as the single source for the full Git commit, verified
setup and provider archive digests, and expected pair ID for each qualified platform. Never use a moving branch
or accept a checksum from the same unverified download. This is how the distribution is made from exact Git
objects, including a local candidate before publication. The provider uses the reviewed commit's timestamp
because archiving a bare tree otherwise uses the current time:

```sh
mtime=$(git show -s --format=%cI "$reviewed_commit")
git archive --format=tar --mtime="$mtime" "$reviewed_commit:scripts/Tooling" > provider.tar
git archive --format=tar "$reviewed_commit" scripts/install-tooling scripts/tooling-store > setup.tar
```

Verify `setup.tar` against its recorded digest before extracting it in a private temporary folder. The same
command installs or updates the workstation default. The installer checks `provider.tar` against its recorded
digest, downloads the CLI from the pinned StaticPHP HTTPS path and checks that archive's digest before
execution. It selects the pins maintained by Agent OS, not by either consuming project.

```sh
sh "$setup_dir/scripts/install-tooling" --managed "$provider_tar" "$provider_sha256" "$HOME/.fight-php-tooling"
```

The store must be an absolute, physical path owned by the invoking user with mode `0700`, beneath ancestors
owned by that user or root and not writable by group or others. On macOS, only the standard home-directory
deny-delete rule is allowed on an ancestor. The installer creates the store if its parent qualifies. It does
not change PATH or system PHP, start Docker, edit repositories, or replace an existing pair. Failed setup or
activation leaves the last good default in place; it may retain verified components for diagnosis or retry.
The host entry rechecks the installed PHP executable and provider files against the selected pair before use.
The store is not a defense against its owner or root. Use it only under a trusted local account.

The current supplier pins are PHP 8.5.13 for Apple silicon and Linux arm64/x86-64, and PHP 8.5.8 for Intel Macs.
These are interim pins, **not** the 8.5.14 security patch. [TASK-00782](../../planning/tasks/00782-TASK.md)
owns enabling verified patched archives platform by platform. A pin in source does not prove execution on
that platform. Consult the candidate record before adopting it on a particular platform.

#### Discover, run and recover

In either project, the existing local wrapper should resolve the default once, from the host. For example,
from either checkout a planning wrapper uses the same probe:

```sh
tooling="$HOME/.fight-php-tooling/fight-tooling"
"$tooling" discover active 1 planning
```

Discovery is read-only and needs no Git checkout, Docker or network. It emits JSON with `pair`, `api`,
`capabilities`, `provider_sha256`, `platform`, `php`, `cli_archive_sha256` and `cli_sha256`. Pass `-` to ask
only for API compatibility. Require the exact capabilities used by the action, not just API 1. For configured
mount retirement, for example, require `retirement,consumer-recheck,configured-mounts` in addition to the
capabilities used by the rest of the wrapper. When a recovery file survives the runtime directory, pass that
exact file to `MountGuard::check` and also require `protected-files`. Older API 1 pairs can still serve
operations that only protect directories; they cannot qualify exact-file cleanup. A missing API, capability
or pair exits nonzero with a diagnostic.

Read `pair` from the JSON. Use it, not `active`, to start the project's PHP entry on the host:

```sh
"$tooling" run "$pair" 1 planning "$project_root/scripts/planning.php" "$@"
```

Here `scripts/planning.php` stands for the project's existing PHP entry, not a path supplied by Agent OS.
`run` supplies the selected canonical provider directory as `FIGHT_PHP_TOOLING` and the exact ID as
`FIGHT_TOOLING_PAIR`; it forwards arguments and the project's exit status. Load that provider's
`bootstrap.php` in the project entry. Save the pair and provider/CLI identities with the **existing** operation
or recovery record before side effects can start. On resume, pass the saved pair to `run` without consulting
the default or replacing any original ownership evidence. Legacy registrations without a pair continue through
their original qualified recovery path. A blocked provider operation must retain its affected paths and state;
independently authorized native Docker shutdown must remain available through the project's own command.

To roll back new work, run `"$tooling" activate "$previous_pair"`. This checks API 1 and the pilot capabilities
before switching the default; it does not change outstanding work. Keep pairs referenced by unfinished work.
If an exact pair is missing, restore it with its original verified setup and provider archive as below. If
integrity is the issue, retain the affected installation for diagnosis; do not overwrite it or substitute a
new pair in a recovery record. Restore clean bytes into a separate qualifying store if necessary after
checking the original ownership evidence and use that store's launcher to select the **same** pair.

#### Shared CI action

On GitHub-hosted Linux x86-64, check out the project at the intended commit and call the shared installer.
For independent verification, grant the job `contents: read` and use a full **action commit** from the
Agent OS qualification handoff. That pin controls the installer code, not the kit. Updating a compatible
kit does not require a consumer workflow edit.

```yaml
- id: tooling
  uses: johnnickell/fight-agent-os/.github/actions/setup-fight-tooling@ACTION_COMMIT
  with:
    api: '1'
    capabilities: planning,retirement,consumer-recheck,configured-mounts,protected-files
    kit: ${{ vars.FIGHT_TOOLING_KIT }}
```

Name only the capabilities the job needs. `subject` defaults to `github.sha`; set it to the exact PR head
if checkout explicitly selects that head instead of the merge commit. Both TASK-00040 pilots can use the
same override, `{"tag":"…","commit":"…","manifest_sha256":"…"}`. Symfony replaces the temporary
`AGENT_OS_PHP_TOOLING_RELEASE` adapter; Laravel replaces its temporary `setup-ci-tooling` helper. Keep the
configured `FIGHT_TOOLING_KIT` during qualification. Do not enable channel-based work until a compatible
kit has been promoted and the project's owner has qualified its commands. Linux arm64 and macOS are not
covered by this CI action; workstation qualification is separate.

Without the optional override, new work uses `stable` (`channel: preview` opts into preview). The action
reads [one supplier channel record](../../.github/tooling-kit-channels.json) from the official Agent OS
repository at the observed `develop` commit. An empty or invalid entry fails; it never falls back to another
channel or the latest release. After separate qualification and approval, the Agent OS maintainer promotes a
kit by changing the chosen entry to its exact tag, commit and manifest digest in one reviewed change to
`develop`. Roll back by restoring that channel's previous exact entry, leaving the other channel alone.
Publishing a kit does not promote it. Both channels are unpromoted for this pilot.

The action uses the built-in workflow token for official GitHub API reads and never sends it to public release
asset URLs or their redirects. A rejected read reports the operation, HTTP status and available request ID and
rate-limit fields, not the response body or credential.

**Independent verification** (the default) selects for the current attempt, even on a GitHub rerun. Use it for
checks whose rerun starts from scratch and does not continue any earlier external or durable effects.

**Linked work** must keep its original kit. Set `linked: 'true'` on the same action call and add `actions: read`
to the job's `contents: read` permission. Use one linked invocation per non-matrix job. On attempt 1 the action
uploads the exact selection before installing or letting later steps run. On a retry it requires that job's
original artifact in the same GitHub run. It ignores a newly offered override or channel, rechecks the saved
kit and installs it on the new runner. It never overwrites a checkpoint. A lost, expired, ambiguous or invalid
checkpoint stops linked work, even if earlier effects cannot be determined. A whole-workflow rerun is not a
recovery guarantee. Do not switch to independent verification or start a new run to get past a recovery hold.

The launcher is job-local. Keep the emitted `selection` and `identity` in existing operation evidence when
work must survive beyond the GitHub run or artifact retention. If a linked checkpoint becomes unavailable,
recover the exact JSON and its run and subject from trusted evidence; hold the operation if that evidence or the
exact kit is missing. Do not synthesize an artifact or choose a replacement kit. For an authorized separate
recovery run with that trusted JSON, the [legacy exact restore action](https://github.com/johnnickell/fight-agent-os/blob/1ac1171a617b5685f516752f91184d9f4c890813/.github/actions/setup-fight-tooling/action.yml)
accepts `mode: restore` and `saved-selection` without a `kit` override. Keep any old in-flight workflow on its original
pin and recovery procedure; its artifact format and actions are unchanged. New consumers do not copy that protocol.

The [supplier workflow](../../.github/workflows/tooling-kit-qualification.yml) calls the shared action and checks
its results without managing its checkpoint. The [flow diagram](tooling-kit/README.md) shows the action boundary.
Neither a supplier qualification nor this guide authorizes consumer rollout.

The [immutable selector pilot kit](https://github.com/johnnickell/fight-agent-os/releases/tag/tooling-pilot-0a78c36)
contains API 1 `verification-selection`. The action pin for the original, caller-managed qualification below is
`1ac1171a617b5685f516752f91184d9f4c890813`. The kit source is
`0a78c365db470680716159f25593467c8f371110` and its manifest SHA-256 is
`6ae95a47eca8b21f71d01bc9884d261e887672124f7e98df7c5c5b0f8a25e74e`.
[Draft #586's hosted qualification](https://github.com/johnnickell/fight-agent-os/actions/runs/50546237475)
installed and ran PHP 8.5.13 with the exact Linux x86-64 pair on both attempts:

| Identity | SHA-256 |
|---|---|
| API 1 pair | `372fa65551101730e98f1c11ec1f09d3b1d80a628029cffe8363cb62e3df3169` |
| Provider archive | `2fc1af216a2a715b5c6152ff02faf74a0835630d456fdd970194269ad124b65a` |
| PHP CLI archive | `4ca44366c128abdde7a1ce8f26dfcde0f6d26e7c1a6f224f02c01dbdc0eeb35f` |
| PHP CLI executable | `068e7e9ff91bc26ae1d9f1c37f751e5b27a510e5008f51d9896fa3f52521c03b` |

Both attempts ran the installed selector fixture and refused an unavailable capability without publishing
installation outputs or environment changes. The retry restored the original artifact without resolving
again. This supersedes the earlier retry that downloaded the artifact but could not load it. Separate
hosted fixtures showed that a [recorded failure before selection](https://github.com/johnnickell/fight-agent-os/actions/runs/50547307170)
can retry, while a [completed selection without an available checkpoint](https://github.com/johnnickell/fight-agent-os/actions/runs/50547307296)
holds. The second fixture skipped upload on purpose; no existing artifact was removed. This kit remains an
explicit pilot override; neither channel was promoted. The [Linux ingress supplier](tooling-kit/pilot-ingress.md)
at `10ede6027cb8bc6f8816d93cf6d2260b0e846b46` is separate from the action and kit. See
[TASK-00772](../../planning/tasks/00772-TASK.md#completion-notes) for the planning publication and starter results.

#### Manual exact restore

For workstation recovery or a supported host outside the GitHub action, read the reviewed candidate or release
record for the platform, full commit, digests and pair. Obtain those exact archives and verify `setup.tar`
before extracting it. Use native Git, curl, tar and SHA-256 tooling:

```sh
sh "$setup_dir/scripts/install-tooling" --exact "$pair" "$provider_tar" "$provider_sha256" "$private_store"
"$private_store/fight-tooling" discover "$pair" 1 planning
```

`--exact` refuses mismatched platform artifacts and never changes the default. Record the returned identities
in the job log and use the explicit pair for every step. The same command restores a missing pair in a
workstation store without changing active work. Both use the recorded bytes, not a branch tip or a local
maintainer's choice. Restore may require network access to obtain the original CLI archive; discovery and run do not.

#### Existing exact provider-only installs

`install-tooling ARCHIVE SHA256 EXISTING-PRIVATE-STORE` (without a mode) remains the provider-only interface. It verifies the archive before extraction and
writes the flat provider tree and an installation receipt under a new digest directory. It does not activate a
global version, edit Git registrations, or start Docker. The entrypoints check the store, private digest and
provider directories, receipt and owned regular files again before loading an explicit pin. The archive checksum
establishes the installed bytes; the private store protects them afterward. This does not protect against the
store owner or root rewriting the installation. Consumers must qualify their pin before loading `bootstrap.php`
and calling `Fight\Tooling\Provider::require(1, $capabilities)`.

For `./bin/build`, the project must make that installation visible to `web`. If the project mount gives it a
different absolute path inside `web`, set `FIGHT_PHP_TOOLING_WEB` to that path alongside the host pin in
`FIGHT_PHP_TOOLING`. Both must select the same digest and independently pass the store checks. The provider
does not mount paths from the host.

For these legacy installs, upgrade or roll back by selecting the exact retained provider directory and
checking its capabilities. Do not move or rewrite a locator,
registration, ingress proof or saved cleanup intent. An explicit bad pin fails; it does not select the bundled
copy. Only the provider checkout defaults to bundled code. Distributing a published archive and adopting it
in starters are separate actions. An older pin may still support offline Planning or checkout selection; commands
that need `runtime-workflow`, `ingress-workflow`, `build-workflow`, `consumer-recheck` or `configured-mounts`
stop when the pin does not advertise the required capability.

### Check host readers immediately before removal

Discover `host-readers` with `./bin/planning-check --setup` in Agent OS (bundled or with an installed pin),
or read `Provider::CAPABILITIES` through the consumer's qualified native tooling launch. Consumers must
call `Provider::require(1, ['host-readers'])` before using
`MountGuard::requireIdleHost($root, $path, $operation, $targetClass)`. It accepts one canonical file or
one directory tree. It holds deletion for an open reader, writer or working directory, or when visibility
is unknown. On macOS it ignores same-account, read-only file or directory handles only when the sharing
process is verified as Apple's Virtualization executable and has Docker Desktop's `Docker.raw` disk open.
`MountGuard::hostReaders($root, $path)` returns the observation (`open`, `idle` or `unknown`) and its
reason for read-only diagnosis. Do not treat a missing target as `idle`: the caller must separately
prove absence on a retry. Qualify mounts and aliases separately: a directory scan does not follow symlinks
or cross mount points. Use the same native account and host as the cleanup; a container cannot certify
macOS host readers.

The scan must see a temporary read on the exact target. It uses the C locale for native `lsof` output,
regardless of the caller's locale. A pathname that `lsof` reports ambiguously holds as `unknown` when
no other reader is confirmed; closing readers alone does not resolve that hold. Exit 0 or 1 alone is not
evidence. On Linux, a filesystem-stat warning is separate only if an unchanged kernel mount table identifies
one warned mount on a different device, outside the target and its ancestors, with no mount nested in the target.
Unknown diagnostics, missing target visibility and unproved scope (including macOS filesystem warnings)
hold the target. The check is a snapshot of native visibility, not a lock or proof about hidden processes on
an untrusted host. Agent OS keeps its configured mount and alias checks, ownership, hard links, and storage
rules. It checks directory targets between the two configured-mount snapshots (`consumer-recheck` and
`configured-mounts`); it does not scan on startup, status, logs, or a stop that has nothing to delete.

An older provider reports the missing capability and holds the affected deletion, not already-completed
Docker teardown. Restore access or release the reader and repeat the original command. For new operations,
rollback may select the earlier compatible pair and its matching caller. For interrupted operations use the
saved provider and CLI pair; if either is missing, restore it rather than editing the saved intent or switching
that operation to the active default. Do not fall back to suppressing warnings. Archive installation and
consumer rollout do not change a managed channel.

### Check hard links before retiring a dependency install

For dependency retirement, require `Provider::require(1, ['dependency-hard-links'])` before calling
`Provider::requireConfinedHardLinks($files)`. Pass the regular-file entries from the existing physical
walk of **one** eligible install directory, keyed by path, with `dev`, `ino` and `nlink` from `lstat`.
Do not follow symlinks or combine install roots. The provider throws if the number of distinct names
for a file does not match its link count, or if the observations disagree. An older pin reports the
missing requirement as an incompatible provider and holds dependency removal. Leave saved settings
and recovery state in place; select an exact compatible pin explicitly to retry.

Agent OS uses this check for both delivered-worktree finish and human QA down. The caller still owns
root eligibility, symlink and special-file restrictions, ownership, mounts, live readers, and deletion.
Run the check again with the fresh inventory before deleting a root; compare that inventory, including
link counts, with the original. The provider does not walk or delete files or alter their permissions.

### Command and effects boundary

| Project entrypoints | Provider interface | Keep in the project |
|---|---|---|
| `runtime`, `up`, `down`, `exec` | `CheckoutSelection`, `RuntimeWorkflow`, `MountGuard` and `DockerRetirement`: select, prepare, inspect and retire | Compose services, locators, resource admission, readiness, storage and checkout policy |
| `ingress` | `IngressSupplier` finds the original checkout, orders readiness, leaf, deployment and live checks, and retires an unused leaf | Supplier registry, proof, approved hosts and routes, release of the route, certificates and enrollment |
| `build` | `BuildPhases` runs the project phase list in order, stops on the first failure or signaled child, and qualifies stable success receipts | Gate inputs, evidence schema selection, required phases, tests, artifacts and coverage |
| `planning-check`, `archive-planning` | `PlanningCommand` dispatches offline validation, explicit `--write` and exact archive selections | Planning metadata, generated views, archive eligibility, link repairs and write policy |

Do not use a capability check as authority. A project passes exact protected paths to `MountGuard` and
only supplies already-admitted resources to `DockerRetirement`, with a fresh identity callback. Keep
intent and recovery in the original store and use the existing guarded Worktrunk path for source and refs.
Prove ownership of selected resources before mutation and inspect actual consumers of protected paths, including
foreign containers. A known unselected image does not need an ownership proof just because it exists. Retain
ambiguous selected resources and hold unresolved relevant mounts; names alone do not prove ownership. The
common retirement code does not grant storage disposal, publication, Git hook or ingress permission.
After publication and other preparation checks, the final consumer check qualifies two Docker mount inventories
with host checks between them. A peer can restart if both observations prove separation and agree on the Docker
endpoint and daemon, container membership, mounts, storage metadata and physical path identities. A missing
bind still holds removal if its container is running or restarting in either observation. Agent OS then
checks selected Docker absence, including resources not attached to a container. A remaining resource holds
removal; it does not authorize another teardown. Agent OS rechecks the source, ref, locator and finish proof
before deleting a human QA cache or invoking Worktrunk. It
rechecks the expected Git and filesystem outcomes and both proofs before deleting saved state. Before removing
each dependency install, it also rechecks that tree's inventory and native protections. These are snapshots,
not an atomic check and delete. Exact-file checks admit only canonical existing regular files. They hold on a
configured bind of the file, a detectable hard-link alias, a parent mount or a change observed during the
check. A proven disjoint sibling mount does not hold the file; do not pass the shared parent as a substitute.
These checks cannot detect an old object still mounted after its configured path was replaced. Stop affected
containers before relocating mount sources, as required by the
[trusted-local contract](../../planning/tasks/00779-TASK.md). See the
[runtime ownership trace](resource-lifecycle/README.md#shared-tooling-at-the-removal-boundary).

The existing wrapper arguments still apply. Runtime usage is in `./bin/runtime --help`; an invalid or
ambiguous checkout returns nonzero without switching to main. Planning and archive return `2` for invalid
arguments, `1` for validation or execution failure, and `0` for a successful validation, preview or explicit
write. Build returns nonzero on a failed phase and cannot reuse stale or altered evidence. Native tooling
prints diagnostics to stderr; an isolated down or finish can also report structured JSON on stdout. A held
finish reports Docker, source, Git registration and locator-directory status independently. `unknown` means
absence was not verified, not that a removal should be retried against a different target. For interrupted,
held or partly completed effects, follow [the exact-path recovery procedure](#resume-interrupted-agent-os-cleanup).

## Worktree layout support

Resolve the target's canonical main checkout through Git common-directory and registration metadata, even from
inside a linked worktree. Use an existing checkout's exact registered path and the owning target's runtime
commands. Keep the run ledger, reports and handoffs under the target's canonical `.runs/`. An explicit
checkout selection does not make that checkout disposable.

The target opts in to new sibling allocations with a regular `.config/fight-worktree-layout` containing
`sibling-v1` on its own line. Agent OS opts in. Allocate source at
`<main-parent>/.worktrees/<main-basename>/source/<slug>`; the target places its settings, locator, output and
Compose cache under the adjacent `runtime/<compose-project>`. Do not mount their shared parent or link
through main. Keep shared ingress and its certificates under the existing supplier owner.

Native Agent OS Build and Work use this declaration when they need a new isolated checkout. If you are
allocating manually, first verify the canonical `main`, the vacant unaliased `checkout` calculated from that
layout, and the approved `branch`, then use:

```sh
wt -C "$main" switch --create "$branch" --base develop --path "$checkout" --no-cd
```

Run with the explicit path rather than overriding Worktrunk's global template or moving a registration.
Qualify effective startup hooks and check the returned registration, branch and head. Do not clobber an
occupied path. Explicit user selections and existing run bindings take precedence. Sync recreating a removed
checkout uses the current allocation rule for that new native registration, on the same verified PR branch;
a retry uses the recorded recreation path. Human QA selects an existing checkout first and uses the layout
advertised by its operator checkout only for a fresh allocation.

Preparation pins the exact path-derived Compose identity and runtime in `locator.json`. Inspect it with
`bin/runtime inspect --worktree /absolute/checkout`; a surviving locator can resume teardown after source
removal. Legacy registrations keep their `var/worktrees/<project>` configuration and `.runs/compose/<project>`
cache. Competing state or an alias is a hold, not a migration request. To roll back new allocations, remove
the declaration but retain both readers and leave existing paths and locators alone. Targets without the
declaration keep their own previous allocation and teardown procedures. Do not adopt Agent OS commands for them.

Use `bin/down --worktree /absolute/registered/checkout` before qualifying source removal. Follow the target's
[resource retirement procedure](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task). After delivery
verification and durable outcomes, run guarded `bin/runtime finish` from the canonical safe checkout. Use
plain `finish` only for worktrees known not to be enrolled. For enrolled worktrees, run finish inside
`with-retirement` using the saved proof: use `registered` for source removal or `removed` to resume
saved-state cleanup. If proof is unavailable, stale or foreign, keep the affected source and registration
or saved state; independently eligible Docker and ingress cleanup may continue.

### Resume interrupted Agent OS cleanup

Keep the original absolute checkout path, Compose project, published OID and PR, and the surviving outcome
record in the existing handoff. Keep the runtime's `locator.json`, `down.json` and any `finish.json` in their
original location until cleanup is verified. Record the last command and which effects are still unknown.

Use a canonical safe checkout containing the recovery implementation. Inspect the original path and project with
`./bin/runtime inspect --worktree "$checkout"`; check Git registration, the local ref, and the saved state too.
If the path and project still match, resume with `./bin/down --worktree "$checkout"`, then repeat the
[original guarded finish command](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task) with the same
outcome, OID and PR. Use the original supplier's retirement proof for enrolled worktrees. Human QA resumes
with its original exact checkout using [its own down command](HUMAN_QA.md). For cancellation, run scoped
down and retain unpublished or unclear source unless it qualifies under the existing source guards.

Setup saves one versioned allocation record in the native account's private `~/.fight-runtime-recovery/` store,
not under `.runs/`, source, generated configuration or their configured Docker bind parents. It records physical
Git and runtime identities, the Docker daemon, Compose project, and observed resource identities and mount
paths. It contains no settings or credentials and grants no authority on its own. Main does not use it.
Standalone `bin/harness-check setup` creates the same record and a teardown locator before the first
isolated image build, without writing application settings or starting services. Later `bin/runtime setup`
continues the same allocation. You can also run exact-path `bin/down` without preparing the application.
If the recovery record is missing and output survives, standalone setup refuses to build. Down still
holds registered output. Restore the original record rather than creating a new one. After verified down,
if application settings remain, run `bin/runtime setup` before another Harness build.
Other repositories can use the same [registration and inspection code](../../scripts/Runtime/Recovery.php) with
their own installation and Compose configuration; this does not adopt runtime tooling on their behalf.

`inspect` is read-only. Its `recovery.phase` reports `preparing` for unfinished configuration, `changing` for an
unsettled Docker operation, `ready` for an observed allocation (not HTTPS readiness), or `cleanup` for saved
teardown intent. Use `bin/runtime setup` for unfinished configuration. If `changing` has no hold and you
want to keep using the runtime, repeat the selected runtime command. If you want to retire it, run the
exact-path `bin/down` instead. If the interrupted Docker command is still running, let it finish before retrying.

Recovery checks the same evidence after a successful command and after an interruption. A new or changed
image tag needs both an exact destination saved before Docker ran and the pending build's label on the image.
Direct builds use explicit `-t` or `--tag` destinations. Compose uses the local outputs in its read-only build
plan and checks the matching service's label. For `run` and `up`, Compose first resolves the selected runtime
services, including their dependencies unless `--no-deps` is set. A service image used as a build context can
still be built with `--no-deps`; that flag skips runtime dependencies, not build inputs. A separate tag on the
same image does not qualify. Unsupported build syntax and older pending records without exact destinations
cannot establish ownership of a changed tag. Keep the tag and the record for the original owner to resolve; do not retry by
removing tags by prefix. A direct `bin/runtime docker run` can add a container only if it carries that run's
one-use label. Compose startup can also build images and create containers, networks and volumes.
Changed containers must carry the pending Compose input path in Compose's own labels. New Compose networks and
volumes must carry the pending command's label. Already observed networks and volumes keep their existing labels
so an ordinary retry does not recreate them. If Compose replaces one of those objects in place, recovery holds
it rather than adopting it; use verified down before a planned storage reconfiguration.

A remove command cannot establish ownership of a new object. A matching name or allocation label alone is never
proof of a change. Leave mismatches and pending evidence intact while the original owner resolves them. The next
authorized command discards only the recorded Compose input, even if the interrupted write left it incomplete.

Down saves the original output directory's device and inode, or its absence, before Docker cleanup. If output
is held, retrying never adopts another directory at that path. Keep a substitute intact; restore the exact
original directory only if you can do so without displacing any data. If the record never established its
identity, leave surviving output for its owner. The first cleanup intent does not require writing generated
configuration. An existing intent can be replayed while its private slot is read-only, but closing it needs
write access. See [what down checks and when](resource-lifecycle/README.md#registered-cleanup-after-interruption).

An older standalone build can leave an unlabelled tag even though setup never wrote a record or locator.
Leave it in place and give the resource owner the exact checkout, project, tag and image ID. They must
establish ownership independently; there is no locator to restore if one was never written. If a record
or locator did exist, restore that original evidence. Do not create replacement evidence for a surviving tag.

A missing path, a matching Docker name or an exit code is not proof. Restore access to the original private store
or select the original daemon when reported; do not replace the record, change permissions on a peer, or trust
an aliased path. A changed Git, runtime or Docker identity holds dependent cleanup. `inspect` still gives native
inventory when the recovery comparison reports a hold. A pinned legacy locator can still substantiate scoped
Docker shutdown when an unsafe store has no evidence of a pending registration and the selected inventory is
independently verified as unversioned. Restore the original store before retrying the retained effects.
An invalid legacy model keeps holding output even after Docker is empty; restore the original valid model
before retrying. See [legacy retirement](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task). Without
matching evidence, retain surviving objects rather than sweeping by name. Apply the [configured mount checks](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task)
for trusted local development. An unresolved running host path holds the affected deletion; still retire eligible
scoped Docker resources and report the retained paths and what would clear the hold. Verify stopped containers, volumes,
networks, task image tags and builder resources, as well as source, Git registration and saved state. Do not
stop a peer to clear a hold, recreate source, redirect by branch, prune, or fall back to direct Git removal.

The guarded Worktrunk remover rechecks exact native hooks and source ownership. If the canonical target has
not yet adopted `bin/down`, keep the application source hold; a provider's remover is not permission to bypass it or copy
an unreviewed command into an active main checkout. Explicitly owned generated Git fixtures with no runtime
may use the shared remover's narrow [runtime-free fixture mode](RESOURCE_LIFECYCLE.md#runtime-free-qualification-fixtures),
which qualifies native absence and preserves source/hook guards rather than inventing a down command.
Independent Docker effects may still be retired through their existing owning command. Never redirect removal
to a provider or another project.

A normal target `bin/build` validates planning freshly and reuses only its own qualifying application receipt.
Use `--force` for deliberate fresh application execution. Shared Docker layers and local gate evidence are
separate caches: down retains shared layers, while removing/recreating the runtime does not invalidate application
receipt reuse. Report fresh planning, reused original application evidence and independent acceptance
separately. Review/QA requirements and publication authority remain unchanged.

For recreating a published application TASK after its original cleanup, see [human QA operations](HUMAN_QA.md).
The candidate `bin/qa up/list/down` layer uses these same supplier paths. Work's bounded macOS/Herd browser
qualification is recorded in TASK-00556; independent acceptance remains pending. Explicit end-of-session QA down does not alter Land's original cleanup timing.

This rollout uses isolated feature worktrees and existing engineering instructions without new TASK documents.
It covers Common, Agent OS, AccessControl and the five starter projects. `epic-legacy` is excluded by the
user's current scope. Implementation and direct qualification do not establish independent Review/QA acceptance.

<a id="qualify-a-live-docker-mount-on-orbstack"></a>

### Historical OrbStack mount experiment

This experiment documents the risk accepted in [TASK-00779](../../planning/tasks/00779-TASK.md). It is not
an acceptance test, a removal prerequisite, or permission to inspect peers. Follow the current configured
mount checks in the [resource lifecycle guide](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task).

**The configured path can point to the wrong directory even when it exists.** On macOS 26.6.2 arm64,
OrbStack 2.2.5 and Docker Engine 29.8.2 (Linux arm64), an independent observer distinguished the two
controlled live backings for both direct binds and `local` volumes bound to a host directory. This is
fixture evidence, not a new cleanup check or permission to probe peers or remove source.

This experiment predates the [trusted-local configured mount contract](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task).
The production [mount guard](../../scripts/Tooling/MountGuard.php) checks configured direct binds and
host-backed volumes against the current physical paths. It does not attempt the live-backing experiment
below, start observers or execute code in peers. Stop affected containers before relocating a mount.

#### Repeat the fixture qualification

Use a private scratch directory outside the checkout, separate source and runtime fixture roots, and a
third sibling for unrelated data. Confirm `docker context show` is `orbstack`, and record `sw_vers`,
`orb version` and `docker --context orbstack version`. Use only fresh names and tracked IDs for fixtures
on that daemon. Use an already-local shell image with `--pull never`, no network, no added capabilities,
no host PID namespace and no socket mounted into a container. If the selected daemon, image or ordinary
permissions are unavailable, record **unknown** and stop rather than substituting a peer or adding privilege.

1. Put a synthetic marker in the unrelated directory. Start an owned reader as a non-root user (the
   probe used `65534:65534`) with a read-only destination `/probe`. For a direct bind use
   `--mount "type=bind,src=$source,dst=/probe,readonly"`. For a host-backed directory volume first use
   `docker --context orbstack volume create --driver local --opt type=none --opt o=bind --opt "device=$source" "$volume"`,
   then use `--mount "type=volume,src=$volume,dst=/probe,readonly,volume-nocopy"`. Run both variants.
   Have the reader open `/probe/marker` before the first observation. Check both a fresh pathname read and
   the original open descriptor as fixture ground truth only; do not use their contents for the decision.
2. Inspect the exact full container ID, state, PID, start time and mount at `/probe`. For a volume, also
   record its driver and options; the inspected `_data` path and `device` option are not live backing proof.
   Run a second container with `--pid "container:$id"` and the same numeric user, `--cap-drop ALL`,
   `--security-opt no-new-privileges` and `--network none`. This joins only the owned fixture's PID namespace,
   not its mount namespace. Read the subject's mount namespace link (`readlink /proc/1/ns/mnt`),
   the exact `/probe` record in `/proc/1/mountinfo`, and `stat -Lc '%d:%i %F' /proc/1/root/probe`.
   Reject an unavailable view, ambiguous destination or unaccounted nested mount. In the tested records,
   Linux reported the backing path in the mount's root field on `virtiofs`. Independently mount each known
   candidate path read-only in a fresh container on the same daemon and compare device, inode and type
   there. In these fixtures the same `virtiofs` filesystem gave equal identities for the same object.
   Don't compare Linux inode numbers directly with macOS numbers. On macOS resolve the candidate paths
   and use `stat -Lf '%d:%i' "$path"` on the relevant entries and ancestors of both protected roots.
3. Start another reader from a fresh unrelated path. Without restarting it, move its source directory
   into the protected source root and put a new ordinary directory with a different marker at the old
   path. Repeat step 2 against both host directories, then move the replacement aside and repeat with the
   configured source missing. The live object matched the moved original in both states, not the
   replacement. Restore the fixture replacement and restart only this owned reader: the full container ID
   and its configuration stayed the same, but the start time, mount ID and backing changed. The fixture
   then read the replacement. For the stopped control, stop a different owned unrelated reader before
   removing its marker and directory; check that it has no running PID and that the missing component is
   under a readable, searchable and physically disjoint parent.
4. For a parent reader, bind through a symlink to a directory containing a protected child. Match the
   live root to a fresh reference of the real parent and resolve the child's host ancestry. Use the same
   observer to verify that the protected child is visible at its relative path under `/proc/1/root/probe`:
   compare its device, inode and type with a fresh reference to the child and rule out nested mounts.
   The reader's pathname and open-descriptor marker reads only confirm ground truth. In the retained
   controls, the live roots matched the real parents and no nested mounts were reported. The child was
   beneath each parent on the host, and both readers could read its marker. The observer recorded the
   parent identity, not a separate live child identity. For a file bind, link the marker into the protected
   runtime root, start the reader, then
   unlink only the outside name. The kernel printed `//deleted` but the live identity matched the surviving
   link in a fresh reference bind. Compare that with a live bind whose host ancestor has mode `000`:
   macOS reported permission denied even though the observer could still stat the live root. Restore only
   the fixture's permission for teardown. Clean up only the named fixtures and their scratch files; verify
   the containers and volumes are absent. Do not run guarded finish or remove any protected checkout in this probe.

Docker's archive `HEAD` endpoint was not a substitute for the observer. For a direct bind it reported the
replacement's metadata while the reader still saw the original, then returned `404` when the configured
path went missing. For the running host-backed volume it reported the original's metadata even when its
configured path was absent; it returned `500` for the stopped missing-volume fixture. These responses do
not give a stable host identity or prove separation. The `/proc` observation also depends on ordinary
access to the correct process and on a verified mapping from the live filesystem to macOS. This method
has not been qualified for arbitrary peers, other users, mount namespaces, drivers or platforms.

| Observation | Experimental classification, not cleanup policy |
|---|---|
| Live object independently matched the unrelated fixture and all visible backing paths were physically outside both roots, with aliases and descendants accounted for | **Separate** in the controlled fixture. A different root inode alone does not rule out protected descendants, nested mounts or hard links. |
| Live object matched the original moved inside either protected root, even though the configured path was replaced or missing | **Overlapping**. Retain the protected paths. |
| The live root independently matched the real parent and the protected child was verified visible under that mount | **Overlapping**. Resolve aliases by identity. If the child's relationship to the parent or its visibility is not established, classify as **unknown** and retain the protected paths. |
| The live file independently matched a surviving protected hard link | **Overlapping**. Retain the protected paths. |
| Exited fixture had no running mount, and an absent source or `local` device was proven disjoint by its resolved ancestors | **Separate** for that stopped fixture, not for any other consumer of the same volume. The guard at the time only applied this exception to direct binds. |
| Unreadable or unsearchable ancestor, dangling alias, `//deleted` without independent identity, unaccounted hard links or mounts, or missing/inconsistent view | **Unknown**. Retain the protected paths; continue independently eligible scoped Docker teardown. |

In the rename control, the container, namespace, mount ID and backing inode stayed the same as the backing
moved into a protected root. In the restart control, the namespace number was reused. These observations
explain why a repeat of Docker inspection cannot uncover every backing change. They do not add a live-object
check to the current trusted-local removal contract.
