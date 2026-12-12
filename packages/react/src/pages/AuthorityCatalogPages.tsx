import { useCallback, useEffect, useId, useLayoutEffect, useMemo, useRef, useState } from 'react';
import BootstrapButton from 'react-bootstrap/Button';
import Modal from 'react-bootstrap/Modal';

import { apiFailure } from '../api/ApiResult.js';
import { AuthorityStatus } from '../components/AuthorityStatus.js';
import { Button } from '../components/Button.js';
import {
  DataTable,
  TablePageSize,
  TablePageSummary,
  TablePagination
} from '../components/DataTable.js';
import { PresentationIcon } from '../components/PresentationIcon.js';
import { maximumTablePage } from '../components/tableQuery.js';
import { useTableLocation } from '../components/useTableLocation.js';
import {
  authorityCatalogTablePolicy,
  permissionTablePolicy,
  useCatalogRead
} from '../features/authority/catalogTable.js';
import { eligibleRolePermission } from '../features/authority/CustomRoleService.js';
import { evaluateAccess } from '../features/authority/evaluateAccess.js';
import { useAuthority, useAuthorityPresentation } from '../features/authority/useAuthority.js';

import type { CatalogOrdering } from '../api/ApiClient.js';
import type { ApiResult } from '../api/ApiResult.js';
import type { TableColumn, TableData } from '../components/DataTable.js';
import type { AuthorityCache, AuthorityScope } from '../features/authority/AuthorityCache.js';
import type { AuthorityState } from '../features/authority/AuthorityCache.js';
import type {
  CatalogPermission,
  CatalogRole,
  CatalogService,
  RoleMembership
} from '../features/authority/CatalogService.js';
import type { CatalogReader } from '../features/authority/catalogTable.js';
import type {
  CustomRoleService,
  PermissionChange
} from '../features/authority/CustomRoleService.js';
import type { AdministrationNotice } from '../features/users/UserAdministration.js';

const allowed = (state: AuthorityState, ...all: string[]) =>
  evaluateAccess(state, [{ kind: 'permissions', all }]) === 'allowed';

type CommonProps = {
  cache: AuthorityCache;
  catalog: Pick<CatalogService, 'roles' | 'permissions'>;
  locationRestoration?: Readonly<{ invalid: boolean }> | undefined;
};
type Sort = CatalogOrdering['sort'];

function useCatalogTable<Row>(
  cache: AuthorityCache,
  access: string,
  load: CatalogReader<Row>,
  locationRestoration: CommonProps['locationRestoration'],
  policy = authorityCatalogTablePolicy
) {
  const authority = useAuthority(cache);
  const display = useAuthorityPresentation(cache);
  const presentation = ['authenticated', 'loading', 'stale'].includes(authority.status)
    ? display
    : authority;
  const scope = cache.captureScope();
  const canRead = allowed(authority, access);
  const location = useTableLocation(policy, locationRestoration);
  const { query, current, restoreQuery } = location;
  const [attempt, retry] = useState(0);
  const pagination = useMemo(
    () => ({
      page: query.page,
      perPage: query.perPage,
      ordering: { sort: query.sort, order: query.order }
    }),
    [query]
  );
  const canDisplay = presentation.status === 'authenticated' && allowed(presentation, access);
  const result = useCatalogRead(
    load,
    scope,
    canRead,
    pagination,
    current,
    query,
    attempt,
    canDisplay ? presentation.principal : undefined
  );
  const admitChange = () => allowed(cache.getSnapshot(), access);
  const last = result?.ok ? Math.min(maximumTablePage, result.value.totalPages) : query.page;
  const [correction, setCorrection] = useState<{
    scope: AuthorityScope;
    query: typeof query;
  }>();
  const outside = last < query.page;
  const changedAgain = outside && correction?.scope === scope && correction.query === query;
  useEffect(() => {
    if (!outside || changedAgain || !scope.isCurrent() || current.current !== query) return;
    restoreQuery({ ...query, page: last });
    const corrected = current.current;
    queueMicrotask(() => setCorrection({ scope, query: corrected }));
  }, [changedAgain, current, last, outside, query, restoreQuery, scope]);
  const data: TableData<Row> = changedAgain
    ? {
        kind: 'error',
        title: 'The catalog changed again',
        message: 'Reload to check the current results.'
      }
    : !result || outside
      ? { kind: 'loading' }
      : result.ok
        ? {
            kind: 'ready',
            rows: result.value.records,
            total: result.value.totalRecords
          }
        : {
            kind: 'error',
            title: ['authentication', 'authorization'].includes(result.error.kind)
              ? 'Access denied'
              : 'Catalog unavailable',
            message: 'No rows are retained. Check your access and reload.'
          };
  return {
    authority,
    presentation,
    scope,
    location,
    policy,
    data,
    canRead,
    canDisplay,
    admitChange,
    isCurrentQuery: () => current.current === query,
    reload: () => {
      if (cache.canRetry()) void cache.load();
      if (!admitChange()) return;
      setCorrection(undefined);
      retry((previous) => previous + 1);
    }
  };
}

