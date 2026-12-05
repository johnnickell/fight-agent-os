import { deferred } from '@fixtures/apiFixtures';
import { principal } from '@fixtures/authorityFixtures';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, expect, it, vi } from 'vitest';

import { apiFailure } from '../../src/api/ApiResult.js';
import { AuthorityCache } from '../../src/features/authority/AuthorityCache.js';
import { UserAdministrationService } from '../../src/features/users/UserAdministrationService.js';
import UsersPage from '../../src/pages/UsersPage.js';

import type { ApiClient } from '../../src/api/ApiClient.js';
import type { ApiResult } from '../../src/api/ApiResult.js';
import type { AdminRole } from '../../src/features/users/UserAdministrationService.js';
import type { DirectoryUser } from '../../src/features/users/UserDirectoryService.js';

const ok = <T,>(value: T) => ({ ok: true as const, value, correlationId: null });
const grant = ['READ_USERS', 'READ_ROLES', 'MANAGE_USER_ROLES'];
const role = { id: crypto.randomUUID(), name: 'ROLE_CUSTOM', managed: false };
const other = { ...role, id: crypto.randomUUID(), name: 'ROLE_OTHER' };
const elevated = { id: crypto.randomUUID(), name: 'ROLE_SUPER_ADMIN', managed: true };
const target: DirectoryUser = {
  userId: crypto.randomUUID(),
  email: 'target@example.test',
  state: 'active',
  roles: [],
  createdAt: '2026-01-01T00:00:00+00:00',
  updatedAt: '2026-01-01T00:00:00+00:00'
};
const caches: AuthorityCache[] = [];
afterEach(() => caches.splice(0).forEach((cache) => cache.dispose()));

async function setup(
  permissions = grant,
  user = target,
  pages: AdminRole[][] = [[role, elevated]]
) {
  const cache = new AuthorityCache(() =>
    Promise.resolve({
      status: 'principal',
      principal: { ...principal, permissions }
    })
  );
  caches.push(cache);
  await cache.load();
  const mutate = vi.fn<() => Promise<ApiResult<true>>>().mockResolvedValue(ok(true));
  const get = vi.fn((url: string, _decode: unknown, options: { pagination: { page: number } }) => {
    expect(url).toBe('/roles');
    const rows = pages[options.pagination.page - 1] ?? [];
    return Promise.resolve(
      ok({
        records: rows.map(({ id, ...role }) => ({ ...role, roleId: id })),
        totalPages: pages.length
      })
    );
  });
  let current = user;
  const listeners = new Set<() => void>();
  const directory = {
    load: vi.fn(() =>
      Promise.resolve(
        ok({ page: 1, perPage: 25, totalPages: 1, records: [current], totalRecords: 1 })
      )
    ),
    detail: vi.fn<() => Promise<ApiResult<DirectoryUser>>>(() => Promise.resolve(ok(current))),
    retry: vi.fn(),
    subscribe: (callback: () => void) => {
      listeners.add(callback);
      return () => {
        listeners.delete(callback);
      };
    }
  };
  const refresh = vi.fn(() => listeners.forEach((callback) => callback()));
  const administration = new UserAdministrationService(
    { get, mutate } as unknown as ApiClient,
    cache,
    refresh
  );
  const open = async () => {
    const trigger = await screen.findByRole('button', { name: `Manage roles for ${user.email}` });
    await userEvent.click(trigger);
    return within(screen.getByRole('dialog'));
  };
  return {
    cache,
    mutate,
    get,
    directory,
    refresh,
    administration,
    open,
    view: () =>
      render(<UsersPage cache={cache} service={directory} administration={administration} />),
    setUser: (value: DirectoryUser) => {
      current = value;
    }
  };
}

it('opens the compact role action by keyboard and keeps the dialog buttons labeled', async () => {
  const operator = userEvent.setup();
  const { view } = await setup();
  view();

  const trigger = await screen.findByRole('button', { name: `Manage roles for ${target.email}` });
  expect(trigger).toHaveAttribute('title', 'Manage roles');
  expect(trigger).toHaveTextContent(/^$/);
  trigger.focus();
  await operator.keyboard('{Enter}');

  const dialog = within(screen.getByRole('dialog'));
  const cancel = dialog.getByRole('button', { name: 'Cancel' });
  expect(cancel).toHaveTextContent('Cancel');
  expect(dialog.getByRole('button', { name: 'Apply' })).toHaveTextContent('Apply');
  await operator.keyboard('{Escape}');
  expect(trigger).toHaveFocus();
});

