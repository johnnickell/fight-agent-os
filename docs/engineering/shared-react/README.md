# Who owns the browser account journeys?

See also [password change after an unconfirmed result](#password-change-after-an-unconfirmed-result).

Work candidate for [TASK-00596](../../../planning/tasks/archive/00596-TASK.md), implementation source `93c2ad0c85b0b36be21d2f1a2f854e4193d3527b`, based on
`dbe74e35efde21cc3b305d582d8e7b216e628826`. The adjacent revision identifies the sources represented by the image.

![Dependency arrows from the Agent OS host into the shared React library and the library's browser request to the server](ownership.png)

[Editable diagram](ownership.py). The view traces the implementation sources below. It does not represent
all account transitions, server-side admission, API compatibility results, or independent acceptance.

| Edge | Source and meaning |
|---|---|
| S1 | [`ShellApplication`](../../../client/src/ShellApplication.tsx) uses public controls and supplies its brand; [`main`](../../../client/src/main.tsx) imports the compiled stylesheet. |
| S2 | [`ApplicationJourney`](../../../client/src/routes/ApplicationJourney.tsx) selects account screens and retains host routing. [`useApplicationSession`](../../../client/src/features/auth/useApplicationSession.ts) joins the account session to the host's intent and Swagger adapters. |
| S3 | [`account.ts`](../../../packages/react/src/account.ts) exports the account screens and lifecycle entry used by the host. |
| S4 | [`AccountSession`](../../../packages/react/src/features/auth/AccountSession.ts) builds the single credential store, principal cache, coordinator, and same-origin transport graph. |
| R1 | [`SwaggerService`](../../../client/src/features/swagger/SwaggerService.ts) owns the private document path and decoder. It uses the same session transport as the rest of the host, not a second credential store. |
| R2 | [`ApiClient`](../../../packages/react/src/api/ApiClient.ts) dispatches the qualified same-origin request. The server remains authoritative. |

The npm package does not import the host. Swagger, Dashboard, and the route manifest are not packed. The
[package guide](../../../packages/react/README.md) describes consumer composition and the supported theme overrides.

## Password change after an unconfirmed result

![Password change sequence: reserve in browser storage before the POST, keep the marker if the result is uncertain, and clear it on successful explicit sign-in rather than cookie restore](password-change-recovery.png)

Existing React Foundation implementation for [TASK-00708](../../../planning/tasks/archive/00708-TASK.md) at
`d5145dd287286d800b603f71e2fe431ef47185fa`. [Editable Python](password-change-recovery.py).
The numbered steps trace source, not a recorded browser session. To retrieve the exact cited source,
use `git show d5145dd287286d800b603f71e2fe431ef47185fa:<repo-relative-path>`.

| Step | Source and meaning |
|---|---|
| 1 | [`AccountSession.ts`](../../../packages/react/src/features/auth/AccountSession.ts) (105–112) supplies `window.localStorage`. [`PasswordChangeService.submit`](../../../packages/react/src/features/auth/PasswordChangeService.ts) (75–115) checks session scope and reserves a marker containing only an attempt ID. [`ApiClient.ts`](../../../packages/react/src/api/ApiClient.ts) (166–203) checks Bearer admission and runs the reservation callback immediately before `fetch`. A preparation or reservation failure sends no POST. |
| 2–3 | Once reserved, the service sends the existing same-origin `POST /api/v1/auth/password/change` **via `ApiClient`**, not a direct server call. The [route](../../../config/routes/01-api-v1.php) (92–93) maps to `ChangePasswordAction`. `ApiClient.ts` (199–242) reads and decodes any reply or returns a classified failure. |
| 3a | [`UnconfirmedPasswordSubmission.ts`](../../../packages/react/src/features/auth/UnconfirmedPasswordSubmission.ts) (4–6) identifies failures whose outcome cannot be confirmed. `PasswordChangeService.ts` (116–124) keeps the marker and retires the attempt in memory if the sign-in is still current. The stored marker also survives closing the sending document while the request is pending. |
| 3b | `PasswordChangeService.ts` (106–129) releases only the matching marker after a definitive result. A correctable rejection allows correction. Confirmed success alone calls the existing `passwordChanged` callback wired by `AccountSession.ts` (105–112). |
| 4–5 | [`SessionCoordinator.restore`](../../../packages/react/src/features/auth/SessionCoordinator.ts) (194–205, 259–268) can adopt the cookie-restored session without running the explicit sign-in hook. In the reopened document `PasswordChangeService.unconfirmed` reads local storage (46–56, 75–76). [`PasswordChangePage.tsx`](../../../packages/react/src/pages/PasswordChangePage.tsx) (34–42, 62–69) hides the form and focuses recovery if the marker is present. The service also refuses another submission. |
| 6–7 | [`SessionCoordinator.submit`](../../../packages/react/src/features/auth/SessionCoordinator.ts) (312–335) calls `onSignIn` only after a successful explicit login with a usable access token in the current generation. `AccountSession.ts` (45–54) wires that hook to `PasswordChangeService.freshSignIn` (58–64), which tries to remove the marker. Failed sign-in and sign-out alone do not clear it. |

This view ends at the same-origin API boundary. It omits server mutation details, reset completion,
validation UI and session internals. It does not claim a guarantee across already-open forms in other tabs
or after browser storage is cleared or evicted. A removal failure can leave the marker in place.
The source trace does not establish whether the server changed a password when the browser could not confirm it.
