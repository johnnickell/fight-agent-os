import { useState } from 'react';

import { apiFailure } from '@fight/react/account';
import { AuthorityCache, UserAdministrationService, UserDetail } from '@fight/react/account';
import { deferred } from '@fixtures/apiFixtures';
import { principal } from '@fixtures/authorityFixtures';
import { sessionPage, sessionsResponse } from '@fixtures/sessionFixtures';
import {
  directoryDependencies,
  directoryResponse,
  directoryUser
} from '@fixtures/userDirectoryFixtures';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

const caches: AuthorityCache[] = [];
const waitingForChange = /^Waiting for the server(?: to finish the change)?\.$/;
afterEach(() => {
  for (const cache of caches.splice(0)) cache.dispose();
});

async function mount(
  fetch?: (url: string, init: RequestInit) => Promise<Response>,
  permissions = ['READ_USERS']
) {
  const user = directoryUser({
    email: '"a@b"@example.test',
    roles: [{ name: 'ROLE_CUSTOM', managed: false }]
  });
  const d = directoryDependencies(
    fetch ?? (() => Promise.resolve(directoryResponse(user))),
    permissions
  );
  caches.push(d.cache);
  await d.cache.load();
  const back = vi.fn();
  const rendered = render(
    <UserDetail userId={user.user_id} cache={d.cache} service={d.service} onBack={back} />
  );
  return { ...d, ...rendered, user, back };
}

