# TASK-00774: Keep host binds for isolated development

**Retain the current layout.** A Docker-managed volume held the built client assets without losing live
host edits. A controlled asset reader held guarded finish on the bind but not on the volume. The volume
still needed separate cleanup, took the generated manifest and bundles out of reach of ordinary host tools,
and did not remove the source, Git, dependency, tooling or other runtime binds. Use a volume only if a
real asset reader repeatedly blocks retirement and the checkout can give up direct host access to those files.

## What changed in the pilot

Both runs used application revision `24facccf191a4bea21d69bcc333f6a05d8040e66`, one registered isolated
Agent OS checkout and fresh disposable task database and storage for each run. The baseline used the real
worktree model. The pilot put only `/app/var/client/build` on one Docker `local` volume with no driver
options or host device. The normal client build still consumed host source and the same locked dependencies.
Its container wrote to the volume; PHP-FPM, Nginx and the CLI tooling service read from it. The volume
was not a disguised host bind. No source synchronization, code deployment or default configuration change
was needed.

| Area | Baseline | Pilot |
| --- | --- | --- |
| Built client assets | Runtime output directory; writable through the CLI output mount and by the builder, read-only in FPM and Nginx | Builder writable; CLI, FPM and Nginx read-only; host path no longer gets these files |
| Source, Git, dependencies | Checkout paths, including `vendor` and installed frontend tools; Git common directory read-only for CLI tooling | Unchanged |
| Other generated outputs | Runtime binds for shared React build, checks, OpenAPI, validations and tooling reports | Unchanged |
| Task config, secrets and TLS | Runtime and supplier binds; no new host port | Unchanged |
| Data and temporary state | PostgreSQL and SeaweedFS volumes; tmpfs for test DB, mail and service scratch | Unchanged |