it.each(['escape', 'cancel', 'close'])(
  'discards the draft with %s and restores the opener',
  async (method) => {
    const operator = userEvent.setup();
    const { view, open, mutate } = await setup();
    view();
    let dialog = await open();
    await operator.click(await dialog.findByRole('button', { name: 'Add ROLE_CUSTOM' }));
    expect(dialog.getByText('Addition staged')).toBeVisible();
    expect(mutate).not.toHaveBeenCalled();
    if (method === 'escape') await operator.keyboard('{Escape}');
    else
      await operator.click(
        dialog.getByRole('button', { name: method === 'cancel' ? 'Cancel' : 'Close' })
      );
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: `Manage roles for ${target.email}` })).toHaveFocus();
    dialog = await open();
    expect(dialog.getByRole('button', { name: 'Apply' })).toBeDisabled();
  }
);

it('applies staged additions and removals, then reflects the refreshed directory without guessing membership', async () => {
  const operator = userEvent.setup();
  const assigned = { ...target, roles: [other, elevated] };
  const changed = { ...target, roles: [role, elevated] };
  const { view, open, directory, mutate, setUser, refresh, get } = await setup(grant, assigned, [
    [role],
    [other, elevated]
  ]);
  const response = deferred<ApiResult<true>>();
  mutate.mockImplementationOnce(() => response.promise);
  view();
  const dialog = await open();
  expect(await dialog.findByText('ROLE_SUPER_ADMIN (Managed)')).toBeVisible();
  expect(dialog.queryByRole('button', { name: 'Remove ROLE_SUPER_ADMIN' })).not.toBeInTheDocument();
  await operator.click(await dialog.findByRole('button', { name: 'Remove ROLE_OTHER' }));
  await operator.click(dialog.getByRole('button', { name: 'Add ROLE_CUSTOM' }));
  expect(dialog.getByText('Removal staged')).toBeVisible();
  expect(dialog.getByText('Addition staged')).toBeVisible();
  await operator.click(dialog.getByRole('button', { name: 'Apply' }));
  await waitFor(() => expect(mutate).toHaveBeenCalledTimes(1));
  expect(refresh).not.toHaveBeenCalled();
  expect(directory.load).toHaveBeenCalledTimes(1);
  expect(
    dialog.getByText('Waiting for the server to finish applying role changes.')
  ).toHaveAttribute('role', 'status');
  setUser(changed);
  await act(async () => {
    response.resolve(ok(true));
    await response.promise;
  });
  expect(await screen.findByText('2 role changes confirmed.')).toBeVisible();
  expect(screen.getByRole('heading', { name: 'Users' })).toHaveFocus();
  expect(await screen.findByText('ROLE_CUSTOM')).toBeVisible();
  expect(screen.queryByText('ROLE_OTHER')).not.toBeInTheDocument();
  expect(refresh).toHaveBeenCalledExactlyOnceWith(target.userId, 'committed');
  expect(get.mock.calls.map(([, , options]) => options.pagination.page)).toEqual([1, 1, 2]);
  expect(mutate.mock.calls).toEqual([
    [
      'DELETE',
      `/users/${target.userId}/roles/${other.id}`,
      { confirm: true },
      expect.any(Function)
    ],
    ['PUT', `/users/${target.userId}/roles/${role.id}`, { confirm: true }, expect.any(Function)]
  ]);
});

it('hands the outcome to the host when an authority check remounts the directory', async () => {
  const operator = userEvent.setup();
  const { directory, administration, open, cache, refresh, mutate } = await setup();
  const onOutcome = vi.fn();
  const page = (visit: number) => (
    <UsersPage
      key={visit}
      cache={cache}
      service={directory}
      administration={administration}
      onOutcome={onOutcome}
    />
  );
  const { rerender } = render(page(1));
  refresh.mockImplementation(() => {
    void cache.signal('authority-changed');
    rerender(page(2));
  });
  const dialog = await open();
  await operator.click(await dialog.findByRole('button', { name: 'Add ROLE_CUSTOM' }));
  await operator.click(dialog.getByRole('button', { name: 'Apply' }));
  expect(mutate).toHaveBeenCalledTimes(1);
  expect(onOutcome).toHaveBeenCalledExactlyOnceWith({
    message: '1 role change confirmed.',
    error: false
  });
});

it.each([
  { ...target, state: 'disabled' as const },
  { ...target, userId: principal.userId }
])('does not offer role management for an inactive or self target', async (user) => {
  const { view, get, directory } = await setup(grant, user);
  view();
  await screen.findByRole('rowheader', { name: user.email });
  expect(screen.queryByRole('button', { name: /manage roles/i })).not.toBeInTheDocument();
  expect(get).not.toHaveBeenCalled();
  expect(directory.detail).not.toHaveBeenCalled();
});