describe('UserDetail', () => {
  it.each([
    'assign',
    'remove',
    'denied',
    'unconfirmed',
    'reload failed',
    'refresh during write',
    'refresh before denial',
    'refresh before unconfirmed response',
    'reply during refresh'
  ] as const)(
    'reconciles a single role operation (%s) without optimistic changes or replay',
    async (scenario) => {
      const role = { name: 'ROLE_CUSTOM', managed: false };
      const entry = { ...role, role_id: crypto.randomUUID(), revision: `${crypto.randomUUID()}:1` };
      const removing = scenario === 'remove';
      const user = directoryUser({ state: 'active', roles: removing ? [role] : [] });
      const detail = `/api/v1/users/${user.user_id}`;
      const write = deferred<Response>();
      const reread = deferred<Response>();
      let reads = 0;
      const fetch = vi.fn((url: string, init: RequestInit) => {
        if (init.method === 'PUT' || init.method === 'DELETE') return write.promise;
        if (url === detail)
          return ++reads === 1 ? Promise.resolve(directoryResponse(user)) : reread.promise;
        const page = url.includes('page=2&') ? 2 : 1;
        return Promise.resolve(
          directoryResponse({
            page,
            per_page: 25,
            total_pages: 2,
            total_records: 26,
            records: removing && page === 1 ? [] : [entry]
          })
        );
      });
      const { api, service } = directoryDependencies(fetch);
      const verified = {
        status: 'principal',
        principal: { ...principal, permissions: ['READ_USERS', 'READ_ROLES', 'MANAGE_USER_ROLES'] }
      } as const;
      const checking = deferred<typeof verified>();
      const cache = new AuthorityCache(
        vi
          .fn()
          .mockResolvedValue(verified)
          .mockResolvedValueOnce(verified)
          .mockReturnValueOnce(checking.promise)
      );
      caches.push(cache);
      await cache.load();
      const administration = new UserAdministrationService(api, cache, () => {
        service.invalidate();
        void cache.signal('authority-changed');
      });
      function Detail() {
        const [notice, setNotice] = useState<{ error: boolean; message: string }>();
        return (
          <UserDetail
            userId={user.user_id}
            cache={cache}
            service={service}
            onBack={() => {}}
            administration={administration}
            notice={notice}
            onOutcome={setNotice}
          />
        );
      }
      render(<Detail />);
      const assigned = await screen.findByRole('region', { name: 'Assigned roles' });
      const operator = userEvent.setup();
      const label = removing ? 'Remove ROLE_CUSTOM' : 'Assign ROLE_CUSTOM';
      const action = await screen.findByRole('button', { name: label });
      expect(
        removing ? assigned : screen.getByRole('region', { name: 'Available roles' })
      ).toContainElement(action);
      const mutation = removing ? 'DELETE' : 'PUT';
      const writes = () => fetch.mock.calls.filter(([, init]) => init.method === mutation);
      action.focus();
      await operator.keyboard('{Enter}{Enter}');
      expect(writes()).toHaveLength(0);
      expect(action).toHaveFocus();
      await operator.keyboard('{Enter}');
      await waitFor(() =>
        expect(screen.getByRole('button', { name: 'Confirm change' })).toBeEnabled()
      );
      await operator.keyboard('{Tab}{Enter}');
      expect(writes()).toHaveLength(1);
      expect(writes()[0]?.[0]).toBe(`${detail}/roles/${entry.role_id}`);
      expect(screen.getAllByText(/^Waiting for the server.*\.$/)).toEqual([
        within(screen.getByRole('dialog')).getByRole('status')
      ]);
      expect(within(assigned).queryByText('ROLE_CUSTOM (Custom)') !== null).toBe(removing);
      expect(reads).toBe(1);
      if (scenario.includes('refresh')) {
        await act(async () => {
          cache.resume();
          if (scenario !== 'reply during refresh') {
            checking.resolve(verified);
            await cache.load();
          }
        });
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        const waiting = screen.getByText(waitingForChange);
        expect(waiting).toHaveAttribute('role', 'status');
        expect(screen.getAllByText(/^Waiting for the server.*\.$/)).toEqual([waiting]);
        expect(reads).toBe(1);
      } else checking.resolve(verified);
      const denied = scenario.includes('denial') || scenario === 'denied';
      const status = denied ? 403 : scenario.includes('unconfirmed') ? 500 : 200;
      await act(async () => {
        write.resolve(directoryResponse(null, status));
        await write.promise;
      });
      expect(
        await screen.findByText(
          denied
            ? 'The server denied the change: assign ROLE_CUSTOM.'
            : status === 500
              ? /The result is unconfirmed: assign ROLE_CUSTOM/
              : scenario === 'reply during refresh'
                ? /The role change result is unconfirmed. Check current assignments/
                : `${removing ? 'Removed' : 'Assigned'} ROLE_CUSTOM.`
        )
      ).toBeVisible();
      expect(reads).toBe(2);
      expect(screen.queryByText(waitingForChange)).not.toBeInTheDocument();
      await act(async () => {
        reread.resolve(
          scenario === 'reload failed'
            ? directoryResponse(null, 500)
            : directoryResponse({ ...user, roles: removing || denied ? [] : [role] })
        );
        await reread.promise;
      });
      if (scenario === 'reload failed') {
        expect(await screen.findByText('User detail unavailable')).toBeVisible();
        expect(screen.getByText('Assigned ROLE_CUSTOM.')).toBeVisible();
      } else {
        const refreshed = await screen.findByRole('region', { name: 'Assigned roles' });
        expect(within(refreshed).queryByText('ROLE_CUSTOM (Custom)') !== null).toBe(
          !removing && !denied
        );
      }
      expect(screen.getByRole('heading', { name: 'User detail' })).toHaveFocus();
      expect(writes()).toHaveLength(1);
    }
  );

  it('announces a pending disable once, without calling it a role change', async () => {
    const user = directoryUser({ state: 'active' });
    const role = { name: 'ROLE_CUSTOM', managed: false };
    const entry = { ...role, role_id: crypto.randomUUID(), revision: `${crypto.randomUUID()}:1` };
    const detail = `/api/v1/users/${user.user_id}`;
    const write = deferred<Response>();
    let current = user;
    const fetch = vi.fn((url: string, init: RequestInit) => {
      if (init.method === 'POST') return write.promise;
      if (url === detail) return Promise.resolve(directoryResponse(current));
      return Promise.resolve(
        directoryResponse({
          page: 1,
          per_page: 25,
          total_pages: 1,
          total_records: 1,
          records: [entry]
        })
      );
    });
    const { api, cache, service } = directoryDependencies(fetch, [
      'READ_USERS',
      'READ_ROLES',
      'MANAGE_USER_ROLES',
      'DISABLE_USERS'
    ]);
    caches.push(cache);
    await cache.load();
    const administration = new UserAdministrationService(api, cache, () => {
      service.invalidate();
      void cache.signal('authority-changed');
    });
    render(
      <UserDetail
        userId={user.user_id}
        service={service}
        cache={cache}
        onBack={vi.fn()}
        administration={administration}
        onOutcome={vi.fn()}
      />
    );
    const operator = userEvent.setup();
    await screen.findByRole('button', { name: 'Assign ROLE_CUSTOM' });
    await operator.click(screen.getByRole('button', { name: 'Disable user' }));
    await operator.click(screen.getByRole('button', { name: 'Confirm change' }));
    const pendingStatuses = () => screen.getAllByText(/^Waiting for the server.*\.$/);
    expect(pendingStatuses()).toEqual([within(screen.getByRole('dialog')).getByRole('status')]);

    await act(async () => {
      cache.resume();
      await cache.load();
    });
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    const waiting = screen.getByText(waitingForChange);
    expect(waiting).toHaveAttribute('role', 'status');
    expect(pendingStatuses()).toEqual([waiting]);
    expect(screen.getByRole('button', { name: 'Assign ROLE_CUSTOM' })).toBeDisabled();

    current = { ...user, state: 'disabled' };
    await act(async () => {
      write.resolve(directoryResponse(null));
      await write.promise;
    });
    expect(await screen.findByText('disabled', { exact: true })).toBeVisible();
    expect(screen.queryByText(waitingForChange)).not.toBeInTheDocument();
    expect(
      fetch.mock.calls.filter(([, init]) => init.method === 'POST').map(([url]) => url)
    ).toEqual([`${detail}/disable`]);
    expect(fetch.mock.calls.filter(([url]) => url === detail)).toHaveLength(2);
  });

  it('retains verified detail through an unchanged access check without reading it again', async () => {
    const user = directoryUser();
    const fetch = vi.fn((url: string) =>
      Promise.resolve(
        url.includes('/sessions?') ? sessionsResponse(sessionPage([])) : directoryResponse(user)
      )
    );
    const { api, service } = directoryDependencies(fetch);
    const verified = {
      status: 'principal',
      principal: { ...principal, permissions: ['READ_USERS', 'READ_SESSIONS'] }
    } as const;
    const check = deferred<typeof verified>();
    const load = vi
      .fn()
      .mockResolvedValueOnce(verified)
      .mockReturnValueOnce(check.promise)
      .mockResolvedValueOnce({ status: 'principal', principal: { ...principal, permissions: [] } });
    const cache = new AuthorityCache(load);
    caches.push(cache);
    await cache.load();
    render(
      <UserDetail
        userId={user.user_id}
        service={service}
        cache={cache}
        onBack={vi.fn()}
        administration={new UserAdministrationService(api, cache, vi.fn())}
        onOutcome={vi.fn()}
      />
    );
    expect(await screen.findByText(user.email)).toBeVisible();
    expect(await screen.findByText('No active sessions for this user.')).toBeVisible();

    act(() => cache.resume());
    expect(screen.getByText(user.email)).toBeVisible();
    const reload = screen.getByRole('button', { name: 'Reload user detail' });
    expect(reload).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Reload admin sessions' })).toBeDisabled();
    await userEvent.click(reload);
    expect(fetch).toHaveBeenCalledTimes(2);

    await act(() => {
      check.resolve(verified);
      return check.promise;
    });
    expect(screen.getByText(user.email)).toBeVisible();
    expect(reload).toBeEnabled();
    expect(screen.getByRole('button', { name: 'Reload admin sessions' })).toBeEnabled();
    expect(fetch).toHaveBeenCalledTimes(2);

    act(() => cache.resume());
    await act(() => cache.load());
    expect(screen.getByText('User detail cleared')).toBeVisible();
    expect(screen.queryByText(user.email)).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Admin sessions' })).not.toBeInTheDocument();
    expect(fetch).toHaveBeenCalledTimes(2);
  });

  it.each([false, true])(
    'retires correction-invalidated detail (already ready: %s) until deliberate reload',
    async (ready) => {
      const user = directoryUser();
      let finish: ((response: Response) => void) | undefined;
      let reads = 0;
      const fetch = vi.fn(() => {
        ++reads;
        if (!ready && reads === 1)
          return new Promise<Response>((resolve) => {
            finish = resolve;
          });
        return Promise.resolve(
          directoryResponse({ ...user, email: reads === 1 ? user.email : 'current@example.test' })
        );
      });
      const d = directoryDependencies(fetch);
      caches.push(d.cache);
      await d.cache.load();
      render(
        <UserDetail userId={user.user_id} service={d.service} cache={d.cache} onBack={vi.fn()} />
      );
      if (ready) await screen.findByText(user.email);
      act(() => {
        d.service.invalidate();
      });
      expect(screen.getByText('User detail cleared')).toBeVisible();
      expect(screen.queryByText(user.email)).not.toBeInTheDocument();
      expect(fetch).toHaveBeenCalledTimes(1);
      await userEvent.click(screen.getByRole('button', { name: 'Retry user detail' }));
      expect(await screen.findByText('current@example.test')).toBeVisible();
      await act(async () => {
        finish?.(directoryResponse(user));
        await Promise.resolve();
      });
      expect(screen.queryByText(user.email)).not.toBeInTheDocument();
      expect(fetch).toHaveBeenCalledTimes(2);
    }
  );
  it('shows exact safe read-only state, supports keyboard return and focuses its heading', async () => {
    const d = await mount();
    expect(await screen.findByText('"a@b"@example.test')).toBeVisible();
    expect(screen.getByText(d.user.user_id)).toBeVisible();
    expect(screen.getByText('ROLE_CUSTOM (Custom)')).toBeVisible();
    expect(screen.getByText('pending activation')).toBeVisible();
    expect(screen.getByRole('heading', { name: 'User detail' })).toHaveFocus();
    expect(document.querySelectorAll('time')).toHaveLength(2);
    const back = screen.getByRole('button', { name: 'Back to user list' });
    back.focus();
    await userEvent.keyboard('{Enter}');
    expect(d.back).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
  });

  it('does not dispatch with role-name-only or self-service permissions', async () => {
    const fetch = vi.fn();
    await mount(fetch, ['READ_OWN_SESSIONS', 'DELETE_OWN_SESSIONS']);
    expect(fetch).not.toHaveBeenCalled();
    expect(screen.getByText('User detail cleared')).toBeVisible();
    expect(screen.getByRole('button', { name: 'Back to user list' })).toBeDisabled();
  });

  it('clears late detail on authority retirement and never persists target data', async () => {
    let finish: ((response: Response) => void) | undefined;
    const fetch = vi.fn(
      () =>
        new Promise<Response>((resolve) => {
          finish = resolve;
        })
    );
    const d = await mount(fetch);
    expect(screen.getByText('Loading user detail')).toBeVisible();
    await act(() => d.cache.signal('logout'));
    await act(async () => {
      finish?.(directoryResponse(d.user));
      await Promise.resolve();
    });
    expect(screen.getByText('User detail cleared')).toBeVisible();
    expect(screen.queryByText(d.user.user_id)).not.toBeInTheDocument();
    expect(screen.queryByText(d.user.email)).not.toBeInTheDocument();
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  it.each([
    ['authorization', 'Access forbidden'],
    ['not-found', 'User not found'],
    ['system', 'User detail unavailable']
  ] as const)(
    'shows safe %s and requires explicit recovery without retaining detail',
    async (kind, title) => {
      const d = directoryDependencies();
      caches.push(d.cache);
      await d.cache.load();
      const detail = vi.fn(() => Promise.resolve(apiFailure(kind)));
      const retry = vi.fn();
      render(
        <UserDetail
          userId={crypto.randomUUID()}
          cache={d.cache}
          service={{ detail, retry }}
          onBack={vi.fn()}
        />
      );
      expect(await screen.findByText(title)).toBeVisible();
      expect(detail).toHaveBeenCalledTimes(1);
      await userEvent.click(screen.getByRole('button', { name: 'Retry user detail' }));
      expect(retry).toHaveBeenCalledTimes(1);
      expect(detail).toHaveBeenCalledTimes(2);
      expect(screen.getByRole('heading', { name: 'User detail' })).toHaveFocus();
    }
  );

  it('aborts a pending detail on unmount', async () => {
    let signal: AbortSignal | null | undefined;
    const d = await mount((_url, init) => {
      signal = init.signal;
      return new Promise<Response>(() => {});
    });
    expect(signal?.aborted).toBe(false);
    d.unmount();
    expect(signal?.aborted).toBe(true);
  });
});
