import { useEffect, useRef, useState } from 'react';

import { Button } from '../components/Button.js';
import { ContentState } from '../components/ContentState.js';
import {
  DataTable,
  TablePageSize,
  TablePageSummary,
  TablePagination
} from '../components/DataTable.js';
import { PresentationIcon } from '../components/PresentationIcon.js';
import { tableQueryKey } from '../components/tableQuery.js';
import { useTableLocation } from '../components/useTableLocation.js';
import { readUsers, useAccountLinks } from '../features/auth/AccountLinks.js';
import { evaluateAccess } from '../features/authority/evaluateAccess.js';
import { useAuthority, useAuthorityPresentation } from '../features/authority/useAuthority.js';
import { ManageUserRoles, roleApplyNotice } from '../features/users/ManageUserRoles.js';
import { canManageRoles } from '../features/users/UserAdministrationService.js';
import { usersTablePolicy as policy } from '../features/users/usersTablePolicy.js';
import UserDetail from './UserDetail.js';

import type { CatalogOrdering } from '../api/ApiClient.js';
import type { TableColumn, TableData } from '../components/DataTable.js';
import type { AuthorityCache, AuthorityScope } from '../features/authority/AuthorityCache.js';
import type { CurrentPrincipal } from '../features/authority/CurrentPrincipal.js';
import type { AdministrationNotice } from '../features/users/UserAdministration.js';
import type {
  RoleChange,
  UserAdministrationService
} from '../features/users/UserAdministrationService.js';
import type {
  DirectoryUser,
  UserDirectoryService
} from '../features/users/UserDirectoryService.js';

type Sort = CatalogOrdering['sort'];
const loading: TableData<DirectoryUser> = { kind: 'loading' };

