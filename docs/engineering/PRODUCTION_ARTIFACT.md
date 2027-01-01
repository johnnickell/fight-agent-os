# Production artifact

`bin/production-build` builds one Docker image from an exact commit. Run that image as both `fpm` and `nginx`
(two containers, one image identity). It does not replace contributor Compose or publish anything.
See the [runtime flow and source trace](production-artifact/README.md).

## Build and identify

Use Docker Buildx with the containerd image store on an authorized build host. The build downloads pinned base images, locked Composer/npm
packages and Debian runtime updates. It needs no application secrets. The streamed Git archive is the only
source context; no checkout mounts, ignored files, local dependencies or `.runs/` are sent. Build stages
install tools, compile the browser bundle and run the existing OpenAPI and validation exporters. Only runtime
packages and generated application inputs reach the final image.

```sh
./bin/production-build "$commit" "$version" "$new_metadata_file"
image=$(jq -er '."image.name"' "$new_metadata_file")
docker image inspect "$image"
```

Use application CalVer `YYYY.MM.DD`, `.2` and up for additional releases on the same UTC date, and optional
`-rc.N`. The convention for separately authorized Git release branches is `release/<version>`; this build
neither requires nor creates a release branch or tag. Use a new metadata file outside the source context.
Record the commit, target platform and Buildx metadata. Keep the manifest/index and config digests from
Buildx's exporter output and inspect the loaded image by its digest. A Docker tag or branch tip is not that identity. Retain/transfer the
same artifact for promotion; never rebind an accepted identifier to a rebuild. Base pins are in the Dockerfile;
`/usr/share/fight/` holds the locked npm inputs, lock hashes, Composer license inventory and resolved Debian
package versions. Debian package resolution can change between builds. The bundled font and browser third-party
notices accompany the hashed assets; password corpus license and integrity metadata are in `/app/resources/passwords`.

## CI candidate handoff

The existing **Frontend pass** builds the actual production image after selected checks and fixture cleanup.
It packages smoke-affected changes on `develop`/`main` pushes and PRs targeting those branches, and also
packages same-repository `release/<CalVer>` PRs into those branches even when smoke is unaffected, unless the
shared selector marks the change planning-only. The selector must first verify the event checkout. For PRs the
source is the checked-out synthetic merge, not the release branch tip. Only eligible release PRs with a valid
CalVer use the branch version; the ordinary smoke-driven path uses a provisional UTC date and run ID.
Record the run and attempt alongside CalVer and the digests. No version is accepted for promotion by building it.

CI exercises the same image for both runtime roles with disposable PostgreSQL, synthetic settings and private
TLS. It checks the HTTPS browser shell and compiled script, CSRF, login validation, the packaged password corpus
and Argon2id. It sends no mail. The run summary binds the exact source, lock hashes, Buildx version, OCI index,
platform manifest and config digests, and the `image.tar` transport checksum. Check all required results on the
same event commit separately; a packaged-runtime pass alone does not qualify it for delivery.

**Delivery is disabled.** An Actions artifact in this public repository is available to signed-in users with
repository read access, not just staging operators. A package's license label and the MIT application license
are not approval to distribute the complete image. Review the exact `/usr/share/fight/` Composer and Debian
inventories, `/usr/share/doc/` notices, PHP licenses, browser bundle and font notices, password corpus and its
CC BY-SA terms, and the private exports for that image. Resolve source/notice obligations and any supplier
access restrictions before approving the audience. No candidate archive or runtime inventory is uploaded.
The repository owner must approve the channel, reader audience, exact eligible source and redistribution, and
retention covering the staging/promotion handoff. Native Actions retention is suitable only if that audience
is approved. Otherwise identify an already authorized restricted channel. Do not add publication credentials
or privileged PR execution, or treat expiry/missing bytes as a reason to rebuild.

When authorized delivery exists, obtain the completed producer run's original `candidate.json` separately
from the archive download. Confirm required check results, event commit and run attempt in GitHub. Download
exactly `candidate.json` and `image.tar` from the approved artifact into an empty directory, then run:

```sh
python3 scripts/production_candidate.py verify "$original_candidate_json" "$download_directory"
```

The verifier needs Python 3.11+. It compares the original record and transport checksum, then independently
checks the OCI index, runnable manifest, config and layer digests in the archive. It neither builds, loads,
starts nor deploys anything. A missing or partial set stays unverified. For separately authorized staging
handoff, Docker with the containerd store can load the verified archive and inspect the recorded index digest;
use the runtime contract below. Record the successful retrieval, exact identities and expiry before treating
it as available. Promotion takes those same bytes; do not rebind an accepted CalVer to a rerun.

## Runtime contract