function CatalogTable<Row>({
  view,
  columns,
  id,
  caption
}: {
  view: ReturnType<typeof useCatalogTable<Row>>;
  columns: readonly TableColumn<Row, Sort>[];
  id: (row: Row) => string;
  caption: string;
}) {
  const { data, location, policy } = view;
  if (!view.canDisplay)
    return (
      <AuthorityStatus
        state={view.authority}
        decision={view.authority.status === 'authenticated' ? 'forbidden' : 'unavailable'}
        onRetry={view.reload}
      />
    );
  return (
    <>
      {location.notice && <p role="status">Unsupported table options were reset.</p>}
      <DataTable
        policy={policy}
        initial={location.query}
        restore={location.restore}
        onChange={(query, reason) => location.change(query, reason)}
        canChange={view.admitChange}
        data={data}
        columns={columns}
        rowKey={id}
        className="authority-catalog-table"
        caption={caption}
        footer={
          <>
            <TablePageSummary />
            <TablePageSize />
            <TablePagination />
          </>
        }
      />
      {data.kind === 'error' && <Button onClick={view.reload}>Reload catalog</Button>}
    </>
  );
}

const permissionType = (permission: CatalogPermission) =>
  permission.tier === 'SUPER_ADMIN_ONLY'
    ? 'Super Admin only — not delegable'
    : permission.tier === 'UNKNOWN'
      ? 'Unknown tier — not delegable'
      : eligibleRolePermission(permission)
        ? 'Admin safe — eligible for custom roles'
        : 'Custom — not delegable';

const permissionColumns: readonly TableColumn<CatalogPermission, Sort>[] = [
  {
    key: 'name',
    label: 'Name',
    sort: 'Name',
    rowHeader: (row) => row.name,
    cell: (row) => <span className="text-break">{row.name}</span>
  },
  { key: 'id', label: 'ID', sort: 'ID', cell: (row) => row.permissionId },
  {
    key: 'kind',
    label: 'Source',
    cell: (row) => (row.managed ? 'Managed' : 'Custom')
  },
  { key: 'tier', label: 'Delegation tier', cell: permissionType }
];

export function PermissionsPage({ cache, catalog, locationRestoration }: CommonProps) {
  const load = useCallback<CatalogReader<CatalogPermission>>(
    (page, signal) => catalog.permissions(page, signal),
    [catalog]
  );
  const view = useCatalogTable(
    cache,
    'READ_PERMISSIONS',
    load,
    locationRestoration,
    permissionTablePolicy
  );
  return (
    <section>
      <h1>Permissions</h1>
      <p>Browse permission definitions. This catalog is read-only.</p>
      {view.location.query.sort === 'Created' && (
        <p>
          Sorted by creation order (
          {view.location.query.order === 'asc' ? 'oldest first' : 'newest first'}
          ).
        </p>
      )}
      <CatalogTable
        view={view}
        columns={permissionColumns}
        id={(row) => row.permissionId}
        caption="Permission catalog"
      />
    </section>
  );
}

type DefinitionIntent = { kind: 'create' } | { kind: 'rename' | 'remove'; role: CatalogRole };
type Inspection = {
  kind: 'inspect';
  role: CatalogRole;
  outcome?: AdministrationNotice | undefined;
};
type PermissionIntent = {
  kind: 'grant' | 'revoke';
  role: CatalogRole;
  permission: CatalogPermission;
};
type Intent = DefinitionIntent | Inspection | PermissionIntent;
const requirements = {
  create: ['CREATE_ROLES'],
  rename: ['UPDATE_ROLES'],
  remove: ['DELETE_ROLES'],
  grant: ['MANAGE_ROLE_PERMISSIONS', 'READ_PERMISSIONS'],
  revoke: ['MANAGE_ROLE_PERMISSIONS', 'READ_PERMISSIONS'],
  inspect: ['READ_PERMISSIONS']
};
const labels = {
  create: 'Create role',
  rename: 'Rename role',
  remove: 'Remove role',
  inspect: 'Manage permissions'
};
const actionIcons = {
  inspect: 'permissions',
  rename: 'rename',
  remove: 'remove'
} as const;

