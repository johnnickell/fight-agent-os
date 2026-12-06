import { apiFailure } from '@fight-systems/react-foundation/account';
import { AuthorityCache } from '@fight-systems/react-foundation/account';
import { UsersPage } from '@fight-systems/react-foundation/account';
import {
  directoryDependencies,
  directoryPage,
  directoryPermissions,
  directoryResponse,
  directoryUser
} from '@fixtures/userDirectoryFixtures';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { matchApplicationRoute } from '@/routes/applicationRoutes';

const caches: AuthorityCache[] = [];
beforeEach(() => window.history.replaceState(null, '', '/admin/users'));
afterEach(() => {
  for (const cache of caches.splice(0)) cache.dispose();
});
async function mount(
  fetch?: (url: string, init: RequestInit) => Promise<Response>,
  permissions = directoryPermissions
) {
  const d = directoryDependencies(fetch, permissions);
  caches.push(d.cache);
  await d.cache.load();
  const rendered = render(<UsersPage {...d} />);
  return { ...d, ...rendered };
}

describe('UsersPage', () => {
  it('opens a freshly authorized detail from page two and returns by refetching that page without history data', async () => {
    const user = directoryUser({ email: 'page-two@example.test' });
    const fetch = vi.fn((url: string) =>
      Promise.resolve(
        directoryResponse(
          url === `/api/v1/users/${user.user_id}`
            ? { ...user, state: 'disabled' }
            : url.includes('page=2&')
              ? directoryPage([user], { page: 2, total_records: 26, total_pages: 2 })
              : directoryPage(
                  Array.from({ length: 25 }, (_, i) =>
                    directoryUser({ email: `person${i}@example.test` })
                  ),
                  { total_records: 26, total_pages: 2 }
                )
        )
      )
    );
    await mount(fetch, ['READ_USERS']);
    await screen.findByText('person0@example.test');
    await userEvent.click(screen.getByRole('button', { name: 'Next page' }));
    await screen.findByText(user.email);
    const before = window.location.href;
    await userEvent.click(screen.getByRole('button', { name: `View details for ${user.email}` }));
    expect(await screen.findByText('disabled')).toBeVisible();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'User detail' })).toHaveFocus();
    expect(window.location.href).toBe(before);
    await userEvent.click(screen.getByRole('button', { name: 'Back to user list' }));
    expect(await screen.findByText(user.email)).toBeVisible();
    expect(screen.getByRole('status')).toHaveTextContent('Page 2 of 2');
    await userEvent.click(screen.getByRole('button', { name: 'Previous page' }));
    await screen.findByText('person0@example.test');
    expect(fetch.mock.calls.map(([url]) => url)).toEqual([
      '/api/v1/users?page=1&per_page=25&sort=Created&order=asc',
      '/api/v1/users?page=2&per_page=25&sort=Created&order=asc',
      `/api/v1/users/${user.user_id}`,
      '/api/v1/users?page=2&per_page=25&sort=Created&order=asc',
      '/api/v1/users?page=1&per_page=25&sort=Created&order=asc'
    ]);
  });

  it('normalizes a deep link without forwarding search, then restores sort and page through history', async () => {
    window.history.replaceState(
      null,
      '',
      '/admin/users?page=2&per_page=10&sort=ID&order=desc&search=unused&host=kept'
    );
    const descending = 'id-desc-2@example.test';
    const ascending = 'created-asc-1@example.test';
    const fetch = vi.fn((url: string) => {
      const params = new URL(url, window.location.origin).searchParams;
      const page = Number(params.get('page'));
      const marker = `${params.get('sort')}-${params.get('order')}-${page}`;
      return Promise.resolve(
        directoryResponse(
          directoryPage([directoryUser({ email: `${marker.toLowerCase()}@example.test` })], {
            page,
            per_page: 10,
            total_records: 15,
            total_pages: 2
          })
        )
      );
    });
    await mount(fetch);
    expect(await screen.findByText(descending)).toBeVisible();
    expect(screen.getByRole('alert')).toHaveTextContent('invalid or unsupported');
    expect(window.location.search).toContain('host=kept');
    expect(window.location.search).not.toContain('search');
    expect(fetch.mock.calls[0]?.[0]).not.toMatch(/search|host/);
    await userEvent.click(screen.getByRole('button', { name: 'Created (UTC)' }));
    expect(await screen.findByText(ascending)).toBeVisible();
    window.history.back();
    expect(await screen.findByText(descending)).toBeVisible();
    expect(screen.getByRole('columnheader', { name: 'ID' })).toHaveAttribute(
      'aria-sort',
      'descending'
    );
    window.history.forward();
    expect(await screen.findByText(ascending)).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(4);
  });

  it('cancels superseded ordering requests and ignores their late results', async () => {
    const pending: {
      signal: AbortSignal | null | undefined;
      resolve: (response: Response) => void;
    }[] = [];
    const fetch = vi.fn(
      (_url: string, init: RequestInit) =>
        new Promise<Response>((resolve) => {
          pending.push({ signal: init.signal, resolve });
        })
    );
    await mount(fetch);
    const sort = screen.getByRole('button', { name: 'ID' });
    await userEvent.click(sort);
    await userEvent.click(sort);
    expect(fetch).toHaveBeenCalledTimes(3);
    expect(pending.map((read) => read.signal?.aborted)).toEqual([true, true, false]);
    await act(async () => {
      pending[2]?.resolve(
        directoryResponse(directoryPage([directoryUser({ email: 'latest@example.test' })]))
      );
      await Promise.resolve();
    });
    expect(await screen.findByText('latest@example.test')).toBeVisible();
    await act(async () => {
      pending[0]?.resolve(
        directoryResponse(directoryPage([directoryUser({ email: 'stale@example.test' })]))
      );
      pending[1]?.resolve(new Response(null, { status: 403 }));
      await Promise.resolve();
    });
    expect(screen.queryByText('stale@example.test')).not.toBeInTheDocument();
    expect(screen.getByText('latest@example.test')).toBeVisible();
  });

  it('corrects a shrinking page once and reports continued shrinkage', async () => {
    window.history.replaceState(null, '', '/admin/users?page=5');
    const historyLength = window.history.length;
    const fetch = vi
      .fn()
      .mockResolvedValueOnce(
        directoryResponse(directoryPage([], { page: 5, total_records: 50, total_pages: 2 }))
      )
      .mockResolvedValueOnce(
        directoryResponse(directoryPage([], { page: 2, total_records: 0, total_pages: 1 }))
      );
    await mount(fetch);
    expect(await screen.findByText('The user directory changed again')).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(2);
    expect(window.history.length).toBe(historyLength);
    expect(new URLSearchParams(window.location.search).get('page')).toBe('2');
  });

  it('offers safe recovery if the directory service unexpectedly rejects', async () => {
    const row = directoryUser({ email: 'recovered@example.test' });
    const data = directoryDependencies(() =>
      Promise.resolve(directoryResponse(directoryPage([row])))
    );
    caches.push(data.cache);
    await data.cache.load();
    vi.spyOn(data.service, 'load').mockRejectedValueOnce(new Error('synthetic private diagnostic'));
    render(<UsersPage {...data} />);
    expect(await screen.findByText('Reload users to try again.')).toBeVisible();
    expect(screen.queryByText(/synthetic private diagnostic/)).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Retry user list' }));
    expect(await screen.findByText(row.email)).toBeVisible();
  });

  it('replaces stale rows after the directory service signals invalidation', async () => {
    const before = directoryUser({ email: 'before@example.test' });
    const after = directoryUser({ email: 'after@example.test' });
    const fetch = vi
      .fn()
      .mockResolvedValueOnce(directoryResponse(directoryPage([before])))
      .mockResolvedValueOnce(directoryResponse(directoryPage([after])));
    const { service } = await mount(fetch, ['READ_USERS']);
    expect(await screen.findByText(before.email)).toBeVisible();
    act(() => service.invalidate());
    expect(screen.queryByText(before.email)).not.toBeInTheDocument();
    expect(await screen.findByText(after.email)).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(2);
  });

  it('clears a selected detail on logout without replaying a directory read', async () => {
    const user = directoryUser({ email: 'private-selected@example.test' });
    const fetch = vi.fn((url: string) =>
      Promise.resolve(directoryResponse(url.includes('?') ? directoryPage([user]) : user))
    );
    const d = await mount(fetch, ['READ_USERS']);
    await userEvent.click(
      await screen.findByRole('button', { name: `View details for ${user.email}` })
    );
    await screen.findByRole('heading', { name: 'User detail' });
    await act(() => d.cache.signal('logout'));
    expect(screen.queryByText(user.email)).not.toBeInTheDocument();
    expect(screen.queryByText(user.user_id)).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'User detail' })).not.toBeInTheDocument();
    expect(fetch).toHaveBeenCalledTimes(2);
  });
  it.each(Array.from({ length: 16 }, (_, mask) => mask))(
    'uses independent exact permission controls for subset %i, never role names',
    async (mask) => {
      const permissions = directoryPermissions.filter((_, index) => Boolean(mask & (1 << index)));
      const fetch = vi.fn(() => Promise.resolve(directoryResponse(directoryPage())));
      await mount(fetch, permissions);
      if (mask & 1) await screen.findByRole('link', { name: /Invitation status for/ });
      else expect(fetch).not.toHaveBeenCalled();
      const ordinary = screen.queryByRole('link', { name: 'Invite User' });
      const elevated = screen.queryByRole('link', { name: 'Invite Super Admin' });
      const status = screen.queryByRole('link', { name: /Invitation status for/ });
      expect(Boolean(ordinary)).toBe(Boolean(mask & 2));
      expect(Boolean(elevated)).toBe(Boolean(mask & 2 && mask & 8));
      expect(Boolean(status)).toBe(Boolean(mask & 1));
      for (const link of screen.queryAllByRole('link')) {
        const path = link.getAttribute('href') ?? '';
        expect(matchApplicationRoute(path)).toBeDefined();
        expect(link).not.toHaveAttribute('hidden');
        expect(link).not.toHaveAttribute('tabindex', '-1');
      }
    }
  );

  it('renders a single semantic table with lifecycle, managed/custom/empty roles and escaped long Unicode email', async () => {
    const email = `${'équipe'.repeat(20)}@example.test`;
    await mount(() =>
      Promise.resolve(
        directoryResponse(
          directoryPage([
            directoryUser({
              email,
              roles: [
                { name: 'ROLE_CUSTOM', managed: false },
                { name: 'ROLE_USER', managed: true }
              ]
            }),
            directoryUser({ email: 'active@example.test', state: 'active', roles: [] }),
            directoryUser({ email: 'disabled@example.test', state: 'disabled' }),
            directoryUser({ email: 'deleted@example.test', state: 'deleted' })
          ])
        )
      )
    );
    await screen.findByRole('rowheader', { name: email });
    const table = screen.getByRole('table', { name: 'Installation users — current page' });
    expect(within(table).getAllByRole('row')).toHaveLength(5);
    expect(within(table).getAllByRole('columnheader')).toHaveLength(7);
    expect(within(table).getByRole('rowheader', { name: email })).toBeVisible();
    expect(screen.getByText('No roles assigned')).toBeVisible();
    expect(screen.getByText('(Custom)')).toBeVisible();
    expect(screen.getByText('Pending activation')).toBeVisible();
    expect(screen.getByText('Disabled')).toBeVisible();
    expect(screen.getByText('Deleted')).toBeVisible();
    expect(document.querySelectorAll('time')).toHaveLength(8);
    expect(screen.getByRole('status')).toHaveTextContent('4 results');
    expect(screen.queryByRole('searchbox')).not.toBeInTheDocument();
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
  });

  it('R59-01 lets an ordinary reader view another identity with quoted canonical email', async () => {
    const emails = ['ordinary@example.test', '"a@b"@example.test'] as const;
    const fetch = vi.fn(() =>
      Promise.resolve(
        directoryResponse(directoryPage(emails.map((email) => directoryUser({ email }))))
      )
    );
    await mount(fetch, ['READ_USERS']);
    await screen.findByRole('rowheader', { name: emails[0] });
    const table = screen.getByRole('table', { name: 'Installation users — current page' });
    expect(within(table).getAllByRole('row')).toHaveLength(3);
    for (const email of emails)
      expect(within(table).getByRole('rowheader', { name: email })).toBeVisible();
    expect(screen.getByRole('status')).toHaveTextContent('2 results');
    expect(screen.queryByText('Users unavailable')).not.toBeInTheDocument();
    expect(screen.getAllByRole('link', { name: /Invitation status for/ })).toHaveLength(2);
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  it('escapes all presentation values without creating markup or private diagnostics', async () => {
    await mount(() =>
      Promise.resolve(
        directoryResponse(directoryPage([directoryUser({ email: '<script>@example.test' })]))
      )
    );
    expect(await screen.findByRole('rowheader', { name: '<script>@example.test' })).toBeVisible();
    expect(document.querySelector('script, svg:not(.presentation-icon), iframe')).toBeNull();
    expect(
      screen.getByRole('link', {
        name: 'Invitation status for <script>@example.test'
      })
    ).toHaveAttribute('href', expect.stringMatching(/^\/admin\/invitations\/[a-f0-9-]+$/));
  });

  it('rechecks link activation against expired dispatch authority before the next render', async () => {
    let now = 0;
    const cache = new AuthorityCache(
      () =>
        Promise.resolve({
          status: 'principal',
          principal: {
            userId: crypto.randomUUID(),
            email: 'reader@example.test',
            roles: ['ROLE_SUPER_ADMIN'],
            permissions: directoryPermissions
          }
        }),
      () => now
    );
    caches.push(cache);
    await cache.load();
    const fetch = vi
      .fn()
      .mockResolvedValueOnce(directoryResponse(directoryPage()))
      .mockImplementation(() => new Promise<Response>(() => {}));
    const { service, cache: unused } = directoryDependencies(fetch);
    unused.dispose();
    render(<UsersPage cache={cache} service={service} />);
    await screen.findByRole('rowheader');
    const link = screen.getByRole('link', { name: 'Invite User' });
    now = 60_000;
    const click = new MouseEvent('click', { bubbles: true, cancelable: true });
    await act(async () => {
      link.dispatchEvent(click);
      await Promise.resolve();
    });
    expect(click.defaultPrevented).toBe(true);
    expect(screen.queryByRole('rowheader')).not.toBeInTheDocument();
  });

  it('announces loading and empty and hands keyboard retry focus to the heading', async () => {
    let finish: ((response: Response) => void) | undefined;
    const fetch = vi.fn(
      () =>
        new Promise<Response>((resolve) => {
          finish = resolve;
        })
    );
    await mount(fetch);
    expect(screen.getByText('Loading results')).toBeVisible();
    await act(async () => {
      finish?.(directoryResponse(directoryPage([])));
      await Promise.resolve();
    });
    expect(await screen.findByText('No results')).toBeVisible();
    const reload = screen.getByRole('button', { name: 'Reload users' });
    reload.focus();
    await userEvent.keyboard('{Enter}');
    expect(fetch).toHaveBeenCalledTimes(2);
    await act(async () => {
      finish?.(directoryResponse(directoryPage([])));
      await Promise.resolve();
    });
    await waitFor(() => expect(screen.getByRole('heading', { name: 'Users' })).toHaveFocus());
  });

  it('pages on the server, clears old rows while pending and supports First page with focus', async () => {
    const fetch = vi.fn((url: string) =>
      Promise.resolve(
        directoryResponse(
          url.includes('page=2&')
            ? directoryPage([directoryUser({ email: 'last@example.test' })], {
                page: 2,
                total_pages: 2,
                total_records: 26
              })
            : directoryPage(
                Array.from({ length: 25 }, (_, i) =>
                  directoryUser({ email: `person${i}@example.test` })
                ),
                { total_pages: 2, total_records: 26 }
              )
        )
      )
    );
    await mount(fetch);
    await screen.findByText('person0@example.test');
    await userEvent.click(screen.getByRole('button', { name: 'Next page' }));
    expect(await screen.findByText('last@example.test')).toBeVisible();
    expect(screen.queryByText('person0@example.test')).not.toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Users' })).toHaveFocus();
    expect(screen.getByRole('button', { name: 'Next page' })).toBeDisabled();
    await userEvent.click(screen.getByRole('button', { name: 'First page' }));
    await screen.findByText('person0@example.test');
    expect(fetch).toHaveBeenCalledTimes(3);
  });

  it('retains no late private page after logout, and removes links even when an old handler is activated', async () => {
    let finish: ((response: Response) => void) | undefined;
    const d = await mount(
      () =>
        new Promise<Response>((resolve) => {
          finish = resolve;
        })
    );
    const link = screen.getByRole('link', { name: 'Invite User' });
    await act(() => d.cache.signal('logout'));
    await act(async () => {
      finish?.(
        directoryResponse(directoryPage([directoryUser({ email: 'late-private@example.test' })]))
      );
      await Promise.resolve();
    });
    expect(screen.getByText('User view cleared')).toBeVisible();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
    expect(screen.queryByRole('link')).not.toBeInTheDocument();
    expect(link.isConnected).toBe(false);
    expect(screen.queryByText('late-private@example.test')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Retry user list' })).toBeDisabled();
  });

  it('suppresses callbacks after unmount and exposes safe explicit error recovery without replay', async () => {
    const d = directoryDependencies();
    caches.push(d.cache);
    await d.cache.load();
    const load = vi.fn(() => Promise.resolve(apiFailure('authorization')));
    const retry = vi.fn();
    const view = render(
      <UsersPage
        cache={d.cache}
        service={{ load, retry, detail: d.service.detail.bind(d.service) }}
      />
    );
    expect(await screen.findByText('Access forbidden')).toBeVisible();
    expect(load).toHaveBeenCalledTimes(1);
    await userEvent.click(screen.getByRole('button', { name: 'Retry user list' }));
    expect(retry).toHaveBeenCalledTimes(1);
    expect(load).toHaveBeenCalledTimes(2);
    view.unmount();
    const pending = vi.fn(() => new Promise<ReturnType<typeof apiFailure>>(() => {}));
    const next = render(
      <UsersPage
        cache={d.cache}
        service={{ load: pending, retry, detail: d.service.detail.bind(d.service) }}
      />
    );
    next.unmount();
    expect(pending.mock.calls).toHaveLength(1);
  });
});