Use both roles from the **same image digest**, with a read-only root, UID/GID `33:33`, no added capabilities
and `no-new-privileges`. Set resource limits for both. The two roles need separate writable `/tmp` mounts
(e.g. 64 MiB tmpfs each). Never mount over `/app` or `/app/var`; browser assets, validation metadata and OpenAPI
there are immutable. If using application local file storage or the scheduler, mount only the corresponding
`/app/var/storage` or `/app/var/scheduler` directory, privately owned and writable by UID 33. Twig uses no disk
cache. FPM master and application diagnostics go to stderr; NGINX does not log request paths or headers.

- **FPM:** attach to a private application network with the name/alias `php`, FastCGI port 9000 not published.
  Supply the application settings below and access to a migrated PostgreSQL database. The startup preflight
  runs the existing HTTP boot checks (including the PostgreSQL auth-admission table and Resend composition),
  checks packaged inputs and exits nonzero if they fail. Neither role sends mail or mutates schema on startup.
- **NGINX:** supply only `APP_BROWSER_ORIGIN` (exact canonical HTTPS origin, same as FPM), and readable,
  read-only `/run/secrets/tls.crt` and `/run/secrets/tls.key`. Use a certificate for that origin. NGINX listens
  on 8443 and must receive real TLS; the owner maps the origin port to that listener. Host must match the
  canonical authority: omit HTTPS port 443, include any nondefault port. NGINX passes that authority, the
  effective origin port and the transport peer to PHP, not forwarded-header assertions. Serve
  only the HTTPS listener, never FastCGI. Confirm readiness through HTTPS root and the same-origin CSRF API;
  a running process alone is not an application check.

FPM accepts `APP_ENV=staging` or `production` (`prod` alias) with debug off and Swagger unset or `[]`. Set
`APP_AUTH_TRANSPORT=direct`, `APP_AUTH_TRUSTED_PROXIES=[]`, the canonical browser/activation/reset origin,
paths `/activate` and `/reset-password/complete`, and the explicit auth and invitation budgets listed in
[`.env.example`](../../.env.example). Set `APP_CREDENTIAL_DELIVERY_ADAPTER=resend` and an approved
`APP_RESEND_FROM`. Inject `DATABASE_URL`, `APP_ACCESS_TOKEN_CONFIG`, the independent CSRF, authentication,
activation and delivery keys, and `APP_RESEND_API_KEY` using protected runtime settings. The existing
`/run/secrets/application` read-only JSON string map is supported; nonempty process settings take precedence.
Keep these settings and database/storage state separate by environment. The gateway does not need application
secrets. See [browser request security](BROWSER_AUTH_REQUESTS.md), [tokens](ACCESS_TOKENS.md) and
[mail delivery](MAIL_DELIVERY.md) for the owning formats and limits. Actual sends need reachability to the
fixed Resend HTTPS endpoint; startup does not contact it. Host/project checkout observation and local suppliers
such as Mailpit are not requirements for hosted boot.

Prepare the installation explicitly from the same image on the selected private network. Use `--entrypoint php`
for each authorized one-off, with a separate protected configuration for that command:

- **Database owner:** run `vendor/bin/doctrine-migrations migrate --no-interaction` with only `DATABASE_URL`.
  Mount a read-only `/run/secrets/application` JSON string map containing just that key, with a DSN for a
  dedicated migration login. Give it schema creation/change access and ownership of the migration-managed
  objects in the target database, not cluster-wide privileges. The database owner also grants the separate
  app login access to the required tables and sequences, including objects created by future migrations.
  Do not mount the FPM map or override its DSN in place; the loader still reads the rest.
- **Installation authority owner:** run `scripts/managed_policy.php preview --internal`, then
  `scripts/managed_policy.php apply --internal` after inspecting the [managed catalog plan](MANAGED_POLICY.md).
  Use a separate config with `DATABASE_URL` for catalog access, plus `APP_BROWSER_ORIGIN`,
  `APP_ACCESS_TOKEN_CONFIG` and `APP_CSRF_MAC_KEY` for the existing composition checks. Do not supply
  migration credentials or mail delivery secrets. Protected endpoints need the reconciled catalog;
  the application does not seed it at boot.
- **Application operator:** choose the exact `scripts/console.php` subcommand from the
  [console](CONSOLE_INVITATIONS.md) or [credential recovery](CREDENTIAL_RECOVERY.md) runbook. Give that
  command only the database permissions, settings and secrets it needs; provide provider credentials only
  for an operation authorized to attempt delivery. Do not use the migration or FPM secret mount.

These are separate invocations, not startup options. The image does not provision PostgreSQL, storage, email, DNS, front-door TLS or backups.
Local artifact qualification is not hosted delivery, deployment or live provider verification.