it.each(['disabled', 'unavailable'])(
  'keeps Apply unavailable when fresh assignments are %s',
  async (status) => {
    const reply = deferred<ApiResult<DirectoryUser>>();
    const { open, view, directory, mutate, get } = await setup();
    directory.detail.mockImplementationOnce(() => reply.promise);
    view();
    const dialog = await open();
    expect(dialog.getByRole('status')).toHaveTextContent('Loading current assignments');
    expect(dialog.getByRole('button', { name: 'Apply' })).toBeDisabled();
    await act(() => {
      reply.resolve(
        status === 'disabled' ? ok({ ...target, state: 'disabled' }) : apiFailure('network')
      );
      return reply.promise;
    });
    expect(dialog.getByRole('alert')).toHaveTextContent('Current assignments cannot be managed');
    expect(dialog.getByRole('button', { name: 'Apply' })).toBeDisabled();
    expect(get).not.toHaveBeenCalled();
    expect(mutate).not.toHaveBeenCalled();
  }
);

it('filters assigned choices and disables Apply after the last draft entry is undone', async () => {
  const operator = userEvent.setup();
  const { open, view, mutate } = await setup(grant, { ...target, roles: [role] }, [[role]]);
  view();
  const dialog = await open();
  expect(await dialog.findByText('No unassigned roles on this page.')).toBeVisible();
  expect(dialog.queryByRole('button', { name: 'Add ROLE_CUSTOM' })).not.toBeInTheDocument();
  await operator.click(dialog.getByRole('button', { name: 'Remove ROLE_CUSTOM' }));
  await operator.click(
    dialog.getByRole('button', { name: 'Discard staged removal of ROLE_CUSTOM' })
  );
  expect(dialog.queryByRole('region', { name: 'Staged role changes' })).not.toBeInTheDocument();
  expect(dialog.getByRole('button', { name: 'Cancel' })).toHaveFocus();
  expect(dialog.getByRole('button', { name: 'Apply' })).toBeDisabled();
  expect(mutate).not.toHaveBeenCalled();
});

it('requires a separate decision before applying managed Super Admin', async () => {
  const operator = userEvent.setup();
  const { view, open, mutate } = await setup([...grant, 'ASSIGN_SUPER_ADMIN']);
  view();
  const dialog = await open();
  await operator.click(await dialog.findByRole('button', { name: 'Add ROLE_SUPER_ADMIN' }));
  await operator.click(dialog.getByRole('button', { name: 'Add ROLE_CUSTOM' }));
  await operator.click(dialog.getByRole('button', { name: 'Apply' }));
  expect(dialog.getByText(/across the entire installation/)).toHaveTextContent(target.email);
  expect(dialog.getByText(/other staged changes will also be sent/)).toBeVisible();
  expect(dialog.getByRole('button', { name: 'Back to draft' })).toHaveFocus();
  expect(mutate).not.toHaveBeenCalled();
  await operator.click(dialog.getByRole('button', { name: 'Back to draft' }));
  expect(dialog.getByRole('button', { name: 'Apply' })).toHaveFocus();
  await operator.keyboard('{Enter}');
  await operator.click(dialog.getByRole('button', { name: 'Confirm Super Admin and apply' }));
  expect(await screen.findByText('2 role changes confirmed.')).toBeVisible();
  expect(mutate.mock.calls).toEqual([
    [
      'PUT',
      `/users/${target.userId}/roles/${elevated.id}`,
      { confirm: true, confirm_super_admin: true },
      expect.any(Function)
    ],
    ['PUT', `/users/${target.userId}/roles/${role.id}`, { confirm: true }, expect.any(Function)]
  ]);
});

it('cancels a draft after a routine authority check and never turns it back into a write', async () => {
  const operator = userEvent.setup();
  const { view, open, cache, mutate } = await setup();
  view();
  const dialog = await open();
  await operator.click(await dialog.findByRole('button', { name: 'Add ROLE_CUSTOM' }));
  expect(dialog.queryByRole('button', { name: 'Add ROLE_SUPER_ADMIN' })).not.toBeInTheDocument();
  await act(() => cache.signal('authority-changed'));
  expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  expect(mutate).not.toHaveBeenCalled();
  expect((await open()).getByRole('button', { name: 'Apply' })).toBeDisabled();
});

it('reports partial and uncertain results separately from an unsuccessful directory reload', async () => {
  const operator = userEvent.setup();
  const { view, open, mutate, directory } = await setup(grant, target, [[role, other]]);
  mutate.mockResolvedValueOnce(ok(true)).mockResolvedValueOnce(apiFailure('network'));
  view();
  const dialog = await open();
  await operator.click(await dialog.findByRole('button', { name: 'Add ROLE_CUSTOM' }));
  await operator.click(dialog.getByRole('button', { name: 'Add ROLE_OTHER' }));
  directory.load.mockRejectedValueOnce(new Error('Directory reload unavailable'));
  await operator.click(dialog.getByRole('button', { name: 'Apply' }));
  expect(
    await screen.findByText(/1 role change confirmed.*could not be confirmed/)
  ).toHaveAttribute('role', 'alert');
  expect(await screen.findByText('Users unavailable')).toBeVisible();
  expect(mutate).toHaveBeenCalledTimes(2);
});
