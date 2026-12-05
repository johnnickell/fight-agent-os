import { apiFailure } from '../../api/ApiResult.js';
import { readUsers } from '../auth/AccountLinks.js';
import { CatalogService } from '../authority/CatalogService.js';
import { evaluateAccess } from '../authority/evaluateAccess.js';
import { decodeSessionsPage } from '../sessions/OwnedSessionsService.js';

import type { ApiClient } from '../../api/ApiClient.js';
import type { ApiResult } from '../../api/ApiResult.js';
import type { AuthorityCache, AuthorityState } from '../authority/AuthorityCache.js';
import type { DirectoryRole, DirectoryUser } from './UserDirectoryService.js';

const idPattern =
  /^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}(?![\s\S])/;
const superAdmin = 'ROLE_SUPER_ADMIN';
const pageSize = 25;
const lastAdminPage = 1000;
const confirmNull = (value: unknown) => (value === null ? (true as const) : null);
export type AdminRole = Readonly<{
  id: string;
  name: string;
  managed: boolean;
}>;
export type AdminAction<Role extends DirectoryRole = AdminRole> =
  | { kind: 'disable' | 'enable' }
  | { kind: 'restore'; state: 'active' | 'pending_activation' }
  | { kind: 'assign' | 'remove'; role: Role }
  | { kind: 'revoke'; sessionId: string };

export function adminAccess(authority: AuthorityState, ...all: string[]): boolean {
  return (
    evaluateAccess(authority, readUsers) === 'allowed' &&
    evaluateAccess(authority, [{ kind: 'permissions', all }]) === 'allowed'
  );
}

export type RoleChange =
  { kind: 'assign'; role: AdminRole } | { kind: 'remove'; role: DirectoryRole };

export type RoleApplyResult = Readonly<{
  confirmed: number;
  stop?: 'denied' | 'unconfirmed' | 'interrupted' | 'unavailable';
}>;

export function canManageRoles(authority: AuthorityState, user: DirectoryUser): boolean {
  return (
    authority.status === 'authenticated' &&
    authority.principal.userId !== user.userId &&
    user.state === 'active' &&
    adminAccess(authority, 'READ_ROLES', 'MANAGE_USER_ROLES')
  );
}

export function actionAllowed(
  authority: AuthorityState,
  user: DirectoryUser,
  action: AdminAction<DirectoryRole>
) {
  if (authority.status !== 'authenticated' || authority.principal.userId === user.userId)
    return false;
  switch (action.kind) {
    case 'disable':
      return user.state === 'active' && adminAccess(authority, 'DISABLE_USERS');
    case 'enable':
      return user.state === 'disabled' && adminAccess(authority, 'ENABLE_USERS');
    case 'restore':
      return user.state === 'deleted' && adminAccess(authority, 'RESTORE_USERS');
    case 'revoke':
      return adminAccess(authority, 'READ_SESSIONS', 'DELETE_SESSIONS');
    case 'assign':
    case 'remove': {
      const present = user.roles.some((role) => role.name === action.role.name);
      const elevated = action.role.name === superAdmin;
      return (
        canManageRoles(authority, user) &&
        (action.kind === 'remove'
          ? present && !elevated
          : !present &&
            (!elevated || (action.role.managed && adminAccess(authority, 'ASSIGN_SUPER_ADMIN'))))
      );
    }
  }
}

export function safeAdminReason(reason: string): boolean {
  return (
    reason.trim().length > 0 &&
    reason.length <= 500 &&
    ![...reason].some((character) => character.charCodeAt(0) < 32 || character === '\u007f') &&
    !/:\/\/|password|token|credential|secret|authorization|bearer|ciphertext|cookie/iu.test(reason)
  );
}

/** Calls bounded installation endpoints; neither reads nor writes retain authority or credentials. */
export class UserAdministrationService {
  private readonly catalog: CatalogService;
  private readonly deniedReads = new Set<string | undefined>();
  private readonly pending = new Set<string>();
  private readonly listeners = new Set<() => void>();

  constructor(
    private readonly api: ApiClient,
    private readonly cache: AuthorityCache,
    private readonly refresh: (
      userId: string | undefined,
      outcome:
        'committed' | 'access-rejected' | 'authority-rejected' | 'unconfirmed' | 'directory-changed'
    ) => void
  ) {
    this.catalog = new CatalogService(api);
  }

  subscribe = (listener: () => void) => {
    this.listeners.add(listener);
    return () => {
      this.listeners.delete(listener);
    };
  };

