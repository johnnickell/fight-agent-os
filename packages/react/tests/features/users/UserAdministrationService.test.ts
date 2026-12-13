import { expect, it, vi } from 'vitest';

import { ApiClient } from '../../../src/api/ApiClient.js';
import { AuthorityCache } from '../../../src/features/authority/AuthorityCache.js';
import { UserAdministrationService } from '../../../src/features/users/UserAdministrationService.js';

import type { DirectoryUser } from '../../../src/features/users/UserDirectoryService.js';

type AdminAction = Parameters<UserAdministrationService['change']>[1];

const timestamp = '2026-10-25T12:00:00+00:00';
const user: DirectoryUser = {
  userId: crypto.randomUUID(),
  email: 'target@example.test',
  state: 'active',
  roles: [],
  createdAt: timestamp,
  updatedAt: timestamp
};
const custom = { id: crypto.randomUUID(), name: 'ROLE_CUSTOM', managed: false };
const elevated = { id: crypto.randomUUID(), name: 'ROLE_SUPER_ADMIN', managed: true };
const other = { id: crypto.randomUUID(), name: 'ROLE_OTHER', managed: false };
const extra = { id: crypto.randomUUID(), name: 'ROLE_EXTRA', managed: false };
const assign = (role: typeof custom) => ({ kind: 'assign' as const, role });
const remove = { kind: 'remove' as const, role: other };
const assigned = { ...user, roles: [other] };
const sessionId = crypto.randomUUID();
const permissions = [
  'READ_USERS',
  'DISABLE_USERS',
  'ENABLE_USERS',
  'RESTORE_USERS',
  'READ_ROLES',
  'MANAGE_USER_ROLES',
  'ASSIGN_SUPER_ADMIN',
  'READ_SESSIONS',
  'DELETE_SESSIONS'
];

function directoryPage(records: unknown[], overrides: Record<string, unknown> = {}) {
  return {
    page: 1,
    per_page: 25,
    total_pages: 1,
    total_records: records.length,
    records,
    ...overrides
  };
}

function directoryResponse(data: unknown, status = 200) {
  return new Response(
    JSON.stringify(
      status === 200
        ? { status: 'success', data }
        : {
            status: 'fail',
            data: { message: status === 403 ? 'Permission denied.' : 'Authentication required.' }
          }
    ),
    {
      status,
      headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }
    }
  );
}

function deferred<T>() {
  let resolve!: (value: T) => void;
  const promise = new Promise<T>((finish) => {
    resolve = finish;
  });
  return { promise, resolve };
}

async function setup(
  reply: () => Response | Promise<Response> = () => directoryResponse(null),
  grants = permissions,
  authority?: AuthorityCache
) {
  const fetch = vi.fn<(url: string, options: RequestInit) => Promise<Response>>(() =>
    Promise.resolve(reply())
  );
  const refresh = vi.fn();
  const api = new ApiClient(
    { schemaVersion: 2, apiBasePath: '/api/v1' },
    { fetch, accessTokens: { getAccessToken: () => 'test.access.signature' } }
  );
  const identity = crypto.randomUUID();
  const cache =
    authority ??
    new AuthorityCache(() =>
      Promise.resolve({
        status: 'principal',
        principal: {
          userId: identity,
          email: 'reader@example.test',
          roles: ['ROLE_SUPER_ADMIN'],
          permissions: grants
        }
      })
    );
  await cache.load();
  return {
    api,
    fetch,
    cache,
    refresh,
    service: new UserAdministrationService(api, cache, refresh)
  };
}

