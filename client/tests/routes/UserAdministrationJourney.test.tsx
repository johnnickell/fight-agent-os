import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { ShellApplication } from '@/ShellApplication';

import { deferred } from '../apiFixtures';
import { loginSuccess } from '../loginFixtures';
import { directoryPage, directoryResponse, directoryUser } from '../userDirectoryFixtures';

const configuration =
  '{"schema_version":2,"api_base_path":"/api/v1","app_debug":false,"swagger_available":false}';
const allowed = [
  'READ_USERS',
  'READ_SESSIONS',
  'READ_ROLES',
  'MANAGE_USER_ROLES',
  'DISABLE_USERS',
  'ENABLE_USERS'
];

function mount({
  permissions = () => allowed,
  roles = () => Promise.resolve(directoryResponse(directoryPage([]))),
  sessions = () => Promise.resolve(directoryResponse(directoryPage([]))),
  disable = () => Promise.resolve(directoryResponse(null)),
  writeRole = () => Promise.resolve(directoryResponse(null)),
  directory = (target: ReturnType<typeof directoryUser>) =>
    Promise.resolve(directoryResponse(directoryPage([target]))),
  list = false
}: {
  permissions?: (operator: string) => string[] | Promise<Response>;
  roles?: () => Promise<Response>;
  sessions?: () => Promise<Response>;
  disable?: () => Promise<Response>;
  writeRole?: (roleId: string) => Promise<Response>;
  directory?: (target: ReturnType<typeof directoryUser>) => Promise<Response>;
  list?: boolean;
} = {}) {
  const operator = crypto.randomUUID();
  const target = directoryUser({ state: 'active' });
  const apiDetail = `/api/v1/users/${target.user_id}`;
  let state = 'active';
  const fetch = vi.fn(async (url: string, init?: RequestInit) => {
    if (url.endsWith('/auth/csrf')) {
      const expiry = Math.floor(Date.now() / 1000) + 900;
      return directoryResponse({ proof: `${expiry}.${'c'.repeat(64)}`, expires_at: expiry });
    }
    if (url.endsWith('/auth/refresh')) return loginSuccess();
    if (url.endsWith('/auth/logout')) return directoryResponse(null);
    if (url.endsWith('/me')) {
      const current = permissions(operator);
      return Array.isArray(current)
        ? directoryResponse({
            user_id: operator,
            email: 'operator@example.test',
            roles: ['ROLE_USER'],
            permissions: current
          })
        : current;
    }
    if (url === `${apiDetail}/disable`) {
      const result = await disable();
      if (result.ok) state = 'disabled';
      return result;
    }
    if (url.startsWith(`${apiDetail}/roles/`) && init?.method === 'PUT')
      return writeRole(url.slice(`${apiDetail}/roles/`.length));
    if (url.startsWith(`${apiDetail}/sessions?`)) return sessions();
    if (url.startsWith('/api/v1/roles?')) return roles();
    if (url === apiDetail) return directoryResponse({ ...target, state });
    if (url.startsWith('/api/v1/users?')) return directory({ ...target, state });
    return directoryResponse(null, 404);
  });
  vi.stubGlobal('fetch', fetch);
  const pathname = list ? '/admin/users' : `/admin/users/${target.user_id}`;
  window.history.replaceState(null, '', pathname);
  render(<ShellApplication configuration={configuration} pathname={pathname} />);
  return {
    fetch,
    target,
    apiDetail,
    count: (matches: (url: string) => boolean) =>
      fetch.mock.calls.filter(([url]) => matches(url)).length
  };
}

afterEach(() => {
  vi.unstubAllGlobals();
  window.history.replaceState(null, '', '/');
});

