# Critical browser smoke

Use `./bin/browser-smoke [all|fragment|reload|tabs|revocation|theme]` for standalone smoke. It checks five
narrow browser contracts. In [local verification](BUILD.md#run-the-local-verification-passes), `./bin/verify`
selects HTTPS smoke separately from Frontend and runs `./bin/browser-smoke all` when smoke needs a fresh
result. If Frontend is also selected and not excluded, it must pass or reuse a valid result before smoke
can proceed. Excluding Frontend does not exclude smoke or remove its checked bundle requirement.
The legacy `./bin/build` runs smoke after its client checks on a fresh build. The hosted Frontend job has
its own smoke step, described below.
There is no test retry, quarantine, screenshot baseline or general E2E expansion.
See the [runtime-flow diagram and source traces](browser-smoke/README.md) for the native and local worktree routes.

## Explicit prerequisites and isolation

Use [local tooling](LOCAL_TOOLING.md) for prerequisites in the selected checkout. Smoke needs the CLI image
with the matching digest-pinned PHP FPM binary, OpenSSL and NSS `certutil`, plus locked client dependencies,
validation exports and a checked production bundle at `var/client/check/production/manifest.json`.

- **Frontend is not excluded:** `./bin/build` produces the checked assets through its client pass before
  smoke. For focused smoke, run `./bin/client check` first if the checked output is missing or stale.
- **Frontend is excluded but smoke stays selected:** Use only an existing checked bundle that is current for
  the selected checkout and other smoke prerequisites allowed by the operator's decision. If the bundle is
  missing or stale, report HTTPS smoke blocked and name the needed checked production bundle at
  `var/client/check/production/manifest.json`. Do not run `./bin/client check` or use `./bin/build` to prepare
  it. `./bin/client build` writes ordinary development assets, not the checked bundle smoke uses.

Smoke does not rebuild assets or run PHPUnit. No smoke command installs tools, updates locks, writes planning
or starts Docker services.

The existing Playwright **1.61.0** lock selects two exact browser suppliers. The digest-pinned local image
supplies Chromium **149.0.7827.0**, revision **1228**, and the container runner still requires that exact version.
Native CI's locked Playwright catalog supplies Chromium/headless-shell **149.0.7827.55**, revision **1228**,
confirmed by hosted setup downloads. With `BROWSER_SMOKE_NATIVE=1`, the runner reads the installed
`playwright-core` catalog through its exported package metadata path, requires matching valid Chromium and
headless-shell versions/revisions, and checks the actual browser against that exact version. Missing/invalid
metadata or a different browser fails closed; neither mode accepts a patch range or version override.
No additional runner dependency or product-test download is introduced. The runner also checks the existing
Node **24.22.1** / npm **11.19.1** install receipt. Local execution remains containerized in the selected CLI
image; native CI retains its existing explicit locked browser provisioning.
On Ubuntu 24.04, CI uses Sury's maintained, signed Noble APT repository to install PHP 8.5 CLI and FPM plus
PostgreSQL, mbstring and XML support before `setup-php` configures extensions. Hosted browser smoke does not
install Xdebug; the separate PHP pass still uses it for Unit coverage. Before running smoke, CI verifies that
CLI and FPM package versions match, both binaries report the same PHP version
(8.5.14 or a later 8.5 patch), and both load the required extensions. CI verifies the SHA-256 digests of the native Nginx and Mailpit
downloads and extracts them without installing or starting system services. The PHP setup command starts only
its own loopback Nginx and Mailpit processes, with a disposable localhost TLS leaf/CA and catcher database.
The job records each guarded PostgreSQL resource after creating it. It drops only the resources it created,
even after partial setup or a failed listener check. No containers may be running. This is not a claim
about workstation shared ingress or default trust.

The hosted [Frontend pass](../../.github/workflows/client-checks.yml) runs
`php scripts/browser_smoke_setup.php native php scripts/browser_smoke.php all` against its checked assets.
For a manual full application build in a prepared native environment with Xdebug,
`php scripts/browser_smoke_setup.php native php scripts/build.php` runs smoke once after the client checks.
These are alternatives, not two hosted smoke steps. Native setup requires `nginx`, `mailpit`, `php-fpm8.5`, OpenSSL and NSS;
set `FIGHT_BROWSER_SMOKE_MIME_TYPES` to the absolute path from the pinned Nginx package when needed.

The phase holds the backend coverage database lock, verifies the configured AND connected guarded test
database, resets/migrates it before **each** scenario, and resets it again in `finally`. It never reads the
normal application's database. Synthetic Super Admin invitation setup uses the registered existing console
command and its normal catcher provider. An initially nonempty catcher holds the phase without deleting mail.
Only an initially empty, task-owned disposable catcher is cleared; cleanup verifies zero messages.

### Ordinary direct main (no shared-ingress enrollment)

After ordinary dependency/assets/metadata/TLS and full-stack setup (`./bin/up`), prepare the gateway:

```sh
./bin/browser-smoke setup --ca "$(mkcert -CAROOT)/rootCA.pem"
```

For standalone smoke, meet the checked bundle prerequisite above, then run `./bin/browser-smoke all`.
Use `./bin/build` instead only when a full legacy build is needed and no local pass is excluded. After all
checks and independent consumers finish, run `./bin/browser-smoke setup --remove-direct`.

The effective ordinary Compose model automatically selects a **private direct Nginx**. It uses the pinned
production gateway image/configuration and existing localhost leaf/key, but listens on 18443 only on the
selected project's private network, with no published ports or shared-network attachment. Its only upstream
is `web:19087`, never development FPM. Chromium visits **https://localhost:18443** with a browser-only mapping
to this private gateway's native IP and trusts the supplied public CA in its disposable NSS store. The normal
file-mounted main gateway, development services/database, TLS files and workstation trust/DNS stay unchanged.
Only the existing guarded test database and initially empty disposable catcher are used. No shared-ingress
configuration is read or required. On macOS, explicitly select an installed capable OpenSSL for hostname
verification, e.g. `FIGHT_INGRESS_OPENSSL=/opt/homebrew/opt/openssl@3/bin/openssl`.

The reserved `<compose-project>-browser-https` container carries native project/service labels and exact mounts.
An existing container is refused rather than replaced; `setup --remove-direct` checks ownership before stopping
and removing only that fixture and its verified direct configuration, metadata, and public CA. Removal uses
an already-built CLI image in a disposable container; it does not need the `web` service running or Composer
installed. Unrecognized files and containers are preserved. Main `bin/down` also removes the project-labeled
orphan without deleting persistent data. After interrupted preparation, inspect that exact container and use
the same scoped removal before preparing again; do not overwrite unknown state. Direct setup publishes the
public CA and its digests together in one file. If publication fails, the exact configuration and any owned
container can be removed without a CA file or a working `web` service.
Do not run teardown or startup beneath a gate. A stale removed/recreated gateway requires fresh explicit setup.

For safe direct-topology qualification inside an already selected worktree, `setup --direct --ca PUBLIC_CA
--cert-dir EXISTING_LOCALHOST_LEAF_DIRECTORY` uses the same path and project, without altering its shared task
gateway. The directory supplies only `localhost.pem` and `localhost-key.pem` mounts; no CA private key is mounted.
Use an independently prepared disposable localhost CA/leaf when appropriate, never copy main private keys.
Remove this private fixture and any owned disposable TLS material afterward, then repeat worktree setup below.
This qualifies direct Nginx/browser transport, not a claim of operating the canonical main stack.

### Private verification in a linked TASK

Use [private runtime preparation](RESOURCE_LIFECYCLE.md#prepare-an-isolated-task-for-private-verification)
first. Set `runtime` to the exact runtime directory reported by `./bin/runtime inspect`. Generate a disposable
localhost leaf and CA in that project's output directory. Use an OpenSSL that supports hostname verification
and `-copy_extensions` (for example, Homebrew OpenSSL 3 on macOS). Do not install the CA on the workstation.

```sh
# Run once for this allocation. On interruption inspect the directory; don't overwrite its files.
export FIGHT_INGRESS_OPENSSL="$(command -v openssl)"
certs="$runtime/output/verification-tls"
( umask 077; mkdir "$certs" && cd "$certs" &&
  "$FIGHT_INGRESS_OPENSSL" req -x509 -newkey rsa:2048 -noenc -days 2 -subj '/CN=TASK verification CA' \
    -addext 'basicConstraints=critical,CA:TRUE' -addext 'keyUsage=critical,keyCertSign' \
    -keyout ca.key -out ca.pem &&
  "$FIGHT_INGRESS_OPENSSL" req -new -newkey rsa:2048 -noenc -subj '/CN=localhost' \
    -addext 'subjectAltName=DNS:localhost' -keyout localhost-key.pem -out localhost.csr &&
  "$FIGHT_INGRESS_OPENSSL" x509 -req -days 2 -copy_extensions copy -in localhost.csr \
    -CA ca.pem -CAkey ca.key -out localhost.pem && rm ca.key localhost.csr )
./bin/browser-smoke setup --direct --ca "$certs/ca.pem" --cert-dir "$certs"
```

Expect `https://localhost:18443 (private-direct-nginx)`. Only the private network carries browser traffic;
no host port, shared network, workstation trust or ingress certificate is used. Smoke verifies the served
certificate, exact origin, protected test database and empty disposable mail catcher. A leaf outside the
supplied CA or without the `localhost` identity is refused. This result cannot qualify a shared route.

After interrupted gateway setup, inspect the exact project and use `./bin/browser-smoke setup --remove-direct`
while the CLI image remains available. Retry setup only after the owned fixture is gone and the public CA and
leaf/key are valid. If TLS generation itself failed, retire the selected allocation with exact-path `bin/down`
and prepare it again. Ordinary task down covers all disposable gateway and TLS output, including partial
preparation; no domain retirement is implied.

### Shared-ingress worktree (or explicitly enrolled main)

Explicitly select the existing selected gateway's test supplier after ordinary setup (`./bin/up --worktree
/absolute/selected/checkout`), using ONLY the existing public CA (never its private key):

```sh
./bin/browser-smoke setup --ca /absolute/canonical/var/local-ingress/certs/rootCA.pem
./bin/browser-smoke all
```

Setup points this gateway at `web:19087` and the checked asset directory. It keeps the existing asset URL
allowlist and response headers, validates and gracefully reloads that Nginx, and records its configuration
and public CA digests under ignored `var/browser-smoke/`. It never
changes shared supplier/router configuration, TLS leaves, trust, DNS or peer routes. This is an explicit exclusive
test mode for the selected task origin: ordinary development requests are unavailable when no fixture runs.
`./bin/up --worktree /absolute/selected/checkout` restores the ordinary development upstream afterward; rerun
browser setup before further smoke acceptance. Do not refresh startup underneath a gate.

### Shared fixture contracts

Each scenario starts actual FPM on the project-private `web:19087`, executing **public/index.php**, using only the
guarded test database and fresh external keys. The production gateway still owns TLS, canonical FastCGI metadata,
headers, static assets and disabled request/error logs. No custom Node terminator, PHP router or production test
route remains. Shared-ingress journeys use the actual chain:

`Chromium → existing external front door → shared verified-TLS ingress → task Nginx → isolated FPM/application`.

The browser trusts ONLY the existing public CA in its private NSS store. An exact per-browser host mapping to
the existing front door is recorded, not installed as workstation DNS. Certificate validation remains enabled:
no `ignoreHTTPSErrors`, insecure flags or global trust changes. Readiness uses trusted root navigation with the
main application bundle blocked and a per-invocation FPM readiness header checked **before** same-origin CSRF
fetch or any browser database operation. A disposable FPM prepend adds only that random correlation header;
it does not route requests or set HTTPS metadata. A restored/wrong development gateway cannot pass this barrier.
Successful activation then uses the uniquely seeded grant and fixture keys. Unknown existing FastCGI listeners are preserved/refused, and the owned FPM process must
remain alive throughout each scenario. The task-private upstream has no fallback to the development FPM/database.
No claim is made about production TLS, external mail or deployment enrollment.

Application keys and signing secrets are generated per invocation outside source. Node/browser receive a
minimal credential-free environment, fixed `en-US`, UTC, 1280×800 and dark OS preference. Fresh profiles,
test schema and synthetic invitation eliminate order dependence. Production clock behavior is not accelerated:
refresh is triggered by cold documents, not artificial expiry or wall-clock waits.

## Why these five scenarios need a real browser

| Scenario | Browser-exclusive observation | Synchronization |
|---|---|---|
| `fragment` | Real activation link capture replaces visible/history URL before form input/navigation; TLS cookies are Secure/HttpOnly/SameSite Strict, and script cannot read refresh at its matching cookie path; request target/referrer omit possession material | Form readiness, actual activation response/state and ordinary back navigation |
| `reload` | A new document has no memory access authority; cookie-backed refresh is unauthenticated by Bearer and `/me` cannot precede its completion | Explicit held refresh request, release, authoritative principal response and Dashboard |
| `tabs` | Two cold real pages queue on an actual held Web Lock; exactly one refresh serves both, then native BroadcastChannel logout retires both without another login/refresh loop | Native lock inventory, explicit release, both rendered principals and logout states |
| `revocation` | Another cookie jar is denied by the server immediately after revocation; same-origin owning-session lists converge; native Cancel-first dialog focus is visible and in viewport after keyboard movement | Real mutation/read outcomes, list state, immediate Bearer 401, denied cookie restoration and native focus |
| `theme` | Blocking React's main bundle still leaves the OS-dark prepaint applied to the loading shell; a live OS-light change reaches the rendered root | Resource barrier and DOM theme mutation |

Only `fragment` activates through UI. Other scenarios use deterministic API setup. Revocation obtains CSRF
and logs in with same-origin browser `fetch` in a real independent cookie jar, then cold-loads the application
through its real refresh cookie. No login-form selector/input/click is involved; UI is used only for the
critical confirmation/focus/invalidation interaction. Unit/component/security/catalog suites remain the
owners of validation, permission matrices, accessibility breadth and failure permutations. Another cookie jar
has no cross-context/device push guarantee: the server denies its next request. No cross-device UI convergence,
universal browser/assistive-technology support or accessibility/security certification is claimed.

## Bounds, artifacts and evidence

Readiness/state polling has a 10-second deadline and 25 ms sampling interval; it is not an arbitrary startup
sleep. Playwright actions have 10-second bounds, catcher operations 5 seconds, crypto/tool commands 15 seconds,
and each scenario process 120 seconds. FPM shutdown is bounded at two seconds. No scenario is replayed on
failure. Any nonzero result fails the named canonical phase. Explicit repeatability commands are separate evidence, not hidden retries.

The browser rejects product requests outside the exact fixture origin, including the second cookie jar.
No trace/video/screenshot/HAR/console dump/HTML snapshot or rich test reporter is enabled. Failures print only
scenario, fixed step (including browser initialization, supplier, launch and version admission), allowlisted
safe UI states, numeric HTTP status and bounded browser network error codes.
Credentials and URLs never become assertion operands in output. Password/grant/cookie/access-token markers remain in memory; after browser close,
profile bytes are scanned for those actual markers before deletion. Browser local/session storage, IndexedDB,
Cache Storage, service workers, visible URL and history state are checked independently. Browser-owned history
retention remains subject to TASK-00064's narrow S64-HISTORY-01 amendment, not a general browser-internals-erasure
promise. Passing byte scans describe only the observed disposable profile, not forensic certification.

Normal success/failure closes profiles/FPM, empties the owned mailbox, resets the guarded schema and removes
per-run keys, NSS stores and runtime scratch under `var/browser-smoke/run-*`. To qualify cleanup separately
from the gate, run just `fragment` with `PLAYWRIGHT_BROWSERS_PATH` set to a nonexistent directory (pass it
with `docker compose exec -e` for local tooling). Require a nonzero exit at `browser-launch`, then inspect the
cleanup fields in the summary and the owned services. This exercises cleanup after seeding without editing
checked assets or running another PHP suite. The prepared public CA and gateway
metadata are not secret test keys; they remain for subsequent invocations until owned task runtime teardown.
Native setup stops its owned Nginx and Mailpit and removes the envelope, CA, leaf and catcher database on
normal return or bounded failure. The workflow checks for leftover listeners and files even if the gate failed.
Abrupt engine loss/SIGKILL cannot guarantee cleanup: preserve the failed result,
inspect native processes and exact task state before retry. No prior success substitutes for interrupted evidence.

`.runs/build/reports/browser-smoke/summary.json` records an opaque run ID, scenario/assertion counts, durations,
browser version, exit, source stability, topology/origin, setup gateway/public-CA digests and cleanup booleans.
The owner replaces the summary atomically and exits nonzero if it cannot publish it. For a fresh run,
`./bin/verify` requires the current run ID, all five journeys, successful cleanup and the prepared route identity.
A standalone single-journey summary is not evidence for `all`. Focused checks compare tracked and unignored bytes,
modes, index and status; the full gate also checks dependencies and artifacts.
No application runtime reads `.runs/`. Reports are verification evidence, never independent Review or QA acceptance.