it.each<{
  action: AdminAction;
  target?: DirectoryUser;
  suffix: string;
  method: string;
  body: object;
}>([
  { action: { kind: 'disable' }, suffix: '/disable', method: 'POST', body: { confirm: true } },
  {
    action: { kind: 'enable' },
    target: { ...user, state: 'disabled' },
    suffix: '/enable',
    method: 'POST',
    body: { confirm: true }
  },
  {
    action: { kind: 'restore', state: 'pending_activation' },
    target: { ...user, state: 'deleted' },
    suffix: '/restore',
    method: 'POST',
    body: { confirm: true, restoration_state: 'pending_activation' }
  },
  {
    action: { kind: 'assign', role: elevated },
    suffix: `/roles/${elevated.id}`,
    method: 'PUT',
    body: { confirm: true, confirm_super_admin: true }
  },
  {
    action: { kind: 'remove', role: custom },
    target: { ...user, roles: [custom] },
    suffix: `/roles/${custom.id}`,
    method: 'DELETE',
    body: { confirm: true }
  },
  {
    action: { kind: 'revoke', sessionId },
    suffix: `/sessions/${sessionId}`,
    method: 'DELETE',
    body: { reason: 'Device retired' }
  }
])(
  'uses the bounded $method $suffix contract',
  async ({ action, target = user, suffix, method, body }) => {
    const { service, fetch, refresh } = await setup();
    const onSettled = vi.fn();
    const result = await service.change(target, action, ' Device retired ', onSettled);
    expect(fetch).toHaveBeenCalledExactlyOnceWith(
      `/api/v1/users/${user.userId}${suffix}`,
      expect.objectContaining({ method, body: JSON.stringify(body) })
    );
    expect(result).toMatchObject({ ok: true, value: true });
    expect(onSettled).toHaveBeenCalledWith(result);
    expect(refresh).toHaveBeenCalledWith(user.userId, 'committed');
  }
);

it.each<{ target: DirectoryUser; action: AdminAction }>([
  { target: { ...user, userId: 'invalid' }, action: { kind: 'disable' } },
  { target: user, action: { kind: 'assign', role: { ...custom, id: 'invalid' } } },
  { target: user, action: { kind: 'revoke', sessionId: 'invalid' } },
  { target: user, action: { kind: 'revoke', sessionId } }
])('refuses a malformed $action.kind request before dispatch', async ({ target, action }) => {
  const { service, fetch } = await setup();
  expect(await service.change(target, action, 'token')).toMatchObject({
    error: { kind: 'protocol' }
  });
  expect(fetch).not.toHaveBeenCalled();
});

it.each([
  ' ',
  'x'.repeat(501),
  'retired\nnow',
  'retired\u007f',
  'https://example.test',
  'PaSsWoRd'
])('rejects unusable or sensitive reason text', async (reason) => {
  const { service, fetch } = await setup();
  expect(await service.change(user, { kind: 'revoke', sessionId }, reason)).toMatchObject({
    error: { kind: 'protocol' }
  });
  expect(fetch).not.toHaveBeenCalled();
});

it('requires a current principal and directory permission even with an action grant', async () => {
  const { service, fetch } = await setup(undefined, ['DISABLE_USERS']);
  expect(await service.change(user, { kind: 'disable' }, '')).toMatchObject({
    error: { kind: 'authorization' }
  });
  expect(fetch).not.toHaveBeenCalled();
});

it('does not submit a role change to the operator’s own account', async () => {
  const { service, cache, fetch } = await setup();
  const snapshot = cache.getSnapshot();
  if (snapshot.status !== 'authenticated') throw new Error('Expected fixture principal');
  const self = { ...user, userId: snapshot.principal.userId };
  expect(await service.change(self, { kind: 'assign', role: custom }, '')).toMatchObject({
    error: { kind: 'authorization' }
  });
  expect(fetch).not.toHaveBeenCalled();
});

it('projects safe catalog roles and caps navigation at the endpoint page bound', async () => {
  const { service, fetch } = await setup(() =>
    directoryResponse(
      directoryPage([], {
        page: 2,
        total_pages: 1001,
        total_records: 25001,
        records: [
          {
            role_id: elevated.id,
            name: elevated.name,
            managed: true,
            revision: `${crypto.randomUUID()}:1`
          }
        ]
      })
    )
  );
  const signal = new AbortController().signal;
  expect(await service.roles(2, signal)).toMatchObject({
    ok: true,
    value: { rows: [elevated], totalPages: 1000 }
  });
  expect(fetch).toHaveBeenCalledExactlyOnceWith(
    '/api/v1/roles?page=2&per_page=25',
    expect.objectContaining({ signal })
  );
});