This targets one concrete output reader path, not every form of mount hold. [TASK-00769](../tasks/archive/00769-TASK.md)
showed that a live direct bind can still read the original backing after a host rename or replacement. It
also showed why a named volume with a host device is not a workaround. The pilot removes the asset path
from the three service views above, not from every possible consumer; the CLI still has a broader host
output mount. A real independent reader can still hold another path, and an in-use volume cannot simply
be deleted. The [existing guards](../../docs/engineering/LOCAL_TOOLING.md#qualify-a-live-docker-mount-on-orbstack)
remain necessary. None of these observations authorize removal if backing or consumer identity is unknown.

## Repeat the comparison

1. Use a clean, registered, disposable checkout at the tested revision, with no current task containers,
   volumes, network or active checks. Inventory the selected daemon and checkout with `docker context show`,
   `./bin/runtime inspect` and Docker's native inspections. Capture only mount types, destinations, access
   modes, safe paths and resource identities; do not save full Docker or Compose models with environments.
   Follow [isolated setup](../../docs/engineering/RESOURCE_LIFECYCLE.md#build-and-browse-an-isolated-agent-os-checkout)
   and [scoped ingress](../../docs/engineering/LOCAL_INGRESS.md#scoped-task-preparation-and-retirement).
   Bring up neither main nor shared infrastructure. Reuse the existing project certificate if valid; stop if
   supported exact-name HTTPS is unavailable. This run used the existing enrolled wildcard leaf and external
   loopback front door. No Herd include or new leaf was needed.
2. Prepare locked dependencies, project images (`./bin/up --worktree "$PWD" --build-only`), the verified
   task HTTPS model and assets **before** starting the matched cold timer. Build baseline assets with
   `./bin/client build`. Keep the prepared ingress model in the selected runtime for both layouts. For the
   matched cold and warm boundaries and common start sequence see step 5. Fetch the script from
   `manifest.json` over verified HTTPS. Compare asset hashes, generated-file counts and `du -sk` and `du -sb`
   from the same CLI image. Check `./bin/client versions`, `vendor/autoload.php`, and that FPM can read but
   cannot write the build mount. Run the debugger check below. Restart only the task FPM and gateway and
   recheck readiness and assets. Time the genuine `./bin/down --worktree "$PWD"` and verify native absence
   before preparing the other layout.
3. After down, build the same project images with `./bin/up --worktree "$PWD" --build-only`. Create a fresh
   Docker volume with `docker volume create --driver local NAME`; inspect that `Driver` is `local` and
   `Options` is empty. On this non-root fixture the blank volume needed initial directory ownership. Make a
   temporary image from the pinned Node image in [`bin/client`](../../bin/client) with `/pilot` owned by
   `id -u` and `id -g` (mode `0755`) and one empty file in it. Run it as that numeric identity, borrowing no
   credentials and adding no capabilities, with the empty volume mounted on `/pilot` for this one Docker
   copy-up operation. Check that the directory is writable, remove the empty file, and remove the temporary
   image tag. Subsequent mounts use `volume-nocopy`; do not initialize a volume from existing host output.
4. In private scratch, add the following mount under each of `services.web.volumes`,
   `services.https_php.volumes` and `services.https.volumes` in a temporary Compose file. Add `pilot_assets`
   under top-level `volumes` with `external: true` and `name: NAME` (the exact owned volume). Do not modify
   checked-in files or overwrite the native runtime model.

   ```yaml
   - type: volume
     source: pilot_assets
     target: /app/var/client/build
     read_only: true
     volume: { nocopy: true }
   ```

   Check a filtered merged model with `./bin/runtime docker compose --file PILOT --profile https config`.
   Use the same Docker run from `bin/client build`, including its image, numeric identity, limits, network,
   dependency check and npm scripts. Replace only the writer's build-output `--mount` with
   `type=volume,source=NAME,target=/app/var/client/build,volume-nocopy`. The existing wrapper does not have
   a switch for this, so the experiment passed the matching command through `./bin/runtime docker run`.
   Time the build. Place a synthetic hidden file in the original host output path; verify the pilot does not
   get that file and the host path does not get the generated manifest. Do not copy assets back.
5. For each matched cold sample, use `./bin/runtime inspect` and native project-label inventory to verify
   zero task containers (including stopped ones), data volumes and private networks after preparation.
   The prebuilt pilot asset volume is external and already populated, just like the baseline output path.
   Start the timer immediately before `./bin/database start`, then run `./bin/database migrate`. With
   `./bin/runtime docker compose`, run `up -d --no-build --wait --wait-timeout 120 web postgres postgres_test seaweedfs`,
   check `exec -T web php vendor/bin/doctrine-migrations up-to-date --no-interaction`, and run
   `--profile https --profile mail up -d --no-build --wait --wait-timeout 120`. Only the pilot adds `--file PILOT`
   to those Compose invocations; both use the same native database wrappers. Run `nginx -t` and
   `nginx -s reload` in only the task gateway. Poll the existing canonical origin with default-trust curl
   (`--noproxy '*' -fsS --max-time 2`) for the client shell marker (`Loading application`) at `/` and a
   successful GET of `/api/v1/auth/csrf`. In both layouts allow up to 40 tries, waiting 250 ms after each
   miss. Stop at the first successful pair; check `./bin/https check-ingress` and inspect the live mounts
   separately afterward.

   For each matched **warm** sample, first confirm all seven task services are running and healthy, the
   expected asset mount serves the matching script, and the same HTTPS root/CSRF check passes. Time the
   same sequence as cold, starting at `./bin/database start`, but skip `./bin/database migrate` in both
   layouts (keep the migration currency check). Stop at the first pair of HTTP 200 responses with verified
   TLS and the root marker. Check that the service IDs are unchanged during the timer. Keep image and asset
   builds, ingress preparation, mount switching, and the separate ingress check out of both timers. For a
   warm-only recheck, switch only the three asset consumers outside the timer with
   `--profile https --profile mail up -d --no-build --no-deps --wait --wait-timeout 120 web https_php https`
   using the overlay to enter the pilot and no overlay to restore. This keeps the same disposable task
   database and storage running. After restoring and verifying binds, host manifest and served asset hash,
   check that no container mounts the owned volume, remove it and verify native absence. Do not apply the
   overlay to a checkout with custom or unqualified runtime mounts.
6. In each run, temporarily add a Twig `include ... ignore missing` of a new synthetic file to the client
   shell, keeping the original host bytes. Confirm via verified HTTPS that the response sees the newly
   created marker, its edited contents, its disappearance after rename, its return after rename back and
   its disappearance after deletion. Measure monotonic time from just before each host operation to the
   first matching HTTP response. Restore only the pilot's exact edits; if another writer has changed the
   file, do not overwrite it. Recheck the clean diff before teardown or gates.
7. Remove only the task resources. Time `./bin/down --worktree "$PWD"`, and for the pilot also the exact
   external volume removal via `docker volume rm NAME` after verifying its identity and no live consumers.
   Check project containers, volumes (including `NAME`), networks, task image tags and output absence. A
   disjoint read-only fixture on a separate bind should retain its marker, identity and start time across
   both stops. Never stop a real peer to get a clean result. Verify the unchanged main and peer front doors
   with safe reads. Remove the disjoint fixture by its verified ID and remove its synthetic marker. Use
   ordinary baseline build and startup with no extra Compose file to check rollback. An active registered
   Build checkout is not eligible for source retirement: do not invoke `finish` against it.

### Debug a mapped host file

In each running layout, verify the tooling container's read-only `/app` source bind and actual asset mount.
Exclusively create a new synthetic PHP file in the host `scripts/` directory: assign a harmless string on
line 3, then exit successfully if it matches. Run a one-connection debugger client inside the task's `web`
container, listening on an ephemeral `127.0.0.1` port there, with bounded accept/read timeouts. Run only
that file in a child PHP CLI process with `XDEBUG_MODE=debug`, `XDEBUG_TRIGGER=1`, `-d auto_prepend_file=none`,
`-d xdebug.client_host=127.0.0.1` and the selected `-d xdebug.client_port=PORT`. Disabling the prepend for
this child keeps it out of application bootstrap and secrets. No host listener, published port, IDE setting
or service setting is needed.

Verify the debugger's `init` file URI under `/app/scripts/`, match the container and host file hashes, and
set a DBGp line breakpoint at line 3. Send `run`, check the `break` response and exact file/line, then run
again and detach to verify exit 0. Close the listener and check that `xdebug_info('mode')` is empty in fresh
invocations in both task PHP containers. Remove only the unchanged synthetic host file. See
[local debugging guidance](../../docs/engineering/LOCAL_PHP.md#trigger-an-ide-debugger) for normal IDE use.

## Observed results

macOS 26.6.2 (arm64), OrbStack 2.2.5, Docker Engine 29.8.2 and Compose 5.5.0. One successful sample per
layout for each row, baseline then pilot. Matched cold means no task containers, data volumes or private
networks, not an empty image cache or a fresh dependency install. Matched warm means rechecking an
already running, healthy stack, not timing startup after a stop. The separate FPM/gateway restart checked
recovery. The runs used existing locked dependencies and shared caches; the second layout could inherit
warmer caches. These are wall-clock observations, not estimates or claims of speedup.

| Measure | Baseline | Pilot |
| --- | ---: | ---: |
| Client build (s) | 12.59 | 12.93 |
| Original startup observations, **not comparable** (s) | 33.43, database already running | 38.89, database created inside timer |
| Matched cold service start through verified HTTPS root/CSRF (s) | 34.66 | 40.09 |
| Original warm observations, **not comparable** (s) | 8.27, full `bin/up` | 6.11, scoped prebuilt startup |
| Matched warm recheck through verified HTTPS root/CSRF (s) | 5.56 | 5.44 |
| Host create, edit, rename away, rename back, delete (ms; one HTTP request each) | 82.0, 84.1, 87.9, 78.2, 88.7 | 96.2, 89.5, 82.8, 83.8, 89.2 |
| Selected build directory, reported allocated KiB / apparent bytes | 3,092 / 3,063,804 | 3,092 / 3,065,252 |
| Native cleanup, including exact external volume deletion for pilot (s) | 17.77 | 6.11 |

The original baseline startup timers included `bin/up` and its cached image-build and ingress preparation;
original pilot timers used prebuilt images, and its warm timer included a separate ingress probe. Neither
original cold figure includes the client build, and the baseline database had already started. Keep those
figures as history, not matched comparisons. Both matched pairs excluded image and asset builds, volume
seeding, certificate/model preparation and post-readiness checks. Only the pilot parsed the extra Compose
file. A cold rehearsal checked ingress before the task route was ready and failed TLS; it is not a sample.
All four matched samples needed zero failed polls after gateway reload. For the warm pair, no task service
was recreated inside either timer. PostgreSQL, the test database, SeaweedFS and Mailpit also kept their
container IDs while switching layouts and restoring the ordinary binds.

The timed client builds used the same dependency check, package build and client build, with the volume
seed outside the timer. The original host edit probes used the same file operations and HTTPS checks in
both layouts. The `du` figures cover only the selected build tree as seen from Linux, not host free space
or total Docker VM allocation. No permission repair or data recovery was needed. The pilot adds three
manual steps: seed ownership, supply the separate writer and reader mounts, and retire the external volume.

Both runs generated 47 files with matching manifest and HTTPS JavaScript SHA-256s across builds and service
restart. FPM read dependencies and the manifest but could not write the build mount. Composer autoload and
locked Node dependency checks worked; Xdebug 3.5.0 was present. The baseline had the host-readable manifest
under the task runtime. In the pilot, the manifest was readable through CLI tooling but absent at that host
path; the host-only marker did not cross into the volume. The writer and files had the same numeric owner;
the inspected build directory mode was `0700` on the baseline bind and `0755` on the volume so the gateway
could traverse it. The matched pair also stopped at line 3 in the same mapped synthetic host file in both
CLI layouts, matched its SHA-256 and resumed to a successful exit. The listener closed; the service settings
stayed unchanged and fresh CLI invocations in both containers verified debug off. Browser-triggered FPM and
a desktop IDE were not exercised. The absence of client source maps and normal host access to volume assets
remain separate limits.
Chromium 149 opened `/login` on the pilot using only the existing public CA in a private profile, loaded the
built JavaScript, rendered **Application access** for the fresh installation and fetched a same-origin CSRF
proof. No login, account creation or visual change was tested.

Both normal downs removed seven task containers, two task data volumes, the private network, two task image
tags and the host output directory. The pilot volume and seed image tag were also removed. The task route
left the verified ingress inventory between pilot and rollback. The separate reader kept its container ID,
start time and synthetic marker hash across the two downs; the main/peer gateways and front doors kept their
IDs and start times, the proxy file digest stayed the same, and the peer origins were still serving. No peer
data store was read or changed. Ordinary startup after removal of the overlay restored the host manifest and
FPM/Nginx binds, the same served JavaScript hash, root/CSRF readiness and the same observed Chromium page.
Source, installed dependencies, the runtime locator/configuration and tooling cache were retained for the
registered Build checkout. This is an actual scoped **runtime down**, not a
source `finish` measurement. A source-consumer precheck already held on an active or unknown host cwd,
writer or reader before the experiment; nothing here qualifies removal of the Build checkout. The cleanup
comparison times the same scoped down with the pilot's required volume retirement included. The original
pilot also had one tiny host sentinel in its output tree. One pair is not evidence of faster cleanup or fewer
source or runtime holds. The warm-only recheck restored the ordinary bind model without tearing down the
assessment stack. The host manifest and served asset hash stayed the same; the temporary volume and seed tag
were absent afterward, and peer identities and front-door readiness were unchanged.

## Guarded finish on separate fixtures

Use two fresh registered sibling checkouts at the same revision and clean fixture refs contained in canonical
HEAD. Qualify the [layout and effective hooks](../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support)
before allocation. These are runtime-backed, unenrolled qualification fixtures, not published branches or
[runtime-free fixtures](../../docs/engineering/RESOURCE_LIFECYCLE.md#runtime-free-qualification-fixtures).
Run public `bin/down --worktree "$fixture"` once to pin the native locator, then use `bin/runtime --worktree
"$fixture" paths var/client/build` for the exact private output path. Use only a synthetic marker and the
already-local pinned Node image. Do not start an application stack or create a domain binding or TLS leaf
for this reduced finish check.

For each variant, create one no-network project-labeled reader through `bin/runtime --worktree "$fixture"
docker run` and a separate no-network reader outside its Compose project. Both read the same marker
through read-only mounts: the runtime's asset directory in the baseline, or a fresh options-free `local`
volume in the pilot (seed it as above). Check another reader on a disjoint private scratch bind as a
control. Use exact IDs, non-root user, no added capabilities and no published ports. Save only identities,
mount facts and the marker hashes. Confirm the original registry is available and look up the exact native
registration with `DomainBinding::current`; require no binding. For an enrolled fixture, do not run this
unenrolled procedure: use scoped down and the [binding retirement and lock procedure](../../docs/engineering/LOCAL_DOMAINS.md#retire-a-worktree-binding),
which verifies the saved proof through the guarded effect. Never infer absence from missing inventory.

Run the existing [guarded remover](../../scripts/Runtime/WorktreeRemoval.php) from canonical safe cwd using
`Installation::resolve($root, $fixture, teardown: true)` and `WorktreeRemoval::remove($root, $installation,
$fullOid)` through the pinned host PHP. This is the existing ancestry-qualified, non-force fixture route;
leave all source, ref, hook, consumer and runtime checks enabled. The public delivery `finish` requires live
publication and is not part of this test. Time the guarded call with the independent readers still running.
If the owned asset bind holds, verify native project absence and retained source/runtime first, verify
continued reads by exact ID, explicitly remove only that owned reader and time the same guarded retry. If
finish succeeds with the volume reader still live, verify its identity and data before stopping it; then
remove only the exact now-unused external volume. Check source, registration, ref, runtime/locator, tags,
volumes, networks and containers for absence. Remove the separate control only after its preservation check.

| One finish sample each, elapsed seconds | Baseline bind | Pilot volume |
| --- | --- | --- |
| First guarded call with asset reader live | 3.47; expected bind hold | 27.81; finished with reader live |
| First call removed | Project reader | Project reader, source, registration, ref and saved runtime/config |
| First call retained | Output/marker, saved runtime/locator, source, registration and exact ref | External asset volume and its reader, outside retired source/runtime |
| Later owned cleanup | Stop/remove asset reader 0.44; guarded retry 24.22 | Stop/remove asset reader 1.69; remove exact volume 0.28 |

Both ultimately reported `deleted` through non-force Worktrunk, with owned source, registration, ref,
runtime and native resources absent. The bind hold named the live independent container; project teardown
had already removed its own reader. Both independent asset and disjoint readers returned the same marker
hash by exact container ID before and after the first call, until explicitly retired. The pilot also
verified unchanged reader start times; the baseline mount-format probe could not print those fields for a
bind and does not establish unchanged start time. Main/peer identities and the proxy config digest matched,
and their HTTPS front doors still responded. No peer data stores were read. This tests one output-reader
hold, not full application delivery, dependency retirement, or removal of the active assessment checkout.
It shows that the volume can let source finish proceed independently of that asset reader, not that end-to-end
cleanup is faster. A source, ancestor or unqualified live mount can still hold either layout.

If the same asset hold recurs on a real checkout, the smallest rollout decision is a one-checkout opt-in,
with a supported way for host tools to read or export the assets and a plan to retire the external volume.
Retain the baseline when host tools need direct file access or a different mount blocks finish. Do not add
source synchronization for a hold this trial did not demonstrate.
