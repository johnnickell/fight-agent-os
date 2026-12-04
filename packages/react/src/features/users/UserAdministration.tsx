import { useCallback, useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import BootstrapButton from 'react-bootstrap/Button';
import Modal from 'react-bootstrap/Modal';

import { Button } from '../../components/Button.js';
import { useAuthority, useAuthorityPresentation } from '../authority/useAuthority.js';
import { sessionDescription } from '../sessions/RevokeSessionConfirmation.js';
import { actionAllowed, adminAccess, safeAdminReason } from './UserAdministrationService.js';

import type { ApiResult } from '../../api/ApiResult.js';
import type { AuthorityCache, AuthorityScope } from '../authority/AuthorityCache.js';
import type {
  AdminAction,
  AdminRole,
  UserAdministrationService
} from './UserAdministrationService.js';
import type { DirectoryRole, DirectoryUser } from './UserDirectoryService.js';

type Selection = { action: AdminAction; label: string; target?: string };
export type AdministrationNotice = Readonly<{
  message: string;
  error: boolean;
}>;

function AdminRecords<T>({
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

type RoleSelection = { kind: 'assign'; role: AdminRole } | { kind: 'remove'; role: DirectoryRole };

async function findAssignedRole(
  service: UserAdministrationService,
  role: DirectoryRole,
  signal: AbortSignal
): Promise<AdminRole | undefined> {
  // User detail exposes names, not catalog IDs. Bind the ID before confirming removal.
  for (let page = 1; !signal.aborted; page++) {
    const result = await service.roles(page, signal);
    if (!result.ok) return;
    const match = result.value.rows.find((entry) => entry.name === role.name);
    if (match) return match.managed === role.managed ? match : undefined;
    if (page >= result.value.totalPages) return;
  }
}

export function UserRoleManager({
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
  onWaitingChange: (waiting: boolean) => void;
  onOutcome: (notice: AdministrationNotice) => void;
}) {
  const authority = useAuthority(cache);
  const presentation = useAuthorityPresentation(cache);
  const scope = cache.captureScope();
  const [selection, select] = useState<{
    change: RoleSelection;
    scope: AuthorityScope;
  }>();
  const active = selection?.scope === scope ? selection : undefined;
  const seesCatalog =
    user.state === 'active' &&
    presentation.status === 'authenticated' &&
    presentation.principal.userId !== user.userId &&
    adminAccess(presentation, 'READ_ROLES', 'MANAGE_USER_ROLES');
  const canRead = seesCatalog && adminAccess(authority, 'READ_ROLES', 'MANAGE_USER_ROLES');
  const roles = useCallback(
    (page: number, signal: AbortSignal) => service.roles(page, signal),
    [service]
  );
  const [resolved, setResolved] = useState<{
    selection: NonNullable<typeof active>;
    role?: AdminRole;
  }>();
  const removal = resolved?.selection === active ? resolved : undefined;
  useEffect(() => {
    if (active?.change.kind !== 'remove') return;
    const controller = new AbortController();
    const signal = AbortSignal.any([controller.signal, active.scope.signal]);
    void findAssignedRole(service, active.change.role, signal).then((role) => {
      if (!signal.aborted) setResolved(role ? { selection: active, role } : { selection: active });
    });
    return () => controller.abort();
  }, [active, service]);

  const offer = (change: RoleSelection) => {
    if (!actionAllowed(authority, user, change)) return null;
    const verb = change.kind === 'assign' ? 'Assign' : 'Remove';
    return (
      <Button
        aria-label={`${verb} ${change.role.name}`}
        disabled={pending}
        onClick={() => {
          if (
            active ||
            service.isPending(user.userId) ||
            !scope.isCurrent() ||
            !actionAllowed(cache.getSnapshot(), user, change)
          )
            return;
          select({ change, scope });
        }}
      >
        {verb}
      </Button>
    );
  };
  return (
    <>
      <div className="row g-3">
        {seesCatalog && (
          <div className="col-md-6">
            <AdminRecords
              title="Available roles"
              load={roles}
              retry={() => service.retryRead()}
              allowed={canRead}
              scope={scope}
            >
              {(rows) => {
                const available = rows.filter(
                  (role) => !user.roles.some(({ name }) => name === role.name)
                );
                return available.length ? (
                  <RoleList rows={available} action={(role) => offer({ kind: 'assign', role })} />
                ) : (
                  <p>No unassigned roles on this page.</p>
                );
              }}
            </AdminRecords>
          </div>
        )}
        <section className={seesCatalog ? 'col-md-6' : 'col-12'} aria-label="Assigned roles">
          <h3 className="h5">Assigned roles</h3>
          {user.roles.length ? (
            <RoleList rows={user.roles} action={(role) => offer({ kind: 'remove', role })} />
          ) : (
            <p>No roles assigned</p>
          )}
        </section>
      </div>
      {active && canRead && (
        <Confirmation
          selection={{
            action: active.change,
            label: `${active.change.kind === 'assign' ? 'Assign' : 'Remove'} ${active.change.role.name}`
          }}
          user={user}
          onClose={() => select(undefined)}
          onWaitingChange={onWaitingChange}
          preparation={
            active.change.kind === 'remove' && !removal?.role
              ? removal
                ? 'unavailable'
                : 'loading'
              : undefined
          }
          onConfirm={async () => {
            const { change } = active;
            const role = change.kind === 'assign' ? change.role : removal?.role;
            if (!role || !scope.isCurrent() || !actionAllowed(cache.getSnapshot(), user, change))
              return;
            const action = { kind: change.kind, role };
            let reported = false;
            const result = await service.change(user, action, '', (result) => {
              reported = true;
              select(undefined);
              const verified = cache.getSnapshot();
              const mayNameRole =
                adminAccess(verified, 'READ_ROLES', 'MANAGE_USER_ROLES') &&
                (role.name !== 'ROLE_SUPER_ADMIN' || adminAccess(verified, 'ASSIGN_SUPER_ADMIN'));
              onOutcome(
                mayNameRole
                  ? roleNotice(action, result)
                  : {
                      message:
                        'The role change result is unconfirmed. Check current assignments before trying again.',
                      error: true
                    }
              );
            });
            if (!reported && scope.isCurrent()) {
              select(undefined);
              onOutcome(roleNotice(action, result));
            }
          }}
        />
      )}
    </>
  );
}

function RoleList<T extends DirectoryRole>({
  rows,
  action
}: {
  rows: readonly T[];
  action: (role: T) => React.ReactNode;
}) {
  return (
    <ul className="list-group">
      {rows.map((role) => (
        <li
          key={role.name}
          className="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2 text-break"
        >
          <span>
            {role.name} ({role.managed ? 'Managed' : 'Custom'})
          </span>
          {action(role)}
        </li>
      ))}
    </ul>
  );
}

function roleNotice(
  { kind, role }: { kind: RoleSelection['kind']; role: AdminRole },
  result: ApiResult<true>
): AdministrationNotice {
  const verb = kind === 'assign' ? 'assign' : 'remove';
  if (result.ok)
    return {
      message: `${kind === 'assign' ? 'Assigned' : 'Removed'} ${role.name}.`,
      error: false
    };
  const rejected = [
    'authentication',
    'authorization',
    'conflict',
    'not-found',
    'rule-violation',
    'validation'
  ].includes(result.error.kind);
  return {
    message: rejected
      ? `The server denied the change: ${verb} ${role.name}.`
      : `The result is unconfirmed: ${verb} ${role.name}. Check current assignments before trying again.`,
    error: true
  };
}

function Confirmation({
  selection,
  user,
  onClose,
  onConfirm,
  onWaitingChange,
  preparation
}: {
  selection: {
    action: AdminAction<DirectoryRole>;
    label: string;
    target?: string;
  };
  user: DirectoryUser;
  onClose: () => void;
  onConfirm: (reason: string) => Promise<void>;
  onWaitingChange?: ((waiting: boolean) => void) | undefined;
  preparation?: 'loading' | 'unavailable' | undefined;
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
  const elevated =
    selection.action.kind === 'assign' && selection.action.role.name === 'ROLE_SUPER_ADMIN';
  return (
    <Modal
      show
      animation={false}
      centered
      aria-labelledby={title}
      aria-describedby={description}
      onEscapeKeyDown={(event: Event) => event.stopPropagation()}
      onShow={() => cancel.current?.focus()}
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
          {elevated && <p>This grants Super Admin authority across the entire installation.</p>}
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
        {preparation === 'loading' && <p role="status">Finding this role in the catalog.</p>}
        {preparation === 'unavailable' && (
          <p role="alert">
            This role could not be found in the current role catalog. No change was sent.
          </p>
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
          disabled={!!preparation || (revoke && !safeAdminReason(reason))}
          onClick={() => {
            if (busy.current || (revoke && !safeAdminReason(reason))) return;
            busy.current = true;
            setPending(true);
            onWaitingChange?.(true);
            void onConfirm(reason);
          }}
        >
          Confirm {elevated ? 'Super Admin assignment' : revoke ? 'revocation' : 'change'}
        </Button>
      </Modal.Footer>
    </Modal>
  );
}
