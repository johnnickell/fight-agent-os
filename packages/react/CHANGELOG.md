# Changelog

## 0.4.1 — unreleased

- Activation confirms the account was activated and offers a Continue link to the host’s home destination.
  Sign-in and session restoration confirm the outcome without making claims about host features or permissions.
- An uncertain ordinary invitation can return the original User ID as `error.invitationUserId` alongside
  the correlation ID. Use the ID for authorized inspection; do not submit the invitation again.

## 0.4.0

- **Breaking Roles API cutover:** Grant and revoke send `confirm: true` and `expected_revision`. Apply starts
  with the displayed membership revision and uses each request's exact returned `data.revision` for the next
  request. If Apply stops, it distinguishes confirmed, rejected, uncertain, and unsent changes as applicable.
  A conflict or unconfirmed response requires a fresh read and confirmation. Publish matching API and browser
  assets together; confirm-only requests and null membership success data are not supported. Direct
  `changePermission` callers now receive the settled revision instead of `true`.
- **Custom Role transports:** Forward the sixth `mutate` argument, `onDispatch`, or invoke it once immediately
  before sending the request, never during preparation. Otherwise Apply may label a sent write with a lost
  response “Not sent.” The bundled `createAccountSession` transport already signals dispatch.
- Password Change displays fixed field feedback for a wrong current password without signing out. Lost authority
  still follows the existing sign-in recovery path.
- `ResetCompletionJourney` and `PasswordChangePage` clear the password fields and block resubmission when a sent request cannot be confirmed. Reset completion also clears the reset link and offers sign-in. Password change stays blocked after the app reopens and restores the old sign-in. The account session uses a marker with no credentials or account details and clears it on a successful new sign-in, not on cookie restoration. Preparation failures and definitive, correctable rejections still allow another attempt. Confirmed success is unchanged; no host workaround is needed.

- After a peer tab signs in, a fresh reply with valid bindings from that tab can restore realtime grant comparison. The previous handles stay retired.
- Public import paths and CSS tokens are unchanged.

## 0.3.0

- Hosts can opt in to renewing the realtime grant before it expires with `realtimeRenewalLeadMs` on `createAccountSession`. The existing session refresh handles renewal; hosts that omit the option keep their usual refresh timing.
- Use `captureRealtimeGrant()` and `canOverlapRealtimeGrants()` from the account session coordinator to check whether two grants are still valid and share the same session, principal, audience, and topic permissions. This check does not authorize a stream. The hub still enforces expiry and access.
- No changes are required for existing hosts. To use renewal or overlap, have the backend issue grant timing and bindings on login and refresh as documented in the bundled README. Public import paths and CSS tokens are unchanged.

## 0.2.0

- The public account session exposes the optional realtime grant through `getRealtimeGrant()` and `subscribeRealtimeGrant()`. Reading or observing it does not make requests or start another refresh loop. The grant stays in memory. A recoverable refresh failure keeps it, but sign-out, terminal clearing, account replacement and a successful refresh without a grant remove it. See the README for subscription and mixed-version tab behavior. Do not persist or log the grant.
- When a sent invitation activation cannot be confirmed, the activation form clears the local invitation and password fields and prevents another submission. It explains that activation may already have completed and directs the user to sign in.
- **Host migration:** If your resolver omitted `signIn` in `0.1.0`, map it to a public sign-in page before upgrading. Use the default resolver only if `/login` is public. Without a public sign-in destination, the activation form does not open. Keep that destination reachable without a session while the journey is mounted. Imports, CSS tokens and the server API are unchanged.
- If you call `ActivationService.submit` directly, handle an `uncertain` result by offering sign-in instead of resubmitting. The service accepts an optional callback for this result. Confirmed success, correctable validation errors and failures before dispatch remain distinct. The `ApiClient.post` type also adds an optional dispatch callback; existing callers need not pass it.
- Signing out in one tab immediately clears local access in the other tabs. Those tabs show that server sign-out is unconfirmed; only the initiating tab can confirm it from the server response.
- After a different account signs in and is verified, Users, Active Sessions and invitation detail can make fresh reads without a page reload, subject to the new account's permissions. Refreshing permissions for the same account still does not replay a refused read.

## 0.1.0 — first release candidate

- Exposes compiled `account`, `controls`, and `styles.css` entry points for React 19 and Bootstrap 5, with TypeScript declarations.
- Includes branded human account and administration screens, session/current-principal integration, and shared tables with restorable URL state. Free-text search is for host-owned queries, not Access Control lists.
- Replaces the unpublished `@fight/react` candidate name. Moving from that candidate requires replacing the dependency and import paths together. The earlier reference archive does not identify the new release bytes.
- See the bundled README for the HTTP API v1, boot schema version 2, backend baseline, and local-only evidence boundaries.