  isPending(userId: string): boolean {
    return this.pending.has(userId);
  }

  retryRead(userId?: string): void {
    this.deniedReads.delete(userId);
  }

  private readRejected(userId: string | undefined, result: ApiResult<unknown>): void {
    if (result.ok || this.deniedReads.has(userId)) return;
    if (result.error.kind !== 'authentication' && result.error.kind !== 'authorization') return;
    this.deniedReads.add(userId);
    this.refresh(
      userId,
      result.error.kind === 'authentication' ? 'access-rejected' : 'authority-rejected'
    );
  }

  async roles(page: number, signal: AbortSignal) {
    const scope = this.cache.captureScope();
    if (
      !scope.isCurrent() ||
      !adminAccess(this.cache.getSnapshot(), 'READ_ROLES') ||
      this.deniedReads.has(undefined)
    )
      return apiFailure('authorization');
    const result = await this.catalog.roles({ page, perPage: pageSize }, signal);
    if (signal.aborted || !scope.isCurrent()) return apiFailure('cancelled');
    this.readRejected(undefined, result);
    if (!result.ok) return result;
    return {
      ...result,
      value: {
        rows: result.value.records.map(({ roleId, name, managed }) => ({
          id: roleId,
          name,
          managed
        })),
        totalPages: Math.min(lastAdminPage, result.value.totalPages)
      }
    };
  }

  async sessions(userId: string, page: number, signal: AbortSignal) {
    const scope = this.cache.captureScope();
    const authority = this.cache.getSnapshot();
    if (
      !scope.isCurrent() ||
      authority.status !== 'authenticated' ||
      authority.principal.userId === userId ||
      !adminAccess(authority, 'READ_SESSIONS') ||
      this.deniedReads.has(userId)
    )
      return apiFailure('authorization');
    if (!idPattern.test(userId)) return apiFailure('protocol');
    const result = await this.api.get(
      `/users/${userId}/sessions`,
      decodeSessionsPage(page, pageSize, 'other'),
      {
        access: 'required',
        pagination: { page, perPage: pageSize },
        signal
      }
    );
    if (signal.aborted || !scope.isCurrent()) return apiFailure('cancelled');
    this.readRejected(userId, result);
    if (!result.ok) return result;
    return {
      ...result,
      value: {
        rows: result.value.records,
        totalPages: Math.min(lastAdminPage, result.value.totalPages)
      }
    };
  }

  /** Applies a draft as separate writes. Never repeats a write or infers membership from its result. */
  async applyRoles(
    user: DirectoryUser,
    changes: readonly RoleChange[],
    confirmElevation: boolean,
    onSettled?: (result: RoleApplyResult) => void
  ): Promise<RoleApplyResult> {
    const scope = this.cache.captureScope();
    const sameAuthentication = this.cache.captureAuthenticationContext();
    const samePrincipal = this.cache.capturePrincipalContinuity();
    const allowed = (action: RoleChange) =>
      scope.isCurrent() && actionAllowed(this.cache.getSnapshot(), user, action);
    if (
      !idPattern.test(user.userId) ||
      !changes.length ||
      this.isPending(user.userId) ||
      new Set(changes.map(({ role }) => role.name)).size !== changes.length ||
      changes.some(
        (action) =>
          !allowed(action) ||
          (action.kind === 'assign' && action.role.name === superAdmin && !confirmElevation)
      )
    ) {
      const result = { confirmed: 0, stop: 'interrupted' } as const;
      if (sameAuthentication()) onSettled?.(result);
      return result;
    }

    let refresh: Parameters<UserAdministrationService['refresh']>[1] | undefined;
    const writeChanges = async (): Promise<RoleApplyResult> => {
      let confirmed = 0;
      try {
        // Detail has only names. Resolve all removal IDs before the first write.
        const removals = new Map(
          changes.filter(({ kind }) => kind === 'remove').map(({ role }) => [role.name, role])
        );
        const resolved = new Map<string, AdminRole>();
        for (let page = 1; resolved.size < removals.size; page++) {
          if (!scope.isCurrent()) return { confirmed, stop: 'interrupted' };
          const result = await this.roles(page, scope.signal);
          if (!result.ok) return { confirmed, stop: 'unavailable' };
          for (const role of result.value.rows) {
            if (removals.get(role.name)?.managed === role.managed) resolved.set(role.name, role);
          }
          if (page >= result.value.totalPages) break;
        }
        const writes: { action: RoleChange; id: string }[] = [];
        for (const action of changes) {
          const id = action.kind === 'assign' ? action.role.id : resolved.get(action.role.name)?.id;
          if (!id || !idPattern.test(id)) return { confirmed, stop: 'unavailable' };
          writes.push({ action, id });
        }
        for (const { action, id } of writes) {
          if (!allowed(action)) return { confirmed, stop: 'interrupted' };
          refresh = 'unconfirmed';
          const result = await this.writeRole(user.userId, id, action);
          if (!result.ok) {
            const kind = result.error.kind;
            if (kind === 'authentication') refresh = 'access-rejected';
            else if (kind === 'authorization') refresh = 'authority-rejected';
            return {
              confirmed,
              stop: [
                'authentication',
                'authorization',
                'conflict',
                'not-found',
                'rule-violation',
                'validation'
              ].includes(kind)
                ? 'denied'
                : 'unconfirmed'
            };
          }
          confirmed++;
          refresh = 'committed';
        }
        return { confirmed };
      } catch {
        return { confirmed, stop: refresh === 'unconfirmed' ? 'unconfirmed' : 'unavailable' };
      }
    };
    this.pending.add(user.userId);
    this.listeners.forEach((notify) => notify());
    try {
      const result = await writeChanges();
      // The host can retain an outcome across renewal, but only verified access can show it.
      if (sameAuthentication() || (refresh && samePrincipal())) onSettled?.(result);
      return result;
    } finally {
      try {
        if (refresh && sameAuthentication()) this.refresh(user.userId, refresh);
        else if (refresh && samePrincipal()) this.refresh(undefined, 'directory-changed');
      } finally {
        this.pending.delete(user.userId);
        this.listeners.forEach((notify) => notify());
      }
    }
  }

