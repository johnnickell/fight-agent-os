# Local project domains

The local Fight installation owns `var/local-ingress/hosts.json` in its canonical
Git checkout. Worktrees share that file. It records explicitly enrolled project
roots, each project's `local.{domain}` namespace and native Checkout UUID bindings.
It is ignored local configuration, not a resource inventory or hosted database.
Git and Docker remain authoritative for source and running resources.

The [registration flow and source traces](local-domains/README.md) describe the implemented local boundary.

## Install and enroll

Use a maintained Fight checkout as the local supplier. `bin/local-domain install`
writes a user-local pointer at `${XDG_CONFIG_HOME:-$HOME/.config}/fight/local-ingress.json`.
It never installs trust, changes DNS or starts services. `FIGHT_INGRESS_SUPPLIER`
can explicitly select a supplier for one invocation without writing that pointer.
The [shared installation](PROJECT_ENVIRONMENTS.md) provides `fight-local`, which uses Node's built-in
modules to select the physical supplier and run its own `bin/local-domain` from any checkout. Run
`fight-local --help` for launcher help or `fight-local plan --help` for the configured supplier's commands.

Preview the exact namespace and checkout, then apply the returned plan path:

```sh
./bin/local-domain plan --namespace local.fight-agent.dev --primary
./bin/local-domain apply /absolute/path/printed/by/plan.json
```

For another application add `--project-root /absolute/canonical/app`. Projects that do not share a zone
choose their own domain; framework starters ship no invented public domain. To bind
an isolated checkout explicitly, replace `--primary` with `--worktree /exact/path
--task TASK-NNNNN`. The actual TASK record must exist in that checkout. Only one
checkout may own the base name. Preview/remove retires one binding, preserving
project enrollment, trust and application data. Empty project enrollment still
reserves its namespace; edit it only while no consumers or resolver enrollment remain.

### Share an enrolled zone with another repository

Only the local operator can make this change. Select the exact canonical path of the enrolled zone owner.
Before sharing a zone for the first time, bind the owner's primary checkout with `plan --primary` and apply.
For example, Home keeps `https://local.nickell.app`, and the assigned Jobs repository gets
`https://jobs.local.nickell.app`. Neither a DNS result nor the wildcard certificate grants a route.

