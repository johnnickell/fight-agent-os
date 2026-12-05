import {
  type KeyboardEvent,
  useCallback,
  useEffect,
  useId,
  useLayoutEffect,
  useRef,
  useState
} from 'react';
import BootstrapButton from 'react-bootstrap/Button';
import Modal from 'react-bootstrap/Modal';

import { Button } from '../../components/Button.js';
import { useAuthority, useAuthorityPresentation } from '../authority/useAuthority.js';
import { sessionDescription } from '../sessions/RevokeSessionConfirmation.js';
import { actionAllowed, adminAccess, safeAdminReason } from './UserAdministrationService.js';

import type { ApiResult } from '../../api/ApiResult.js';
import type { AuthorityCache, AuthorityScope } from '../authority/AuthorityCache.js';
import type { AdminAction, UserAdministrationService } from './UserAdministrationService.js';
import type { DirectoryUser } from './UserDirectoryService.js';

type Selection = { action: AdminAction; label: string; target?: string };
export type AdministrationNotice = Readonly<{
  message: string;
  error: boolean;
}>;

export function AdminRecords<T>({
  title,
  load,
  retry,
  allowed,
  scope,
  children
}: {
  title: string;
  load: (
    page: number,
    signal: AbortSignal
  ) => Promise<ApiResult<{ rows: readonly T[]; totalPages: number }>>;
  retry: () => void;
  allowed: boolean;
  scope: AuthorityScope;
  children: (rows: readonly T[]) => React.ReactNode;
}) {
  const id = useId();
  const heading = useRef<HTMLHeadingElement>(null);
  const [request, setRequest] = useState({ page: 1 });
  const [response, setResponse] = useState<{
    request: typeof request;
    load: typeof load;
    result: Awaited<ReturnType<typeof load>>;
  }>();
  const result =
    response?.request === request && response.load === load ? response.result : undefined;
  useEffect(() => {
    if (result || !allowed || !scope.isCurrent()) return;
    const controller = new AbortController();
    const abort = () => controller.abort();
    scope.signal.addEventListener('abort', abort, { once: true });
    void load(request.page, controller.signal).then((next) => {
      if (controller.signal.aborted || !scope.isCurrent()) return;
      if (next.ok && request.page > next.value.totalPages) {
        setRequest({ page: next.value.totalPages });
        return;
      }
      setResponse({ request, load, result: next });
    });
    return () => {
      scope.signal.removeEventListener('abort', abort);
      controller.abort();
    };
  }, [request, load, result, allowed, scope]);
  const move = (page: number) => {
    if (!scope.isCurrent()) return;
    heading.current?.focus();
    setRequest({ page });
  };
  return (
    <section className="border rounded p-3 my-3" aria-labelledby={id}>
      <h3 className="h5" id={id} ref={heading} tabIndex={-1}>
        {title}
      </h3>
      {!result ? (
        <p role="status">Loading {title.toLowerCase()}.</p>
      ) : result.ok ? (
        <>
          {children(result.value.rows)}
          {result.value.totalPages > 1 && (
            <div className="d-flex flex-wrap align-items-center gap-2">
              <Button
                disabled={!allowed || request.page <= 1}
                onClick={() => move(request.page - 1)}
                aria-label={`Previous ${title.toLowerCase()} page`}
              >
                Previous
              </Button>
              <span role="status">
                Page {request.page} of {result.value.totalPages}
              </span>
              <Button
                disabled={!allowed || request.page >= result.value.totalPages}
                onClick={() => move(request.page + 1)}
                aria-label={`Next ${title.toLowerCase()} page`}
              >
                Next
              </Button>
            </div>
          )}
        </>
      ) : (
        <p role="alert">
          {result.error.kind === 'authorization'
            ? 'Access forbidden.'
            : 'This view is unavailable.'}
        </p>
      )}
      <Button
        disabled={!allowed || !result}
        onClick={() => {
          if (!scope.isCurrent()) return;
          retry();
          move(request.page);
        }}
      >
        Reload {title.toLowerCase()}
      </Button>
    </section>
  );
}

