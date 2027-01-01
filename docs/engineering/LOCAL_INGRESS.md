# Shared local HTTPS ingress

TASK-00553 supplies a separately operated `fight-local-ingress` Compose project: pinned Nginx 1.30.6 Alpine
and pinned nginxproxy/docker-gen 0.15.0, both by registry digest. It uses the upstream
[separate-container topology](https://github.com/nginx-proxy/docker-gen/tree/0.15.0#separate-container-install)
with a bounded repository-owned template, not the general nginx-proxy template's HTTP-upstream defaults.
This is local development infrastructure, not production deployment or a hostile-code sandbox.

**Accepted candidate checkpoint:** independent Review ACCEPT and QA PASS bind TASK-00553's recorded candidate;
publication and cleanup remain separate. John completed the full test/graceful reload
for the approved three-name Herd topology on 2026-11-01. Canonical default-trust curl and host Chrome qualified
two full registered task stacks, available auth flows and both verified proxy hops, including untrusted-upstream
rejection/recovery. Main root/CSRF/UI transport and temporary integration/direct restoration were exercised without
migrating its inherited unprepared database; no main auth success is claimed. Default independent low-port runtime
cannot be exercised while protected Herd owns 80/443; its native model is qualified, not its live listeners.
The TASK and canonical Work handoff own exact subjects, warnings and platform/browser limits. Neither service
health nor this document supplies independent acceptance.

**Current handoff:** TASK-00543's integrated consumer candidate has independent Review ACCEPT and QA PASS;
see its [acceptance checkpoint](../../planning/tasks/archive/00543-TASK.md#accepted-implementation-checkpoint--2026-11-02).
Publication and final delivery checks are separate. The supplier's later cleanup detached its Herd include;
that does not prove live unload of retained configuration or leaves. Its Land handoff owns those separate holds.

## Ownership and boundaries

The canonical Git checkout owns `var/local-ingress/compose.json`, copied runtime configuration, generated routes
and ignored leaves. Application runtime never reads `.runs/`. One external bridge is named `fight-local-ingress`;
only app TLS gateways join it. PHP, PostgreSQL, Mailpit and tooling remain on their own private project network.
Proxy-connected stacks publish no inherited web, TLS or Mailpit host ports. No application gets a Docker socket.

Only nonpublic docker-gen mounts the selected local Unix Docker socket read-only. It has no container network
and no published ports. Read-only mounting does **not** make the Docker API read-only: this process can inspect
container environments and signal containers, and a compromise can exercise daemon authority. Only trusted local
operators may run it. Public Nginx has no socket and mounts generated routes and leaves read-only. Both services
have bounded CPU/memory/PIDs, read-only roots, temporary writable paths and `unless-stopped` restart policies.
On native Linux, use the same ordinary account for supplier setup, certificate preparation and operation.
Both services use that account's UID/GID without capabilities so the private bind mounts stay readable.
Only docker-gen inherits the socket group when the operator belongs to it. Nginx enables ports starting at
80 in its own network namespace, not on the host. The existing root model retains only CHOWN/SETUID/SETGID
for its worker and temporary directories. Default independent mode publishes loopback 80/443. Herd publishes
only one explicitly selected high loopback HTTPS port. External-proxy mode publishes no host ports.
Remote/TCP Docker endpoints and foreign reserved network/project ownership are refused, never adopted or stopped.

## Explicit operator preparation

Run these commands from the selected implementation checkout. Within authorized task scope, agents may prepare
exact-name leaves using the existing CA and update the ownership-qualified Fight-only include with available
supported tools/privilege. This is not implicit infrastructure enrollment by application startup. Global trust,
DNS/hosts/settings changes and shared-service stop/restart remain outside routine task preparation.
No command installs packages or changes DNS/hosts. Do not supply privilege passwords or private keys to an agent.
Standard port binding may require a separately configured Docker Desktop/host privilege setting; the supplier
tool reports failure, never configures it or invokes sudo.

```sh
./bin/ingress setup          # Inspect native ownership; write config and create only the external network
mkcert -install             # HUMAN: explicit machine-wide trust decision, in your own terminal
./bin/https setup --ingress  # Explicit main leaf using existing CA; no implicit trust enrollment
./bin/https setup --ingress --worktree /absolute/registered/worktree
# Repeat the preceding command for the second registered worktree.
./bin/ingress up --bind-ports # HUMAN: explicitly authorize loopback 80/443 listeners
```

The ingress extension requires OpenSSL `x509 -checkhost` and `verify -verify_hostname` capabilities and checks
them before any certificate setup writes. macOS's system LibreSSL 3.3.6 lacks these capabilities. Explicitly
select an already installed capable executable in the invoking shell, for example
`export FIGHT_INGRESS_OPENSSL=/opt/homebrew/opt/openssl@3/bin/openssl` on the qualified macOS host; use the actual
path on your host. Preserve that selection for ingress certificate status, application startup and ingress up.
No automatic installation, PATH rewrite or equality-version gate is performed.

For [on-demand human QA](HUMAN_QA.md), explicit certificate setup/removal also accepts an exact absent future
or retired absolute worktree path. It derives the SAME path-based hostname without allocating source/runtime
or starting ingress; existing unknown paths and aliases are refused. QA up prints its future path when a leaf
is missing. This remains explicit scoped preparation, not automatic trust or front-door enrollment. OpenSSL
3.6.3 was capability-checked; actual-name leaves were generated with the existing trusted CA on the qualified host.

The existing [TASK-00145 direct TLS flow](LOCAL_HTTPS.md) remains unchanged. The ingress extension reuses
mkcert/OpenSSL, but does not invoke `mkcert -install`, rewrite `.env`, copy main keys or generate wildcards.
It copies only mkcert's **public** root certificate into `var/local-ingress/certs/rootCA.pem`; the shared CA
private key stays outside the repository and containers. Each exact-name leaf/key is owner-readable under
`var/local-ingress/certs/<name>.localhost/`. An existing different CA is refused; coordinate consumers before
CA rotation. Missing, mismatched, untrusted-to-the-shared-CA, invalid or less-than-one-day-valid leaves fail
preflight. Leaf generation is an explicit scoped operator operation; machine trust enrollment remains a
separate human decision. Neither is a startup side effect.

`<project>.localhost` uses the stable checkout project returned by `./bin/runtime inspect` inside that worktree
(or `./bin/runtime --worktree SELECTOR inspect` from main). Git registration resolves selectors; branch changes
never rename a checkout project. On clients without `.localhost` resolution, stop and diagnose; do not edit hosts
or silently switch origins. curl probes use exact `--resolve` mappings to loopback without changing DNS.

## External proxy front door

When a separately operated router owns 80/443, select `external` instead of Herd:

```sh
./bin/ingress setup --front-door external
./bin/ingress up --bind-ports
```

The existing explicit `up --bind-ports` acknowledgement authorizes supplier recreation; external mode
binds no host ports and rejects `--https-port`. Connect the router to `fight-local-ingress` and route
Fight HTTP to `fight-local-ingress-nginx-1:80` and TLS connections to `fight-local-ingress-nginx-1:443`.
The router must preserve HTTP Host and pass HTTPS through unchanged, including SNI. The supplier still
terminates TLS and verifies the app gateway; no Herd installation, site include or high port is used.
The external router owns its own lifecycle, routing policy and readiness. This command does not operate it.

Exact-name certificates and application startup remain explicit. Canonical root/CSRF probes use the ordinary
443 front door with default trust; an empty route list or healthy supplier alone is not application readiness.
Unknown names keep the supplier's rejection policy. DNS, trust and custom-domain enrollment are unchanged.
Do not switch to independent mode while the external router owns 80/443. When changing modes, rerun both
commands above deliberately; setup alone does not change running containers.

## Restart and wake behavior

The supplier uses `unless-stopped`; the [Planning application runtime](PLANNING_RUNTIME.md) now uses bounded
`on-failure:3`. Check/start application services explicitly after exhausted failures or a host restart/wake.
Docker Desktop startup at sign-in remains a separate operator setting. A manually stopped
container stays stopped, and a removed task runtime stays removed. These policies do not recreate deleted
containers, run migrations, generate certificates, enroll trust or start profiles that were never started.
Composer and other one-off tools do not inherit the application restart policy.

Compose startup dependency ordering is not a daemon-restart guarantee. Nginx retries through its restart
policy if a required name is temporarily unavailable, and docker-gen rebuilds routes as gateway events arrive.
Allow the database and proxies time to recover before checking the canonical root/CSRF endpoints. Sleep pauses
local service availability; wake normally resumes Docker, but actual sleep/reboot recovery must be qualified
on the operator's machine. Do not restart the whole Docker engine merely to test one project's policy.
Mailpit and the test database use disposable memory storage and can lose contents across restart.

## Optional existing-Herd coexistence

Use this ONLY when an already operated Herd owns 80/443 and the operator explicitly selects coexistence.
Independent ingress above remains the default; Herd is not a global platform dependency. Canonical browser
origins do not change or gain a high port:

`browser https://<exact Fight name>.localhost:443 → Herd → verified HTTPS 127.0.0.1:18444 → pinned supplier → verified HTTPS app gateway:8443`

Do not stop/move Herd, change its global TLD/loopback/stubs, add aliases/DNS/hosts rules or use stock
`herd proxy --secure`: its configured TLD and unverified TLS/normalized Host template do not satisfy this contract.
Do not repeat alternate low-loopback-IP publication after a Docker wildcard-bind conflict. Existing `.test`
sites, default servers, trust and other projects stay owned by their operators.

1. Inspect native port/project ownership and effective site includes/server names. Refuse target-name or file
   conflicts. Select a free high port, then explicitly prepare and start the SAME shared supplier:

   ```sh
   ./bin/ingress setup --front-door herd --https-port 18444
   # Explicitly generate the actual main/registered-worktree leaves as above, reusing existing trust.
   ./bin/ingress up --bind-ports
   ./bin/ingress herd-config
   ```

   Only HTTPS is published by the supplier in this mode. Herd owns exact-name HTTP redirects; a second supplier
   host HTTP listener is unnecessary. The chosen mode/port live in the native Compose configuration, not another
   resource registry. To return to independent mode, stop the supplier explicitly, retire its Herd adapter, then
   `./bin/ingress setup` and `./bin/ingress up --bind-ports` after freeing the standard listeners legitimately.

2. `herd-config` only renders canonical `var/local-ingress/herd.conf`. It enumerates Git-registered checkout
   names with valid installed exact-only DNS-SAN leaves (no wildcard/alias SANs). Repeat
   `--include-worktree /absolute/planned/checkout` to include exact absent future/retired paths with valid leaves;
   this resolves the existing path-derived hostname without creating source, registration or runtime settings.
   Explicit included names with missing/invalid leaves fail, rather than silently disappearing. It never reads
   application environments or installs/reloads Herd. Preserve the previous generated file while its handoff
   is still consumed. Treat the output as a candidate, not an authoritative inventory of loaded names.

   Inspect ONE site file `~/Library/Application Support/Herd/config/valet/Nginx/fight-local-ingress.conf` in
   Herd's existing HTTP-scope include directory: regular non-symlink, owner, Fight-only canonical owner marker,
   exact content/digest and every peer/certificate reference. Refuse unknown ownership/content or name conflicts.
   Compare the candidate with that file; retain all main/peer/planned blocks not explicitly being retired,
   including unregistered names still loaded or held by another handoff. Include their known exact paths in
   rendering or preserve their verified unchanged blocks; never replace the file blindly with a smaller render.
   Qualify full-test/reload capability before changing the installed include. Then use native tools to create
   it exclusively when absent (`cp -n` plus `cmp`), or replace only the verified owned preimage while retaining
   its rollback outside Herd's wildcard directory. Recheck concurrent changes before replacement. Never edit
   global config or overwrite an unrelated file. Record path, owner marker, before/after digest and retained
   names in the existing handoff. References stay under supplier-owned `var/` leaf/key/public-CA/header paths.

3. Validate the FULL existing Herd configuration using the installed Herd Nginx binary and actual `-c` path,
   from private task scratch (native tests can create diagnostic pid/temp files). On the qualified macOS host,
   these are `/Applications/Herd.app/Contents/Resources/nginx-arm64` and
   `$HOME/Library/Application Support/Herd/config/nginx/nginx.conf`; reverify the live root master command,
   binary/config, pid and workers, rather than trusting a historical pid. Use native `-t -c` with existing
   privilege; `sudo -n` is permitted when available. On macOS, explicit operator authorization may instead
   use `/usr/bin/osascript` `do shell script` with `administrator privileges` for the exact bound test/reload
   command. Credentials stay solely in the native OS authorization dialog, never chat/stdin/argv/logs. This
   path was qualified on TASK-00556; it grants no persistent sudo rule, helper installation or service restart.
   Bind the command to the freshly verified root master command/binary/config and global-config/owned-include
   SHA-256 digests; check these before the full test and again before signaling that SAME master. Run from
   private scratch, not a writable arbitrary privileged script. Respect denial/cancel and reconcile partial
   effects before another attempt; never collect a password or broaden permissions.
   Only after the installed candidate passes the full test, reverify the SAME master and gracefully HUP it
   (or native reload with verified prefix/pid). Verify worker turnover and request behavior; signal success
   alone is not a verified reload. Never restart/stop the service. On failure restore the exact owned preimage,
   retain referenced files and report actual test/reload/rollback state; do not bypass a failed full test.

   Discover supported native capabilities before declaring a hold. Installed Herd 2.0.3 CLI/MCP and application
   scripting exposed no full-test/graceful-reload operation in TASK-00556's investigation; `herd restart nginx`
   is restart, not reload, and CLI Nginx lint was unimplemented. Direct native Nginx supports test/reload, but
   root-owned logs and root master signaling require actual privilege. A known `sudo -n` password denial is a
   limit of that mechanism, not proof that native OS authorization is unavailable. Use the explicitly authorized
   exact-operation native dialog path above when applicable; never retry unchanged sudo denial, invoke arbitrary
   privileged helpers or change service configuration. If authorization is denied/cancelled or genuinely
   unavailable, leave/restore the ownership-verified include, retain loaded leaves and hand off only the exact
   remaining privileged test/reload action. No blanket human-only leaf/include rule applies. Scoped syntax checks,
   generated files and docs alone never establish a successful full test, reload or browser readiness.

4. Verify safe read-only existing `.test` requests before/after, then canonical Fight root/CSRF, exact original
   Host/SNI (including `:443` aliases), Origin, cookies/auth and default browser trust. Startup/status probe BOTH
   the verified high-port supplier transport (connect-to retains canonical SNI/Host) and standard browser entry.
   A failed Herd entry produces no ready URL even when the supplier/app are healthy. Use no insecure TLS fallback.
   The scoped include has no wildcard/default server: unknown names cannot reach Fight; unrelated Herd name
   handling stays unchanged. Every Fight server rejects mismatched SNI/raw Host before proxying. Proxy access
   and URL-bearing error logs are disabled. A closed browser/API header list strips all forwarding/original
   authority/client-verification assertions while retaining auth, cookie, Origin/CSRF and application denial inputs.

New exact names or leaf renewal require explicit `herd-config`, ownership/digest-checked replacement of this
SAME owned include, full test and graceful reload. There is no sync daemon/host manager. Gateway addition/removal
still updates the supplier automatically; a retired gateway cannot be reached through a stale host include.
Before deleting a referenced leaf, remove its owned host block/include and gracefully reload, then use certificate
removal. If privilege blocks reload, retain the referenced valid leaves and report the finite hold. To remove the
adapter completely, verify its recorded owner/content, unlink ONLY that exact owned include, full-test and
HUP the same verified master. Do not delete shared trust, other site configs or the running Herd service.
Supplier/application down never operates Herd. Keep leaves/header paths while a live or pending include needs them.

## Scoped task preparation and retirement

Build, Work and Land use this same process, not a role-specific ingress manager. Inspect existing supplier
mode/port, services and consumers first; reuse a healthy shared supplier without setup/up/down merely to start
or retire a worktree. Missing trust or supplier operation needs its owner's explicit action. For a planned QA
checkout, obtain the exact full-OID path from `bin/qa up` preallocation output, then from the operator checkout:

```sh
./bin/https setup --ingress --worktree "$qa_path" # Exact absolute future path; existing CA only
./bin/ingress herd-config --include-worktree "$qa_path" # Herd only; repeat for known planned peers
# Inspect/preserve peers, qualify privilege, install, full-test and gracefully reload as above.
./bin/qa up TASK-00556 --ref FULL_COMMIT_OID # Only after exact front-door preparation
```

Use the actual TASK/OID, not a guessed path or this example as acceptance evidence. In independent mode no
Herd include is involved. Keep OpenSSL capability selection scoped to these invocations. Neither leaf setup
nor rendering allocates a QA worktree; neither produces a ready URL. QA up/down itself never edits Herd.

For a Human QA checkout, retire it with `./bin/qa down /absolute/qa/checkout`. If a historical flat QA path
has its own leaf to retire, stop its runtime first and unload its exact front-door blocks and leaf while the Git
registration or teardown locator still proves ownership. An absent flat workspace path alone cannot identify
which repository owned it.

For managed worktrees, use `fight-project SLUG stop TASK-NNNNN` to keep the binding and tool grants for
restart. Follow the [managed runbook](PROJECT_ENVIRONMENTS.md) for eligible TASK `down`, which retires the
binding and grants as well as the disposable runtime. For application-owned worktrees, `bin/down` removes
only the runtime and keeps saved inbox and browser tool grants. To retire those worktrees, use this order:

1. Run `./bin/down --worktree /absolute/registered/checkout`. Verify that the selected gateway, routes,
   containers (including Mailpit) and disposable storage are gone, without touching peers.
2. For explicit retirement of an enrolled worktree, [retire its exact domain binding](LOCAL_DOMAINS.md#retire-a-worktree-binding)
   and save the retirement proof outside the checkout. Do not remove source if retirement is uncertain.
3. Use the [guarded Worktrunk remover](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task) for eligible source.
   For a consumer relying on binding retirement, hold the supplier verification through the guarded source
   effect. A status snapshot followed by source removal is not proof.

Separately remove ONLY the retired name's owned Herd blocks, preserving every
other consumer; full-test, gracefully reload and verify unload before exact leaf removal with
`bin/https remove --ingress --worktree /absolute/original/path`. Do not blindly regenerate away unregistered peers.
If reload is held, keep every
referenced leaf/header/CA/config and report the exact remaining names/include/digest and recovery action;
Docker/source retirement can still proceed. If a new leaf was never installed or loaded, discard its pending
candidate references and verify no other config/consumer references it before exact leaf removal. Shared
supplier services/network, existing CA/trust, unrelated names and caches remain protected. Record created,
removed and held leaves/includes/routes separately from source/ref/runtime outcomes in the existing handoff.

## Start applications, not infrastructure

Explicitly prepare locked dependencies, assets, independent keys and schemas using the owning wrappers first.
Do not import main `.env`, ignored state or databases into a worktree. Full app startup never migrates schemas,
installs dependencies, starts ingress, generates leaves or enrolls trust.

```sh
./bin/up --shared-ingress                    # Explicit MAIN opt-in: https://fight-agent-os.localhost
./bin/up --worktree /absolute/registered/worktree
./bin/ingress status
./bin/https status --ingress --worktree /absolute/registered/worktree
```

Ordinary `./bin/up` still means main's direct **https://localhost:18443**, with only `compose.yaml` and `.env`.
It never loads the shared override, even if one exists. Returning from shared to direct startup deliberately
reconfigures main's gateway and removes its shared route; it is not an additional main project. Main down
retains database storage. There is one native project per registered checkout, reused across roles.

Main's explicit override is `var/local-ingress/main/ingress.yaml`. Task overrides, settings and outputs stay
in the [selected runtime](LOCAL_TOOLING.md#worktree-layout-support); certificates used by the shared supplier
remain supplier-owned. Each shared gateway mounts only its dedicated `gateway/` configuration directory,
exact-name certificates and compiled assets read-only. Directory mounting keeps atomic config refreshes visible;
the parent state directory (including private task settings) is never mounted into the gateway. Only the gateway receives opt-in metadata `FIGHT_LOCAL_INGRESS=1`, one exact
`VIRTUAL_HOST`, `VIRTUAL_PROTO=https` and `VIRTUAL_PORT=8443`. docker-gen renders only running matching gateways
on the named ingress network with existing leaves. Invalid names, duplicate opted-in names and missing leaves
produce no route, never wildcard/default routing. Container start/stop/die events regenerate routes and signal
only the shared Nginx. Automatic discovery is not application orchestration.

The proxy verifies its HTTPS upstream against the public root CA with exact-name SNI verification enabled.
Both public SNI and the original Host authority must match the canonical name exactly (no explicit `:443`
alias). Only origin-form request targets are admitted; absolute-form authorities are rejected before Nginx
normalization can erase their port/case spelling.
The app gateway independently checks Host and owns canonical HTTPS/443 FastCGI metadata. Forwarding/original-authority and client-verification assertions
are stripped at proxy boundaries, never used as authority. Browser/API headers are explicitly allowlisted;
unsupported extension headers are not forwarded. The gateway also strips forwarding metadata. Known-name HTTP only redirects to the exact HTTPS origin;
it does not serve authentication. Unknown HTTP authorities return 421; unknown TLS names reject the handshake.
No persistent localhost HSTS is added. Request/access logs are disabled; proxy error logs that can contain
credential-bearing URLs are disabled. Use native service/config validation and bounded status instead.

Application commands print the origin only after verified curl root **and** CSRF bootstrap requests. Failures
can leave partial services: inspect the selected project's native `ps`/logs privately, correct the reported
prerequisite and rerun its explicit up. Never use `curl -k`. A successful curl default-store check is not
browser trust or a completed login/activation/logout journey. `bin/ingress status` reports service readiness and
only the generated origins whose live root/CSRF probes verify; an empty origin list is not browser readiness.
After setup/source/template changes or leaf renewal, explicitly refresh ingress with `up --bind-ports` and the
selected application with its appropriate up command. Ingress refresh recreates only its own two services,
validates/reloads Nginx and leaves app/foreign projects alone. Unknown/changed ingress configuration fails closed;
inspect it privately and deliberately rerun setup, rather than using ambient Compose overrides.

## Check HTTPS ingress from the host

From the configured checkout on the operator host, after startup, run:

```sh
./bin/https check-ingress
```

In main, the command uses the running HTTPS gateway to distinguish direct and shared ingress. It
uses the gateway's configured hostname in shared mode, not a leftover override file. If it cannot
identify a single running main gateway or determine its mode, it stops without sending a request.
In direct mode and in a linked worktree, the check reads `APP_BROWSER_ORIGIN` from that checkout's
Compose configuration.

The command sends one HTTPS GET to `/_fight/https-ingress` using the host curl trust store. It
accepts no URL argument, gives the request 1,250 ms, does not follow redirects and succeeds only on
HTTP 204. A certificate error, unreachable origin or other status exits nonzero. Do not bypass
certificate verification.

Nginx answers with an empty response and does not call PHP. A pass confirms host HTTPS ingress
reachability only. It does not check application health, sign-in or installation readiness. Use the
normal startup checks for root and CSRF readiness and the Planning installation guide for its
permission-controlled application observations; that report cannot check host ingress from inside the container.

## Stop, remove and recover

```sh
./bin/down --worktree /absolute/registered/worktree # Disposable app storage; works without ingress
./bin/down                                        # MAIN down, retains persistent database data
./bin/ingress down                                # Only proxy services; retains network/config/leaves
./bin/https remove --ingress --worktree /absolute/registered/worktree
./bin/https remove --ingress                      # Main exact-name leaf/key only, after stopping main
./bin/ingress remove                              # Proxy down, then remove the external network
```

Application teardown uses the [shared native resource procedure](RESOURCE_LIFECYCLE.md), including guarded
Worktrunk removal for owned qualification worktrees. While discovery runs, removing one gateway removes its
route without stopping other projects. Repeated teardown is harmless. Ingress down intentionally makes shared
URLs unavailable without stopping apps; direct main remains independently operable. Removal refuses network
attachments through Docker's native non-force network removal, preserving all app/foreign consumers. Stop those
consumers explicitly if removal is desired. Leaf removal refuses a matching attached app gateway; it preserves
the shared public root and machine trust. Network removal retains configuration and leaves for explicit recovery
with setup/up; it does not delete private TLS material implicitly.

After `bin/ingress down`, recover immediately with `bin/ingress up --bind-ports`; no socket-expiry wait is
required. When the supplier is absent, preflight checks for live loopback TCP listeners rather than treating
teardown TIME_WAIT sockets as occupied ports. This opens/closes a TCP connection without sending application
data. A listener or uncertain result refuses startup without foreign teardown; Docker remains authoritative for
the actual bind and reports any subsequent publication failure. No port reservation or race-free admission is
claimed. Partial-service recovery uses the same explicit up command.

No prune, foreign teardown, global installation/reset, privileged port configuration, CA deletion or trust
unenrollment is performed. Explicit `mkcert -uninstall` is a separate **global** human operation affecting all
consumers; review them first. Keep required evidence only while consumed by the active workflow. Actual cleanup
outcomes and finite holds belong in the TASK and its existing ignored handoff, not another resource ledger.

## Optional project-local domain

Use [optional local domains](LOCAL_DOMAINS.md) for explicit primary and TASK/checkout
registration beneath each enrolled `local.{domain}`, automatic enrolled-checkout
registration during startup, project base/wildcard leaves and Fight-owned scoped DNS.
DockerProxy is optional. Unenrolled projects retain their direct/`.localhost` paths.

### Named browser tools

[Authorize an exact tool URL](LOCAL_DOMAINS.md#opt-in-to-a-named-https-tool) only after the matching supplier
and project gateway are available. Use compatible operator tools and adopt the updated supplier for its
existing mode through the supplier owner. In external mode the front door must already pass through the exact TLS name. In Herd mode follow the
scoped include procedure for opt-in and opt-out; keep every peer block and the shared zone leaf. No new DNS
or CA enrollment is needed. Managed `fight-project up` can [offer declared and granted tools](PROJECT_ENVIRONMENTS.md#supply-selected-inputs-to-compose)
from its selected checkout. Each managed tool has an exact TLS gateway and private relay in that checkout's
Compose project. The renderer requires both the gateway's offer and the matching checkout-level grant;
merely starting a backend service does not give it a route. Only that gateway and its relay are withdrawn
when a managed tool declaration or grant is removed. For Herd or an external router, qualify the exact tool
names at the front door before expecting `up` to verify them.

For projects implementing the gateway contract:

1. In the selected checkout's `etc/local-tooling.json`, add an `https_tools` list, e.g. `["s3"]`. Each name
   is a unique lowercase DNS label starting with a letter. `local`, `mail`, `mail-*`, `task` and `task-*`
   are reserved. The fully derived hostname must also fit DNS length limits. The declaration contains no
   upstream address or port.
2. From the supplier, read the exact checkout binding with `bin/local-domain ensure --project-root
   /absolute/canonical/app` (for a TASK add `--worktree /absolute/checkout --task TASK-NNNNN`). Use the
   approved plan's exact URL, the binding `id`, and the `tools` entries matching this Compose project.
   Render the tool server only for a still-declared, authorized tool offered by this startup. Advertise
   those names, comma-separated without spaces, as `FIGHT_LOCAL_TOOLS` on the same `https` service, and
   set `FIGHT_LOCAL_CHECKOUT` to the binding ID. Keep `VIRTUAL_HOST` set to the **app** name and use
   `FIGHT_LOCAL_INGRESS=1`, `VIRTUAL_PROTO=https` and `VIRTUAL_PORT=8443`. Compose must label the gateway
   with its exact working directory and project. An offer by itself grants no route.
3. Give each tool its own exact-name server on 8443 with the project base/wildcard leaf and existing CA.
   Match raw Host and TLS SNI exactly and reject non-origin-form requests, as in the
   [Mailpit server template](../../etc/docker/https/mailpit.conf.tmpl). Use the
   [closed header list](../../etc/docker/ingress/proxy-headers.conf), and preserve the tool's same-origin
   and access protections. Configure a fixed private backend for the declared UI in the project gateway;
   never look up a service or URL from the requested name. Keep the tool on the checkout's private network
   with no host ports, and provide no default or app fallback. Named tool routes forward ordinary browser
   HTTP only; they do not forward WebSocket upgrades or non-HTTP ports. Validate with `nginx -t` before
   offering the route. Size the gateway's Nginx `server_names_hash_bucket_size` for the supported name length.

First confirm the exact registered name and saved choice with `bin/local-domain status`, then inspect the
selected gateway's offer and private backend. `bin/ingress status` probes each rendered tool's HTTPS root
and lists verified tool origins separately from application and inbox origins. Open the exact URL using
normal DNS and browser trust; a successful root probe alone does not qualify the browser UI. For a stopped
or withdrawn name, confirm no route and check that the app, peer tools and inboxes still respond. To retire
an enrolled worktree, follow the [scoped retirement procedure](#scoped-task-preparation-and-retirement).
It stops and verifies the selected runtime before removing its binding and tool choices. Keep the shared zone leaf.

See the [named-tool routing diagram and source trace](local-domains/README.md#named-browser-tool-routing).

<a id="primary-mailpit-inbox"></a>

### Mailpit inboxes

Mailpit's UI can be exposed at `https://mail.local.{domain}` for the primary or
`https://mail-{wt-slug}.local.{domain}` for a TASK worktree. Both the [exact binding](LOCAL_DOMAINS.md#opt-in-to-a-mailpit-inbox)
and its gateway must opt in. The supplier requires one running TLS gateway for the enrolled app name and checks
its Compose project, checkout and binding UUID against the registry. DNS or a gateway claim alone does not
authorize an inbox. No arbitrary aliases or upstreams are accepted.

Use the existing project base/wildcard leaf and workstation trust. Before applying the first worktree inbox
choice (`on` or `off`), switch operator and consumer tooling that reads the registry to compatible versions.
The shared supplier owner must also adopt the matching supplier: run `./bin/ingress setup` for the already
selected front-door mode, then `./bin/ingress up --bind-ports`. App startup and enrollment do not upgrade it.
In Herd mode, regenerate, compare, install and gracefully reload the existing owned include after opt-in and after opt-out.
Preserve all other names and the project leaf. In external mode, the external router must pass through TLS
for the exact name; verify that its policy permits that name without broadening the Fight route set.

For Agent OS main, offer the inbox for this startup with `./bin/up --mailpit-inbox`. For an enrolled TASK
worktree, run `./bin/up --worktree /absolute/checkout --mailpit-inbox`. Ordinary startup does not offer either
inbox, even when the choice is saved. Other projects must adopt the [same gateway contract](local-mailpit/README.md)
in their own runtime. For a managed preview, declare `https_tools.mailpit` and grant `--mailpit on` on each
intended checkout. Managed `fight-project up` then offers the inbox without `--mailpit-ui`; `stop` removes its
live route, not its grant. Projects using the older application-owned startup keep the explicit flag.

Open the exact inbox URL in the browser using normal DNS and port 443 after startup. Check default trust and
readiness separately, without bypassing certificate checks:

```sh
curl --disable --noproxy '*' --fail --show-error https://mail.local.example.dev/readyz
./bin/ingress status
```

Replace the example with the previewed name. `status` separates verified app and Mailpit origins; it is not
browser evidence. If DNS resolves but HTTPS fails, check the binding, gateway offer, supplier/front-door mode,
leaf coverage and normal certificate trust. If the name reaches the gateway but returns an upstream error,
check the private `mailcatcher` service readiness and network in that checkout. Send only synthetic mail on
its private SMTP endpoint when verifying. Never add a host port for either Mailpit UI or SMTP.

To withdraw the inbox, use the procedure for its gateway:

- **Managed preview:** Run `fight-project SLUG stop TASK-NNNNN` (or `fight-project SLUG stop --main`).
  This keeps the volumes, binding and grants, but stops Mailpit and discards any mail in memory-backed
  (`tmpfs`) storage. Save any needed mail before stopping unless the inbox stores it durably. Preview and apply
  `--mailpit off` for that exact binding, then run `fight-project SLUG up TASK-NNNNN`
  (or `fight-project SLUG up --main`) to restore its other routes.
- **Application-owned gateway:** Leave Mailpit running. Stop only the owning TLS gateway with
  `./bin/runtime --worktree /absolute/checkout docker compose --profile https stop https`
  (omit `--worktree /absolute/checkout` for main). Preview and apply `--mailpit off` for that binding,
  then start the app normally.

Application-owned worktree `down` disposes its Mailpit but keeps the opt-in;
[explicit retirement](#scoped-task-preparation-and-retirement) also
removes the binding. Verify the inbox no longer serves and peers still work. Retire its owned Herd block
separately if applicable. Do not remove DNS enrollment, trust or a shared project leaf. The supplier does not
serve HTTP for the inbox; an optional front-door HTTP handler may only redirect to the exact HTTPS origin.
