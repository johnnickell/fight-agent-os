# TASK-00774: Keep host binds for isolated development

**Retain the current layout.** A Docker-managed volume can hold the built client assets without losing live
host edits, but it removes only the asset mounts. It does not remove the source, Git, dependency, tooling,
or other runtime binds that can hold cleanup. It also takes the generated manifest and bundles out of reach
of ordinary host tools. This run did not show a finish benefit that justifies that trade.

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

This targets one concrete output reader path, not every form of mount hold. [TASK-00769](../tasks/00769-TASK.md)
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
2. Time the baseline `./bin/client build`, then `./bin/database start`, `./bin/database migrate` and
   `./bin/up --worktree "$PWD"` as one cold-start interval. Time another `./bin/up --worktree "$PWD"`
   with the same running containers for the warm check. Fetch `/`, `/api/v1/auth/csrf` and the script from
   `manifest.json` over verified HTTPS. Compare asset hashes, generated-file counts and `du -sk` and
   `du -sb` from the same CLI image. Check `./bin/client versions`, `vendor/autoload.php`, the FPM
   Xdebug version, and that FPM can read but cannot write the build mount. Restart just the task FPM and
   gateway, wait for readiness and repeat the checks. Keep the generated ingress model needed by the pilot
   in the original runtime. Time the genuine `./bin/down --worktree "$PWD"` and check native absence.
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
5. Start and migrate the new task database as before. Start `web postgres postgres_test seaweedfs` with
   `./bin/runtime docker compose --file PILOT up -d --no-build --wait --wait-timeout 120`; check
   `php vendor/bin/doctrine-migrations up-to-date --no-interaction` in `web`. Use the same Compose prefix
   with `--profile https --profile mail up -d --no-build --wait --wait-timeout 120` for the remaining
   services. Run `nginx -t` and `nginx -s reload` in only the task gateway, then `./bin/https check-ingress`
   and the verified application requests above. For the warm measurement repeat the pilot start with existing
   services and no migration. The extra overlay does not pass through `bin/up`, which regenerates the default
   model; the pilot used the prepared ingress model. Do not use this procedure on a checkout with custom
   runtime mounts, or count its start interval as an exact benchmark of `bin/up`.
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

## Observed results

macOS 26.6.2 (arm64), OrbStack 2.2.5, Docker Engine 29.8.2 and Compose 5.5.0. One sequential sample per
variant and operation in baseline-then-pilot order. Cold means no task containers or database volumes,
not an empty Docker image/layer cache or a fresh dependency install. Warm means rechecking an already
running stack, not waking a stopped one; the separate FPM/gateway restart checked recovery. Docker images,
locked dependencies and existing shared caches were available, and the second run could inherit warmer
filesystem and builder caches. These are wall-clock observations, not estimates or claims of speedup.

| Measure | Baseline | Pilot |
| --- | ---: | ---: |
| Client build (s) | 12.59 | 12.93 |
| Cold service start through HTTPS root/CSRF readiness (s) | 33.43 | 38.89 |
| Warm running-stack check through HTTPS readiness (s) | 8.27 | 6.11 |
| Host create, edit, rename away, rename back, delete (ms; one HTTP request each) | 82.0, 84.1, 87.9, 78.2, 88.7 | 96.2, 89.5, 82.8, 83.8, 89.2 |
| Selected build directory, reported allocated KiB / apparent bytes | 3,092 / 3,063,804 | 3,092 / 3,065,252 |
| Native cleanup, including exact external volume deletion for pilot (s) | 17.77 | 6.11 |

The baseline used `bin/up` including its cached image-build check; the pilot used the prebuilt images and
scoped Compose/readiness steps. Both waited for the same services, schema currency, root and CSRF. Startup
numbers reflect those command differences as well as normal run-to-run variation. The `du` figures are only
for the selected build tree as seen from Linux, not host free space or total Docker VM allocation. No
permission repair or data recovery was needed in either run. The pilot added three manual steps: seed the
volume's ownership, supply the separate writer/reader mounts, and remove the external volume separately.

Both runs generated 47 files with matching manifest and HTTPS JavaScript SHA-256s across builds and service
restart. FPM read dependencies and the manifest but could not write the build mount. Composer autoload and
locked Node dependency checks worked; Xdebug 3.5.0 was present. The baseline had the host-readable manifest
under the task runtime. In the pilot, the manifest was readable through CLI tooling but absent at that host
path; the host-only marker did not cross into the volume. The writer and files had the same numeric owner;
the inspected build directory mode was `0700` on the baseline bind and `0755` on the volume so the gateway
could traverse it. The pilot did not qualify attached IDE debugging. The measured build does not generate
source maps.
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
delta is one sample with both output trees already small. It is not evidence of fewer source or runtime holds.

The smallest useful follow-up, if a real generated-asset hold recurs, is an opt-in asset-volume trial on a
single disposable checkout. First capture which live consumer actually prevents finish; repeat guarded finish
on eligible disposable source with and without that output bind, and verify a supported host debugging/export
path. Retain the baseline when host tools need the files or when the blocker is a source, ancestor, or
unqualified live mount. Do not add source synchronization to address a hold this trial did not demonstrate.