/** Owns directory navigation and reads under the current verified principal. */
export default function UsersPage({
  service,
  cache,
  locationRestoration,
  administration,
  detailId,
  onOpenDetail,
  onCloseDetail,
  detailHref,
  backHref,
  notice,
  onOutcome
}: {
  service: Pick<UserDirectoryService, 'load' | 'detail' | 'retry'> &
    Partial<Pick<UserDirectoryService, 'subscribe'>>;
  cache: AuthorityCache;
  locationRestoration?: Readonly<{ invalid: boolean }> | undefined;
  administration?: UserAdministrationService | undefined;
  detailId?: string | undefined;
  onOpenDetail?: ((userId: string) => void) | undefined;
  onCloseDetail?: (() => void) | undefined;
  detailHref?: ((userId: string) => string) | undefined;
  backHref?: string | undefined;
  notice?: AdministrationNotice | undefined;
  onOutcome?: ((notice: AdministrationNotice) => void) | undefined;
}) {
  const authority = useAuthority(cache);
  const presentation = useAuthorityPresentation(cache);
  const allowed = evaluateAccess(authority, readUsers) === 'allowed';
  const display =
    presentation.status === 'authenticated' &&
    ['authenticated', 'loading', 'stale'].includes(authority.status) &&
    evaluateAccess(presentation, readUsers) === 'allowed'
      ? presentation.principal
      : undefined;
  const scope = cache.captureScope();
  const location = useTableLocation(policy, locationRestoration, !detailId);
  const { query, current, restoreQuery } = location;
  const [selected, select] = useState<{
    id: string;
    owner: CurrentPrincipal;
    query: typeof query;
  } | null>(null);
  const activeDetail = !display
    ? null
    : (detailId ?? (selected?.owner === display && selected.query === query ? selected.id : null));
  const [attempt, setAttempt] = useState(0);
  const [retained, setRetained] = useState<{
    query: typeof query;
    owner: CurrentPrincipal;
    attempt: number;
    data: TableData<DirectoryUser>;
  }>();
  const visible =
    retained !== undefined &&
    retained.owner === display &&
    retained.query === query &&
    retained.attempt === attempt;
  const data = visible ? retained.data : loading;
  if (retained && retained.owner !== display) setRetained(undefined);
  const correction = useRef<{ key: string; scope: AuthorityScope; attempt: number } | null>(null);
  const heading = useRef<HTMLHeadingElement>(null);
  const focusAfterRead = useRef(false);
  const inFlight = useRef<AbortController | null>(null);
  const [roleIntent, setRoleIntent] = useState<{
    target: DirectoryUser;
    scope: AuthorityScope;
    query: typeof query;
  }>();
  const [applying, setApplying] = useState<(() => boolean) | null>(null);
  const applyingNow = useRef(false);
  const [roleOutcome, setRoleOutcome] = useState<{
    authenticationIsCurrent: () => boolean;
    notice: AdministrationNotice;
  }>();
  const manage =
    roleIntent?.scope === scope && roleIntent.query === query && activeDetail === null
      ? roleIntent
      : undefined;
  if (roleIntent && !manage) setRoleIntent(undefined);
  const previousRoleDialog = useRef<typeof manage>(undefined);
  const roleNotice = display
    ? roleOutcome?.authenticationIsCurrent()
      ? roleOutcome.notice
      : notice
    : undefined;
  const roleBusy = applying?.() ?? false;
  useEffect(() => {
    if (roleNotice) heading.current?.focus({ preventScroll: true });
  }, [roleNotice]);
  useEffect(() => {
    const previous = previousRoleDialog.current;
    previousRoleDialog.current = manage;
    if (
      previous &&
      !manage &&
      display &&
      activeDetail === null &&
      (previous.scope !== scope || previous.query !== query)
    ) {
      heading.current?.focus({ preventScroll: true });
    }
  }, [manage, scope, query, display, activeDetail]);
  const applyRoles = async (
    target: DirectoryUser,
    changes: readonly RoleChange[],
    elevated: boolean
  ) => {
    if (!administration || !manage || !scope.isCurrent() || applyingNow.current) return;
    applyingNow.current = true;
    const authenticationIsCurrent = cache.captureAuthenticationContext();
    setApplying(() => authenticationIsCurrent);
    try {
      const result = await administration.applyRoles(target, changes, elevated);
      if (authenticationIsCurrent()) {
        const notice = roleApplyNotice(result);
        // Keep feedback through a host's ordinary authority recheck and outlet remount.
        onOutcome?.(notice);
        setRoleOutcome({ authenticationIsCurrent, notice });
      }
    } finally {
      applyingNow.current = false;
      setApplying(null);
      setRoleIntent(undefined);
    }
  };
  useEffect(() => {
    if (visible || !display || !allowed || !scope.isCurrent() || activeDetail !== null) return;
    const key = tableQueryKey(query);
    const controller = new AbortController();
    inFlight.current = controller;
    const retire = () => controller.abort();
    scope.signal.addEventListener('abort', retire, { once: true });
    const publish = (next: TableData<DirectoryUser>) => {
      setRetained({ query, owner: display, attempt, data: next });
      if (focusAfterRead.current) {
        focusAfterRead.current = false;
        heading.current?.focus({ preventScroll: true });
      }
    };
    const isCurrent = () =>
      !controller.signal.aborted && scope.isCurrent() && current.current === query;
    const read = async () => {
      try {
        const result = await service.load(query.page, query.perPage, controller.signal, {
          sort: query.sort,
          order: query.order
        });
        if (!isCurrent()) return;
        if (!result.ok) {
          if (result.error.kind !== 'cancelled')
            publish({
              kind: 'error',
              title:
                result.error.kind === 'authorization' ? 'Access forbidden' : 'Users unavailable',
              message: 'No user rows are retained. Retry after current access is verified.'
            });
          return;
        }
        const lastPage = Math.max(1, Math.ceil(result.value.totalRecords / query.perPage));
        if (query.page > lastPage) {
          const previous = correction.current;
          if (previous?.key === key && previous.scope === scope && previous.attempt === attempt) {
            publish({
              kind: 'error',
              title: 'The user directory changed again',
              message: 'Reload users to check the current page.'
            });
          } else {
            const corrected = { ...query, page: lastPage };
            correction.current = { key: tableQueryKey(corrected), scope, attempt };
            restoreQuery(corrected);
          }
          return;
        }
        correction.current = null;
        publish({ kind: 'ready', rows: result.value.records, total: result.value.totalRecords });
      } catch {
        if (isCurrent())
          publish({
            kind: 'error',
            title: 'Users unavailable',
            message: 'Reload users to try again.'
          });
      }
    };
    void read();
    return () => {
      scope.signal.removeEventListener('abort', retire);
      controller.abort();
    };
  }, [
    service,
    scope,
    display,
    visible,
    allowed,
    query,
    current,
    restoreQuery,
    attempt,
    activeDetail
  ]);
  useEffect(
    () =>
      service.subscribe?.(() => {
        inFlight.current?.abort();
        setRetained(undefined);
        setAttempt((value) => value + 1);
      }),
    [service]
  );

  const admitted = () =>
    scope.isCurrent() && evaluateAccess(cache.getSnapshot(), readUsers) === 'allowed';
  const reload = () => {
    if (!admitted()) return;
    inFlight.current?.abort();
    service.retry();
    focusAfterRead.current = true;
    setAttempt((value) => value + 1);
  };
  if (activeDetail !== null)
    return (
      <UserDetail
        key={activeDetail}
        userId={activeDetail}
        service={service}
        cache={cache}
        administration={administration}
        notice={notice}
        onOutcome={onOutcome}
        backHref={backHref}
        onBack={() => {
          if (!admitted()) return;
          if (detailId && onCloseDetail) {
            onCloseDetail();
            return;
          }
          focusAfterRead.current = true;
          select(null);
        }}
      />
    );
  const columns: TableColumn<DirectoryUser, Sort>[] = [
    {
      key: 'email',
      label: 'Email',
      rowHeader: (user) => user.email,
      cell: (user) => <span className="users-email">{user.email}</span>
    },
    { key: 'identity', label: 'ID', sort: 'ID', cell: (user) => user.userId },
    {
      key: 'state',
      label: 'Lifecycle',
      cell: (user) => (
        <span className={`user-state user-state--${user.state}`}>
          {
            {
              pending_activation: 'Pending activation',
              active: 'Active',
              disabled: 'Disabled',
              deleted: 'Deleted'
            }[user.state]
          }
        </span>
      )
    },
    {
      key: 'roles',
      label: 'Roles',
      cell: (user) =>
        user.roles.length === 0 ? (
          'No roles assigned'
        ) : (
          <ul className="user-roles">
            {user.roles.map((role) => (
              <li key={role.name}>
                {role.name} <span>({role.managed ? 'Managed' : 'Custom'})</span>
              </li>
            ))}
          </ul>
        )
    },
    {
      key: 'created',
      label: 'Created (UTC)',
      sort: 'Created',
      cell: (user) => <DateValue value={user.createdAt} />
    },
    {
      key: 'updated',
      label: 'Updated (UTC)',
      cell: (user) => <DateValue value={user.updatedAt} />
    },
    {
      key: 'actions',
      label: 'Actions',
      cell: (user) => (
        <div className="users-row-actions">
          {detailHref ? (
            <a
              href={allowed ? detailHref(user.userId) : undefined}
              role={allowed ? undefined : 'link'}
              tabIndex={0}
              aria-disabled={!allowed}
              className="account-action-icon"
              aria-label={`View details for ${user.email}`}
              title="View details"
              onClick={(event) => {
                if (!admitted()) event.preventDefault();
              }}
            >
              <PresentationIcon name="details" />
            </a>
          ) : (
            <Button
              className="account-action-icon"
              aria-label={`View details for ${user.email}`}
              title="View details"
              aria-disabled={!allowed}
              onClick={() => {
                if (!admitted()) return;
                if (onOpenDetail) {
                  onOpenDetail(user.userId);
                } else {
                  setRetained(undefined);
                  if (display) select({ id: user.userId, owner: display, query });
                }
              }}
            >
              <PresentationIcon name="details" />
            </Button>
          )}
          {administration && canManageRoles(authority, user) && (
            <Button
              aria-label={`Manage roles for ${user.email}`}
              disabled={roleBusy}
              onClick={() => {
                if (
                  !scope.isCurrent() ||
                  applyingNow.current ||
                  administration.isPending(user.userId) ||
                  !canManageRoles(cache.getSnapshot(), user)
                )
                  return;
                setRoleOutcome(undefined);
                setRoleIntent({ target: user, scope, query });
              }}
            >
              Manage roles
            </Button>
          )}
          {user.state === 'pending_activation' && (
            <Destination
              cache={cache}
              destination="invitation"
              userId={user.userId}
              label={`Invitation status for ${user.email}`}
              title="Invitation status"
            >
              <PresentationIcon name="invitations" />
            </Destination>
          )}
        </div>
      )
    }
  ];
  return (
    <section className="users-page" aria-labelledby="users-heading">
      <header className="account-page-header">
        <div>
          <h1 id="users-heading" ref={heading} tabIndex={-1}>
            Users
          </h1>
          <p>Installation-wide identities and current role assignments.</p>
        </div>
        <nav aria-label="User invitation destinations" className="account-page-actions">
          <Destination cache={cache} destination="invite">
            Invite User
          </Destination>
          <Destination cache={cache} destination="inviteElevated">
            Invite Super Admin
          </Destination>
        </nav>
      </header>
      <p>
        Includes pending, active, disabled and deleted users. Search and filtering are not
        available.
      </p>
      <p>
        Invitation status shows current user and delivery state. This read does not send an
        invitation.
      </p>
      {roleNotice && <p role={roleNotice.error ? 'alert' : 'status'}>{roleNotice.message}</p>}
      {roleBusy && !manage && display && (
        <p role="status">Waiting for the server to finish applying role changes.</p>
      )}
      {location.notice && (
        <p role="alert">
          Some directory options in the URL were invalid or unsupported and were reset.
        </p>
      )}
      {display ? (
        <DataTable
          policy={policy}
          initial={query}
          restore={location.restore}
          columns={columns}
          rowKey={(user) => user.userId}
          className="users-table"
          caption="Installation users — current page"
          data={data}
          canChange={admitted}
          onChange={(next, reason) => {
            if (!admitted()) return;
            inFlight.current?.abort();
            correction.current = null;
            focusAfterRead.current = reason === 'page';
            location.change(next, reason);
          }}
          footer={
            <>
              <TablePageSummary />
              <TablePageSize />
              <TablePagination label="User pages" />
            </>
          }
        />
      ) : (
        <ContentState
          kind="error"
          title="User view cleared"
          message="No rows are retained without verified access."
        />
      )}
      <Button disabled={!allowed || data.kind === 'loading'} onClick={reload}>
        {data.kind === 'error' || !allowed ? 'Retry user list' : 'Reload users'}
      </Button>
      {manage && administration && (
        <ManageUserRoles
          target={manage.target}
          directory={service}
          administration={administration}
          cache={cache}
          scope={scope}
          busy={roleBusy}
          close={() => setRoleIntent(undefined)}
          apply={(user, changes, elevated) => void applyRoles(user, changes, elevated)}
        />
      )}
    </section>
  );
}

