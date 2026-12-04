import { useEffect, useRef, useState, useSyncExternalStore } from 'react';

import { Button } from '../components/Button.js';
import { ContentState } from '../components/ContentState.js';
import { PresentationIcon } from '../components/PresentationIcon.js';
import { readUsers } from '../features/auth/AccountLinks.js';
import { evaluateAccess } from '../features/authority/evaluateAccess.js';
import { useAuthority, useAuthorityPresentation } from '../features/authority/useAuthority.js';
import { UserAdministration, UserRoleManager } from '../features/users/UserAdministration.js';

import type { AuthorityCache } from '../features/authority/AuthorityCache.js';
import type { AdministrationNotice } from '../features/users/UserAdministration.js';
import type { UserAdministrationService } from '../features/users/UserAdministrationService.js';
import type { DirectoryUser } from '../features/users/UserDirectoryService.js';
import type { UserDirectoryService } from '../features/users/UserDirectoryService.js';

type State =
  | { kind: 'loading' }
  | { kind: 'retired'; authenticationIsCurrent?: () => boolean }
  | { kind: 'ready'; user: DirectoryUser }
  | { kind: 'error'; reason: 'forbidden' | 'missing' | 'unavailable' };

const subscribeNone = () => () => {};

/** Owns one freshly read detail, fenced by the sole authority scope and never navigation history. */
export default function UserDetail({
  userId,
  service,
  cache,
  onBack,
  backHref,
  administration,
  notice,
  onOutcome
}: {
  userId: string;
  service: Pick<UserDirectoryService, 'detail' | 'retry'> &
    Partial<Pick<UserDirectoryService, 'subscribe'>>;
  cache: AuthorityCache;
  onBack: () => void;
  backHref?: string | undefined;
  administration?: UserAdministrationService | undefined;
  notice?: AdministrationNotice | undefined;
  onOutcome?: ((notice: AdministrationNotice) => void) | undefined;
}) {
  const authority = useAuthority(cache);
  const presentation = useAuthorityPresentation(cache);
  const allowed = evaluateAccess(authority, readUsers) === 'allowed';
  const display = evaluateAccess(presentation, readUsers) === 'allowed' ? presentation : null;
  const [retained, setState] = useState<State>({ kind: 'loading' });
  const [view, setView] = useState({ cache, display, service, userId });
  if (
    view.cache !== cache ||
    view.display !== display ||
    view.service !== service ||
    view.userId !== userId
  ) {
    setView({ cache, display, service, userId });
    setState({ kind: 'loading' });
  } else if (
    allowed &&
    retained.kind === 'retired' &&
    retained.authenticationIsCurrent?.() === false
  ) {
    setState({ kind: 'loading' });
  }
  const [attempt, setAttempt] = useState(0);
  const scope = cache.captureScope();
  const state: State = display ? retained : { kind: 'retired' };
  const inFlight = useRef<AbortController | null>(null);
  const heading = useRef<HTMLHeadingElement>(null);
  const [roleOutcomes, setRoleOutcomes] = useState(0);
  const [dialogAnnouncesPending, setDialogAnnouncesPending] = useState(false);
  const administrationPending = useSyncExternalStore(
    administration?.subscribe ?? subscribeNone,
    () => administration?.isPending(userId) ?? false
  );
  useEffect(() => {
    heading.current?.focus();
  }, [attempt, userId, roleOutcomes]);
  useEffect(() => {
    if (
      state.kind !== 'loading' ||
      !allowed ||
      !scope.isCurrent() ||
      evaluateAccess(cache.getSnapshot(), readUsers) !== 'allowed'
    )
      return;
    const controller = new AbortController();
    inFlight.current = controller;
    const retire = () => controller.abort();
    scope.signal.addEventListener('abort', retire, { once: true });
    void service.detail(userId, controller.signal).then((result) => {
      if (controller.signal.aborted || !scope.isCurrent()) return;
      if (result.ok) setState({ kind: 'ready', user: result.value });
      else if (result.error.kind !== 'cancelled')
        setState({
          kind: 'error',
          reason:
            result.error.kind === 'authorization'
              ? 'forbidden'
              : result.error.kind === 'not-found'
                ? 'missing'
                : 'unavailable'
        });
    });
    return () => {
      scope.signal.removeEventListener('abort', retire);
      controller.abort();
      inFlight.current = null;
    };
  }, [cache, service, userId, attempt, allowed, scope, state.kind]);
  useEffect(
    () =>
      service.subscribe?.(() => {
        inFlight.current?.abort();
        setState({
          kind: 'retired',
          authenticationIsCurrent: cache.captureAuthenticationContext()
        });
      }),
    [cache, service]
  );
  const retry = () => {
    if (!scope.isCurrent() || evaluateAccess(cache.getSnapshot(), readUsers) !== 'allowed') return;
    service.retry();
    setState({ kind: 'loading' });
    setAttempt((value) => value + 1);
  };
  return (
    <section className="users-page" aria-labelledby="user-detail-heading">
      <header className="user-detail-header">
        {backHref ? (
          <a className="user-back-link" href={backHref}>
            <PresentationIcon name="back" /> Back to Users
          </a>
        ) : (
          <Button
            disabled={!allowed}
            onClick={() => {
              if (scope.isCurrent()) onBack();
            }}
          >
            Back to user list
          </Button>
        )}
        <h1 id="user-detail-heading" ref={heading} tabIndex={-1}>
          User detail
        </h1>
      </header>
      {notice && <p role={notice.error ? 'alert' : 'status'}>{notice.message}</p>}
      {state.kind === 'ready' && onOutcome && administrationPending && !dialogAnnouncesPending && (
        <p role="status">Waiting for the server to finish the change.</p>
      )}
      {state.kind === 'loading' ? (
        <ContentState
          kind="loading"
          title="Loading user detail"
          message="Reading current safe user state."
        />
      ) : state.kind !== 'ready' ? (
        <ContentState
          kind="error"
          title={
            state.kind === 'retired'
              ? 'User detail cleared'
              : state.reason === 'forbidden'
                ? 'Access forbidden'
                : state.reason === 'missing'
                  ? 'User not found'
                  : 'User detail unavailable'
          }
          message="No detail is retained. Return to the directory or explicitly retry after verifying current access."
        />
      ) : (
        <>
          <section className="user-detail-panel" aria-labelledby="user-identity">
            <div className="user-identity">
              <h2 id="user-identity" className="users-email">
                {state.user.email}
              </h2>
              <span className={`user-state user-state--${state.user.state}`}>
                {state.user.state.replaceAll('_', ' ')}
              </span>
            </div>
            <dl className="mb-0">
              <dt>User ID</dt>
              <dd className="mb-0">{state.user.userId}</dd>
            </dl>
          </section>
          <section className="user-detail-panel" aria-labelledby="user-role-heading">
            <h2 id="user-role-heading">Roles</h2>
            {administration && onOutcome ? (
              <UserRoleManager
                user={state.user}
                service={administration}
                cache={cache}
                pending={administrationPending}
                onWaitingChange={setDialogAnnouncesPending}
                onOutcome={(result) => {
                  onOutcome(result);
                  setRoleOutcomes((count) => count + 1);
                }}
              />
            ) : state.user.roles.length === 0 ? (
              <p>No roles assigned</p>
            ) : (
              <ul className="user-roles">
                {state.user.roles.map((role) => (
                  <li key={role.name}>
                    {role.name} ({role.managed ? 'Managed' : 'Custom'})
                  </li>
                ))}
              </ul>
            )}
          </section>
          <section className="user-detail-panel" aria-labelledby="user-history-heading">
            <h2 id="user-history-heading">Account history</h2>
            <dl className="mb-0">
              {(
                [
                  ['Created', state.user.createdAt],
                  ['Updated', state.user.updatedAt]
                ] as const
              ).map(([label, value]) => (
                <div key={label}>
                  <dt>{label} (UTC)</dt>
                  <dd>
                    <time dateTime={value}>
                      {value.replace('T', ' ').replace('+00:00', ' UTC')}
                    </time>
                  </dd>
                </div>
              ))}
            </dl>
          </section>
        </>
      )}
      {state.kind === 'ready' && administration && onOutcome && (
        <section className="user-detail-panel" aria-labelledby="user-action-heading">
          <h2 id="user-action-heading">Account actions</h2>
          <UserAdministration
            user={state.user}
            service={administration}
            cache={cache}
            pending={administrationPending}
            onWaitingChange={setDialogAnnouncesPending}
            onOutcome={onOutcome}
          />
        </section>
      )}
      <Button disabled={!allowed || state.kind === 'loading'} onClick={retry}>
        {state.kind === 'ready' ? 'Reload user detail' : 'Retry user detail'}
      </Button>
    </section>
  );
}
