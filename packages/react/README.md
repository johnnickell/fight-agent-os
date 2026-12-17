# @fight-systems/react-foundation

Shared controls, branding, and human-account screens for Fight applications. The ES module package uses React and React DOM 19, Bootstrap 5, React-Bootstrap, and strict TypeScript. The host supplies one copy of each React peer. Do not bring in Tailwind or a second styling system.

Install the published baseline with `npm install --save-exact @fight-systems/react-foundation@0.4.0`. The proposed `0.4.1` patch is unreleased. To test it before publication, pass the reviewed `.tgz` path to `npm install --save-exact` instead. Commit the host manifest and lockfile together when adopting a published version. Installing the library does not install account endpoints or provision users.

## Planned shared form validation

[AccessControl TASK-00263](https://github.com/johnnickell/fight-access-control/blob/develop/planning/tasks/00263-TASK.md)
sets the starter adoption target: extend the shared schema consumer with verified browser-safe Fight Common rules and a
Formik adapter. Host endpoints deliver the published schema; React Foundation owns the reusable client validators. Compare
client outcomes with actual PHP parser and validation behavior, and do not treat an unknown rule as passing. The host still
validates all submissions. This does not expand the rule set or entry points of the current release.

## Use the public entry points

- `@fight-systems/react-foundation/controls`: controls, public and error layouts, theme preference, and branding.
- `@fight-systems/react-foundation/account`: account screens, account links, and the session and current-principal owner.
- `@fight-systems/react-foundation/styles.css`: compiled Bootstrap and shared defaults. Import it once, then import the host's override stylesheet. Consumers do not need Sass.

Use a browser bundler that supports ESM, React JSX, and CSS imports. The library does not require the Agent OS router or Storybook. Render public screens outside the authenticated tree where a credential link must remain inert until the user submits it. For routes with a continuing session, call `useAccountSession` once at the host boundary and pass the resulting services into the screens. Use `LoginJourney` only when that standalone screen is the session owner; otherwise compose `LoginPage` with the existing owner.

```tsx
import { createAccountSession, LoginPage, useAccountSession } from '@fight-systems/react-foundation/account';
import { BrandProvider, ShellLayout } from '@fight-systems/react-foundation/controls';
import '@fight-systems/react-foundation/styles.css';
import './brand.css';

function SignIn() {
  const { session, retired } = useAccountSession(() =>
    createAccountSession({ schemaVersion: 2, apiBasePath: '/api/v1' }, () => ({
      clear() {},
      dispose() {}
    }))
  );
  return (
    <BrandProvider brand={{ name: 'Harbor Desk', logo: { src: '/brand/sailboat.svg', alt: 'Harbor sailboat' } }}>
      <ShellLayout>
        {retired ? <p>Reload to sign in again.</p> : session && <LoginPage service={session.coordinator} schemas={session.schemas} />}
      </ShellLayout>
    </BrandProvider>
  );
}
```

The hook creates the session after mount and returns `null` before setup and after terminal retirement. Supply a factory that creates a fresh graph each time React sets up the effect, including development Strict Mode replay.

An intent owner can clear a host's pending destination at session retirement. Supply `AccountLinksProvider` to map semantic destinations such as `signIn`, `account`, and `invitation` to trusted same-origin paths and applicable display requirements. A destination can be omitted except where a journey requires it. The host still owns routing, outlet admission, and navigation. The credential readers follow the existing `/activate` and `/reset-password/complete` link and fragment contract.

If you mount `ActivationJourney` or `ActivationPage`, serve a sign-in page reachable without a session. In `0.1.0`, a host could omit the `signIn` mapping and still show the activation form. Before upgrading to `0.2.0`, add a public `signIn` mapping if your resolver omitted it. Use the default resolver only if the host serves `/login` publicly; otherwise map `signIn` to the host's own public path. Missing mappings and protected sign-in pages both leave the activation form unavailable. The journey uses the validated path from submission for unconfirmed-result recovery, even if the resolver later changes or omits it. Keep that path usable without a session for the life of the mounted journey, including while the request is pending and while the recovery link is displayed.

The server still authorizes requests and supplies the current principal. The library expects the Fight browser HTTP v1 transport at same-origin `/api/v1`, including public validation schemas, CSRF proofs, cookie-backed continuity and protected JSON. It neither installs endpoints nor grants any role or permission. The session factory uses the qualified browser transport, not a consumer-provided URL, headers, or fetch override. It owns memory-only credentials, a single authority cache, and terminal retirement. Do not persist credentials or the principal projection.

### Recover from an unconfirmed password submission

`ResetCompletionJourney` and `PasswordChangePage` do not retry a sent request when the result cannot
be confirmed. Both remove the password fields and submit action without announcing success. Reset
completion clears the captured reset link and offers sign-in. Signed-in password change stays blocked
when the user returns to the page, including after token renewal or reopening the app with a restored
sign-in. The page asks the user to sign out and sign in again. The account session clears the block
on a successful new sign-in, not on cookie restoration. To carry the block across a reload, the
package writes a marker in browser storage before sending the change. It stores no passwords,
credentials, or account details. If it cannot write the marker, it does not send the request.
No host workaround is needed. A preparation failure before dispatch or a definitive, correctable
rejection still lets the user try again.

If you call either password service directly, handle an `uncertain` result by offering the same
recovery, not by resubmitting. Confirmed success retains its existing session effects.

### Follow the optional realtime grant

Use `session.coordinator.getRealtimeGrant()` to read the current grant (`string | null`). Use
`subscribeRealtimeGrant(listener)` to be notified when that value changes, and call the returned function to
unsubscribe. The listener takes no arguments and does not run at subscription time; read the initial value
separately. In React, pass these two methods to `useSyncExternalStore` with `() => null` as the server snapshot.

```ts
const { getRealtimeGrant, subscribeRealtimeGrant } = session.coordinator;
const update = () => setLocalRealtimeCredential(getRealtimeGrant()); // Host-owned, memory only
const unsubscribe = subscribeRealtimeGrant(update);
update();
// Call unsubscribe when the host stops observing.
```

`null` means the current session has no usable `rtt` field. Login and successful refresh replace the grant,
including removing it if the new token has no grant. Sign-out and terminal clearing remove it immediately.
A pending or recoverably failed refresh retains the previous grant, including when another tab using
this version starts the refresh. This does not extend the grant's validity or keep the access token usable.
An explicit login attempt removes the previous grant, including in same-origin tabs that receive the login
notice, even during or after a failed refresh. An older notice that cannot distinguish a refresh from
account replacement also clears the grant. Reading or observing the grant makes no request and starts no
extra refresh loop. Treat it as an opaque credential for the realtime consumer only, not as proof of API
permission. Do not persist or log it. The API never returns the outer access JWT.

#### Renew early and check whether grants can overlap

A backend that supports handoff must issue `rtt` and a matching `rtt_binding` object in the signed outer
access token returned by both login and refresh. Bind the metadata to the exact grant being issued:

| Field in `rtt_binding` | Backend contract |
| --- | --- |
| `issued_at`, `expires_at` | Positive integer Unix milliseconds for the realtime grant, not the outer access token or the time a tab receives it. Expiry must follow issuance. Mint a new grant and timing on refresh. |
| `session`, `principal` | Stable, nonempty identifiers for the server session and principal. A replacement session must have a different identifier, even for the same principal. |
| `audience`, `topics` | Stable, nonempty identifiers for the exact hub audience and effective topic permissions. Use a canonical value for each, and change it whenever that scope changes; do not send a partial list or a wildcard stand-in. |

Use exact strings without surrounding whitespace. The entire encoded access token, including the grant and its
metadata, must fit the existing 2048-character limit. The session does not inspect the contents of `rtt`.
Keep the browser clock reasonably synchronized with the issuer. The hub, not the browser, must stop accepting
and serving the old grant at expiry.

To opt in, pass `{ realtimeRenewalLeadMs: 10_000 }` as the third argument to `createAccountSession`.
With valid metadata, the existing session timer aims to refresh that long before expiry, capped at half the
issued grant lifetime and never later than the ordinary access refresh. A late peer reply does not restart the
issuer's clock. The session reevaluates the deadline on resume; it cannot guarantee timely renewal while a
browser is suspended, offline or waiting for a server response. Omit the option to keep the existing refresh
cadence. Comparison is available with valid metadata even without early renewal. A peer login notice
retires the previous handles. A fresh, accepted reply with valid metadata from the tab that sent that
login notice can establish the new grant; a reply to the retired challenge cannot. Without that
confirmation, comparison stays unavailable until a successful local login or refresh.

Use `captureRealtimeGrant()` before starting a stream and keep the returned `RealtimeGrant` handle only in
memory. Pass its opaque `credential` to your stream adapter. On notification, capture the next handle, then
call `canOverlapRealtimeGrants(previous, next)` **immediately before** opening a replacement alongside the old
stream. If it returns `false`, close the old stream before attempting a replacement; if `next` is `null`, there
is no comparable credential to hand off. Use handles from the same mounted session, not copies. Recheck after
any asynchronous step before relying on overlap. The same subscription still only notifies when the opaque
credential changes; it is not an expiry notification.

A `true` result means the session can compare two currently valid grants with the same server-issued bindings.
It neither opens a stream nor authorizes subscriptions or refetches. The starter still owns the handoff,
hub configuration, authorized refetch, and stream cleanup on expiry, sign-out or account replacement.

## Backend and local setup

Use the same-origin Fight browser HTTP API v1 at `/api/v1` and boot schema version `2` (not an npm or Composer version). Both TASK-00598 reference hosts used Fight Access Control `v0.11.0` and Fight Common `v1.5.1` in this integration; these are the backend baseline for `0.1.0`, not a supported range of untested releases. The reference frontend used React/React DOM `19.3.0`, TypeScript `6.0.3`, and esbuild `0.28.2`. The package declares React peers `^19.0.0`; other tool or backend versions need their own compatibility check.

1. Use your host's tooling to install its locked dependencies, create independent ignored secrets and session keys, and migrate a disposable local database. Use HTTPS and matching origin/cookie settings before using credentials. Never copy secrets or production data from another installation.
2. Use the host's trusted first-admin bootstrap once. Complete activation with a synthetic local mailbox and the host's captured-mail worker or transport. Verify readiness before sign-in. Captured mail does not establish real inbox delivery or production readiness.
3. Implement public form schemas and CSRF bootstrap, Origin/CSRF admission for browser mutations, scoped secure HTTP-only session cookies, and the protected JSON responses the account library consumes. Verify current session and exact permission server-side before dispatch; use a safe `/me` projection. Hidden links, client permissions, and cookies on their own never grant access. Return safe errors, keep required server audit, and re-read state after an uncertain mutation instead of automatically replaying it.

Agent OS owns its OpenAPI description in its HTTP Actions and Responders; its source-backed generator is `./bin/openapi export`. Symfony owns its routes and account wire description through `scripts/account-openapi.php` in the [TASK-00598 reference integration](https://github.com/johnnickell/project-symfony/pull/40). Follow the host's setup and keep generated specs private. Public form-validation metadata is not OpenAPI publication. No private specification or credentials ship here.

### Human-account capability matrix

This summarizes the two reference integrations qualified under TASK-00598, not certification of every host or a claim that the earlier tested archive is identical to this one. Host-specific exposure and permissions still apply.

| Area | Reference integration | Critical boundary |
| --- | --- | --- |
| Sign-in, activation, password reset and change | Shared sign-in and forms with local captured activation/reset links | Acknowledgment does not prove delivery; keep one-time credentials out of logs and storage; retire sessions on reset/change |
| Current principal and sessions | Cookie-backed refresh and logout, own-session reads/revocation, separately authorized other-user session reads/revocation | Recheck current authority; keep self-service and administration separate; require an audited reason where contracted |
| Invitations and recovery | Ordinary and confirmed elevated issuance; read, retry, resend or correct allowed delivery work | Elevated issuance needs separate admission; recover the retained record, never blindly reissue an account |
| Users and role membership | Paged safe reads, lifecycle actions, role assignment/removal | Managed role and self/last-admin rules remain on the server; the qualified Symfony host does not expose user delete |
| Roles and permissions | Paged catalogs, custom Role maintenance, eligible Permission grants/revocations, read-only Permission catalog | Separate read/write admission; no managed-role editor or Permission-definition writes |
| Host integration | Branded public and authenticated layouts, host navigation and business pages, restorable tables | The host owns routes, backend policy, and application data; no Access Control search |

Symfony's account endpoints were qualified in local `dev` mode. This handoff does not cover self-registration, MFA, email-address change, Agent provisioning or HMAC secrets, real mail, production, or the unqualified Slim, Laravel, Yii, and CodeIgniter skeletons. Agent OS is a separate Slim-based application.

## Role and permission catalogs

Mount `RolesPage` with `cache={session.authority}`, `catalog={session.authorityCatalog}` and
`mutations={session.customRoles}`. Mount `PermissionsPage` with the same cache and catalog only.

When upgrading to `0.4.0` or later, upgrade the server and browser together if the server does not yet support revision checks. Grant and revoke send only `confirm: true` and the opaque
`expected_revision` from membership or the previous confirmed response. Successful no-store JSend must return
only `{ "revision": "…" }` in `data`. Use the revision established by that request, never a later snapshot.
The Agent OS host uses Access Control `v0.12.0` for the revision check inside the transaction, including no-ops.
On conflict, denial, lost or malformed response, or retired UI context, Apply stops. It shows partial results
in the surviving context, reloads authorized state, and discards the draft. Do not retry without fresh
confirmation. Older hosts should stay on a matching API/client pair until their adapters implement this contract.

If you supply a custom `mutate` transport to `CustomRoleService`, forward its sixth argument, `onDispatch`,
to the underlying transport. If your adapter sends the request itself, invoke `onDispatch?.()` exactly once,
immediately before sending, after preparation succeeds. Do not call it for a request that is never sent.
TypeScript can still accept a wrapper that drops the callback, but if a sent request loses its response,
Apply can then report “Not sent” instead of “Could not confirm.” Use the bundled `createAccountSession`
transport if you do not need a custom adapter; it already signals dispatch.

Register separate `READ_ROLES` and `READ_PERMISSIONS` requirements in the host router and navigation.
Use `authorityCatalogTablePolicy` with the shared URL helpers to preserve safe table options through host
navigation. The pages read sorted server pages and do not support free-text search or filters. The host can
retain role mutation feedback across an authority refresh with `notice` and `onOutcome`; keep it in memory,
limited to the current authentication context and route.

## Brand and theme

Supply plain `name` text and optionally `{ src, alt }` for a same-origin logo. Use a root-relative static SVG, PNG, WebP, or AVIF path with simple path segments. Remote, protocol-relative, encoded, query, and fragment locations are unsupported. Supply meaningful alt text. The host should serve reviewed logo bytes under its normal content security policy.

Set `data-bs-theme="light"` or `"dark"` on the document or host scope. As normal CSS loaded after the defaults, override the roles you need in each theme. The library uses system fallbacks unless the host already serves the optional Ubuntu and Open Sans fonts locally. The package does not load remote fonts.

```css
:root {
  --ui-font: system-ui, sans-serif;
  --ui-heading-font: Georgia, serif;
  --ui-space: 0.28rem;
  --ui-radius: 0.65rem;
}
:root[data-bs-theme='light'] {
  --ui-action: #126657;
  --bs-primary-rgb: 18, 102, 87;
}
:root[data-bs-theme='dark'] {
  --ui-action: #a2e4d0;
  --bs-primary-rgb: 162, 228, 208;
}
```

`--ui-background`, `--ui-surface`, `--ui-rail`, `--ui-raised`, `--ui-text`, `--ui-muted`, `--ui-border`, `--ui-action`, `--ui-action-hover`, `--ui-on-action`, `--ui-focus`, and the semantic status colors are defined in `packages/react/styles/base/_tokens.scss` in the source repository. Update Bootstrap RGB companions for the corresponding semantic color when using Bootstrap utilities. Verify contrast, visible focus, layout, and reduced motion after overriding tokens. Do not inject runtime CSS or arbitrary HTML.

## Stateful tables

`DataTable` owns the controls and emits one complete query and change reason. The parent owns data fetching, authorization, and any URL or router writes. `initial` seeds a mount; a new `restore.revision` applies external state without calling `onChange`. Supply a stable policy and a stable row key. Compose `TablePagination`, `TablePageSize`, `TablePageSummary`, and (only for searchable queries) `TableSearch` inside the table.

For browser-only hosts, `useTableLocation(policy)` handles canonical URLs and Back/Forward. Link a custom router to the same contract with `readTableQuery(location.search, policy)`, `writeTableQuery`, and an explicit restoration revision. Pass the raw search string to the reader so it can distinguish malformed UTF-8 from valid Unicode. Only table-owned fields spend the decoding budget; unrelated host parameters remain in the address.

- Users support `ID` and `Created` ordering. The defaults are `page=1&per_page=25&sort=Created&order=asc`.
- Roles and Permissions support `Name`, `ID`, and `Created` ordering. The defaults are `page=1&per_page=25&sort=Name&order=asc`.

None of these Access Control lists support search or filters. The server orders and counts the full authorized result set rather than sorting the displayed page.

For example, a library catalog can enable search for its own `readBooks` query. It filters and orders the authorized matching set before returning a page and its matching total. `readBooks` in this example belongs to the host, not the library:

```tsx
import { useEffect, useState } from 'react';
import {
  DataTable, TablePagination, TablePageSize, TablePageSummary, TableSearch, useTableLocation
} from '@fight-systems/react-foundation/controls';
import type { TableData, TablePolicy, TableQuery } from '@fight-systems/react-foundation/controls';

type Filters = Record<string, never>;
type Query = TableQuery<'Title', Filters>;
type Book = { id: string; title: string };
const policy: TablePolicy<'Title', Filters> = {
  sorts: ['Title'], defaultSort: 'Title', emptyFilters: {}, search: true
};

function Books({ readBooks }: {
  readBooks: (query: Query, signal: AbortSignal) => Promise<TableData<Book>>;
}) {
  const location = useTableLocation(policy);
  const { query, current } = location;
  const [result, setResult] = useState<{ query: Query; data: TableData<Book> }>();
  useEffect(() => {
    const controller = new AbortController();
    const publish = (data: TableData<Book>) => {
      if (!controller.signal.aborted && current.current === query) setResult({ query, data });
    };
    void readBooks(query, controller.signal).then(publish, () => publish({
      kind: 'error', title: 'Books unavailable', message: 'Change the query to try again.'
    }));
    return () => controller.abort();
  }, [query, current, readBooks]);
  return (
    <DataTable policy={policy} initial={query} restore={location.restore} onChange={location.change}
      rowKey={book => book.id} caption="Books"
      columns={[{ key: 'title', label: 'Title', sort: 'Title', cell: book => book.title }]}
      data={result?.query === query ? result.data : { kind: 'loading' }}>
      <TableSearch />
      <TablePageSize />
      <TablePagination />
      <TablePageSummary />
    </DataTable>
  );
}
```

The example assumes one authorized context; a protected host must also fence by principal/authority identity and drop old rows on retirement. Use `location.notice` to explain invalid URL options and `restoreQuery` to replace an out-of-range page after a count change. Search commits on submission and replaces history. Filters are page-owned, typed, allowlisted scalar values or lists of scalars; use `decodeFilters` and supply a typed `filterControls` component to build a filter control. The URL uses unpadded base64url JSON for filters. It is readable, not encrypted: keep credentials and other private input out of search, filters, callbacks, and history.

## Upgrade deliberately

Check the bundled `CHANGELOG.md`, supported API/backend baseline, and any migration notes before installing a new exact version. Keep imports on public entry points. Commit the updated lockfile and run the host's affected type/build and browser/API checks. Validate changes to sessions, authority, and table behavior on a real host when those contracts change. No automated upgrade or fleet-wide gate is required.