function resultNotice(result: ApiResult<unknown>): AdministrationNotice {
  if (result.ok)
    return {
      error: false,
      message: 'The server confirmed the operation.'
    };
  const { kind } = result.error;
  if (kind === 'conflict' || kind === 'not-found')
    return {
      error: true,
      message:
        'The target changed or the operation conflicts with current state. Review the refreshed catalog before trying again.'
    };
  if (kind === 'authorization' || kind === 'authentication')
    return { error: true, message: 'The server denied the operation.' };
  if (kind === 'validation')
    return {
      error: true,
      message: 'The server did not accept the submitted values.'
    };
  return {
    error: true,
    message:
      'The operation could not be confirmed. Review current server state before trying again.'
  };
}

export function RolesPage({
  cache,
  catalog,
  mutations,
  locationRestoration,
  notice: hostNotice,
  applyPending = false,
  beginPermissionApply,
  reinspectRole,
  onReinspect,
  onOutcome
}: CommonProps & {
  catalog: Pick<CatalogService, 'membership'>;
  mutations: CustomRoleService;
  notice?: AdministrationNotice | undefined;
  applyPending?: boolean;
  /** Claims the host visit's Apply slot, returning a completion callback only when admitted. */
  beginPermissionApply?: (
    current: () => boolean
  ) => ((notice?: AdministrationNotice, role?: CatalogRole) => void) | undefined;
  reinspectRole?: CatalogRole | undefined;
  onReinspect?: (() => void) | undefined;
  /**
   * Hands off an Apply result even if a refresh unmounts this page. Hosts must check the
   * originating visit, authentication context and fresh read access, and retire a reread on query change.
   */
  onOutcome?:
    | ((notice: AdministrationNotice, role?: CatalogRole, current?: () => boolean) => void)
    | undefined;
}) {
  const load = useCallback<CatalogReader<CatalogRole>>(
    (page, signal) => catalog.roles(page, signal),
    [catalog]
  );
  const view = useCatalogTable(cache, 'READ_ROLES', load, locationRestoration);
  const { authority, scope, location, isCurrentQuery } = view;
  const [intent, setIntent] = useState<{
    target: DefinitionIntent | Inspection;
    scope: AuthorityScope;
    presentation: AuthorityState;
    query: typeof location.query;
  }>();
  const [notice, setNotice] = useState<{
    value: AdministrationNotice;
    current: () => boolean;
  }>();
  const [localReinspection, queueReinspection] = useState<{
    role: CatalogRole;
    current: () => boolean;
  }>();
  const [busy, setBusy] = useState(false);
  const pending = useRef(false);
  const heading = useRef<HTMLHeadingElement>(null);
  const mounted = useRef(false);
  useLayoutEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);
  const can = (kind: Intent['kind']) => view.canRead && allowed(authority, ...requirements[kind]);
  const presented = (kind: Intent['kind']) =>
    view.canDisplay && allowed(view.presentation, ...requirements[kind]);
  const visible =
    intent?.query === location.query &&
    (intent.target.kind === 'inspect'
      ? intent.presentation === view.presentation && presented('inspect')
      : intent.scope === scope && can(intent.target.kind));
  if (intent && !visible) setIntent(undefined);
  const admit = (target: Intent) =>
    mounted.current &&
    scope.isCurrent() &&
    isCurrentQuery() &&
    allowed(cache.getSnapshot(), 'READ_ROLES', ...requirements[target.kind]) &&
    (target.kind === 'inspect' || !('role' in target) || !target.role.managed);
  const open = (target: DefinitionIntent | Inspection) => {
    if (!pending.current && (target.kind === 'inspect' || !applyPending) && admit(target))
      setIntent({
        target,
        scope,
        presentation: view.presentation,
        query: location.query
      });
  };
  const outcome = hostNotice ?? (notice?.current() ? notice.value : undefined);
  const inspectAgain =
    reinspectRole ?? (localReinspection?.current() ? localReinspection.role : undefined);
  const { current: currentQuery, query } = location;
  useEffect(() => {
    if (!inspectAgain || !scope.isCurrent()) return;
    let active = true;
    queueMicrotask(() => {
      if (!active || !scope.isCurrent() || currentQuery.current !== query) return;
      const verified = cache.getSnapshot();
      if (allowed(verified, 'READ_ROLES', 'READ_PERMISSIONS')) {
        // Attach feedback only to the panel reopened for this operation's fresh server read.
        setIntent({
          target: { kind: 'inspect', role: inspectAgain, outcome },
          scope,
          presentation: verified,
          query
        });
      }
      queueReinspection(undefined);
      onReinspect?.();
    });
    return () => {
      active = false;
    };
  }, [cache, currentQuery, inspectAgain, onReinspect, outcome, query, scope]);
  const submit = async (target: DefinitionIntent, name = '') => {
    if (pending.current || applyPending || !admit(target)) return;
    const current = cache.captureAuthenticationContext();
    pending.current = true;
    setBusy(true);
    const result =
      target.kind === 'create'
        ? await mutations.create(name)
        : target.kind === 'rename'
          ? await mutations.rename(target.role, name)
          : await mutations.remove(target.role, true);
    pending.current = false;
    if (mounted.current) {
      setBusy(false);
      setIntent(undefined);
      heading.current?.focus();
    }
    if (current()) {
      const value = resultNotice(result);
      if (onOutcome) onOutcome(value);
      else if (mounted.current) setNotice({ value, current });
    }
  };
  const applyPermissions = async (role: CatalogRole, changes: readonly PermissionChange[]) => {
    const first = changes[0];
    if (!first || pending.current || applyPending || !admit({ ...first, role })) return;
    const current = cache.captureAuthenticationContext();
    const finishApply = beginPermissionApply?.(current);
    if (beginPermissionApply && !finishApply) return;
    const address = window.location.pathname + window.location.search;
    let queryCurrent = true;
    const checkQuery = () => {
      queryCurrent &&=
        isCurrentQuery() && address === window.location.pathname + window.location.search;
      return queryCurrent;
    };
    pending.current = true;
    setBusy(true);
    // Track navigation until the request settles, even if fresh authority temporarily removes the page.
    window.addEventListener('popstate', checkQuery);
    let value: AdministrationNotice | undefined;
    let reinspect: CatalogRole | undefined;
    try {
      const result = await mutations.applyPermissions(
        role,
        changes,
        () => checkQuery() && admit({ ...first, role })
      );
      if (!current() || (!mounted.current && !finishApply && !onOutcome)) return;
      const { confirmed, attempted, failure } = result;
      if (confirmed === changes.length) {
        value = {
          error: false,
          message: `${confirmed} permission ${confirmed === 1 ? 'change' : 'changes'} confirmed.`
        };
      } else {
        const describe = ({ kind, permission }: PermissionChange) =>
          `${kind === 'grant' ? 'Add' : 'Remove'} ${permission.name}`;
        const outcome: string[] = [];
        if (confirmed)
          outcome.push(`Confirmed: ${changes.slice(0, confirmed).map(describe).join(', ')}.`);
        const unconfirmed = changes[confirmed];
        if (attempted > confirmed && unconfirmed) {
          const rejected =
            failure &&
            !failure.ok &&
            ['conflict', 'not-found', 'authentication', 'authorization', 'validation'].includes(
              failure.error.kind
            );
          outcome.push(`${rejected ? 'Rejected' : 'Could not confirm'}: ${describe(unconfirmed)}.`);
        }
        if (attempted < changes.length)
          outcome.push(`Not sent: ${changes.slice(attempted).map(describe).join(', ')}.`);
        outcome.push(
          failure
            ? resultNotice(failure).message
            : 'Review current server state before trying again.'
        );
        value = { error: true, message: outcome.join(' ') };
      }
      // A lost response may follow a commit. Reopen with a fresh read, not a replay.
      reinspect = checkQuery() ? role : undefined;
    } finally {
      window.removeEventListener('popstate', checkQuery);
      pending.current = false;
      if (mounted.current) {
        setBusy(false);
        setIntent(undefined);
        heading.current?.focus();
      }
      if (finishApply) finishApply(value, reinspect);
      else if (value && onOutcome) onOutcome(value, reinspect, current);
      else if (value) {
        setNotice({ value, current });
        if (reinspect) queueReinspection({ role: reinspect, current });
      }
    }
  };
  const panelOutcome =
    visible && intent.target.kind === 'inspect' ? intent.target.outcome : undefined;
  const rowActions = (role: CatalogRole) => {
    const candidates = role.managed
      ? (['inspect'] as const)
      : (['inspect', 'rename', 'remove'] as const);
    const actions = candidates.filter(presented);
    return actions.length ? (
      <div className="role-row-actions">
        {actions.map((kind) => (
          <Button
            key={kind}
            className="account-action-icon"
            disabled={busy || (kind !== 'inspect' && applyPending)}
            aria-disabled={!can(kind)}
            aria-label={`${labels[kind]} for ${role.name}`}
            title={labels[kind]}
            onClick={() => open({ kind, role })}
          >
            <PresentationIcon name={actionIcons[kind]} />
          </Button>
        ))}
      </div>
    ) : role.managed ? (
      'Managed roles are read-only.'
    ) : (
      'No available actions.'
    );
  };
  const columns: TableColumn<CatalogRole, Sort>[] = [
    {
      key: 'name',
      label: 'Role name',
      sort: 'Name',
      rowHeader: (row) => row.name,
      cell: (row) => <span className="text-break">{row.name}</span>
    },
    { key: 'id', label: 'ID', sort: 'ID', cell: (row) => row.roleId },
    {
      key: 'kind',
      label: 'Source',
      cell: (row) => (row.managed ? 'Managed' : 'Custom')
    },
    { key: 'actions', label: 'Actions', cell: rowActions }
  ];
  return (
    <section>
      <header className="account-page-header">
        <div>
          <h1 ref={heading} tabIndex={-1}>
            Roles
          </h1>
          <p>Managed roles are read-only. Changes to custom roles apply installation-wide.</p>
        </div>
        {presented('create') && (
          <Button
            disabled={busy || applyPending}
            aria-disabled={!can('create')}
            onClick={() => open({ kind: 'create' })}
          >
            Create role
          </Button>
        )}
      </header>
      {location.query.sort === 'Created' && (
        <p>
          Sorted by creation order (
          {location.query.order === 'asc' ? 'oldest first' : 'newest first'}).
        </p>
      )}
      {outcome && !panelOutcome && (
        <p role={outcome.error ? 'alert' : 'status'}>{outcome.message}</p>
      )}
      {(busy || applyPending) && !visible && (
        <p role="status">Waiting for the server to confirm the operation.</p>
      )}
      <CatalogTable view={view} columns={columns} id={(row) => row.roleId} caption="Role catalog" />
      {visible &&
        (intent.target.kind === 'inspect' ? (
          <RolePermissions
            key={intent.target.role.roleId}
            role={intent.target.role}
            scope={scope}
            canRead={can('inspect')}
            canEdit={!intent.target.role.managed && can('grant')}
            catalog={catalog}
            busy={busy}
            applyPending={applyPending}
            outcome={panelOutcome}
            close={() => setIntent(undefined)}
            submit={applyPermissions}
          />
        ) : (
          <RoleConfirmation
            target={intent.target}
            busy={busy}
            close={() => setIntent(undefined)}
            submit={submit}
          />
        ))}
    </section>
  );
}

