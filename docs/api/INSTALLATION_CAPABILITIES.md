# Read installation diagnostics

`GET /api/v1/installation/capabilities` returns the current Planning installation observations. It requires a
live Bearer session and the exact current `READ_INSTALLATION_INFORMATION` permission. The managed catalog
marks that permission `SUPER_ADMIN_ONLY`; it reaches managed Super Admins through explicit installation policy
reconciliation. Login, other administrative permissions, and a cached browser principal are not enough.

The default response is JSend JSON (`status: success`, `data.schema_version: 1`). Send the exact header
`Accept: text/plain` to copy the same report as text. Errors are always JSend JSON; responses are `no-store`
and include `X-Correlation-ID`. There are no query parameters or request body. Neither representation selects
a target, sends a report anywhere, or authorizes changes. See the private v1 OpenAPI operation for field names.

| Capability key | What the application checks |
| --- | --- |
| `application` | The application can answer the query; `version` is the running PHP release, not a source or image identifier. |
| `postgresql` | The configured database answers a read-only numeric server release query. |
| `migrations` | A bounded read of Doctrine's recorded migration identities agrees with the migration files shipped with this application. No migration runs. |
| `https_ingress` | Not checkable from inside the container (`host_ingress_not_checkable`). The report does not call the origin. Run the [host HTTPS ingress check](../engineering/LOCAL_INGRESS.md#check-https-ingress-from-the-host). It checks reachability, not application health or installation readiness. |
| `approved_roots` | The approved-root supplier observes exact configured mounts and access metadata. The report includes only safe `root:` aliases and access flags, never host paths or children. |
| `planning_storage` | The private S3 endpoint responds to an anonymous request to its service root. HTTP 403 with an S3 XML `AccessDenied` error reports `not_checkable` / `anonymous_access_refused`: the refusal verifies neither readiness nor signed access, object isolation, or durability. |
| `mailpit` | The private readiness endpoint responds successfully. No mailbox or message is read. |
| `persistence` | Persistence and recovery are not verified by this query. Use the operator tools. |

The handler requests one new observation per capability; reports are not cached. Each database, root, and
HTTP worker attempt is limited to 1.5 seconds. HTTP also has a 1.25-second transfer limit. The reader stops
when a response body would exceed 32 KiB, even when the supplier does not declare its length. It reports
`malformed_response` without using the partial body. Only the private S3 check retains body bytes, to recognize
an anonymous refusal; the other checks discard them as they arrive. There are no retries, redirects,
caller-selected URLs, authentication forwarding, or remote writes.
`observed_at` records when the check began. `freshness: stale` means the observation was already at least 15
seconds old when the report was assembled, or the clock moved backward. A negative result may still be fresh.
Only verified numeric PHP and PostgreSQL versions are returned; other version fields are `null`.

The result can be `healthy`, `degraded`, `unavailable`, `stale`, `unsupported`, or `not_checkable`. Use
`reason_code` for decisions about display and fixed `explanation` text for people. For example, distinguish
`not_configured`, `not_mounted`, `unreachable`, `timeout`, `unhealthy`, `migration_required`,
`migration_mismatch`, `malformed_response`, `host_ingress_not_checkable`, `persistence_not_verified`, and
`internal_unavailable`. An unexpected application fault uses the existing correlated, redacted internal error.
A negative or stale observation never triggers repair and cannot be used as operational authority.

The Dashboard’s **Planning installation guide** uses this same JSON View, fetched only on explicit request.
It holds no persistent copy, labels aging or disconnected results stale, and removes the report when the
current permission scope ends. Its copy control projects fixed labels, states, timestamps and numeric versions;
it does not copy the operator-chosen root aliases or supplier prose.

See the [request flow and source traces](installation-capabilities/README.md). For pre-application checks,
use `./bin/planning-preflight`; for explicit runtime operations, use the
[Planning runtime runbook](../engineering/PLANNING_RUNTIME.md).