  private writeRole(userId: string, roleId: string, action: RoleChange) {
    return this.api.mutate(
      action.kind === 'assign' ? 'PUT' : 'DELETE',
      `/users/${userId}/roles/${roleId}`,
      action.role.name === superAdmin
        ? { confirm: true, confirm_super_admin: true }
        : { confirm: true },
      confirmNull
    );
  }

  async change(
    user: DirectoryUser,
    action: AdminAction,
    reason: string,
    onSettled?: (result: ApiResult<true>) => void
  ): Promise<ApiResult<true>> {
    const scope = this.cache.captureScope();
    if (!scope.isCurrent() || !actionAllowed(this.cache.getSnapshot(), user, action))
      return apiFailure('authorization');
    if (!idPattern.test(user.userId)) return apiFailure('protocol');
    if (this.isPending(user.userId)) return apiFailure('conflict');
    let path = `/users/${user.userId}`;
    let method: 'POST' | 'DELETE' = 'POST';
    let body: Readonly<Record<string, unknown>> = { confirm: true };
    switch (action.kind) {
      case 'assign':
      case 'remove':
        if (!idPattern.test(action.role.id)) return apiFailure('protocol');
        break;
      case 'revoke':
        if (!idPattern.test(action.sessionId) || !safeAdminReason(reason))
          return apiFailure('protocol');
        path += `/sessions/${action.sessionId}`;
        method = 'DELETE';
        body = { reason: reason.trim() };
        break;
      case 'restore':
        path += '/restore';
        body = { ...body, restoration_state: action.state };
        break;
      default:
        path += `/${action.kind}`;
    }
    const sameAuthentication = this.cache.captureAuthenticationContext();
    this.pending.add(user.userId);
    this.listeners.forEach((notify) => notify());
    try {
      const result = await (action.kind === 'assign' || action.kind === 'remove'
        ? this.writeRole(user.userId, action.role.id, action)
        : this.api.mutate(method, path, body, confirmNull));
      // A submitted role write can report its outcome across a routine principal check.
      const visible =
        scope.isCurrent() ||
        ((action.kind === 'assign' || action.kind === 'remove') && sameAuthentication());
      try {
        if (visible) onSettled?.(result);
      } finally {
        // Never adopt membership from a mutation response. Retire affected views for a fresh read.
        this.refresh(
          user.userId,
          result.ok && sameAuthentication()
            ? 'committed'
            : !result.ok && result.error.kind === 'authentication' && sameAuthentication()
              ? 'access-rejected'
              : 'unconfirmed'
        );
      }
      return visible ? result : apiFailure('cancelled');
    } finally {
      this.pending.delete(user.userId);
      this.listeners.forEach((notify) => notify());
    }
  }
}