function RoleConfirmation({
  target,
  busy,
  close,
  submit
}: {
  target: DefinitionIntent;
  busy: boolean;
  close: () => void;
  submit: (target: DefinitionIntent, name: string) => Promise<void>;
}) {
  const title = useId();
  const description = useId();
  const cancel = useRef<HTMLButtonElement>(null);
  const role = 'role' in target ? target.role : undefined;
  const needsName = target.kind === 'create' || target.kind === 'rename';
  const [name, setName] = useState(needsName ? (role?.name ?? '') : '');
  const valid =
    !needsName ||
    (name.length <= 255 && /^ROLE_[A-Z_]+(?![\s\S])/.test(name) && name !== role?.name);
  return (
    <Modal
      show
      animation={false}
      onShow={() => cancel.current?.focus()}
      onHide={() => {
        if (!busy) close();
      }}
      onEscapeKeyDown={(event: Event) => event.stopPropagation()}
      keyboard={!busy}
      backdrop={busy ? 'static' : true}
      aria-labelledby={title}
      aria-describedby={description}
    >
      <Modal.Header>
        <Modal.Title as="h2" id={title} className="h4 text-break">
          {labels[target.kind]}
          {role ? `: ${role.name}` : ''}
        </Modal.Title>
      </Modal.Header>
      <form
        onSubmit={(event) => {
          event.preventDefault();
          if (valid && !busy) void submit(target, name);
        }}
      >
        <Modal.Body>
          <p id={description}>Confirm this change for the whole installation.</p>
          {busy && <p role="status">Waiting for the server to confirm the operation.</p>}
          {needsName && (
            <label className="d-block">
              Role name (ROLE_ followed by capital letters or underscores)
              <input
                className="form-control"
                autoComplete="off"
                value={name}
                maxLength={255}
                required
                disabled={busy}
                onChange={(event) => setName(event.target.value)}
              />
            </label>
          )}
        </Modal.Body>
        <Modal.Footer>
          <BootstrapButton
            ref={cancel}
            type="button"
            variant="secondary"
            onClick={close}
            disabled={busy}
          >
            Cancel
          </BootstrapButton>
          <Button type="submit" disabled={busy || !valid}>
            {labels[target.kind]}
          </Button>
        </Modal.Footer>
      </form>
    </Modal>
  );
}

