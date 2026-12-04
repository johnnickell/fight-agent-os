import { useCallback, useEffect, useRef, useState } from 'react';

import { Button } from '../components/Button.js';
import { ContentState } from '../components/ContentState.js';
import { Notice } from '../components/Notice.js';
import { AccountLink } from '../features/auth/AccountLinks.js';
import { evaluateAccess } from '../features/authority/evaluateAccess.js';
import { useAuthority, useAuthorityPresentation } from '../features/authority/useAuthority.js';
import {
  revokeRequirements,
  RevokeSessionConfirmation
} from '../features/sessions/RevokeSessionConfirmation.js';

import type { ApiResult } from '../api/ApiResult.js';
import type { AuthorityCache } from '../features/authority/AuthorityCache.js';
import type {
  OwnedSession,
  OwnedSessionsPage as SessionPage,
  OwnedSessionsService
} from '../features/sessions/OwnedSessionsService.js';

const requirements = [
  { kind: 'authenticated' },
  { kind: 'permissions', all: ['READ_OWN_SESSIONS'] }
] as const;
type State =
  | { kind: 'loading' }
  | { kind: 'error'; forbidden: boolean }
  | { kind: 'retired' }
  | { kind: 'ready' | 'stale'; data: SessionPage };

export default function OwnedSessionsPage({
  service,
  cache,
  logout
}: {
  service: Pick<OwnedSessionsService, 'load'> &
    Partial<Pick<OwnedSessionsService, 'retry' | 'revoke' | 'subscribe'>>;
  cache: AuthorityCache;
  logout?: () => void;
}) {
  const authority = useAuthority(cache);
  const presentation = useAuthorityPresentation(cache);
  const allowed = evaluateAccess(authority, requirements) === 'allowed';
  const display = evaluateAccess(presentation, requirements) === 'allowed' ? presentation : null;
  const scope = cache.captureScope();
  const canRevoke = allowed && evaluateAccess(authority, revokeRequirements) === 'allowed';
  const [target, setTarget] = useState<OwnedSession | null>(null);
  const [outcome, setOutcome] = useState<string | null>(null);
  const close = useCallback(() => setTarget(null), []);
  const [page, setPage] = useState(1);
  const [attempt, setAttempt] = useState(0);
  const [retainedState, setState] = useState<State>({ kind: 'loading' });
  const [view, setView] = useState({ cache, display, service });
  if (view.cache !== cache || view.display !== display || view.service !== service) {
    setView({ cache, display, service });
    setState({ kind: 'loading' });
    setPage(1);
    setOutcome(null);
  }
  const [selectionScope, setSelectionScope] = useState(scope);
  if (target && (scope !== selectionScope || !canRevoke || view.service !== service)) {
    setTarget(null);
  }
  const state: State = display ? retainedState : { kind: 'retired' };
  const heading = useRef<HTMLHeadingElement>(null);
  const focusAfterRead = useRef(false);
  const inFlight = useRef<AbortController | null>(null);
  useEffect(() => {
    if (
      (state.kind !== 'loading' && state.kind !== 'stale') ||
      !allowed ||
      !scope.isCurrent() ||
      evaluateAccess(cache.getSnapshot(), requirements) !== 'allowed'
    )
      return;
    const controller = new AbortController();
    inFlight.current = controller;
    const retire = () => controller.abort();
    scope.signal.addEventListener('abort', retire, { once: true });
    void service.load(page, 25, controller.signal).then((result) => {
      if (controller.signal.aborted || !scope.isCurrent()) return;
      if (result.ok) setState({ kind: 'ready', data: result.value });
      else if (result.error.kind !== 'cancelled') {
        setState({ kind: 'error', forbidden: result.error.kind === 'authorization' });
        // A denied read stays failed. Invalidating the guard here could remount and replay it.
      }
      if (focusAfterRead.current) {
        focusAfterRead.current = false;
        heading.current?.focus({ preventScroll: true });
      }
    });
    return () => {
      scope.signal.removeEventListener('abort', retire);
      controller.abort();
      inFlight.current = null;
    };
  }, [service, cache, page, attempt, allowed, scope, state.kind]);
  useEffect(
    () =>
      service.subscribe?.(() => {
        if (evaluateAccess(cache.getSnapshot(), requirements) !== 'allowed') {
          // Keep the rows visible. A peer change still needs a read once this view is admitted.
          if (evaluateAccess(cache.getPresentationSnapshot(), requirements) === 'allowed') {
            setState((current) =>
              current.kind === 'ready' ? { kind: 'stale', data: current.data } : current
            );
          }
          return;
        }
        inFlight.current?.abort();
        setState({ kind: 'loading' });
        setAttempt((value) => value + 1);
      }),
    [cache, service]
  );
  const completed = (result: ApiResult<true>) => {
    setTarget(null);
    if (!result.ok && result.error.kind === 'cancelled') return;
    setOutcome(
      result.ok
        ? 'Session revoked. The session list is being checked again.'
        : result.error.kind === 'current-session'
          ? 'Use Sign out (Logout) for the current session.'
          : result.error.kind === 'conflict'
            ? 'That session is no longer available for this action. The session list is being checked again.'
            : 'Revocation was not confirmed. Reload the list before selecting and confirming another attempt.'
    );
    heading.current?.focus({ preventScroll: true });
  };
  const reload = () => {
    if (!scope.isCurrent() || evaluateAccess(cache.getSnapshot(), requirements) !== 'allowed')
      return;
    service.retry?.();
    focusAfterRead.current = true;
    setState({ kind: 'loading' });
    setAttempt((value) => value + 1);
  };
  const move = (next: number) => {
    if (!scope.isCurrent() || evaluateAccess(cache.getSnapshot(), requirements) !== 'allowed')
      return;
    focusAfterRead.current = true;
    setState({ kind: 'loading' });
    setPage(next);
  };
  return (
    <section className="owned-sessions-page" aria-labelledby="sessions-heading">
      <h1 id="sessions-heading" ref={heading} tabIndex={-1}>
        Active Sessions
      </h1>
      <p>
        Review the usable sign-ins for your account. Device descriptions are approximate, supplied
        by the browser at sign-in, and may be unknown or inaccurate.
      </p>
      <p>
        Activity means session creation or the last successful refresh, not page views or online
        presence. All times are UTC. An ordinary session does not survive a browser restart; a
        remembered session may. Both end at their server deadlines.
      </p>
      <p>
        Sign out (Logout) ends only your current session. Confirm revocation to end another sign-in.
        Same-origin tabs receive best-effort updates; other browsers and devices are rejected by the
        server on their next request, not by guaranteed immediate UI push.
      </p>
      {allowed && outcome && (
        <Notice tone="info" title="Session action result">
          {outcome}
        </Notice>
      )}
      {canRevoke && target && service.revoke && (
        <RevokeSessionConfirmation
          target={target}
          cache={cache}
          revoke={(id) => service.revoke!(id)}
          onClose={close}
          onResult={completed}
        />
      )}
      {state.kind === 'loading' ? (
        <ContentState
          kind="loading"
          title="Loading sessions"
          message="Checking your usable refresh sessions."
        />
      ) : state.kind === 'error' || state.kind === 'retired' ? (
        <ContentState
          kind="error"
          title={
            state.kind === 'retired'
              ? 'Session view cleared'
              : state.forbidden
                ? 'Access forbidden'
                : 'Sessions unavailable'
          }
          message="No session rows are retained. Retry explicitly after current access is verified."
        />
      ) : (
        <>
          <p role="status" aria-atomic="true">
            Page {state.data.page} of {state.data.totalPages}. {state.data.totalRecords} active{' '}
            {state.data.totalRecords === 1 ? 'session' : 'sessions'}.
          </p>
          {state.data.records.length === 0 ? (
            <ContentState
              kind="empty"
              title="No sessions on this page"
              message="Sessions may have expired or changed. Return to the first page or reload to check again."
            />
          ) : (
            <ul className="owned-sessions-list" aria-label="Owned active sessions">
              {state.data.records.map((session) => (
                <SessionCard key={session.sessionId} session={session}>
                  {session.current
                    ? logout && (
                        <Button disabled={!allowed} onClick={() => scope.isCurrent() && logout()}>
                          Sign out (Logout)
                        </Button>
                      )
                    : canRevoke &&
                      service.revoke && (
                        <Button
                          onClick={() => {
                            if (
                              scope.isCurrent() &&
                              evaluateAccess(cache.getSnapshot(), requirements) === 'allowed' &&
                              evaluateAccess(cache.getSnapshot(), revokeRequirements) === 'allowed'
                            ) {
                              setOutcome(null);
                              setSelectionScope(scope);
                              setTarget(session);
                            }
                          }}
                        >
                          Revoke session
                        </Button>
                      )}
                </SessionCard>
              ))}
            </ul>
          )}
          <nav aria-label="Session pages" className="session-pagination">
            <Button disabled={!allowed || page === 1} onClick={() => move(page - 1)}>
              Previous page
            </Button>
            <Button
              disabled={!allowed || page >= Math.min(state.data.totalPages, 1000)}
              onClick={() => move(page + 1)}
            >
              Next page
            </Button>
            {page !== 1 && (
              <Button disabled={!allowed} onClick={() => move(1)}>
                First page
              </Button>
            )}
          </nav>
          {state.data.totalPages > 1000 && (
            <p>Only the first 1,000 pages are available through this bounded view.</p>
          )}
        </>
      )}
      <Button disabled={!allowed || state.kind === 'loading'} onClick={reload}>
        {state.kind === 'error' || state.kind === 'retired'
          ? 'Retry session list'
          : 'Reload sessions'}
      </Button>
      <p>
        <AccountLink to="account">Back to Account &amp; Security</AccountLink>
      </p>
    </section>
  );
}

function SessionCard({ session, children }: { session: OwnedSession; children: React.ReactNode }) {
  const device =
    session.deviceClass === 'unknown'
      ? 'Unknown device'
      : session.deviceClass[0]?.toUpperCase() + session.deviceClass.slice(1);
  return (
    <li className="session-card">
      <h2>
        {device} · {session.browserFamily === 'Unknown' ? 'Unknown browser' : session.browserFamily}
      </h2>
      {session.current && (
        <p className="session-current">
          <strong>Current session — this request</strong>
        </p>
      )}
      <p>{session.remembered ? 'Remembered session' : 'Ordinary session'}</p>
      <dl>
        {(
          [
            ['Created', session.createdAt],
            ['Last refresh activity', session.lastActivityAt],
            ['Idle deadline', session.idleExpiresAt],
            ['Absolute deadline', session.absoluteExpiresAt]
          ] as const
        ).map(([label, timestamp]) => (
          <div key={label}>
            <dt>{label}</dt>
            <dd>
              <time dateTime={timestamp}>
                {timestamp.replace('T', ' ').replace('+00:00', ' UTC')}
              </time>
            </dd>
          </div>
        ))}
      </dl>
      {children}
    </li>
  );
}
