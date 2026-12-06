import { apiFailure } from '@fight-systems/react-foundation/account';
import { AuthorityCache, OwnedSessionsPage } from '@fight-systems/react-foundation/account';
import { deferred } from '@fixtures/apiFixtures';
import { principal } from '@fixtures/authorityFixtures';
import {
  nearExpirySessionWire,
  sessionDependencies,
  sessionPage,
  sessionsResponse,
  sessionWire
} from '@fixtures/sessionFixtures';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

const caches: AuthorityCache[] = [];
afterEach(() => {
  for (const cache of caches.splice(0)) cache.dispose();
});
async function mount(
  fetch: (url: string, init: RequestInit) => Promise<Response> = () =>
    Promise.resolve(sessionsResponse(sessionPage()))
) {
  const d = sessionDependencies(fetch);
  caches.push(d.cache);
  await d.cache.load();
  render(<OwnedSessionsPage {...d} />);
  return d;
}

describe('OwnedSessionsPage', () => {
  it('retains the current page through unchanged verification and refreshes it explicitly', async () => {
    const verified = {
      status: 'principal',
      principal: {
        ...principal,
        permissions: ['READ_OWN_SESSIONS', 'DELETE_OWN_SESSIONS']
      }
    } as const;
    const check = deferred<typeof verified>();
    const verify = vi.fn().mockResolvedValueOnce(verified).mockReturnValueOnce(check.promise);
    const cache = new AuthorityCache(verify);
    caches.push(cache);
    await cache.load();
    const fetch = vi.fn((url: string) => {
      const page = url.includes('page=2&') ? 2 : 1;
      const records =
        page === 1
          ? Array.from({ length: 25 }, (_, index) => sessionWire({ current: index === 0 }))
          : [sessionWire({ current: false, browser_family: 'Safari' })];
      return Promise.resolve(
        sessionsResponse(sessionPage(records, { page, total_records: 26, total_pages: 2 }))
      );
    });
    const { service } = sessionDependencies(fetch);
    render(<OwnedSessionsPage cache={cache} service={service} />);
    await userEvent.click(await screen.findByRole('button', { name: 'Next page' }));
    expect(await screen.findByRole('heading', { name: 'Desktop · Safari' })).toBeVisible();

    act(() => cache.resume());
    expect(screen.getByRole('heading', { name: 'Desktop · Safari' })).toBeVisible();
    expect(screen.getByRole('status')).toHaveTextContent('Page 2 of 2');
    expect(screen.queryByRole('button', { name: 'Revoke session' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Previous page' })).toBeDisabled();
    const reload = screen.getByRole('button', { name: 'Reload sessions' });
    expect(reload).toBeDisabled();
    await userEvent.click(reload);
    expect(fetch).toHaveBeenCalledTimes(2);

    await act(() => {
      check.resolve(verified);
      return check.promise;
    });
    expect(screen.getByRole('status')).toHaveTextContent('Page 2 of 2');
    expect(fetch).toHaveBeenCalledTimes(2);
    fetch.mockResolvedValueOnce(
      sessionsResponse(
        sessionPage([sessionWire({ current: false, browser_family: 'Chrome' })], {
          page: 2,
          total_records: 26,
          total_pages: 2
        })
      )
    );
    await userEvent.click(reload);
    expect(await screen.findByRole('heading', { name: 'Desktop · Chrome' })).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(3);
    expect(fetch.mock.calls[2]?.[0]).toContain('page=2&');

    const nextSession = deferred<Response>();
    fetch.mockReturnValueOnce(nextSession.promise);
    verify.mockResolvedValueOnce({
      ...verified,
      principal: { ...verified.principal, userId: crypto.randomUUID() }
    });
    act(() => cache.resume());
    await act(() => cache.load());
    expect(screen.queryByRole('heading', { name: 'Desktop · Chrome' })).not.toBeInTheDocument();
    expect(screen.getByText('Loading sessions')).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(4);
    expect(fetch.mock.calls[3]?.[0]).toContain('page=1&');
    await act(() => {
      nextSession.resolve(sessionsResponse(sessionPage()));
      return nextSession.promise;
    });
    expect(await screen.findByRole('heading', { name: 'Desktop · Firefox' })).toBeVisible();
  });

  it.each([true, false])(
    'defers peer changes during verification until list access is confirmed (access %s)',
    async (keepAccess) => {
      const verified = {
        status: 'principal' as const,
        principal: { ...principal, permissions: ['READ_OWN_SESSIONS'] }
      };
      const check = deferred<typeof verified>();
      const cache = new AuthorityCache(
        vi.fn().mockResolvedValueOnce(verified).mockReturnValueOnce(check.promise)
      );
      caches.push(cache);
      await cache.load();
      const fetch = vi
        .fn()
        .mockResolvedValueOnce(sessionsResponse(sessionPage()))
        .mockResolvedValueOnce(sessionsResponse(sessionPage([])));
      const { service } = sessionDependencies(fetch);
      render(<OwnedSessionsPage cache={cache} service={service} />);
      const card = await screen.findByRole('heading', {
        name: 'Desktop · Firefox'
      });

      act(() => cache.resume());
      act(() => service.invalidate());
      act(() => service.invalidate());
      expect(card).toBeVisible();
      expect(fetch).toHaveBeenCalledTimes(1);
      await act(() => {
        check.resolve(
          keepAccess
            ? verified
            : {
                ...verified,
                principal: { ...verified.principal, permissions: [] }
              }
        );
        return check.promise;
      });
      expect(
        await screen.findByText(keepAccess ? 'No sessions on this page' : 'Session view cleared')
      ).toBeVisible();
      expect(card).not.toBeInTheDocument();
      expect(fetch).toHaveBeenCalledTimes(keepAccess ? 2 : 1);
    }
  );

  it('reads nothing when the current scope has been retired before the list mounts', async () => {
    const d = sessionDependencies(vi.fn());
    caches.push(d.cache);
    await d.cache.load();
    vi.spyOn(d.cache, 'captureScope').mockReturnValue({
      signal: AbortSignal.abort(),
      isCurrent: () => false
    });
    const load = vi.fn();
    render(<OwnedSessionsPage cache={d.cache} service={{ load }} />);
    expect(load).not.toHaveBeenCalled();
  });

  it('reads previous and first pages only when selected', async () => {
    const load = vi.fn((page: number) =>
      Promise.resolve({
        ok: true as const,
        correlationId: null,
        value: {
          page,
          perPage: 25,
          totalPages: 3,
          totalRecords: 75,
          records: []
        }
      })
    );
    const d = sessionDependencies(vi.fn());
    caches.push(d.cache);
    await d.cache.load();
    const user = userEvent.setup();
    render(<OwnedSessionsPage cache={d.cache} service={{ load }} />);
    await user.click(await screen.findByRole('button', { name: 'Next page' }));
    await user.click(await screen.findByRole('button', { name: 'Next page' }));
    await user.click(await screen.findByRole('button', { name: 'Previous page' }));
    await user.click(await screen.findByRole('button', { name: 'First page' }));
    expect(load.mock.calls.map(([page]) => page)).toEqual([1, 2, 3, 2, 1]);
    expect(await screen.findByRole('button', { name: 'Previous page' })).toBeDisabled();
  });
  it('R57-01 renders the complete list when a usable row has equal projected activity and deadlines', async () => {
    await mount(() =>
      Promise.resolve(sessionsResponse(sessionPage([nearExpirySessionWire(), sessionWire()])))
    );
    expect(await screen.findByRole('list', { name: 'Owned active sessions' })).toBeVisible();
    expect(screen.getAllByRole('listitem')).toHaveLength(2);
    expect(screen.getByRole('heading', { name: 'Unknown device · Unknown browser' })).toBeVisible();
    expect(screen.getByRole('status')).toHaveTextContent('2 active sessions');
    expect(screen.getAllByText('Current session — this request')).toHaveLength(1);
    expect(document.querySelectorAll('time[datetime="2026-10-25T12:00:00+00:00"]')).toHaveLength(3);
    expect(screen.queryByText('Sessions unavailable')).not.toBeInTheDocument();
  });

  it('keeps a denied read as an explicit failure without an authority-triggered remount/replay', async () => {
    const d = sessionDependencies(() => Promise.resolve(new Response('', { status: 403 })));
    caches.push(d.cache);
    await d.cache.load();
    const signal = vi.spyOn(d.cache, 'signal');
    const load = vi.fn(() => Promise.resolve(apiFailure('authorization')));
    render(<OwnedSessionsPage cache={d.cache} service={{ load }} />);
    expect(await screen.findByText('Access forbidden')).toBeVisible();
    expect(signal).not.toHaveBeenCalled();
    expect(load).toHaveBeenCalledTimes(1);
  });
  it('presents semantic current/ordinary/remembered cards and truthful UTC activity, never presence', async () => {
    const first = sessionWire({
      session_id: crypto.randomUUID(),
      created_at: '2026-10-25T09:00:00+00:00'
    });
    await mount(() =>
      Promise.resolve(
        sessionsResponse(
          sessionPage([
            first,
            sessionWire({
              current: false,
              remembered: true,
              browser_family: 'Unknown',
              device_class: 'unknown'
            })
          ])
        )
      )
    );
    expect(await screen.findByText('Current session — this request')).toBeVisible();
    expect(screen.getByText('Ordinary session')).toBeVisible();
    expect(screen.getByText('Remembered session')).toBeVisible();
    expect(screen.getByRole('heading', { name: 'Unknown device · Unknown browser' })).toBeVisible();
    expect(screen.getAllByText('Last refresh activity')).toHaveLength(2);
    expect(screen.getAllByText('Absolute deadline')).toHaveLength(2);
    expect(screen.getByRole('status')).toHaveTextContent('2 active sessions');
    expect(screen.getByText(/not page views or online presence/)).toBeVisible();
    expect(document.querySelectorAll('time')).toHaveLength(8);
    expect(screen.getByRole('button', { name: 'Previous page' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Next page' })).toBeDisabled();
  });

  it('announces loading, shows empty and permits explicit keyboard reload with a focus handoff', async () => {
    let finish: ((response: Response) => void) | undefined;
    const fetch = vi.fn<(url: string, init: RequestInit) => Promise<Response>>(
      () =>
        new Promise<Response>((resolve) => {
          finish = resolve;
        })
    );
    await mount(fetch);
    expect(screen.getByText('Loading sessions')).toBeVisible();
    await act(async () => {
      finish?.(sessionsResponse(sessionPage([])));
      await Promise.resolve();
    });
    expect(await screen.findByText('No sessions on this page')).toBeVisible();
    const reload = screen.getByRole('button', { name: 'Reload sessions' });
    reload.focus();
    await userEvent.keyboard('{Enter}');
    expect(fetch).toHaveBeenCalledTimes(2);
    await act(async () => {
      finish?.(sessionsResponse(sessionPage([])));
      await Promise.resolve();
    });
    await waitFor(() =>
      expect(screen.getByRole('heading', { name: 'Active Sessions' })).toHaveFocus()
    );
  });

  it('pages explicitly and fences late success when authority changes or the page unmounts', async () => {
    let late: ((response: Response) => void) | undefined;
    const fetch = vi.fn((url: string) =>
      url.includes('page=2&')
        ? new Promise<Response>((resolve) => {
            late = resolve;
          })
        : Promise.resolve(
            sessionsResponse(
              sessionPage(
                Array.from({ length: 25 }, (_, index) =>
                  sessionWire({
                    current: index === 0,
                    created_at: `2026-10-25T09:${String(index).padStart(2, '0')}:00+00:00`
                  })
                ),
                { total_records: 26, total_pages: 2 }
              )
            )
          )
    );
    const d = await mount(fetch);
    await screen.findByText('Current session — this request');
    await userEvent.click(screen.getByRole('button', { name: 'Next page' }));
    expect(screen.queryByText('Current session — this request')).not.toBeInTheDocument();
    await act(() => d.cache.signal('logout'));
    await act(async () => {
      late?.(
        sessionsResponse(
          sessionPage([sessionWire()], {
            page: 2,
            total_records: 26,
            total_pages: 2
          })
        )
      );
      await Promise.resolve();
    });
    expect(screen.getByText('Session view cleared')).toBeVisible();
    expect(screen.queryByRole('list')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Retry session list' })).toBeDisabled();
  });

  it('offers a safe explicit retry without exposing server prose or automatic replay', async () => {
    const d = sessionDependencies(() =>
      Promise.resolve(new Response('private-marker', { status: 500 }))
    );
    caches.push(d.cache);
    await d.cache.load();
    const load = vi.fn(() => Promise.resolve(apiFailure('network')));
    render(<OwnedSessionsPage cache={d.cache} service={{ load }} />);
    expect(await screen.findByText('Sessions unavailable')).toBeVisible();
    expect(screen.queryByText('private-marker')).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Retry session list' }));
    await screen.findByText('Sessions unavailable');
    expect(load).toHaveBeenCalledTimes(2);
  });
});
