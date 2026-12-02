import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { ShellApplication } from '@/ShellApplication';

import { deferred } from '../apiFixtures';
import { loginSuccess } from '../loginFixtures';
import { directoryPage, directoryResponse } from '../userDirectoryFixtures';

const pathname = '/admin/roles';
const configuration =
  '{"schema_version":2,"api_base_path":"/api/v1","app_debug":false,"swagger_available":false}';
const allowed = ['READ_ROLES', 'READ_PERMISSIONS', 'MANAGE_ROLE_PERMISSIONS'];
const role = {
  role_id: crypto.randomUUID(),
  name: 'ROLE_CUSTOM',
  managed: false,
  revision: `${crypto.randomUUID()}:1`
};
function permission(name: string) {
  return { permission_id: crypto.randomUUID(), name, managed: true, tier: 'ADMIN_SAFE' };
}
const first = permission('VIEW_DASHBOARD');
const second = permission('READ_PROJECTS');
const third = permission('REGISTER_PROJECTS');
const permissions = [first, second, third];
const membership = `/api/v1/roles/${role.role_id}/permissions`;
const writePath = (permission: typeof first) => `${membership}/${permission.permission_id}`;

function mount({ partial, holdWrite = false }: { partial: boolean; holdWrite?: boolean }) {
  const userId = crypto.randomUUID();
  const principal = (permissions: string[], actorId: string = userId) =>
    directoryResponse({ user_id: actorId, email: 'operator@example.test', roles: [], permissions });
  const refreshed = deferred<Response>();
  const pendingWrite = deferred<void>();
  const assigned = partial ? [] : [first];
  let reads = 0;
  const fetch = vi.fn(async (url: string, init: RequestInit) => {
    if (url.endsWith('/auth/csrf')) {
      const expiry = Math.floor(Date.now() / 1000) + 900;
      return directoryResponse({ proof: `${expiry}.${'c'.repeat(64)}`, expires_at: expiry });
    }
    if (url.endsWith('/auth/refresh')) return loginSuccess();
    if (url.endsWith('/me')) return ++reads === 1 ? principal(allowed) : refreshed.promise;
    if (init.method === 'PUT' && url === writePath(first)) {
      if (holdWrite) await pendingWrite.promise;
      assigned.push(first);
      return directoryResponse(null);
    }
    if (init.method === 'PUT' && url === writePath(second)) throw new TypeError('Connection lost');
    if (init.method === 'DELETE' && url === writePath(first)) {
      assigned.pop();
      return directoryResponse(null);
    }
    if (url === membership)
      return directoryResponse({
        role_id: role.role_id,
        revision: role.revision,
        permissions: assigned
      });
    if (url.startsWith('/api/v1/roles?'))
      return directoryResponse(directoryPage([], { records: [role], total_records: 1 }));
    if (url.startsWith('/api/v1/permissions?'))
      return directoryResponse(
        directoryPage([], { records: partial ? permissions : [], total_records: partial ? 3 : 0 })
      );
    return directoryResponse(null, 404);
  });
  vi.stubGlobal('fetch', fetch);
  window.history.replaceState(null, '', pathname);
  render(<ShellApplication configuration={configuration} pathname={pathname} />);
  return {
    principalReads: () => reads,
    membershipReads: () => fetch.mock.calls.filter(([url]) => url === membership).length,
    writes: () =>
      fetch.mock.calls
        .filter(([url]) => url.startsWith(`${membership}/`))
        .map(([url, init]) => [init.method, url, init.body]),
    finishWrite: () =>
      act(() => {
        pendingWrite.resolve();
        return pendingWrite.promise;
      }),
    finishRefresh: (access = allowed, actorId?: string) =>
      act(() => {
        refreshed.resolve(principal(access, actorId));
        return refreshed.promise;
      })
  };
}

async function apply(partial: boolean) {
  const user = userEvent.setup();
  await user.click(
    await screen.findByRole('button', { name: `Manage permissions for ${role.name}` })
  );
  for (const permission of partial ? [first, second, third] : [first]) {
    await user.click(await screen.findByRole('checkbox', { name: `Select ${permission.name}` }));
  }
  await user.click(
    screen.getByRole('button', {
      name: partial ? 'Stage selected additions' : 'Stage selected removals'
    })
  );
  await user.click(screen.getByRole('button', { name: 'Apply changes' }));
}

function restore(address: string) {
  act(() => {
    window.history.replaceState(null, '', address);
    window.dispatchEvent(new PopStateEvent('popstate'));
  });
}

const differentQuery = `${pathname}?page=1&per_page=25&sort=Created&order=desc`;

afterEach(() => {
  vi.unstubAllGlobals();
  window.history.replaceState(null, '', '/');
});