it.each([
  [401, 'authentication', 'access-rejected'],
  [403, 'authorization', 'authority-rejected']
] as const)(
  'retires a rejected catalog read (%s) until explicit retry',
  async (status, kind, outcome) => {
    const { service, fetch, refresh } = await setup(() => directoryResponse(null, status));
    const signal = new AbortController().signal;
    expect(await service.roles(1, signal)).toMatchObject({ error: { kind } });
    expect(await service.roles(1, signal)).toMatchObject({ error: { kind: 'authorization' } });
    expect(refresh).toHaveBeenCalledExactlyOnceWith(undefined, outcome);
    expect(fetch).toHaveBeenCalledTimes(1);
    service.retryRead();
    expect(await service.roles(1, signal)).toMatchObject({ error: { kind } });
    expect(fetch).toHaveBeenCalledTimes(2);
  }
);

it('does not treat an aborted catalog rejection as fresh authority evidence', async () => {
  const response = deferred<Response>();
  const { service, refresh } = await setup(() => response.promise);
  const controller = new AbortController();
  const loading = service.roles(1, controller.signal);
  controller.abort();
  response.resolve(directoryResponse(null, 403));
  expect(await loading).toMatchObject({ error: { kind: 'cancelled' } });
  expect(refresh).not.toHaveBeenCalled();
});

it('keeps admin session reads separate from self sessions and rejects malformed targets', async () => {
  const { service, cache, fetch } = await setup();
  const snapshot = cache.getSnapshot();
  if (snapshot.status !== 'authenticated') throw new Error('Expected fixture principal');
  const signal = new AbortController().signal;
  expect(await service.sessions(snapshot.principal.userId, 1, signal)).toMatchObject({
    error: { kind: 'authorization' }
  });
  expect(await service.sessions('invalid', 1, signal)).toMatchObject({
    error: { kind: 'protocol' }
  });
  expect(fetch).not.toHaveBeenCalled();
});

it('projects bounded other-user session results', async () => {
  const { service, fetch } = await setup(() =>
    directoryResponse(
      directoryPage([], {
        page: 2,
        total_records: 26,
        total_pages: 2,
        records: [
          {
            session_id: sessionId,
            browser_family: 'Firefox',
            device_class: 'desktop',
            current: false,
            created_at: timestamp,
            last_activity_at: timestamp,
            idle_expires_at: timestamp,
            absolute_expires_at: timestamp,
            remembered: false
          }
        ]
      })
    )
  );
  const signal = new AbortController().signal;
  expect(await service.sessions(user.userId, 2, signal)).toMatchObject({
    ok: true,
    value: { rows: [{ sessionId, current: false }], totalPages: 2 }
  });
  expect(fetch).toHaveBeenCalledExactlyOnceWith(
    `/api/v1/users/${user.userId}/sessions?page=2&per_page=25`,
    expect.objectContaining({ signal })
  );
});

it.each([
  [401, 'access-rejected'],
  [409, 'unconfirmed']
] as const)(
  'releases a pending target after %s and reconciles without replay',
  async (status, outcome) => {
    const response = deferred<Response>();
    const { service, fetch, refresh } = await setup(() => response.promise);
    const pending: boolean[] = [];
    const unsubscribe = service.subscribe(() => pending.push(service.isPending(user.userId)));
    const change = service.change(user, { kind: 'disable' }, '');
    expect(await service.change(user, { kind: 'disable' }, '')).toMatchObject({
      error: { kind: 'conflict' }
    });
    expect(refresh).not.toHaveBeenCalled();
    response.resolve(directoryResponse(null, status));
    expect(await change).toMatchObject({ ok: false });
    unsubscribe();
    expect(pending).toEqual([true, false]);
    expect(refresh).toHaveBeenCalledExactlyOnceWith(user.userId, outcome);
    expect(fetch).toHaveBeenCalledTimes(1);
  }
);