function useMembership(
  catalog: Pick<CatalogService, 'membership'>,
  scope: AuthorityScope | undefined,
  roleId: string
) {
  // The keyed panel unmounts when its role, verified presentation or table query changes.
  const [result, setResult] = useState<ApiResult<RoleMembership>>();
  useEffect(() => {
    if (result || !scope?.isCurrent()) return;
    const request = new AbortController();
    const cancel = () => request.abort();
    scope.signal.addEventListener('abort', cancel, { once: true });
    const publish = (result: ApiResult<RoleMembership>) => {
      if (!request.signal.aborted && scope.isCurrent()) setResult(result);
    };
    void catalog
      .membership(roleId, request.signal)
      .then(publish, () => publish(apiFailure('system')));
    return () => {
      scope.signal.removeEventListener('abort', cancel);
      request.abort();
    };
  }, [catalog, scope, roleId, result]);
  return result;
}

function useAvailablePermissions(
  catalog: Pick<CatalogService, 'permissions'>,
  scope: AuthorityScope,
  allowed: boolean
) {
  const [state, setState] = useState<{
    scope: AuthorityScope;
    requested: number;
    loaded: number;
    totalRecords: number;
    totalPages: number;
    records: readonly CatalogPermission[];
    failed?: true;
  }>();
  const active = state?.scope === scope ? state : undefined;
  const page = active?.requested ?? 1;
  const query = useMemo(
    () => ({ page, perPage: 25, ordering: { sort: 'Name', order: 'asc' } }) as const,
    [page]
  );
  const read = useCallback<CatalogReader<CatalogPermission>>(
    (pagination, signal) => catalog.permissions(pagination, signal),
    [catalog]
  );
  // Requests only advance after the previous page settles. The authority scope retires old reads.
  const requestOwner = useRef(null);
  const result = useCatalogRead(read, scope, allowed, query, requestOwner, null);
  const previous = active ?? {
    scope,
    requested: 1,
    loaded: 0,
    totalRecords: 0,
    totalPages: 0,
    records: []
  };
  const { loaded, records, totalPages } = previous;
  const failed = active?.failed === true;
  if (result && !failed && loaded < page) {
    if (!result.ok) {
      setState({ ...previous, failed: true });
    } else {
      const { records, totalRecords, totalPages } = result.value;
      const combined = [...previous.records, ...records];
      const consistent =
        (page === 1 || totalRecords === previous.totalRecords) &&
        records.length === Math.min(query.perPage, totalRecords - previous.records.length) &&
        new Set(combined.map((row) => row.permissionId)).size === combined.length;
      setState(
        consistent
          ? { scope, requested: page, loaded: page, totalRecords, totalPages, records: combined }
          : { ...previous, failed: true }
      );
    }
  }
  return {
    records,
    totalPages,
    loaded,
    failed,
    loading: allowed && !failed && loaded < page,
    limited: totalPages > maximumTablePage,
    loadMore:
      allowed && active && !failed && loaded < Math.min(totalPages, maximumTablePage)
        ? () => setState({ ...active, requested: loaded + 1 })
        : undefined
  };
}