describe('production user administration journey', () => {
  it('denies a direct detail route without fetching target data', async () => {
    const { apiDetail, count, target } = mount({ permissions: () => ['DISABLE_USERS'] });
    expect(await screen.findByText('Access forbidden')).toBeVisible();
    expect(count((url) => url.startsWith(apiDetail))).toBe(0);
    expect(screen.queryByText(target.email)).not.toBeInTheDocument();
  });

  it('refetches principal and target only after the confirmed change settles', async () => {
    const reply = deferred<Response>();
    const { apiDetail, count } = mount({ disable: () => reply.promise });
    const operator = userEvent.setup();
    await operator.click(await screen.findByRole('button', { name: 'Disable user' }));
    await operator.click(screen.getByRole('button', { name: 'Confirm change' }));
    await waitFor(() => expect(count((url) => url === `${apiDetail}/disable`)).toBe(1));
    expect(count((url) => url === apiDetail)).toBe(1);
    expect(screen.getByRole('dialog')).toBeVisible();
    expect(screen.queryByText('The server confirmed the change.')).not.toBeInTheDocument();
    await act(() => {
      reply.resolve(directoryResponse(null));
      return reply.promise;
    });
    expect(await screen.findByRole('button', { name: 'Enable user' })).toBeVisible();
    expect(screen.getByText('The server confirmed the change.')).toBeVisible();
    expect(screen.queryByRole('button', { name: 'Disable user' })).not.toBeInTheDocument();
    expect(count((url) => url === apiDetail)).toBe(2);
    expect(count((url) => url.endsWith('/me'))).toBe(2);
    expect(count((url) => url === `${apiDetail}/disable`)).toBe(1);
  });

  it.each(['same operator', 'failed reread', 'different operator', 'logout'])(
    'stops after a role write is refused and scopes feedback to the visit: %s',
    async (scenario) => {
      const catalog = ['ROLE_FIRST', 'ROLE_SECOND', 'ROLE_THIRD'].map((name) => ({
        role_id: crypto.randomUUID(),
        name,
        managed: false,
        revision: `${crypto.randomUUID()}:1`
      }));
      const recovered = deferred<Response>();
      let projection = 0;
      let operatorId = '';
      const writeRole = vi.fn((id: string) =>
        Promise.resolve(directoryResponse(null, id === catalog[1]?.role_id ? 401 : 200))
      );
      const directory = vi.fn((target: ReturnType<typeof directoryUser>) => {
        if (!writeRole.mock.calls.length)
          return Promise.resolve(directoryResponse(directoryPage([target])));
        if (scenario === 'failed reread') return Promise.resolve(directoryResponse(null, 503));
        return Promise.resolve(
          directoryResponse(
            directoryPage([
              { ...target, roles: [{ name: 'ROLE_FIRST', managed: false }, ...target.roles] }
            ])
          )
        );
      });
      const { apiDetail, target, count, fetch } = mount({
        list: true,
        roles: () =>
          Promise.resolve(
            directoryResponse(
              directoryPage([], { records: catalog, total_records: catalog.length })
            )
          ),
        permissions: (operator) => {
          operatorId = operator;
          return ++projection === 1 ? allowed : recovered.promise;
        },
        writeRole,
        directory
      });
      const operator = userEvent.setup();
      await operator.click(
        await screen.findByRole('button', { name: `Manage roles for ${target.email}` })
      );
      for (const role of catalog)
        await operator.click(await screen.findByRole('button', { name: `Add ${role.name}` }));
      expect(writeRole).not.toHaveBeenCalled();
      await operator.click(screen.getByRole('button', { name: 'Apply' }));
      await waitFor(() => expect(projection).toBe(2));
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      expect(directory).toHaveBeenCalledOnce();
      const notice =
        /1 role change confirmed.*server declined a change.*remaining changes were not sent/i;
      expect(screen.queryByText(notice)).not.toBeInTheDocument();
      await act(() => {
        recovered.resolve(
          directoryResponse({
            user_id: scenario === 'different operator' ? crypto.randomUUID() : operatorId,
            email: 'operator@example.test',
            roles: ['ROLE_USER'],
            permissions: allowed
          })
        );
        return recovered.promise;
      });
      if (scenario === 'failed reread') {
        expect(await screen.findByText('Users unavailable')).toBeVisible();
        expect(await screen.findByText(notice)).toBeVisible();
      } else {
        expect(await screen.findByText(/ROLE_FIRST/)).toBeVisible();
        expect(screen.queryByText(/ROLE_SECOND/)).not.toBeInTheDocument();
        if (scenario === 'different operator')
          expect(screen.queryByText(notice)).not.toBeInTheDocument();
        else expect(await screen.findByText(notice)).toHaveAttribute('role', 'alert');
      }
      expect(directory).toHaveBeenCalledTimes(2);
      const reads = fetch.mock.calls.filter(([url]) => url.startsWith('/api/v1/users?'));
      expect(new Headers(reads[1]?.[1]?.headers).get('Authorization')).toMatch(/^Bearer /);
      const writes = fetch.mock.calls.filter(([url]) => url.startsWith(`${apiDetail}/roles/`));
      expect(writes.map(([url, init]) => [url, init?.method])).toEqual([
        [`${apiDetail}/roles/${catalog[0]?.role_id}`, 'PUT'],
        [`${apiDetail}/roles/${catalog[1]?.role_id}`, 'PUT']
      ]);
      expect(count((url) => url.endsWith('/auth/refresh'))).toBe(2);

      if (scenario === 'same operator') {
        await operator.click(
          screen.getByRole('link', { name: `View details for ${target.email}` })
        );
        expect(await screen.findByRole('button', { name: 'Disable user' })).toBeVisible();
        await operator.click(screen.getByRole('link', { name: 'Back to Users' }));
        expect(await screen.findByText(/ROLE_FIRST/)).toBeVisible();
        expect(screen.queryByText(notice)).not.toBeInTheDocument();
      }
      if (scenario === 'logout') {
        await operator.click(screen.getByRole('button', { name: 'User Menu' }));
        await operator.click(screen.getByRole('button', { name: 'Sign Out' }));
        expect(await screen.findByText('Signed out of this page')).toBeVisible();
        expect(screen.queryByText(notice)).not.toBeInTheDocument();
      }
    }
  );

  it.each(['same operator', 'different operator', 'new visit', 'logout'])(
    'settles a pending role write after independent renewal: %s',
    async (scenario) => {
      const catalog = ['ROLE_FIRST', 'ROLE_SECOND'].map((name) => ({
        role_id: crypto.randomUUID(),
        name,
        managed: false,
        revision: `${crypto.randomUUID()}:1`
      }));
      const reply = deferred<Response>();
      let completed = false;
      let projections = 0;
      const replacement = crypto.randomUUID();
      const writeRole = vi.fn(() => reply.promise);
      const directory = vi.fn((target: ReturnType<typeof directoryUser>) =>
        Promise.resolve(
          directoryResponse(
            directoryPage([
              completed
                ? { ...target, roles: [{ name: 'ROLE_FIRST', managed: false }, ...target.roles] }
                : target
            ])
          )
        )
      );
      const { apiDetail, target, fetch, count } = mount({
        list: true,
        roles: () =>
          Promise.resolve(
            directoryResponse(
              directoryPage([], {
                records: catalog,
                total_records: catalog.length
              })
            )
          ),
        permissions: () => {
          if (++projections === 1) return allowed;
          if (scenario !== 'different operator') return [...allowed, 'VIEW_DASHBOARD'];
          return Promise.resolve(
            directoryResponse({
              user_id: replacement,
              email: 'replacement@example.test',
              roles: ['ROLE_USER'],
              permissions: allowed
            })
          );
        },
        writeRole,
        directory
      });
      const operator = userEvent.setup();
      const manage = `Manage roles for ${target.email}`;
      await operator.click(await screen.findByRole('button', { name: manage }));
      for (const role of catalog)
        await operator.click(await screen.findByRole('button', { name: `Add ${role.name}` }));
      await operator.click(screen.getByRole('button', { name: 'Apply' }));
      expect(writeRole).toHaveBeenCalledOnce();
      expect(directory).toHaveBeenCalledOnce();

      // Model a foreground return after the access token expired while this write was pending.
      const hidden = vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
      const clock = vi.spyOn(performance, 'now').mockReturnValue(performance.now() + 901_000);
      try {
        act(() => {
          document.dispatchEvent(new Event('visibilitychange'));
          hidden.mockReturnValue(false);
          document.dispatchEvent(new Event('visibilitychange'));
        });
        await screen.findByRole('button', { name: manage });
        expect(count((url) => url.endsWith('/auth/refresh'))).toBe(2);
        await waitFor(() => expect(directory).toHaveBeenCalledTimes(2));
        expect(screen.queryByText('ROLE_FIRST')).not.toBeInTheDocument();
        if (scenario === 'new visit') {
          await operator.click(
            screen.getByRole('link', { name: `View details for ${target.email}` })
          );
          await operator.click(await screen.findByRole('link', { name: 'Back to Users' }));
          await screen.findByRole('button', { name: manage });
        }
        if (scenario === 'logout') {
          await operator.click(screen.getByRole('button', { name: 'User Menu' }));
          await operator.click(screen.getByRole('button', { name: 'Sign Out' }));
          expect(await screen.findByText('Signed out of this page')).toBeVisible();
        }
        const readsBeforeWrite = directory.mock.calls.length;
        await act(() => {
          completed = true;
          reply.resolve(directoryResponse(null));
          return reply.promise;
        });
        const notice = /1 role change confirmed.*apply stopped because current access/i;
        if (scenario === 'same operator') {
          expect(await screen.findByText(notice)).toHaveAttribute('role', 'alert');
          expect(await screen.findByText('ROLE_FIRST')).toBeVisible();
          expect(directory).toHaveBeenCalledTimes(readsBeforeWrite + 1);
          const reads = fetch.mock.calls.filter(([url]) => url.startsWith('/api/v1/users?'));
          expect(new Headers(reads.at(-1)?.[1]?.headers).get('Authorization')).toMatch(/^Bearer /);
        } else {
          expect(screen.queryByText(notice)).not.toBeInTheDocument();
          if (scenario !== 'new visit') expect(directory).toHaveBeenCalledTimes(readsBeforeWrite);
        }
        const writes = fetch.mock.calls.filter(([url]) => url.startsWith(`${apiDetail}/roles/`));
        expect(writes.map(([url, init]) => [url, init?.method])).toEqual([
          [`${apiDetail}/roles/${catalog[0]?.role_id}`, 'PUT']
        ]);
      } finally {
        clock.mockRestore();
        hidden.mockRestore();
      }
    }
  );

  it.each([401, 403])(
    'retires the old view and does not replay a %i read during recovery',
    async (status) => {
      const first = deferred<Response>();
      const recovered = deferred<Response>();
      let projection = 0;
      let operatorId = '';
      const records = vi.fn<() => Promise<Response>>(() =>
        Promise.resolve(directoryResponse(directoryPage([])))
      );
      records.mockReturnValueOnce(first.promise);
      const { apiDetail, count, target } = mount({
        list: status === 403,
        permissions: (operator) => {
          operatorId = operator;
          return ++projection === 1 ? allowed : recovered.promise;
        },
        ...(status === 401 ? { sessions: records } : { roles: records })
      });
      if (status === 403) {
        await userEvent.click(
          await screen.findByRole('button', { name: `Manage roles for ${target.email}` })
        );
        expect(screen.getByRole('dialog')).toBeVisible();
      } else {
        expect(await screen.findByRole('button', { name: 'Disable user' })).toBeVisible();
      }
      await waitFor(() => expect(records).toHaveBeenCalledOnce());
      await act(() => {
        first.resolve(directoryResponse(null, status));
        return first.promise;
      });
      expect(screen.queryByText(target.email)).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: 'Disable user' })).not.toBeInTheDocument();
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: /manage roles/i })).not.toBeInTheDocument();
      await waitFor(() => expect(projection).toBe(2));
      await act(() => {
        recovered.resolve(
          directoryResponse({
            user_id: operatorId,
            email: 'operator@example.test',
            roles: ['ROLE_USER'],
            permissions: status === 401 ? allowed : []
          })
        );
        return recovered.promise;
      });
      if (status === 403) {
        expect(await screen.findByText('Access forbidden')).toBeVisible();
        expect(count((url) => url === apiDetail)).toBe(1);
        expect(records).toHaveBeenCalledOnce();
      } else {
        expect(await screen.findByRole('button', { name: 'Disable user' })).toBeVisible();
        const reload = await screen.findByRole('button', { name: 'Reload admin sessions' });
        expect(records).toHaveBeenCalledOnce();
        expect(count((url) => url === apiDetail)).toBe(2);
        await userEvent.click(reload);
        expect(await screen.findByText('No active sessions for this user.')).toBeVisible();
        expect(records).toHaveBeenCalledTimes(2);
      }
      expect(count((url) => url.endsWith('/auth/refresh'))).toBe(status === 401 ? 2 : 1);
    }
  );
});