it.each(['logout', 'different operator'] as const)(
  'does not publish a submitted role change after %s',
  async (retirement) => {
    const response = deferred<Response>();
    const operator = () => ({
      status: 'principal' as const,
      principal: {
        userId: crypto.randomUUID(),
        email: 'admin@example.test',
        roles: ['ROLE_SUPER_ADMIN'],
        permissions
      }
    });
    const first = operator();
    const second = operator();
    const authority = new AuthorityCache(
      vi.fn().mockResolvedValue(second).mockResolvedValueOnce(first)
    );
    const { service, cache, fetch, refresh } = await setup(
      () => response.promise,
      permissions,
      authority
    );
    const onSettled = vi.fn();
    const change = service.change(user, { kind: 'assign', role: custom }, '', onSettled);
    if (retirement === 'logout') await cache.signal('logout');
    else {
      await cache.signal('authority-changed');
      expect(cache.getSnapshot()).toMatchObject({
        status: 'authenticated',
        principal: { userId: second.principal.userId }
      });
    }
    response.resolve(directoryResponse(null));
    expect(await change).toMatchObject({ error: { kind: 'cancelled' } });
    expect(onSettled).not.toHaveBeenCalled();
    expect(refresh).toHaveBeenCalledExactlyOnceWith(user.userId, 'unconfirmed');
    expect(fetch).toHaveBeenCalledTimes(1);
    cache.dispose();
  }
);

it.each([
  [401, 'denied', 'access-rejected'],
  [403, 'denied', 'authority-rejected'],
  [503, 'unconfirmed', 'unconfirmed']
] as const)(
  'settles once before reconciliation when the second write returns %i',
  async (status, stop, reason) => {
    const { service, fetch, refresh, cache } = await setup();
    fetch
      .mockResolvedValueOnce(directoryResponse(null))
      .mockResolvedValueOnce(directoryResponse(null, status));
    const onSettled = vi.fn();
    refresh.mockImplementation(() => {
      expect(onSettled).toHaveBeenCalledExactlyOnceWith({ confirmed: 1, stop });
      if (status === 401) void cache.signal('refresh-started');
    });
    expect(
      await service.applyRoles(
        user,
        [assign(custom), assign(other), assign(extra)],
        false,
        onSettled
      )
    ).toEqual({ confirmed: 1, stop });
    expect(fetch.mock.calls.map(([url, init]) => [url, init.method])).toEqual([
      [`/api/v1/users/${user.userId}/roles/${custom.id}`, 'PUT'],
      [`/api/v1/users/${user.userId}/roles/${other.id}`, 'PUT']
    ]);
    expect(refresh).toHaveBeenCalledExactlyOnceWith(user.userId, reason);
  }
);

it.each(['authority-changed', 'logout'] as const)(
  'stops writing when %s retires the scope and reports only under the submitting authentication',
  async (signal) => {
    const reply = deferred<Response>();
    const { service, cache, fetch, refresh } = await setup(() => reply.promise);
    const onSettled = vi.fn();
    const apply = service.applyRoles(user, [assign(custom), assign(other)], false, onSettled);
    expect(await service.applyRoles(user, [assign(extra)], false)).toEqual({
      confirmed: 0,
      stop: 'interrupted'
    });
    await cache.signal(signal);
    reply.resolve(directoryResponse(null));
    const result = { confirmed: 1, stop: 'interrupted' };
    expect(await apply).toEqual(result);
    expect(fetch).toHaveBeenCalledOnce();
    expect(service.isPending(user.userId)).toBe(false);
    if (signal === 'logout') {
      expect(onSettled).not.toHaveBeenCalled();
      expect(refresh).not.toHaveBeenCalled();
    } else {
      expect(onSettled).toHaveBeenCalledExactlyOnceWith(result);
      expect(refresh).toHaveBeenCalledExactlyOnceWith(user.userId, 'committed');
    }
  }
);

it.each(['refresh-started', 'credentials-changed'] as const)(
  'reports an acknowledged role write and requests only a directory reread after %s',
  async (renewal) => {
    const reply = deferred<Response>();
    const { service, cache, fetch, refresh } = await setup(() => reply.promise);
    const onSettled = vi.fn();
    const apply = service.applyRoles(user, [assign(custom), assign(other)], false, onSettled);
    await cache.signal('refresh-started');
    if (renewal === 'credentials-changed') await cache.signal(renewal);
    reply.resolve(directoryResponse(null));
    const result = { confirmed: 1, stop: 'interrupted' };
    expect(await apply).toEqual(result);
    expect(onSettled).toHaveBeenCalledExactlyOnceWith(result);
    expect(refresh).toHaveBeenCalledExactlyOnceWith(undefined, 'directory-changed');
    expect(fetch).toHaveBeenCalledOnce();
  }
);