describe('production role permission Apply journey', () => {
  it.each(['partial grant', 'successful revoke'] as const)(
    'restores feedback and rereads assignments after the host clears access: %s',
    async (scenario) => {
      const partial = scenario === 'partial grant';
      const view = mount({ partial });
      await apply(partial);
      await waitFor(() => expect(view.principalReads()).toBe(2));
      // The actual session graph retires the projection; the host removes protected content.
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      expect(screen.queryByRole('heading', { name: 'Roles' })).not.toBeInTheDocument();
      expect(view.membershipReads()).toBe(1);
      await view.finishRefresh();
      const dialog = within(await screen.findByRole('dialog'));
      expect(
        dialog.getByText(
          partial
            ? /1 confirmed\. READ_PROJECTS:.*1 not attempted/
            : '1 permission change confirmed.'
        )
      ).toBeVisible();
      const assigned = within(dialog.getByRole('region', { name: 'Assigned permissions' }));
      if (partial) expect(await assigned.findByText(first.name)).toBeVisible();
      else expect(await assigned.findByText('No permissions are assigned.')).toBeVisible();
      expect(view.membershipReads()).toBe(2);
      expect(view.writes()).toEqual(
        (partial ? [first, second] : [first]).map((permission) => [
          partial ? 'PUT' : 'DELETE',
          writePath(permission),
          JSON.stringify({ confirm: true })
        ])
      );
      expect(dialog.getByRole('button', { name: 'Apply changes' })).toBeDisabled();
    }
  );

  it.each(['query', 'visit'])(
    'does not dispatch another write after losing the %s',
    async (kind) => {
      const view = mount({ partial: true, holdWrite: true });
      await apply(true);
      await waitFor(() => expect(view.writes()).toHaveLength(1));
      restore(kind === 'query' ? differentQuery : '/admin/permissions');
      await view.finishWrite();
      await waitFor(() => expect(view.principalReads()).toBe(2));
      await view.finishRefresh();
      if (kind === 'query') {
        expect(await screen.findByText('1 confirmed. 2 not attempted.')).toBeVisible();
        expect(window.location.search).toBe('?page=1&per_page=25&sort=Created&order=desc');
      } else {
        expect(await screen.findByRole('heading', { name: 'Permissions' })).toBeVisible();
        restore(pathname);
        await screen.findByRole('heading', { name: 'Roles' });
        expect(screen.queryByText(/confirmed/)).not.toBeInTheDocument();
      }
      expect(view.writes()).toEqual([['PUT', writePath(first), JSON.stringify({ confirm: true })]]);
      expect(view.membershipReads()).toBe(1);
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    }
  );

  it('does not reopen the old panel after a history round trip during access refresh', async () => {
    const view = mount({ partial: false });
    await apply(false);
    await waitFor(() => expect(view.principalReads()).toBe(2));
    const original = window.location.href;
    restore(differentQuery);
    restore(original);
    await view.finishRefresh();
    expect(await screen.findByText('1 permission change confirmed.')).toBeVisible();
    expect(view.membershipReads()).toBe(1);
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it.each([false, true])(
    'keeps only the current reinspection target when a peer refresh unmounts Apply (Back and Forward: %s)',
    async (restoreQuery) => {
      let receive: ((event: MessageEvent<unknown>) => void) | null = null;
      class TestChannel {
        set onmessage(handler: typeof receive) {
          receive = handler;
        }
        postMessage() {}
        close() {}
      }
      vi.stubGlobal('isSecureContext', true);
      vi.stubGlobal('BroadcastChannel', TestChannel);
      const view = mount({ partial: true, holdWrite: true });
      await apply(true);
      await waitFor(() => expect(view.writes()).toHaveLength(1));
      act(() => {
        receive?.(
          new MessageEvent('message', {
            data: {
              version: 1,
              sender: crypto.randomUUID().replaceAll('-', ''),
              sequence: 1,
              kind: 'authority-changed'
            }
          })
        );
      });
      await waitFor(() => expect(view.principalReads()).toBe(2));
      expect(screen.queryByRole('heading', { name: 'Roles' })).not.toBeInTheDocument();
      if (restoreQuery) {
        const original = window.location.href;
        restore(differentQuery);
        restore(original);
      }
      await view.finishWrite();
      await waitFor(() => expect(view.principalReads()).toBe(3));
      await view.finishRefresh();
      expect(await screen.findByText('1 confirmed. 2 not attempted.')).toBeVisible();
      expect(view.writes()).toEqual([['PUT', writePath(first), JSON.stringify({ confirm: true })]]);
      if (restoreQuery) {
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        expect(view.membershipReads()).toBe(1);
      } else {
        const panel = within(await screen.findByRole('dialog'));
        const assigned = within(panel.getByRole('region', { name: 'Assigned permissions' }));
        expect(await assigned.findByText(first.name)).toBeVisible();
        expect(view.membershipReads()).toBe(2);
      }
    }
  );

  it.each(['read access', 'authentication context'])(
    'discards the outcome after losing %s',
    async (kind) => {
      const view = mount({ partial: true });
      await apply(true);
      await waitFor(() => expect(view.principalReads()).toBe(2));
      if (kind === 'read access') await view.finishRefresh(['READ_ROLES']);
      else await view.finishRefresh(allowed, crypto.randomUUID());
      await screen.findByRole('rowheader', { name: role.name });
      expect(screen.queryByText(/1 confirmed/)).not.toBeInTheDocument();
      expect(view.membershipReads()).toBe(1);
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    }
  );
});
