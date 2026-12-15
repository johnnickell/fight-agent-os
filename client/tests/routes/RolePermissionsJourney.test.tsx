import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { ShellApplication } from '@/ShellApplication';

import { deferred, jsonResponse } from '../apiFixtures';
import { loginSuccess } from '../loginFixtures';
import { directoryPage, directoryResponse } from '../userDirectoryFixtures';

import type * as accountApi from '@fight-systems/react-foundation/account';
import type { ComponentProps } from 'react';

type RolePageProps = ComponentProps<typeof accountApi.RolesPage>;
const observeRoles = vi.fn<(props: RolePageProps) => void>();
vi.mock('@fight-systems/react-foundation/account', async (importOriginal) => {
  const shared = await importOriginal<typeof accountApi>();
  return {
    ...shared,
    RolesPage: (props: RolePageProps) => {
      observeRoles(props);
      return <shared.RolesPage {...props} />;
    }
  };
});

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
const otherRole = { ...role, role_id: crypto.randomUUID(), name: 'ROLE_OTHER' };
const displayedRevision = role.revision.replace(/:1$/, ':2');
const settledRevision = role.revision.replace(/:1$/, ':3');
const permissionIntent = (revision = displayedRevision) =>
  JSON.stringify({ confirm: true, expected_revision: revision });
const membershipFor = (target: typeof role) => `/api/v1/roles/${target.role_id}/permissions`;
const membership = membershipFor(role);
const otherMembership = membershipFor(otherRole);
const writePath = (permission: typeof first) => `${membership}/${permission.permission_id}`;
const otherWrite = `${otherMembership}/${first.permission_id}`;

async function mount({
  partial,
  holdWrite = false,
  peerRefresh = false,
  mixed = false,
  secondResponse = 'lost'
}: {
  partial: boolean;
  holdWrite?: boolean;
  peerRefresh?: boolean;
  mixed?: boolean;
  secondResponse?: 'lost' | 'conflict' | 'malformed';
}) {
  const userId = crypto.randomUUID();
  const principal = (permissions: string[], actorId: string = userId) =>
    directoryResponse({ user_id: actorId, email: 'operator@example.test', roles: [], permissions });
  const refreshed = deferred<Response>();
  const peerPrincipal = deferred<Response>();
  const pendingWrite = deferred<void>();
  const assigned = partial ? (mixed ? [third] : []) : [first];
  let reads = 0;
  const fetch = vi.fn(async (url: string, init: RequestInit) => {
    if (url.endsWith('/auth/csrf')) {
      const expiry = Math.floor(Date.now() / 1000) + 900;
      return directoryResponse({ proof: `${expiry}.${'c'.repeat(64)}`, expires_at: expiry });
    }
    if (url.endsWith('/auth/refresh')) return loginSuccess();
    if (url.endsWith('/me')) {
      ++reads;
      if (reads === 1) return principal(allowed);
      return peerRefresh && reads === 2 ? peerPrincipal.promise : refreshed.promise;
    }
    if (init.method === 'PUT' && url === writePath(first)) {
      if (holdWrite) await pendingWrite.promise;
      assigned.push(first);
      return directoryResponse({ revision: settledRevision });
    }
    if (init.method === 'PUT' && url === writePath(second)) {
      if (secondResponse === 'conflict')
        return jsonResponse({ status: 'fail', data: { message: 'State conflict.' } }, 409);
      if (secondResponse === 'malformed') return directoryResponse(null);
      throw new TypeError('Connection lost');
    }
    if (init.method === 'DELETE' && url === writePath(first)) {
      assigned.pop();
      return directoryResponse({ revision: settledRevision });
    }
    if (url === membership)
      return directoryResponse({
        role_id: role.role_id,
        revision: reads > 1 ? settledRevision : displayedRevision,
        permissions: assigned
      });
    if (peerRefresh && init.method === 'PUT' && url === otherWrite)
      return directoryResponse({ revision: otherRole.revision.replace(/:1$/, ':2') });
    if (peerRefresh && url === otherMembership)
      return directoryResponse({
        role_id: otherRole.role_id,
        revision: otherRole.revision,
        permissions: []
      });
    if (url.startsWith('/api/v1/roles?')) {
      const records = peerRefresh ? [role, otherRole] : [role];
      return directoryResponse(directoryPage([], { records, total_records: records.length }));
    }
    if (url.startsWith('/api/v1/permissions?'))
      return directoryResponse(
        directoryPage([], { records: partial ? permissions : [], total_records: partial ? 3 : 0 })
      );
    return directoryResponse(null, 404);
  });
  vi.stubGlobal('fetch', fetch);
  window.history.replaceState(null, '', pathname);
  await act(() =>
    Promise.resolve(render(<ShellApplication configuration={configuration} pathname={pathname} />))
  );
  // Flush the cold Roles route before an interaction starts polling for its controls.
  await act(() => vi.dynamicImportSettled());
  return {
    principalReads: () => reads,
    membershipReads: () => fetch.mock.calls.filter(([url]) => url === membership).length,
    writes: () =>
      fetch.mock.calls
        .filter(([url]) => url.startsWith(`${membership}/`) || url === otherWrite)
        .map(([url, init]) => [init.method, url, init.body]),
    finishWrite: () =>
      act(() => {
        pendingWrite.resolve();
        return pendingWrite.promise;
      }),
    finishPeerRefresh: () =>
      act(() => {
        peerPrincipal.resolve(principal(allowed));
        return peerPrincipal.promise;
      }),
    finishRefresh: (access = allowed, actorId?: string) =>
      act(() => {
        refreshed.resolve(principal(access, actorId));
        return refreshed.promise;
      })
  };
}