function RolePermissions({
  role,
  scope,
  canRead,
  canEdit,
  catalog,
  busy,
  applyPending,
  outcome,
  close,
  submit
}: {
  role: CatalogRole;
  scope: AuthorityScope;
  canRead: boolean;
  canEdit: boolean;
  catalog: Pick<CatalogService, 'permissions' | 'membership'>;
  busy: boolean;
  applyPending: boolean;
  outcome: AdministrationNotice | undefined;
  close: () => void;
  submit: (role: CatalogRole, changes: readonly PermissionChange[]) => Promise<void>;
}) {
  const title = useId();
  const description = useId();
  const closeButton = useRef<HTMLButtonElement>(null);
  const membership = useMembership(catalog, canRead ? scope : undefined, role.roleId);
  const assigned = membership?.ok ? membership.value.permissions : undefined;
  const canRevoke = canEdit && assigned !== undefined;
  const choices = useAvailablePermissions(catalog, scope, canRead && canRevoke);
  const [draft, setDraft] = useState<{
    scope: AuthorityScope;
    changes: readonly PermissionChange[];
    selected: readonly string[];
  }>();
  // Both selection and staged writes retire with the authority generation that admitted them.
  const active = draft?.scope === scope ? draft : undefined;
  const changes = active?.changes ?? [];
  const selected = active?.selected ?? [];
  const canApply = canRevoke && !busy && !applyPending && changes.length > 0;
  const has = (rows: readonly CatalogPermission[], item: CatalogPermission) =>
    rows.some((row) => row.permissionId === item.permissionId);
  const staged = (kind: PermissionChange['kind']) =>
    changes.filter((change) => change.kind === kind).map((change) => change.permission);
  const added = staged('grant');
  const removed = staged('revoke');
  const assignedRows = assigned?.filter((item) => !has(removed, item)).concat(added) ?? [];
  const available = choices.records.filter(
    (item) => eligibleRolePermission(item) && !has(assignedRows, item)
  );
  // Membership also proves a staged removal can be undone before its catalog page is loaded.
  available.push(...removed.filter((item) => !has(available, item)));
  const canMoveToAssigned = canRevoke && (choices.loaded > 0 || removed.length > 0);
  const toggle = (id: string) => {
    if (!canRevoke || busy || !scope.isCurrent()) return;
    setDraft({
      scope,
      changes,
      selected: selected.includes(id) ? selected.filter((item) => item !== id) : [...selected, id]
    });
  };
  const picked = (rows: readonly CatalogPermission[]) =>
    rows.filter((item) => eligibleRolePermission(item) && selected.includes(item.permissionId));
  const move = (rows: readonly CatalogPermission[], kind: PermissionChange['kind']) => {
    if (!canRevoke || busy || !scope.isCurrent()) return;
    const next = [...changes];
    for (const permission of picked(rows)) {
      const index = next.findIndex(
        (item) => item.permission.permissionId === permission.permissionId
      );
      if (index === -1) next.push({ kind, permission });
      else next.splice(index, 1);
    }
    setDraft({ scope, changes: next, selected: [] });
  };

  return (
    <Modal
      show
      size="xl"
      scrollable
      animation={false}
      onShow={() => closeButton.current?.focus()}
      onHide={() => {
        if (!busy) close();
      }}
      onEscapeKeyDown={(event: Event) => event.stopPropagation()}
      keyboard={!busy}
      backdrop={busy ? 'static' : true}
      aria-labelledby={title}
      aria-describedby={description}
    >
      <Modal.Header>
        <Modal.Title as="h2" id={title} className="h4 text-break">
          Manage permissions: {role.name}
        </Modal.Title>
      </Modal.Header>
      <Modal.Body>
        <p id={description}>
          {role.managed
            ? 'Managed roles are read-only.'
            : 'Permission changes apply installation-wide.'}
        </p>
        {outcome && !busy && <p role={outcome.error ? 'alert' : 'status'}>{outcome.message}</p>}
        {(busy || applyPending) && (
          <p role="status">Waiting for the server to confirm the operation.</p>
        )}
        <div className="role-permission-transfer">
          <section aria-label="Available permissions">
            <h3 className="h5">Available permissions</h3>
            {!membership ? (
              <p role="status">Waiting for current assignments.</p>
            ) : !assigned ? (
              <p>Available permissions cannot be determined.</p>
            ) : (
              <>
                {(choices.loaded > 0 || removed.length > 0) && (
                  <PermissionList
                    label="Available"
                    rows={available}
                    empty={
                      choices.loaded < choices.totalPages
                        ? 'No eligible permissions in the loaded catalog pages.'
                        : undefined
                    }
                    selected={selected}
                    staged={removed}
                    editable={canMoveToAssigned && !busy}
                    toggle={toggle}
                  />
                )}
                {choices.loaded > 0 && (
                  <p role="status">
                    {choices.loaded} of {choices.totalPages} catalog pages loaded.
                  </p>
                )}
                {choices.limited && <p>The server cannot return every catalog page.</p>}
                {choices.failed && (
                  <p role="alert">
                    {choices.loaded
                      ? 'The next catalog page could not be verified.'
                      : 'Available permissions are unavailable.'}{' '}
                    Close and reopen to reload them.
                  </p>
                )}
                {choices.loading && <p role="status">Loading permissions.</p>}
                {choices.loadMore && (
                  <Button disabled={busy || choices.loading} onClick={choices.loadMore}>
                    Load more permissions
                  </Button>
                )}
                {!canEdit && <p>You cannot add permissions to this role.</p>}
              </>
            )}
          </section>
          <div className="role-permission-transfer-actions">
            {canMoveToAssigned && (
              <Button
                aria-label="Stage selected additions"
                title="Stage selected additions"
                disabled={busy || !picked(available).length}
                onClick={() => move(available, 'grant')}
              >
                <span aria-hidden="true">&gt;&gt;</span>
              </Button>
            )}
            {canRevoke && (
              <Button
                aria-label="Stage selected removals"
                title="Stage selected removals"
                disabled={busy || !picked(assignedRows).length}
                onClick={() => move(assignedRows, 'revoke')}
              >
                <span aria-hidden="true">&lt;&lt;</span>
              </Button>
            )}
          </div>
          <section aria-label="Assigned permissions">
            <h3 className="h5">Assigned permissions</h3>
            {!membership ? (
              <p role="status">Loading assignments.</p>
            ) : !assigned ? (
              <p role="alert">Assigned permissions are unavailable. Close and try again.</p>
            ) : (
              <PermissionList
                label="Assigned"
                empty={removed.length ? 'Pending changes remove all assignments.' : undefined}
                rows={assignedRows}
                selected={selected}
                staged={added}
                editable={canRevoke && !busy}
                toggle={toggle}
              />
            )}
          </section>
        </div>
      </Modal.Body>
      <Modal.Footer>
        {changes.length > 0 && (
          <div className="w-100 text-break" role="status">
            <strong>Pending changes</strong>
            {added.length > 0 && (
              <p className="mb-1">Add: {added.map((item) => item.name).join(', ')}</p>
            )}
            {removed.length > 0 && (
              <p className="mb-1">Remove: {removed.map((item) => item.name).join(', ')}</p>
            )}
          </div>
        )}
        {canRevoke && (
          <Button
            disabled={!canApply}
            onClick={() => {
              if (canApply && scope.isCurrent() && membership?.ok)
                void submit({ ...role, revision: membership.value.revision }, changes);
            }}
          >
            Apply changes
          </Button>
        )}
        <BootstrapButton
          ref={closeButton}
          variant="secondary"
          type="button"
          disabled={busy}
          onClick={close}
        >
          Close
        </BootstrapButton>
      </Modal.Footer>
    </Modal>
  );
}

