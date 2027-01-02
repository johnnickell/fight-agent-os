# Ordinary browser invitations

`/admin/invite` presents TASK-00061's ordinary invitation journey. Both the complete protected route
metadata and the existing server Action require exact current `INVITE_USERS`. A displayed Role name grants
nothing. The browser uses the sole session/AuthorityCache graph and rechecks dispatch authority; server
admission remains authoritative. Unknown/stale authority cannot submit. No user-availability query precedes
creation.

## Request and outcome

The form has one email field, with autocomplete, paste, keyboard submission, associated instructions/errors,
visible focus and pending duplicate suppression. It trims surrounding whitespace and lowercases on submission,
checks a 254-character usability bound, rejects controls and checks basic syntax without requiring a dotted
domain. The server's Common `IsEmail`/`EmailAddress` accept `person@[IPv6:2001:db8::1]` and canonicalize it
to `person@[ipv6:2001:db8::1]`; that address can reach server admission. This is not a second full email
validator: semantic email/conflict policy remains server/package-owned. Unsupported Unicode addresses receive
controlled rejection, never an invented identity.
Input remains volatile; it never enters history, storage, diagnostics or analytics.

`InvitationIssuanceService.submit()` sends exactly `POST /api/v1/invitations` with JSON `email` only,
using current memory-only Bearer transport. There is no role, actor, elevation, permission,
password, provider, lifetime, template, confirmation or redirect input. The server chooses stable managed
`ROLE_USER`; UI copy is explanatory, not assignment authority. [Elevated issuance](ELEVATED_INVITATIONS.md) has a separate confirmed route and explicit typed operation
owned by TASK-00062; the ordinary operation has no elevation input.

A 201 is accepted only with the exact recorded status and a safe target ID. The feature retains **only that
ID**. Delivery is read separately with `READ_USERS`, never required for issuance success. Structured server validation prose is not displayed. No grant, digest, ciphertext, credential URL,
provider payload or audit internals enter feature state.

- **Accepted:** the invitation and managed `ROLE_USER` membership were recorded. Delivery work
  may still be pending or failed; no provider delivery, recipient receipt or activation is claimed.
- **Rejected:** controlled validation, a known email conflict, throttle or authority feedback permits deliberate
  correction/retry. No partial success is claimed. No mutation is replayed automatically.
- **Unconfirmed:** partial 503, network/system/protocol/unavailable response or the eight-second local deadline
  may follow committed work. The input is cleared and resubmission is not offered in that result. Inspect
  the exact ID with an authorized reader/operator. If no ID came back, ask for authorized help; do not guess
  or resubmit. Leaving cannot undo work.
- **Retired:** authority-context changes, unmount and request generations suppress obsolete successes and
  failures. A submitted mutation continues independently; the local deadline is not server cancellation.
  A late completion still invalidates affected reads. If the same visit and authority are current, its safe ID
  can be added to the unconfirmed outcome for inspection.

Every completed network attempt invalidates user-directory/detail generations; a known target also retires
outstanding/adopted invitation status through the existing status service. The deadline invalidates directory
reads once and late completion invalidates again. No mutation payload is adopted as a directory/status View.
Status continuation is offered only with exact current `READ_USERS` and a classified safe UUID. Management
alone grants no reading. Otherwise the permitted Users, Dashboard or authenticated Account destination is
shown. Recovery remains separately governed by `MANAGE_USER_INVITATIONS` and TASK-00060.

## Current backend contract

The HTTP entry checks `INVITE_USERS`, the issuance budget and input before directly dispatching the Access
Control v0.14.0 command with a new User ID. There is no email preflight or post-dispatch success read.
An admitted request may finish after revocation; the next request checks authority again.

The package atomically records the pending User, `ROLE_USER`, activation grant, queued delivery and required
invitation audit. Delivery can start after that commit, not before. A claimed canonical email returns a safe
conflict without new work. See [the API contract](INVITATION_API.md) for wire outcomes and recovery.

## Historical TASK-00061 browser verification

The production form, fixed transport, strict result projection, sole-graph invalidation, permission changes,
duplicate/deadline/retired results, volatile fields and marker redaction have owning Vitest/RTL tests.
Twelve production-backed Storybook states cover ready/light/dark, validation, pending, conflict, throttling,
uncertainty, system failure, success, invite-only continuation and long Unicode input. Catalog interaction,
axe, 320px/1280px captures and production build checks qualify their own boundaries, not real inbox delivery,
all browser engines, physical assistive technology or universal WCAG compliance. Independent technical
Review and behavioral QA accepted TASK-00061's ordinary journey, including real ordinary/literal creation,
canonical conflict/race, delayed/unmounted completion, authority refusal, redaction and completed-logout
revocation. Forced-colors and 400%-equivalent reflow are emulated evidence, not native-platform certification;
forced-colors axe computed-style anomalies remain disclosed. Exact gate subjects, inherited versus fresh
scenarios, warnings and captures belong in TASK-00061 and its canonical reports. Publication and cleanup
remain separate in the canonical Land handoff.