function DateValue({ value }: { value: string }) {
  return <time dateTime={value}>{value.replace('T', ' ').replace('+00:00', ' UTC')}</time>;
}

function Destination({
  cache,
  destination,
  userId,
  children,
  label,
  title
}: {
  cache: AuthorityCache;
  destination: 'invite' | 'inviteElevated' | 'invitation';
  userId?: string;
  children: React.ReactNode;
  label?: string;
  title?: string;
}) {
  const authority = useAuthority(cache);
  const presentation = useAuthorityPresentation(cache);
  const route = useAccountLinks()(destination, userId);
  const display = ['loading', 'stale'].includes(authority.status) ? presentation : authority;
  if (!route || evaluateAccess(display, route.requirements) !== 'allowed') return null;
  const allowed = evaluateAccess(authority, route.requirements) === 'allowed';
  return (
    <a
      href={allowed ? route.href : undefined}
      role={allowed ? undefined : 'link'}
      tabIndex={0}
      aria-disabled={!allowed}
      {...(label ? { 'aria-label': label } : {})}
      title={title}
      className={
        destination === 'invitation'
          ? 'account-action-icon'
          : `btn catalog-button${destination === 'inviteElevated' ? ' catalog-button-elevated' : ''}`
      }
      onClick={(event) => {
        if (evaluateAccess(cache.getSnapshot(), route.requirements) !== 'allowed')
          event.preventDefault();
      }}
    >
      {children}
    </a>
  );
}