function PermissionList({
  rows,
  label,
  empty,
  selected,
  staged,
  editable,
  toggle
}: {
  rows: readonly CatalogPermission[];
  label: 'Available' | 'Assigned';
  empty?: string | undefined;
  selected: readonly string[];
  staged: readonly CatalogPermission[];
  editable: boolean;
  toggle: (id: string) => void;
}) {
  const perPage = 6;
  const [page, setPage] = useState(1);
  const pages = Math.max(1, Math.ceil(rows.length / perPage));
  if (page > pages) setPage(pages);
  const current = Math.min(page, pages);
  if (!rows.length)
    return (
      <p>
        {empty ??
          (label === 'Available'
            ? 'No permissions available to add.'
            : 'No permissions are assigned.')}
      </p>
    );
  return (
    <>
      <ul className="list-group">
        {rows.slice((current - 1) * perPage, current * perPage).map((item) => (
          <li
            key={item.permissionId}
            className="list-group-item d-flex align-items-center gap-2 text-break"
          >
            {eligibleRolePermission(item) && (
              <input
                className="form-check-input flex-shrink-0 mt-0"
                type="checkbox"
                aria-label={`Select ${item.name}`}
                checked={selected.includes(item.permissionId)}
                disabled={!editable}
                onChange={() => toggle(item.permissionId)}
              />
            )}
            <div>
              <strong>{item.name}</strong>
              <div className="small">
                {staged.some((row) => row.permissionId === item.permissionId)
                  ? label === 'Available'
                    ? 'Pending removal'
                    : 'Pending addition'
                  : permissionType(item)}
              </div>
            </div>
          </li>
        ))}
      </ul>
      {pages > 1 && (
        <nav
          className="d-flex align-items-center gap-2 mt-2"
          aria-label={`${label} permission pages`}
        >
          <Button
            aria-label={`Previous ${label.toLowerCase()} page`}
            disabled={current === 1}
            onClick={() => setPage(current - 1)}
          >
            ‹
          </Button>
          <span role="status">
            {current} of {pages}
          </span>
          <Button
            aria-label={`Next ${label.toLowerCase()} page`}
            disabled={current === pages}
            onClick={() => setPage(current + 1)}
          >
            ›
          </Button>
        </nav>
      )}
    </>
  );
}
