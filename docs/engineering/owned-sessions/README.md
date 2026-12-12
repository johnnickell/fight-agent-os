# Self-service session request flow

![Self-service list and revoke request flow](session-requests.png)

Existing implementation at `5196f2df2d795578aa5943659dccec1f6b2d77b7`. This view follows the two
`/api/v1/me/sessions` operations from HTTP admission to their package handlers. Dotted arrows show runtime
calls, not static dependencies. The `L` and `R` labels order the list and revoke paths independently.

| Edge | Source trace and meaning |
|---|---|
| L1, R1 | [`ApiActionSecurity::process()`](../../../src/Adapter/Http/Middleware/Api/Auth/ApiActionSecurity.php) extracts the bearer credential, verifies current user and session state through the [security adapter](../../../src/Adapter/Security/AccessToken/AuthenticateAccessToken.php), constructs a request-local principal provider and checks the action's own permission. |
| L2 | [`ListOwnedSessionsAction::handle()`](../../../src/Adapter/Http/Action/Api/V1/Sessions/ListOwnedSessionsAction.php) sends the admitted user's ID, current session ID and bounded pagination on the configured query bus. |
| L3 | [`ListOwnedSessionsHandler::handle()`](../../../src/Application/Security/Session/QueryHandler/ListOwnedSessionsHandler.php) dispatches package `ListActiveSessions` through the same bus. The package validates scope and page, including the current-session marker. The owned handler adds optional coarse hints only for returned session IDs and sends a typed result back to HTTP. |
| R2, R3 | [`RevokeOwnedSessionAction::handle()`](../../../src/Adapter/Http/Action/Api/V1/Sessions/RevokeOwnedSessionAction.php) dispatches `GetSessionOwner` through the query bus. The [handler](../../../src/Application/Security/Session/QueryHandler/GetSessionOwnerHandler.php) returns only the owner of the exact session, even when inactive. The action compares it with the admitted user before dispatching package `RevokeSession` through the command bus. The package handler owns lifecycle checks, the revocation and audit transaction, and post-commit notification. |

[`config/application/sessions.php`](../../../config/application/sessions.php) wires the session actions and
registers both listing handlers and the package revoke handler. [`config/application/authority_reads.php`](../../../config/application/authority_reads.php) registers the
owner query. Access Control v0.12.0 (`3802c3c34b94b5eb8ad74fe2140d2e35f65698c6`) supplies both package handlers.

The diagram omits return arrows, permission and access-session query details, response formatting, device
persistence and cleanup, business locks, the separate installation administration routes, and the browser
login/refresh/logout and CSRF pipelines. It is a
source trace, not proof of runtime security or independent acceptance. See [owned sessions](../OWNED_SESSIONS.md)
for behavior and wire contracts, and [editable Python](session-requests.py) for the image source.