function peerAuthorityChange() {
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
  return () =>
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
}

async function stage(partial: boolean, target = role, choices = partial ? permissions : [first]) {
  const user = userEvent.setup();
  await user.click(
    await screen.findByRole('button', { name: `Manage permissions for ${target.name}` })
  );
  for (const permission of choices) {
    await user.click(await screen.findByRole('checkbox', { name: `Select ${permission.name}` }));
  }
  await user.click(
    screen.getByRole('button', {
      name: partial ? 'Stage selected additions' : 'Stage selected removals'
    })
  );
  return { user, button: screen.getByRole('button', { name: 'Apply changes' }) };
}

async function apply(partial: boolean) {
  const { user, button } = await stage(partial);
  await user.click(button);
}

function restore(address: string) {
  act(() => {
    window.history.replaceState(null, '', address);
    window.dispatchEvent(new PopStateEvent('popstate'));
  });
}

const differentQuery = `${pathname}?page=1&per_page=25&sort=Created&order=desc`;
const earlyStopNotice =
  'Confirmed: Add VIEW_DASHBOARD. Not sent: Add READ_PROJECTS, Add REGISTER_PROJECTS. Review current server state before trying again.';

afterEach(() => {
  observeRoles.mockClear();
  vi.unstubAllGlobals();
  window.history.replaceState(null, '', '/');
});

