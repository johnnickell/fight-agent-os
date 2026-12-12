# Access-token boundary

[ADR 0003](../../planning/adr/0003-browser-authentication-security-profile.md) owns the accepted security policy.
`AccessJwt` implements Fight Common `TokenEncoder`/`TokenDecoder`. The Access Control `TokenIssuer` shared by
`UserAuthentication` and `SessionLifecycle` supplies its five package-owned claims and expiration. Issuance preserves those claims and serializes only expiry
downward to integer UTC seconds, requiring `exp - iat = 900`; inconsistent supplied expiry still fails closed.
It adds issuer, single-element audience, `nbf = iat`, and random 128-bit lowercase hex JTI. Consumption independently
validates compact encoding, duplicate JSON members (including escaped names),
exact header/claim sets, types, signature, key, clock and identifiers. No roles, permissions or private claims.

## External configuration before boot

Every environment must provide `APP_ACCESS_TOKEN_CONFIG` as private JSON. Production never generates a key or
falls back to `APP_HMAC_SECRET`. Use a distinct keyring per environment and independent CSRF/delivery/request-HMAC
keys. Generate each signing secret with a cryptographic generator (`openssl rand -hex 32`); do not paste it into
logs, terminal transcripts or committed examples. Runtime configuration must remain external to public HTML,
source control, diagnostics and upload bundles.

The object has exactly these members **in this order**:

- `algorithm`: exact string `HS256`.
- `issuer`: exact HTTPS URL, at most 256 ASCII characters; host required, no userinfo/query/fragment.
- `audience`: exact 1–256 character ASCII identifier (`A–Z`, `a–z`, digits, `:._/-`); starts alphanumeric.
- `active_kid`: identifier of the sole active signing entry.
- `keys`: list with one active and optionally one verification-only previous entry.

Each active entry has exactly `kid`, then `secret_hex`. IDs are unique 1–64 character `[A-Za-z0-9_-]` strings.
Secrets contain 32–64 decoded bytes represented by lowercase hex. Startup rejects malformed/short/repeated-byte
keys (fewer than 16 distinct bytes), reused signing secrets, duplicate IDs and an absent active signer. These
checks cannot prove entropy: operators must generate random material, not encode human-chosen passwords.

The previous entry has exactly `kid`, `secret_hex`, `last_issued_at`, `verify_until`, in that order. The last two
are positive integer UTC seconds. `last_issued_at` cannot be in the server's future; `verify_until` must equal
`last_issued_at + 900`. Prior signatures require both `iat <= last_issued_at` and `now < verify_until`; there is
no indefinite fallback. Expired retained entries confer no authority. Remove compromised entries immediately.
All invalid configuration fails boot, even with only public routes; errors disclose only a fixed message.

## Rotation and integration

This is a bounded local keyring, not a key-management deployment. Arrange consumer readiness before switching
issuance (there is no multi-node rollout automation here). Select the new active entry and previous entry with
the last possible old issuance second. Synchronize clocks; retain the old entry only through its 900-second
window. New issuance always uses the active key. A grossly incorrect clock requires operational recovery, not
an expanded grace period. Production provisioning, deployment enrollment and emergency rotation are separate.

The shared package `Clock` port uses precise UTC `SystemDeliveryClock`. Login and session lifecycle retain
precise time for validation, rotation and session deadlines. Delivery grant/lease/outcome deadlines are also
precise. Request validation and keyring checks use precise `SystemAccessClock`. Never floor a shared clock,
round persisted deadlines or add grace to obtain integer JWT times.

Under the explicitly approved [ADR precision clarification](../../planning/adr/0003-browser-authentication-security-profile.md#approved-access-expiry-precision-clarification),
`AccessJwt` uses only supplied expiry's `getTimestamp()` for serialized `exp`. Package integer `iat` and other
claims remain unchanged; serialized `exp` must equal `iat + 900`. Expiry that floors to a different second is
refused, not repaired by computing another deadline. Package DateTime/`TokenSet` expiry retains its original
fractional precision, while JWT expiry can be less than one second earlier, never later. Their whole-second
timing representations agree; they are not subsecond-identical. Future login/refresh responses must expose
whole-second timing no later than JWT expiry, not round package DateTime upward. [Activation](ACTIVATION.md) now supplies this response mapping through `SessionResponder`; [canonical login](LOGIN.md) now reuses that response mapping. [Refresh](SESSION_CONTINUITY.md) uses the matching whole-second representation. Tests use representative fractional clocks and persisted hard deadlines, not only
whole-second fixtures.

`AuthenticateAccessToken` verifies the token synchronously and sends only the needed non-secret claims through
`QueryBus` to the registered `CheckAccessSessionHandler`. The handler reads the package user and session fresh,
requires an active user and a usable owned session, and compares the authentication versions and issuance time.
It rechecks token expiry after both reads. A failed check or store outage denies without exposing the exception.
Only the adapter constructs the package `AuthenticationContext`; the query returns a boolean, not a principal.

The registered API-v1 group uses `ApiActionSecurity` inside the [safe API boundary](SAFE_HTTP_ERRORS.md).
It uses `BearerCredential` and the security adapter before constructing a fresh package
`CurrentPrincipalProvider` per protected request. The unused standalone middleware was removed. It overwrites authentication/current-principal/security attributes only after verified resolution;
no shared caching provider or client-supplied authority is used. `/me` is the first protected operation.
See [matched-Action security](../api/README.md#matched-action-security-task-00117) for the exact public
allowlist, metadata placement, permission conjunction and safe projection. See [Login](LOGIN.md) and [session continuity](SESSION_CONTINUITY.md) for the browser credential entry paths.

The extractor accepts exact case-sensitive `Bearer ` plus one compact token, at most 2048 token bytes (2055
header bytes). It rejects duplicated/folded headers, whitespace/control ambiguity, alternative credential
fields (`access_token`, `token`, `authorization`) and recognizable compact tokens in query/body/cookie sources,
even alongside a valid header. Ordinary noncredential cookies and request fields remain allowed. Raw
`HTTP_AUTHORIZATION` is compared when available because PSR-7 implementations may normalize whitespace first;
a deployment must preserve raw headers and reject repeated physical headers at ingress. Body inspection is
bounded to 16 KiB, requires a seekable stream and preserves its cursor. Larger/streamed protected operations
need an explicitly planned transport policy rather than silently bypassing inspection.

Known refusals use 401 JSend `fail` with `data.message: "Authentication required."`,
`WWW-Authenticate: Bearer`, `Cache-Control: no-store`, and safe `X-Correlation-ID`.
No token, claim, key, SQL, decoder diagnostic or authentication audit event is logged by this boundary.
Existing approved public reads remain public. OpenAPI describes the actual `/me`, login, refresh and logout
operations.
