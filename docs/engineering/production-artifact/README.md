# Packaged HTTPS and database setup flow

Existing implementation at `c5c6b93573907b810faaa9e570e23ae45f945c78`. See the
[operator guide](../PRODUCTION_ARTIFACT.md) and [editable Python](runtime-flow.py).

![Packaged HTTPS request and database setup flow](runtime-flow.png)

One immutable image supplies the NGINX and PHP-FPM containers and the explicit PHP CLI one-offs. The
owner maps the configured HTTPS port to NGINX's listener, keeps FastCGI private and scopes each mount.
A DSN is the database connection string. Use `git show REVISION:path` with the exact revision above
for the traced source.

| Edge | Source and meaning |
|---|---|
| P1 | [`start`](../../../etc/docker/production/start) selects a serving role; the migration one-off overrides it with PHP. The [`runtime-secrets.php`](../../../etc/docker/php/runtime-secrets.php) prepend reads the migration-only config, and [`cli-config.php`](../../../cli-config.php) passes its `DATABASE_URL` to Doctrine DBAL. Doctrine applies the versioned migrations to the selected database before serving. |
| P2 | [`managed_policy.php`](../../../scripts/managed_policy.php) loads container services and dispatches the explicit catalog preview or apply. [`config/common/persistence.php`](../../../config/common/persistence.php) supplies PostgreSQL persistence. The catalog is not seeded at boot. |
| R1 | [`startup.php`](../../../etc/docker/production/startup.php) renders the authority from the validated origin: omit 443, retain a nondefault port. [`nginx.conf`](../../../etc/docker/production/nginx.conf) terminates TLS, rejects other Host values with 421 and serves only the static allowlist directly. |
| R2 | [`nginx.conf`](../../../etc/docker/production/nginx.conf) passes nonstatic application requests to `php:9000` with canonical `HTTP_HOST`, `HTTPS`, `SERVER_PORT` and the transport peer. [`php-fpm.conf`](../../../etc/docker/production/php-fpm.conf) listens there. [`public/index.php`](../../../public/index.php) loads [`bootstrap/app.php`](../../../bootstrap/app.php) and runs the HTTP app. |
| R3 | [`bootstrap/app.php`](../../../bootstrap/app.php) checks startup prerequisites, including PostgreSQL auth admission for hosted configuration; [`config/common/persistence.php`](../../../config/common/persistence.php) opens persistence using the application DSN when needed. Not every request reads PostgreSQL. |

This is a source trace, not proof of network enrollment or deployed privileges. Private network membership,
TLS provisioning and database privileges are operator boundaries. Internal request handlers, response paths,
storage mounts and provider delivery are omitted; this view does not assert any live TLS or provider reachability.
