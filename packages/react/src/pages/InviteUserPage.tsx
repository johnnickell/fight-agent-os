import { useEffect, useRef, useState } from 'react';

import { Button } from '../components/Button.js';
import { ContentState } from '../components/ContentState.js';
import { TextField } from '../components/forms/TextField.js';
import { Notice } from '../components/Notice.js';
import { type AccountDestination, useAccountLinks } from '../features/auth/AccountLinks.js';
import { evaluateAccess } from '../features/authority/evaluateAccess.js';
import { useAuthority } from '../features/authority/useAuthority.js';
import { canonicalInvitationEmail } from '../features/invitations/InvitationIssuanceService.js';
import { ordinaryInvitationAccess } from '../features/invitations/InvitationIssuanceService.js';

import type { AuthorityCache } from '../features/authority/AuthorityCache.js';
import type { InvitationIssuanceOutcome } from '../features/invitations/InvitationIssuanceService.js';
import type { InvitationIssuanceService } from '../features/invitations/InvitationIssuanceService.js';

/**
 * Presents ordinary issuance only, with volatile input and generation-fenced outcomes
 */
export default function InviteUserPage({
  service,
  cache
}: {
  service: Pick<InvitationIssuanceService, 'submit'>;
  cache: AuthorityCache;
}) {
  const authority = useAuthority(cache);
  const allowed = evaluateAccess(authority, ordinaryInvitationAccess) === 'allowed';
  const [email, setEmail] = useState('');
  const [invalid, setInvalid] = useState(false);
  const [pending, setPending] = useState(false);
  const [outcome, setOutcome] = useState<InvitationIssuanceOutcome | null>(null);
  const generation = useRef(0);
  const busy = useRef(false);
  const focusEmail = useRef(false);
  const input = useRef<HTMLInputElement>(null);
  const resultHeading = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    const scope = cache.captureScope();
    const retire = () => {
      ++generation.current;
      busy.current = false;
      setEmail('');
      setInvalid(false);
      setPending(false);
      setOutcome(null);
    };
    scope.signal.addEventListener('abort', retire, { once: true });
    const invalidate = () => {
      ++generation.current;
    };
    return () => {
      invalidate();
      scope.signal.removeEventListener('abort', retire);
    };
  }, [cache, allowed]);
  useEffect(() => {
    if (outcome) resultHeading.current?.focus({ preventScroll: true });
    else if (focusEmail.current) {
      focusEmail.current = false;
      input.current?.focus();
    }
  }, [outcome]);
  const resolve = useAccountLinks();
  const permitted = (kind: AccountDestination, userId?: string) => {
    const route = resolve(kind, userId);
    return route && evaluateAccess(authority, route.requirements) === 'allowed' ? route.href : null;
  };
  const usersHref = permitted('users');
  const homeHref = permitted('home');
  const accountHref = permitted('account');
  const complete = outcome?.kind === 'accepted' || outcome?.kind === 'unconfirmed';
  const target = complete ? outcome.userId : null;
  const statusPath = target ? permitted('invitation', target) : null;
  const error = outcome?.kind === 'rejected' ? outcome.reason : null;
  return (
    <section className="invite-user-page" aria-labelledby="invite-user-heading">
      <h1 id="invite-user-heading">Invite User</h1>
      <p>
        Create an invitation for one ordinary user. No password or elevated authority is chosen
        here.
      </p>
      <div className="invite-user-panel">
        {!allowed ? (
          <ContentState
            kind="error"
            title="Invitation unavailable"
            message="Current INVITE_USERS permission is required. No invitation can be submitted."
          />
        ) : (
          <>
            <p>
              The server assigns the managed User role (ROLE_USER). Activation invitations last
              seven days. Acceptance does not confirm provider delivery or recipient receipt.
            </p>
            {outcome && outcome.kind !== 'cancelled' && (
              <div>
                <h2 ref={resultHeading} tabIndex={-1}>
                  {outcome.kind === 'accepted'
                    ? 'Invitation accepted'
                    : outcome.kind === 'unconfirmed'
                      ? 'Invitation outcome unconfirmed'
                      : error === 'conflict'
                        ? 'Invitation conflicts with current state'
                        : error === 'rate-limited'
                          ? 'Invitation temporarily limited'
                          : error === 'validation' ||
                              error === 'bad-request' ||
                              error === 'rule-violation'
                            ? 'Check the email address'
                            : 'Invitation not accepted'}
                </h2>
                <Notice
                  title="Invitation update"
                  tone={outcome.kind === 'accepted' ? 'success' : 'warning'}
                >
                  {outcome.kind === 'accepted' ? (
                    <p>
                      The invitation was recorded. Delivery work may still be pending or failed;
                      this is not proof of inbox receipt or activation.
                    </p>
                  ) : outcome.kind === 'unconfirmed' ? (
                    <p>
                      The invitation may have been recorded. Do not submit it again.{' '}
                      {target ? (
                        <>
                          Ask an authorized operator to inspect User ID{' '}
                          <code className="text-reset">{target}</code>.
                        </>
                      ) : (
                        <>
                          No User ID was received. Ask an authorized operator for help; do not
                          guess.
                        </>
                      )}
                    </p>
                  ) : error === 'conflict' ? (
                    <p>
                      This address is already registered or reserved. Check the address or ask an
                      authorized operator to inspect current state.
                    </p>
                  ) : error === 'rate-limited' ? (
                    <p>Wait before another deliberate attempt. No automatic retry will be made.</p>
                  ) : error === 'validation' ||
                    error === 'bad-request' ||
                    error === 'rule-violation' ? (
                    <p>
                      Enter one valid email address of at most 254 characters. The server validates
                      it.
                    </p>
                  ) : (
                    <p>
                      Current authority could not admit this invitation. Recheck access before
                      trying again.
                    </p>
                  )}
                </Notice>
                {statusPath && (
                  <p>
                    <a href={statusPath}>View invitation status</a>
                  </p>
                )}
              </div>
            )}
            {!complete && (
              <form
                noValidate
                aria-busy={pending}
                onSubmit={(event) => {
                  event.preventDefault();
                  if (
                    busy.current ||
                    evaluateAccess(cache.getSnapshot(), ordinaryInvitationAccess) !== 'allowed'
                  )
                    return;
                  const canonical = canonicalInvitationEmail(email);
                  if (!canonical) {
                    setInvalid(true);
                    input.current?.focus();
                    return;
                  }
                  const scope = cache.captureScope();
                  const request = ++generation.current;
                  busy.current = true;
                  setPending(true);
                  setOutcome(null);
                  setEmail(canonical);
                  const retainLateId = (userId: string) => {
                    if (request === generation.current && scope.isCurrent())
                      setOutcome({ kind: 'unconfirmed', userId });
                  };
                  void service.submit(canonical, retainLateId).then((result) => {
                    if (request !== generation.current || !scope.isCurrent()) return;
                    busy.current = false;
                    setPending(false);
                    if (result.kind === 'cancelled') return;
                    setOutcome(result);
                    if (result.kind === 'accepted' || result.kind === 'unconfirmed') setEmail('');
                  });
                }}
              >
                <TextField
                  ref={input}
                  label="Email"
                  name="email"
                  type="text"
                  inputMode="email"
                  autoComplete="email"
                  autoCapitalize="none"
                  spellCheck={false}
                  required
                  maxLength={254}
                  readOnly={pending}
                  value={email}
                  description="Enter one email address (at most 254 characters). Paste is welcome. Surrounding spaces are removed and letters are lowercased on submission."
                  errors={
                    invalid ? ['Enter one valid email address (at most 254 characters).'] : []
                  }
                  onChange={(event) => {
                    setEmail(event.target.value);
                    setInvalid(false);
                    setOutcome(null);
                  }}
                />
                {invalid && <p role="alert">Check the highlighted email field.</p>}
                {pending && (
                  <p role="status">Submitting invitation. Leaving cannot undo server work.</p>
                )}
                <div className="invite-user-actions">
                  <Button type="submit" busy={pending} busyLabel="Submitting invitation">
                    Invite user
                  </Button>
                  <Button
                    disabled={pending}
                    onClick={() => {
                      ++generation.current;
                      setEmail('');
                      setInvalid(false);
                      setOutcome(null);
                      input.current?.focus();
                    }}
                  >
                    Clear email
                  </Button>
                </div>
              </form>
            )}
            {outcome?.kind === 'accepted' && (
              <Button
                onClick={() => {
                  ++generation.current;
                  focusEmail.current = true;
                  setOutcome(null);
                }}
              >
                Invite another user
              </Button>
            )}
          </>
        )}
      </div>
      <p>
        {usersHref ? (
          <a href={usersHref}>Back to Users</a>
        ) : homeHref ? (
          <a href={homeHref}>Back to Dashboard</a>
        ) : (
          accountHref && <a href={accountHref}>Back to Account &amp; Security</a>
        )}
      </p>
    </section>
  );
}