export function UserAdministration({
  user,
  service,
  cache,
  pending,
  onWaitingChange,
  onOutcome
}: {
  user: DirectoryUser;
  service: UserAdministrationService;
  cache: AuthorityCache;
  pending: boolean;
  onWaitingChange?: ((waiting: boolean) => void) | undefined;
  onOutcome: (notice: AdministrationNotice) => void;
}) {
  const authority = useAuthority(cache);
  const presentation = useAuthorityPresentation(cache);
  const scope = cache.captureScope();
  const [selected, select] = useState<Selection | null>(null);
  const [selectionScope, setSelectionScope] = useState(scope);
  if (selected && selectionScope !== scope) select(null);
  const sessions = useCallback(
    (page: number, signal: AbortSignal) => service.sessions(user.userId, page, signal),
    [service, user.userId]
  );
  const other =
    presentation.status === 'authenticated' && presentation.principal.userId !== user.userId;
  const disable: Selection = {
    action: { kind: 'disable' },
    label: 'Disable user'
  };
  const lifecycle: Selection[] = [
    { action: { kind: 'enable' }, label: 'Enable user' },
    {
      action: { kind: 'restore', state: 'active' },
      label: 'Restore as active'
    },
    {
      action: { kind: 'restore', state: 'pending_activation' },
      label: 'Restore as pending activation'
    }
  ];
  const offer = (selection: Selection) =>
    !pending &&
    actionAllowed(authority, user, selection.action) && (
      <Button
        onClick={() => {
          if (
            !service.isPending(user.userId) &&
            scope.isCurrent() &&
            actionAllowed(cache.getSnapshot(), user, selection.action)
          ) {
            setSelectionScope(scope);
            select(selection);
          }
        }}
      >
        {selection.label}
      </Button>
    );
  if (!other)
    return <p>To review your own sign-ins, open Active Sessions in Account &amp; Security.</p>;
  return (
    <>
      {!pending && lifecycle.some(({ action }) => actionAllowed(authority, user, action)) && (
        <div className="d-flex flex-wrap gap-2" aria-label="Lifecycle actions" role="group">
          {lifecycle.map((item) => (
            <span key={item.label}>{offer(item)}</span>
          ))}
        </div>
      )}
      {adminAccess(presentation, 'READ_SESSIONS') && (
        <AdminRecords
          title="Admin sessions"
          load={sessions}
          retry={() => service.retryRead(user.userId)}
          allowed={adminAccess(authority, 'READ_SESSIONS')}
          scope={scope}
        >
          {(rows) =>
            rows.length === 0 ? (
              <p>No active sessions for this user.</p>
            ) : (
              <ul className="list-unstyled">
                {rows.map((session) => {
                  const date = session.createdAt.replace('T', ' ').replace('+00:00', ' UTC');
                  const label = `${sessionDescription(session)} — started ${date}`;
                  return (
                    <li
                      key={session.sessionId}
                      className="my-2 d-flex flex-wrap align-items-center gap-2"
                    >
                      <span>{label}</span>
                      {offer({
                        action: {
                          kind: 'revoke',
                          sessionId: session.sessionId
                        },
                        label: `Revoke ${label}`,
                        target: label
                      })}
                    </li>
                  );
                })}
              </ul>
            )
          }
        </AdminRecords>
      )}
      {!pending && actionAllowed(authority, user, disable.action) && (
        <div className="user-risk-actions" aria-label="Restrict account access" role="group">
          {offer(disable)}
        </div>
      )}
      {selected && scope.isCurrent() && actionAllowed(authority, user, selected.action) && (
        <Confirmation
          selection={selected}
          user={user}
          onClose={() => select(null)}
          onWaitingChange={onWaitingChange}
          onConfirm={async (reason) => {
            await service.change(user, selected.action, reason, (result) => {
              select(null);
              onOutcome(
                result.ok
                  ? {
                      message: 'The server confirmed the change.',
                      error: false
                    }
                  : {
                      message:
                        result.error.kind === 'conflict'
                          ? 'The change conflicts with current server state. Review the refreshed view before confirming again.'
                          : result.error.kind === 'authorization' ||
                              result.error.kind === 'authentication'
                            ? 'The server denied the change.'
                            : 'The change could not be confirmed. Review current server state before trying again.',
                      error: true
                    }
              );
            });
          }}
        />
      )}
    </>
  );
}