Before the first assignment or reservation, arrange a compatible rollout with the supplier owner. Upgrade
registry readers and gateway launchers, including the zone owner's, and adopt the matching ingress supplier
for its existing front-door mode. The first apply upgrades a version 1 registry to version 2; readers
that only support version 1 reject it. A compatible cross-repository assignment or reservation does not
lower a version 3 registry. Refresh the zone owner's running gateways with compatible launchers before
enabling shared-zone checks, so they offer their binding ID. Do not restart or reconfigure shared services
as part of registration.
For an external front door, qualify exact-name TLS passthrough for each intended name. In Herd mode, render
and review the owned include using the [scoped ingress procedure](LOCAL_INGRESS.md#scoped-task-preparation-and-retirement).

```sh
./bin/local-domain plan --project-root /absolute/nickell-home \
  --app-slug jobs --app-project-root /absolute/nickell-jobs
./bin/local-domain apply /absolute/path/printed/by/plan.json

# Reserve without enrolling a repository or creating a route:
./bin/local-domain plan --project-root /absolute/nickell-home --app-slug recipes
./bin/local-domain apply /absolute/path/printed/by/plan.json
```

Confirm the owner, namespace, slug, target repository (or no target), and derived names before apply. A slug
is one lowercase DNS label, up to 41 characters and short enough to keep the longest derived hostname
within 253 characters. It starts and ends with a letter or digit. `local`, Mailpit names (`mail` and `mail-*`),
and the standard TASK label and its suffixed forms cannot be used as app slugs. A reserved or assigned slug
cannot be claimed again; existing enrollments cannot be moved into a zone through assignment. Ordinary
`--namespace` enrollment cannot share or overlap an existing zone.

Assignment enrolls the repository but binds no hostname and starts no services. Apply saves both repositories'
primary Git UUIDs and Compose project names. It creates the assignee's UUID in its native Git metadata if needed;
preview makes no change to either repository. Later binding checks that UUID without pinning the repository to
an old commit. A replacement repository at the same path or a changed primary Compose project requires explicit
re-enrollment by the local operator; do not copy an old identity marker into a replacement. Run
`plan --project-root /absolute/nickell-jobs --primary` and apply it to bind the primary checkout. Use the
existing worktree flow with the assigned repo as `--project-root`. The native checkout label remains
`task-{five-digit TASK number}-{10 lowercase hexadecimal characters}`. The zone owner's worktree uses
`{wt-slug}.local.{domain}`; an assigned app's worktree uses `{wt-slug}-{app-slug}.local.{domain}`. Both
are one label beneath the zone. They reuse the same DNS enrollment and base/wildcard leaf; neither changes
when you add an assignment. The supplier routes only a matching running gateway from the binding's own
checkout and expected Compose project. Down or retire one worktree using its own repository and exact
checkout, never the zone owner's runtime or the shared DNS, trust, or certificate.

### Assign a named app in the zone owner's checkout

Bind the zone owner's primary checkout first. From the supplier checkout, preview a separate same-checkout
assignment. Before applying, check whether the write requires a [registry upgrade](#upgrade-and-hold).
Only the local operator applies it:

```sh
./bin/local-domain plan --project-root /absolute/zone-owner --app-slug architecture --same-checkout
./bin/local-domain apply /absolute/path/printed/by/plan.json
```

Check `zone_owner`, `app_slug`, `primary_name`, `worktree_name`, and `checkout_names` (existing website
hosts mapped to their new app hosts). Without `--same-checkout` or `--app-project-root`, the preview still
only reserves a name. `--same-checkout` cannot be combined with `--app-project-root`. Preview and apply
once for each distinct app slug. Apply saves the assignment without starting services or adding a binding,
Compose project or UUID. The website keeps its original name. For Fight Systems the app's primary name is
`architecture.local.fight.systems` and its TASK name is `{wt-slug}-architecture.local.fight.systems`.
Mailpit and named tools keep their own flags and names; conflicting names are refused.

Keep the website's `https_preview` in the consumer's `etc/local-tooling.json`. Add each assigned app to
`https_named_apps`, for example:

```json
{
  "https_named_apps": [
    {"slug":"architecture","service":"catalog","network":"private","port":3000},
    {"slug":"docs","service":"docs","network":"private","port":8080}
  ]
}
```

You can keep the `https_named_app` object for one app. Use `https_named_apps` instead when adding another.

Use the real Compose service, checkout-owned private bridge, and declared container port. The app must use
a different service from the website. Start both backends with the consumer's scoped `bin/up`. From the
supplier checkout, use `local-domain ensure --project-root "$project_root" --worktree "$checkout"` and pass
its `id:host` to `ingress preview --consumer-root "$project_root" --worktree "$checkout" --expect-binding "$binding_id:$binding_host"`.
Omit `--worktree` for the primary. `ensure` returns `named_apps`, a map from slug to exact hostname.
For managed projects use [`fight-project up`](PROJECT_ENVIRONMENTS.md#supply-selected-inputs-to-compose)
instead. Reuse the enrolled zone leaf. Each exact name has its own gateway and relay pair in one Compose
project. A stopped or missing backend does not send its hostname to another backend, and no URL is reported
as verified for a missing backend. A failed preview can leave earlier pairs running. After replacing a
backend, rerun preview. For external or Herd front doors, qualify or render the exact names before advertising them.

For a managed TASK, use `fight-project SLUG stop TASK-NNNNN` to withdraw routes and keep the binding for
restart. Use the [managed runbook](PROJECT_ENVIRONMENTS.md) for authorized retirement. For a standalone TASK
preview, use the consumer's `bin/down --worktree "$checkout"`; its scoped teardown must remove Compose
orphans (all preview pairs). Use [lookup](#look-up-one-existing-checkout-binding) for the exact checkout
and read `binding.host` and `binding.named_apps` from the bound result to verify its routes are gone.
To retire a standalone binding after runtime teardown, follow [the retirement procedure](#retire-a-worktree-binding),
checking `previous_host` and `previous_named_apps`. Retirement keeps the zone assignment and every peer binding.

#### Upgrade and hold

Existing v1–v3 registries remain readable without a write: the tools normalize v3's single `named_app`
assignment in memory. The first same-checkout assignment upgrades a v1 or v2 registry to v3. Applying a
second assignment for the same project upgrades the whole registry to v4 and writes all same-checkout
assignments as `named_apps` lists. It does not rewrite checkout IDs, hosts or tool grants.

Before **either** upgrade, coordinate a maintenance window and back up the registry privately. Upgrade all
registry readers, writers, launchers and ingress renderers sharing it. Put the matching supplier renderer
into service in the existing front-door mode before applying. Readers that support only v1/v2 reject v3,
and their renderers cannot interpret its shared-zone ownership. Refresh any owner gateways that do not
present their native binding ID before the first v3 assignment. Readers that support only v1–v3 reject
v4, and their renderers cannot authorize its managed routes. For a configured supplier, `apply` checks its
local ingress configuration before writing v4. This does not check other readers or prove that the live
renderer has reloaded. Stop if a required consumer cannot upgrade. Re-preview older plans after the
upgrade and qualify new exact names at the front door. No DNS, CA or leaf change is needed for an enrolled zone.

Before reverting tooling, check the current shared registry version and installed front door. **Hold on
compatible tooling** after either upgrade, even if another zone owner applied it. Revert without editing
the registry only if the earlier tooling supports both. If needed, use `fight-project stop` with the exact
managed selection, or the application's scoped teardown for a standalone preview.
Do not restore an older snapshot over later bindings or retirement results: that could resurrect a binding
and discard its proof. Any registry restore needs a separately coordinated maintenance recovery with all
dependents reconciled.

### Opt in to a Mailpit inbox

Every binding defaults to off, including existing TASK bindings. The primary name is `https://mail.local.{domain}`;
for `https://{wt-slug}.local.{domain}`, the inbox is `https://mail-{wt-slug}.local.{domain}`.
For an assigned app whose runtime already supports inboxes, `mail-` prefixes its full app label, if the
result fits DNS limits. Standalone `ingress preview` does not offer Mailpit. Managed `fight-project up`
offers it when the selected checkout [declares a Mailpit endpoint](PROJECT_ENVIRONMENTS.md#supply-selected-inputs-to-compose)
and has a current grant.
Before applying the first worktree inbox choice (`on` or `off`), follow the
[ingress rollout order](LOCAL_INGRESS.md#mailpit-inboxes). Older registry readers reject a worktree inbox
setting even when it is off, so update the operator and consumer readers and the matching supplier before apply.

Use the existing namespace (add `--namespace local.{domain}` for initial enrollment). For a different project,
also add `--project-root /absolute/canonical/app` to `plan`:

```sh
./bin/local-domain plan --worktree /absolute/checkout --task TASK-NNNNN --mailpit on
```

For the primary inbox, use `plan --primary --mailpit on` instead. Confirm the exact checkout, `mailpit_url`,
and previous and next state. The choice is tied to that binding and native Compose project; neither peer
checkouts nor ordinary registration inherit or change it. Use `--mailpit off` with the same selection to
plan withdrawal of only the inbox grant. For either change, follow [stop, apply and restart](#apply-a-tool-grant-change).
The runtime must still offer the inbox; see the [Mailpit runbook](LOCAL_INGRESS.md#mailpit-inboxes).

To pause a managed TASK inbox, use `fight-project SLUG stop TASK-NNNNN`. It keeps the volumes, binding
and grants, but stops Mailpit and discards any mail in memory-backed (`tmpfs`) storage. Save any captured
mail you need before stopping unless the inbox stores it durably.
An eligible managed TASK `down` instead removes disposable data and retires the binding and its grants;
see the [managed runbook](PROJECT_ENVIRONMENTS.md) for authorized retirement. Application-owned worktree
`bin/down` removes the disposable inbox but keeps its grant until [explicit retirement](#retire-a-worktree-binding).
No alias or custom upstream is accepted.

### Opt in to a named HTTPS tool

Bind the checkout first. Its `etc/local-tooling.json` must declare the tool, and its gateway must offer it
for that startup. Both are separate from the operator's authorization. No route is enabled by default.

```sh
./bin/local-domain plan --project-root /absolute/canonical/app --primary --tool s3 --tool-state on
```

For a TASK, replace `--primary` with `--worktree /absolute/registered/checkout --task TASK-NNNNN`.
For Horizon, replace `--tool s3` with `--tool horizon`. Check the exact `checkout`, `tool_url`, and previous
and next tool URL lists. The primary S3 tool gets `https://s3.local.{domain}` and a TASK gets
`https://s3-{wt-slug}.local.{domain}`. An assigned child appends its slug before the zone, for example
`https://s3-jobs.local.nickell.app` or `https://s3-task-00022-a1b2c3d4e5-jobs.local.nickell.app`.
Names that collide with an app assignment, reservation, or another tool authorization are refused. Mailpit
keeps its own names and flags. Tool plans accept a single declared label, not an alias, address or port.

To disable just that tool, plan with `--tool-state off`; this still works if the project removed the
declaration. For either change, follow [stop, apply and restart](#apply-a-tool-grant-change). See
[gateway setup and diagnosis](LOCAL_INGRESS.md#named-browser-tools).

### Apply a tool grant change

1. If the selected checkout is running, stop it using the procedure for its gateway. Apply refuses a changed
   grant while any of that checkout's HTTPS gateways is still running. Stop does not change the saved grant.
   - **Managed preview:** Run `fight-project SLUG stop TASK-NNNNN` (or `fight-project SLUG stop --main`).
     This stops the selected Compose project, including the site, named app and tool gateways. Stopping
     just the tool gateway is not enough. Use `stop`, not `down`, to keep the checkout, binding, grants and
     volumes for restart. Save any captured mail you need from a memory-backed inbox before stopping.
   - **Application-owned gateway:** Stop only the owning TLS gateway using the project's supported command.
     For Agent OS Mailpit, use the [application-owned gateway stop](LOCAL_INGRESS.md#mailpit-inboxes).
2. From the same supplier, run `./bin/local-domain apply /absolute/path/printed/by/plan.json` with the reviewed
   plan. Apply does not change DNS, certificates, trust or running containers. If it reports a stale plan,
   make and review a fresh plan for the same checkout before retrying.
3. After apply succeeds, start the same selection. For managed preview, run `fight-project SLUG up TASK-NNNNN`
   (or `fight-project SLUG up --main`). It offers only the declared tools with current grants. For an
   application-owned gateway, use the project's supported startup and any required tool option.

### Look up one existing checkout binding

On this supplier, `bin/local-domain --help` and `bin/local-domain lookup` require prepared PHP by default.
Plain `bin/ingress --help` can install PHP. Use the prepared-only flag for companion help on a supplier
whose bootstrap is known to honor it:

```sh
"$supplier/bin/local-domain" --help
FIGHT_RUNTIME_PHP_PREPARED_ONLY=1 "$supplier/bin/ingress" --help
```

Look for `lookup`, `retirement` and `with-retirement` in local-domain help and `--expect-binding` in ingress
help. These invocations refuse without installing if PHP is not prepared. If preparation is intended,
run `sh scripts/runtime-php --version` separately from the supplier checkout. For an older supplier, verify
its bootstrap and help behavior before treating either help command as read-only; do not assume it honors the flag.
No running app, Docker, DNS or gateway is needed for lookup. PHP tooling API 1 and registry format v3 are not
command capability checks. Qualify the exact configured supplier on disposable state before adoption.

```sh
"$supplier/bin/local-domain" lookup --project-root /absolute/canonical/project
"$supplier/bin/local-domain" lookup --project-root /absolute/canonical/project \
  --worktree /absolute/registered/checkout --expect-registry "$registry_uuid"
```

Omit `--worktree` for main. Linked checkouts require their exact registered paths, not a branch name,
a Git administrative directory, a symlink or a path alias. The command reads the registry without taking
or creating a lock and does not create a checkout marker, binding, plan or runtime settings.

Exit zero prints one JSON object:

- `state` is `unenrolled` when the project has no registration, `unbound` when the selected checkout has
  no binding in its enrolled project, or `bound` for a validated binding. `binding` is null unless bound.
- `registry_id` is the registry UUID or null for a readable legacy registry with no identity. Pass a saved
  UUID as `--expect-registry` to require that registry; an identity-less legacy one cannot satisfy it.
- A bound result has `binding.id` (checkout binding UUID), `binding.host` (exact website host), `binding.task`
  (TASK ID or null for main) and `binding.compose_project`. `binding.named_apps` maps assigned slugs
  to exact hostnames. `binding.mailpit` is null or an exact hostname; `binding.tools` is a list of `{name, host}` objects. Inbox
  and tool names are returned only when granted to that checkout's Compose project. These are not certificates,
  backend addresses or proof that any route is running. Do not infer a route from a missing grant.

An unavailable, invalid or different registry, invalid checkout selection, or stale or conflicting native
identity exits nonzero without a result on stdout. Do not fall back to inventory parsing, enrollment or
another origin after failure. Use `id:host` unchanged with `ingress preview --expect-binding` on the same
supplier and checkout when previewing an enrolled binding. Use `ensure` only when enrollment is intended.
A lookup result is a snapshot, not a reservation or permission to remove source or saved state. For that,
use the saved proof and guarded retirement commands below.

### Retire a worktree binding

The [retirement flow](local-domains/README.md#worktree-binding-retirement) shows where the result commits and
how the supplier holds verification through the consumer's cleanup.

Use the [managed runbook](PROJECT_ENVIRONMENTS.md) to retire a managed TASK. For application-owned
teardown, after [scoped `bin/down`](LOCAL_INGRESS.md#scoped-task-preparation-and-retirement) succeeds,
run this from a compatible Fight supplier checkout while the selected worktree is still registered:

```sh
./bin/local-domain plan --remove --worktree /absolute/registered/checkout
```

For a different project add `--project-root /absolute/canonical/app` to `plan`. Confirm the exact `checkout`,
`previous_host`, `previous_named_apps`, `mailpit_url` and `previous_tool_urls`. Check that `next_host`
is null and `next_named_apps` and `next_tool_urls` are empty. **Before applying**, save the preview's complete `retirement` JSON object in private consumer state
outside disposable source. Keep it with the original supplier, repository, checkout, binding and runtime
locator evidence. Do not reconstruct it from a hostname, Checkout UUID, plan filename or a later inventory.
Run `./bin/local-domain apply /absolute/path/printed/by/plan.json` with the exact plan just reviewed. One
atomic registry replacement removes only that binding and its saved inbox/tool choices and records the
retirement. It does not remove the enrollment, DNS, trust or shared project leaf.

Use the same supplier and pass the saved JSON object as a single argument:

```sh
./bin/local-domain status --expect-registry "$registry_uuid"
./bin/local-domain retirement "$proof_json"
./bin/local-domain with-retirement "$proof_json" registered -- /absolute/consumer-source-guard args
./bin/local-domain with-retirement "$proof_json" removed -- /absolute/consumer-state-guard args
```

- `status` returns `availability`, `registry_id`, `version` and `projects`. `available` with `{}` projects means
  an initialized empty registry. `legacy` is readable but has no retirement identity. `missing`, `unreadable`,
  `invalid` and `replaced` exit nonzero with no inventory. `--expect-registry` compares the original UUID,
  not the registry content. Inspection never initializes anything.
- `retirement` returns `state` and `cleanup`. `retired` means the exact result committed, even if the apply
  acknowledgment or plan is gone. `cleanup` is `registered`, `removed` (both the original source and native
  registration are gone), or `hold`. The read is a snapshot, not permission to act. `uncommitted` means no
  matching operation is recorded; it does not prove that a binding is absent. For an interrupted apply, retry
  the exact pending plan only if it still matches. If stale but the exact original binding remains, preview
  again. Otherwise preserve source, registration and saved state and reconcile with the original supplier.
- `with-retirement` verifies the proof and requested phase under the registry lock, then starts the named
  consumer command without shell expansion. Nonzero means held or the child did not confirm success; reconcile
  its actual effects before retrying. Supply a **synchronous, independently guarded** command that compares its
  intended effect against the saved consumer evidence, enforces all its ordinary source/runtime guards and
  completes before exiting. Leave inherited file descriptor 3 open throughout the effect, including in any
  process that continues if the parent is interrupted. Do not detach cleanup, recursively call a registry
  writer, or use a successful child as authorization for a later operation outside the lock.

A replacement binding can permanently hold old cleanup even after it is itself removed. Historical retirement
is still queryable; primary and explicitly stale registrations never authorize worktree cleanup. Results live
in the original `hosts.json` for that registry's lifetime. Losing, resetting or replacing the registry does not
turn an old result into proof against a new registry. Keep the original data until all dependent cleanup is
reconciled. The lock coordinates maintained local-domain writers; it does not cover manual file replacement,
restoring old snapshots, old tools that don't preserve retirement metadata, or independent Git/runtime changes.
Do not mix writer versions. Consumer guards still own those independent changes and their effects.

Ordinary writes add an identity to existing v1/v2 registries without changing enrollment or inventing receipts
for prior removals. To prepare an existing legacy registry before its first retirement, inspect it and run
`./bin/local-domain initialize` explicitly; the same command can create a new empty registry for a new
installation. Never initialize a missing original registry as a retry or infer prior retirement from the result.

A registered consumer may keep a legacy `var/worktrees/<project>/locator.json` containing exactly
`path`, `branch`, `project` and `enrolled: true`. Use the full registered path for removal. The live branch,
path-derived project and checkout UUID must match. Apply rechecks the locator and runtime directory identity
under the registry lock. Stop the selected gateway first. Keep the locator in place for the consumer's own
cleanup after verifying the retirement. This compatibility applies to retirement planning and verification.

### Plan safety

Plans bind registry digest, native Git identity and HEAD. Apply refuses stale plans,
collisions, overlapping project zones, aliases and changes under a running gateway.
Checkout UUIDs live in native Git metadata; moving a worktree retains its name.
TASK labels include ten SHA-256 hexadecimal characters of that canonical UUID.
If Git reuses a linked worktree's administrative directory, startup refuses the previous binding.
Run `bin/local-domain plan --remove --worktree /exact/path`. Verify the previous host and apply that exact
plan to retire only the recorded row. The replacement checkout, its Git marker, commits and peer bindings
are preserved. That retirement is historical only and never authorizes deletion of the replacement checkout.
Then use normal TASK enrollment to obtain its own hostname. Preview pre-upgrade removal plans again; they
lack a saved retirement proof.

## Repository startup and worktree environments

After project enrollment, `bin/up --worktree /exact/path --task TASK-NNNNN` ensures
its local binding before preparing the environment, including build-only setup.
Existing bindings are idempotent. A new checkout may infer its TASK only from an
unambiguous `feature/task-NNNNN-*` branch and an existing TASK record. Other branch
names require `--task`. Shared workflow environment creation uses this same wrapper.
Main enrollment opts primary startup into shared HTTPS. Unenrolled framework apps
retain ordinary local startup; no configured provider is required for that path.
Configured-but-unavailable providers fail explicitly rather than silently changing origin.
Framework startup that uses `bin/local-domain ensure` to configure an enrolled origin must
[pass the returned binding to preview](ingress-preview/README.md#require-the-enrolled-binding).

Explicitly authorized work without a TASK may instead select an unbound Agent OS linked checkout with
`--unregistered-worktree` on each runtime setup/start command. This retains its deterministic
`<project>.localhost` origin without writing this registry; it refuses main, existing bindings, `--task`
combinations and prepared settings for another origin. Ordinary registration behavior is unchanged.
Follow the [explicit preparation sequence](RESOURCE_LIFECYCLE.md#explicit-commands), including exact-name
TLS and the existing shared front door. The option does not change DNS, trust or shared services.

Registration does not enroll trust, start the shared supplier or issue certificates.
Prepare the project base/wildcard leaf explicitly through `bin/https` (Fight) or the
project's `bin/ingress certificate` adapter. `setup` reuses a valid project leaf;
`renew` stages and validates a new pair, and `restore` restores the previous pair.
Only leaves/public CA are mounted, never CA signing material. Refresh the supplier
and affected gateways explicitly after rotation. A worktree cannot remove the shared project leaf.
Retire it only through the primary selection after all attached consumers are stopped.

## DNS and front doors

Fight's scoped DNS service and shared HTTPS supplier work without DockerProxy.
Choose the supplier's independent listener mode for direct loopback 80/443, or its
external mode when a separately managed front door owns those ports. See
[local ingress](LOCAL_INGRESS.md) for ownership and lifecycle commands. DockerProxy
is specific to John's machine and is not installed or required by this project.
`bin/local-dns plan` previews zones from the registry; `apply` qualifies and starts
only the separate `fight-local-dns` Compose project. `check` exercises a disposable
UDP/TCP resolver without changing the installed service. `status`, `up` and `down`
inspect or operate that service independently. `enrollment` prints narrow macOS
resolver commands for human execution. Re-plan/apply after namespace enrollment;
adding a checkout beneath an existing wildcard zone needs no DNS refresh. An app assignment or reservation in that zone needs no DNS refresh either.
Scoped resolver enrollment is a separate explicit workstation operation. Never
intercept a public top-level domain, change global DNS or install CA trust silently.
The base and one-level names resolve locally; routes exist only for exact running
gateways. Unknown or stopped targets must fail locally without a fallback app.

Diagnose DNS, certificate/trust, supplier and app readiness separately. DNS success
alone proves no HTTPS route. Default-trust curl/browser checks through ordinary DNS
and 443 establish workstation readiness; high-port/connection-override checks prove
only isolated routing. Container clients need an explicit supplier address and the
public CA; their loopback is not the workstation. Maintenance stops persist until
explicit startup. Restart policies do not establish observed reboot or sleep/wake proof.

## Future Project creation

A local browser installation should invoke the same local registration operation
with an authorized project root, namespace and selected checkout, then show the
remaining DNS/trust prerequisites. Do not create a second browser-owned registry.
A hosted installation stores project intent but cannot write this workstation file.
Its future UI may offer a copy-paste local enrollment command using the installed
harness, with a preview of project, namespace, checkout and effects before apply.
Do not put credentials in that command or make a browser request execute an arbitrary
local shell command. Authentication, browser authorization and hosted enrollment
transport belong to the future Project-creation work; this task supplies the local seam.