it.each(['unavailable', 'missing', 'wrong kind'])(
  'sends no writes if a removal ID is %s',
  async (scenario) => {
    const { service, fetch, refresh } = await setup(() => {
      if (scenario === 'unavailable') return directoryResponse(null, 503);
      return directoryResponse(
        directoryPage(
          [],
          scenario === 'missing'
            ? {}
            : {
                records: [
                  {
                    role_id: other.id,
                    name: other.name,
                    managed: true,
                    revision: `${crypto.randomUUID()}:1`
                  }
                ],
                total_records: 1
              }
        )
      );
    });
    expect(await service.applyRoles(assigned, [assign(custom), remove], false)).toEqual({
      confirmed: 0,
      stop: 'unavailable'
    });
    expect(fetch).toHaveBeenCalledExactlyOnceWith(
      expect.stringContaining('/api/v1/roles?'),
      expect.objectContaining({ method: 'GET' })
    );
    expect(refresh).not.toHaveBeenCalled();
  }
);

it('resolves a removal ID before writing the draft and reports both confirmed writes', async () => {
  const { service, fetch, refresh } = await setup();
  fetch.mockResolvedValueOnce(
    directoryResponse(
      directoryPage([], {
        records: [
          {
            role_id: other.id,
            name: other.name,
            managed: false,
            revision: `${crypto.randomUUID()}:1`
          }
        ],
        total_records: 1
      })
    )
  );
  expect(await service.applyRoles(assigned, [assign(custom), remove], false)).toEqual({
    confirmed: 2
  });
  expect(fetch.mock.calls.map(([url, init]) => [url.split('?')[0], init.method])).toEqual([
    ['/api/v1/roles', 'GET'],
    [`/api/v1/users/${user.userId}/roles/${custom.id}`, 'PUT'],
    [`/api/v1/users/${user.userId}/roles/${other.id}`, 'DELETE']
  ]);
  expect(refresh).toHaveBeenCalledExactlyOnceWith(user.userId, 'committed');
});

it('reports uncertainty if the write adapter throws after the first write was confirmed', async () => {
  const { api, service, fetch, refresh } = await setup();
  const mutate = api.mutate.bind(api);
  const write = vi
    .spyOn(api, 'mutate')
    .mockImplementationOnce(mutate)
    .mockRejectedValueOnce(new Error('Write result lost'));
  expect(
    await service.applyRoles(user, [assign(custom), assign(other), assign(extra)], false)
  ).toEqual({ confirmed: 1, stop: 'unconfirmed' });
  expect(write).toHaveBeenCalledTimes(2);
  expect(fetch).toHaveBeenCalledOnce();
  expect(refresh).toHaveBeenCalledExactlyOnceWith(user.userId, 'unconfirmed');
});

it('does not submit a duplicate draft or grant Super Admin without explicit confirmation', async () => {
  const { service, fetch } = await setup();
  for (const draft of [[assign(custom), assign(custom)], [assign(elevated)]]) {
    expect(await service.applyRoles(user, draft, false)).toEqual({
      confirmed: 0,
      stop: 'interrupted'
    });
  }
  expect(fetch).not.toHaveBeenCalled();
});

it('does not publish a settled result across a retired scope', async () => {
  const response = deferred<Response>();
  const { service, cache, refresh } = await setup(() => response.promise);
  const onSettled = vi.fn();
  const change = service.change(user, { kind: 'disable' }, '', onSettled);
  await cache.signal('authority-changed');
  response.resolve(directoryResponse(null));
  expect(await change).toMatchObject({ error: { kind: 'cancelled' } });
  expect(onSettled).not.toHaveBeenCalled();
  expect(refresh).toHaveBeenCalledExactlyOnceWith(user.userId, 'committed');
});