function Confirmation({
  selection,
  user,
  onClose,
  onConfirm,
  onWaitingChange
}: {
  selection: Selection;
  user: DirectoryUser;
  onClose: () => void;
  onConfirm: (reason: string) => Promise<void>;
  onWaitingChange?: ((waiting: boolean) => void) | undefined;
}) {
  const title = useId();
  const description = useId();
  const reasonId = useId();
  const [reason, setReason] = useState('');
  const [pending, setPending] = useState(false);
  const busy = useRef(false);
  // If an authority recheck closes a pending dialog, the detail view takes over the status.
  useLayoutEffect(
    () => () => {
      if (busy.current) onWaitingChange?.(false);
    },
    [onWaitingChange]
  );
  const cancel = useRef<HTMLButtonElement>(null);
  const revoke = selection.action.kind === 'revoke';
  return (
    <Modal
      show
      animation={false}
      centered
      aria-labelledby={title}
      aria-describedby={description}
      onEscapeKeyDown={(event: Event) => event.stopPropagation()}
      onShow={() => cancel.current?.focus()}
      onKeyDown={(event: KeyboardEvent<HTMLElement>) => {
        if (!revoke || event.key !== 'Tab') return;
        // Wrap before native Tab can move focus into browser chrome.
        const controls = event.currentTarget.querySelectorAll<HTMLElement>(
          'input:not(:disabled), button:not(:disabled)'
        );
        const first = controls[0];
        const last = controls[controls.length - 1];
        if (event.target !== (event.shiftKey ? first : last)) return;
        event.preventDefault();
        (event.shiftKey ? last : first)?.focus();
      }}
      onHide={() => {
        if (!busy.current) onClose();
      }}
    >
      <Modal.Header>
        <Modal.Title id={title}>
          {revoke ? 'Revoke this admin session?' : `${selection.label}?`}
        </Modal.Title>
      </Modal.Header>
      <Modal.Body>
        <div id={description} className="text-break">
          <p>Target: {user.email}</p>
          {selection.target && (
            <p>Session: {selection.target}. This ends only that user’s selected sign-in.</p>
          )}
          {selection.action.kind === 'disable' && (
            <p>This disables the account and ends its existing sign-ins.</p>
          )}
          {selection.action.kind === 'enable' && (
            <p>This enables the account without restoring its previous sign-ins.</p>
          )}
        </div>
        {revoke && (
          <div>
            <label className="form-label" htmlFor={reasonId}>
              Reason (required)
            </label>
            <input
              className="form-control"
              id={reasonId}
              type="text"
              required
              autoComplete="off"
              maxLength={500}
              aria-describedby={`${reasonId}-help`}
              value={reason}
              disabled={pending}
              onChange={(event) => setReason(event.target.value)}
            />
            <small id={`${reasonId}-help`}>
              Use a short operational reason, without credentials, private information, or links.
            </small>
          </div>
        )}
        {pending && <p role="status">Waiting for the server.</p>}
      </Modal.Body>
      <Modal.Footer>
        <BootstrapButton
          ref={cancel}
          type="button"
          disabled={pending}
          variant="secondary"
          onClick={onClose}
        >
          Cancel
        </BootstrapButton>
        <Button
          busy={pending}
          busyLabel="Waiting for the server"
          disabled={revoke && !safeAdminReason(reason)}
          onClick={() => {
            if (busy.current || (revoke && !safeAdminReason(reason))) return;
            busy.current = true;
            setPending(true);
            onWaitingChange?.(true);
            void onConfirm(reason);
          }}
        >
          Confirm {revoke ? 'revocation' : 'change'}
        </Button>
      </Modal.Footer>
    </Modal>
  );
}