describe('production role permission Apply journey', () => {
  it.each(['lost', 'conflict', 'malformed', 'successful revoke'] as const)(
    'restores feedback and rereads assignments after the host clears access: %s',
    async (scenario) => {
      const partial = scenario !== 'successful revoke';
      const view = await mount(
        partial ? { partial, mixed: true, secondResponse: scenario } : { partial }
      );
      if (partial) {
        const { user, button } = await stage(true, role, [first, second]);
        await user.click(await screen.findByRole('checkbox', { name: `Select ${third.name}` }));
        await user.click(screen.getByRole('button', { name: 'Stage selected removals' }));
        await user.click(button);
      } else await apply(false);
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
            ? `Confirmed: Add VIEW_DASHBOARD. ${scenario === 'conflict' ? 'Rejected' : 'Could not confirm'}: Add READ_PROJECTS. Not sent: Remove REGISTER_PROJECTS.`
            : '1 permission change confirmed.',
          { exact: !partial }
        )
      ).toBeVisible();
      const assigned = within(dialog.getByRole('region', { name: 'Assigned permissions' }));
      if (partial) expect(await assigned.findByText(first.name)).toBeVisible();
      else expect(await assigned.findByText('No permissions are assigned.')).toBeVisible();
      expect(view.membershipReads()).toBe(2);
      expect(view.writes()).toEqual(
        (partial ? [first, second] : [first]).map((permission, index) => [
          partial ? 'PUT' : 'DELETE',
          writePath(permission),
          permissionIntent(index === 0 ? displayedRevision : settledRevision)
        ])
      );
      expect(dialog.getByRole('button', { name: 'Apply changes' })).toBeDisabled();
    }
  );

  it.each(['query', 'visit'])(
    'does not dispatch another write after losing the %s',
    async (kind) => {
      const view = await mount({ partial: true, holdWrite: true });
      await apply(true);
      await waitFor(() => expect(view.writes()).toHaveLength(1));
      restore(kind === 'query' ? differentQuery : '/admin/permissions');
      await view.finishWrite();
      await waitFor(() => expect(view.principalReads()).toBe(2));
      await view.finishRefresh();
      if (kind === 'query') {
        expect(await screen.findByText(earlyStopNotice)).toBeVisible();
        expect(window.location.search).toBe('?page=1&per_page=25&sort=Created&order=desc');
      } else {
        expect(await screen.findByRole('heading', { name: 'Permissions' })).toBeVisible();
        restore(pathname);
        await screen.findByRole('heading', { name: 'Roles' });
        expect(screen.queryByText(/Confirmed: Add VIEW_DASHBOARD/)).not.toBeInTheDocument();
      }
      expect(view.writes()).toEqual([['PUT', writePath(first), permissionIntent()]]);
      expect(view.membershipReads()).toBe(1);
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    }
  );

  it('does not reopen the old panel after a history round trip during access refresh', async () => {
    const view = await mount({ partial: false });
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
      const notify = peerAuthorityChange();
      const view = await mount({ partial: true, holdWrite: true });
      await apply(true);
      await waitFor(() => expect(view.writes()).toHaveLength(1));
      notify();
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
      expect(await screen.findByText(earlyStopNotice)).toBeVisible();
      expect(view.writes()).toEqual([['PUT', writePath(first), permissionIntent()]]);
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

  it.each(['same visit', 'new visit'])(
    'admits a second Apply only after reconciliation or retirement (%s)',
    async (visit) => {
      const notify = peerAuthorityChange();
      const view = await mount({ partial: true, holdWrite: true, peerRefresh: true });
      await apply(true);
      await waitFor(() => expect(view.writes()).toHaveLength(1));
      notify();
      await waitFor(() => expect(view.principalReads()).toBe(2));
      expect(screen.queryByRole('heading', { name: 'Roles' })).not.toBeInTheDocument();
      await view.finishPeerRefresh();
      await screen.findByRole('heading', { name: 'Roles' });

      if (visit === 'new visit') {
        restore('/admin/permissions');
        await screen.findByRole('heading', { name: 'Permissions' });
        restore(pathname);
      } else {
        const { user, button } = await stage(true, otherRole, [first]);
        await user.click(button);
        expect(view.writes()).toHaveLength(1);
        expect(button).toBeDisabled();
        await view.finishWrite();
        await waitFor(() => expect(view.principalReads()).toBe(3));
        await view.finishRefresh();
        const dialog = within(
          await screen.findByRole('dialog', { name: `Manage permissions: ${role.name}` })
        );
        expect(dialog.getByText(earlyStopNotice)).toBeVisible();
        expect(
          await within(dialog.getByRole('region', { name: 'Assigned permissions' })).findByText(
            first.name
          )
        ).toBeVisible();
        expect(view.membershipReads()).toBe(2);
        await user.click(dialog.getByRole('button', { name: 'Close' }));
      }

      const { user, button } = await stage(true, otherRole, [first]);
      expect(button).toBeEnabled();
      await user.click(button);
      expect(view.writes().map(([, url]) => url)).toEqual([writePath(first), otherWrite]);
      if (visit === 'new visit') {
        await view.finishWrite();
        await view.finishRefresh();
        expect(screen.queryByText(earlyStopNotice)).not.toBeInTheDocument();
        expect(view.membershipReads()).toBe(1);
      }
    }
  );

  it('refuses a stale Apply event synchronously and releases a claim that ends without a result', async () => {
    const view = await mount({ partial: true });
    const { user, button } = await stage(true, role, [first]);
    const begin = observeRoles.mock.lastCall?.[0].beginPermissionApply;
    if (!begin) throw new Error('Expected the host Apply handler');
    act(() => {
      const abandon = begin(() => true);
      expect(abandon).toBeTypeOf('function');
      expect(begin(() => true)).toBeUndefined();
      abandon?.();
    });
    expect(button).toBeEnabled();
    await user.click(button);
    await waitFor(() => expect(view.writes()).toHaveLength(1));
    await view.finishRefresh();
  });

  it.each(['read access', 'authentication context'])(
    'discards the outcome after losing %s',
    async (kind) => {
      const view = await mount({ partial: true });
      await apply(true);
      await waitFor(() => expect(view.principalReads()).toBe(2));
      if (kind === 'read access') await view.finishRefresh(['READ_ROLES']);
      else await view.finishRefresh(allowed, crypto.randomUUID());
      await screen.findByRole('rowheader', { name: role.name });
      expect(screen.queryByText(/Confirmed: Add VIEW_DASHBOARD/)).not.toBeInTheDocument();
      expect(view.membershipReads()).toBe(1);
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    }
  );
});
