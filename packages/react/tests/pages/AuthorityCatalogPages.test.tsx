import {
  AuthorityCache,
  CatalogService,
  CustomRoleService,
  PermissionsPage,
  RolesPage
} from '@fight-systems/react-foundation/account';
import { deferred } from '@fixtures/apiFixtures';
import { principal } from '@fixtures/authorityFixtures';
import { ApiClient } from '@fixtures/transport';
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import type { PrincipalLoadResult } from '@fight-systems/react-foundation/account';

const custom = {
  role_id: crypto.randomUUID(),
  name: 'ROLE_CUSTOM',
  managed: false,
  revision: `${crypto.randomUUID()}:1`
};
const managed = {
  ...custom,
  role_id: crypto.randomUUID(),
  name: 'ROLE_USER',
  managed: true
};
const safe = {
  permission_id: crypto.randomUUID(),
  name: 'VIEW_DASHBOARD',
  managed: true,
  tier: 'ADMIN_SAFE'
};
const protectedPermission = {
  ...safe,
  permission_id: crypto.randomUUID(),
  name: 'READ_ROLES',
  tier: 'SUPER_ADMIN_ONLY'
};
const future = {
  ...safe,
  permission_id: crypto.randomUUID(),
  name: 'FUTURE',
  tier: 'FUTURE_POLICY'
};
const all = [
  'READ_ROLES',
  'READ_PERMISSIONS',
  'CREATE_ROLES',
  'UPDATE_ROLES',
  'DELETE_ROLES',
  'MANAGE_ROLE_PERMISSIONS'
];
const caches: AuthorityCache[] = [];
const response = (data: unknown, status = 200) =>
  new Response(
    JSON.stringify(status === 200 ? { status: 'success', data } : { status: 'fail', data }),
    {
      status,
      headers: {
        'Content-Type': 'application/json',
        'Cache-Control': 'no-store'
      }
    }
  );
const page = (
  records: readonly unknown[],
  { page = 1, perPage = 25, total = records.length } = {}
) =>
  response({
    records,
    page,
    per_page: perPage,
    total_pages: Math.max(1, Math.ceil(total / perPage)),
    total_records: total
  });

afterEach(() => {
  caches.splice(0).forEach((cache) => cache.dispose());
  window.history.replaceState(null, '', '/');
});

async function setup(
  permissions: string[],
  network?: (url: string, init: RequestInit) => Promise<Response> | Response
) {
  const getPrincipal = vi.fn((): Promise<PrincipalLoadResult> =>
    Promise.resolve({
      status: 'principal',
      principal: { ...principal, permissions }
    })
  );
  const cache = new AuthorityCache(getPrincipal);
  caches.push(cache);
  await cache.load();
  const fetch = vi.fn(async (url: string, init: RequestInit) =>
    network
      ? network(url, init)
      : url.startsWith('/api/v1/permissions')
        ? page([safe, protectedPermission, future])
        : page([managed, custom])
  );
  const api = new ApiClient(
    { schemaVersion: 2, apiBasePath: '/api/v1' },
    { fetch, accessTokens: { getAccessToken: () => 'volatile-credential' } }
  );
  return {
    cache,
    catalog: new CatalogService(api),
    mutations: new CustomRoleService(api, cache),
    fetch,
    getPrincipal
  };
}

describe('authority catalog pages', () => {
  it('does not fetch roles or offer create from a principal with unrelated permissions', async () => {
    const { fetch, ...services } = await setup(['READ_PERMISSIONS', 'CREATE_ROLES']);
    render(<RolesPage {...services} />);
    expect(screen.getByText('Access forbidden')).toBeVisible();
    expect(screen.queryByRole('button', { name: 'Create role' })).not.toBeInTheDocument();
    expect(fetch).not.toHaveBeenCalled();
  });

  it('offers only the separately held mutation and leaves managed roles read-only', async () => {
    const services = await setup(['READ_ROLES', 'UPDATE_ROLES', 'MANAGE_ROLE_PERMISSIONS']);
    render(<RolesPage {...services} />);
    expect(
      await screen.findByRole('button', {
        name: 'Rename role for ROLE_CUSTOM'
      })
    ).toBeVisible();
    expect(screen.queryByRole('button', { name: /for ROLE_USER/ })).not.toBeInTheDocument();
    expect(
      screen.queryByRole('button', {
        name: /Create role|Remove role|Grant permission|Revoke permission/
      })
    ).not.toBeInTheDocument();
  });

  it('uses Name ordering and preserves it when paging or returning through history', async () => {
    window.history.replaceState(null, '', '/admin/permissions?page=1&per_page=1&sort=Created');
    const services = await setup(['READ_PERMISSIONS'], (url) => {
      const params = new URL(url, window.location.origin).searchParams;
      const number = Number(params.get('page'));
      return page([number === 1 ? safe : protectedPermission], {
        page: number,
        perPage: 1,
        total: 2
      });
    });
    render(<PermissionsPage {...services} />);
    await screen.findByRole('rowheader', { name: safe.name });
    fireEvent.click(screen.getByRole('button', { name: 'Name' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Name' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Next page' })).toBeEnabled());
    fireEvent.click(screen.getByRole('button', { name: 'Next page' }));
    await screen.findByRole('rowheader', { name: protectedPermission.name });
    expect(window.location.search).toBe('?page=2&per_page=1&sort=Name&order=desc');
    expect(services.fetch.mock.lastCall?.[0]).toBe(
      '/api/v1/permissions?page=2&per_page=1&sort=Name&order=desc'
    );
    window.history.back();
    await screen.findByRole('rowheader', { name: safe.name });
    expect(window.location.search).toBe('?page=1&per_page=1&sort=Name&order=desc');
  });

  it('keeps explicit creation order, then requests role names in both directions before paging', async () => {
    window.history.replaceState(null, '', '/admin/roles?page=1&per_page=1&sort=Created');
    const services = await setup(['READ_ROLES'], (url) => {
      const params = new URL(url, window.location.origin).searchParams;
      const number = Number(params.get('page'));
      const reversed = params.get('sort') === 'Name' && params.get('order') === 'asc';
      return page([(number === 1) === reversed ? custom : managed], {
        page: number,
        perPage: 1,
        total: 2
      });
    });
    const mounted = render(<RolesPage {...services} />);
    await screen.findByRole('rowheader', { name: managed.name });
    expect(services.fetch.mock.lastCall?.[0]).toContain('sort=Created&order=asc');
    fireEvent.click(screen.getByRole('button', { name: 'Role name' }));
    await screen.findByRole('rowheader', { name: custom.name });
    expect(services.fetch.mock.lastCall?.[0]).toContain('sort=Name&order=asc');
    fireEvent.click(screen.getByRole('button', { name: 'Role name' }));
    await screen.findByRole('rowheader', { name: managed.name });
    expect(screen.getByRole('button', { name: 'First page' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Page 1' })).toHaveAttribute('aria-current', 'page');
    const secondPage = screen.getByRole('button', { name: 'Page 2' });
    secondPage.focus();
    fireEvent.click(secondPage);
    await screen.findByRole('rowheader', { name: custom.name });
    expect(screen.getByRole('button', { name: 'Page 2' })).toHaveFocus();
    expect(screen.getByRole('button', { name: 'Last page' })).toBeDisabled();
    expect(window.location.search).toBe('?page=2&per_page=1&sort=Name&order=desc');
    window.history.back();
    await screen.findByRole('rowheader', { name: managed.name });
    window.history.forward();
    await screen.findByRole('rowheader', { name: custom.name });
    mounted.unmount();
    render(<RolesPage {...services} />);
    await screen.findByRole('rowheader', { name: custom.name });
    expect(screen.getByRole('button', { name: 'Page 2' })).toHaveAttribute('aria-current', 'page');
  });

  it('shows the authorized assignments of a managed role without offering edits', async () => {
    const membershipPath = `/api/v1/roles/${managed.role_id}/permissions`;
    const services = await setup(all, (url) =>
      url === membershipPath
        ? response({
            role_id: managed.role_id,
            revision: managed.revision,
            permissions: [safe]
          })
        : url.startsWith('/api/v1/permissions?')
          ? page([safe, protectedPermission])
          : page([managed])
    );
    render(<RolesPage {...services} />);
    fireEvent.click(
      await screen.findByRole('button', {
        name: `Manage permissions for ${managed.name}`
      })
    );
    const dialog = await screen.findByRole('dialog');
    expect(await within(dialog).findByText(safe.name)).toBeVisible();
    expect(within(dialog).queryByRole('button', { name: /add|remove/i })).not.toBeInTheDocument();
    expect(services.fetch.mock.calls.map(([url]) => url)).toContain(membershipPath);
  });

  it.each(['permission loss', 'identity change', 'session loss'] as const)(
    'keeps verified managed-role inspection and focus until %s is confirmed',
    async (loss) => {
      const membershipPath = `/api/v1/roles/${managed.role_id}/permissions`;
      const { cache, catalog, mutations, fetch, getPrincipal } = await setup(all, (url) =>
        url === membershipPath
          ? response({
              role_id: managed.role_id,
              revision: managed.revision,
              permissions: [safe, protectedPermission]
            })
          : url.startsWith('/api/v1/permissions?')
            ? page([safe, protectedPermission])
            : page([managed, custom])
      );
      render(<RolesPage cache={cache} catalog={catalog} mutations={mutations} />);
      const inspect = await screen.findByRole('button', {
        name: `Manage permissions for ${managed.name}`
      });
      const other = screen.getByRole('button', {
        name: `Manage permissions for ${custom.name}`
      });
      fireEvent.click(inspect);
      const dialog = await screen.findByRole('dialog');
      const assignment = await within(dialog).findByText(safe.name);
      await within(dialog).findByText(protectedPermission.name);
      const close = within(dialog).getByRole('button', { name: 'Close' });
      close.focus();
      const pending = deferred<PrincipalLoadResult>();
      getPrincipal.mockImplementationOnce(() => pending.promise);
      act(() => cache.resume());
      expect(screen.getByRole('dialog')).toBe(dialog);
      expect(assignment).toBeVisible();
      expect(close).toHaveFocus();
      fireEvent.click(other);
      expect(screen.getByRole('dialog')).toBe(dialog);
      const reads = fetch.mock.calls.length;
      expect(fetch.mock.calls.filter(([url]) => url === membershipPath)).toHaveLength(1);
      await act(async () => {
        pending.resolve({
          status: 'principal',
          principal: { ...principal, permissions: all }
        });
        await pending.promise;
      });
      expect(screen.getByRole('dialog')).toBe(dialog);
      expect(assignment).toBeVisible();
      expect(close).toHaveFocus();
      expect(fetch).toHaveBeenCalledTimes(reads);

      const denied = deferred<PrincipalLoadResult>();
      getPrincipal.mockImplementationOnce(() => denied.promise);
      act(() => cache.resume());
      expect(close).toHaveFocus();
      await act(async () => {
        denied.resolve(
          loss === 'session loss'
            ? { status: 'anonymous' }
            : {
                status: 'principal',
                principal:
                  loss === 'permission loss'
                    ? { ...principal, permissions: ['READ_ROLES'] }
                    : {
                        ...principal,
                        userId: crypto.randomUUID(),
                        permissions: all
                      }
              }
        );
        await denied.promise;
      });
      expect(dialog).not.toBeInTheDocument();
      expect(assignment).not.toBeInTheDocument();
      expect(fetch.mock.calls.filter(([url]) => url === membershipPath)).toHaveLength(1);
    }
  );

  it('reads the ordered page from the server and ignores a retired response after the URL changes', async () => {
    window.history.replaceState(
      null,
      '',
      '/admin/permissions?page=2&per_page=1&sort=ID&order=desc&search=discard-me&host=keep'
    );
    let settle: ((result: Response) => void) | undefined;
    const { fetch, cache, catalog } = await setup(['READ_PERMISSIONS'], (url) =>
      url.includes('page=2&')
        ? new Promise<Response>((resolve) => {
            settle = resolve;
          })
        : page([protectedPermission], { perPage: 1, total: 2 })
    );
    render(<PermissionsPage catalog={catalog} cache={cache} />);
    await waitFor(() => expect(fetch).toHaveBeenCalledOnce());
    expect(fetch.mock.calls[0]?.[0]).toBe(
      '/api/v1/permissions?page=2&per_page=1&sort=ID&order=desc'
    );
    expect(window.location.search).toContain('host=keep');
    expect(window.location.href).not.toContain('discard-me');
    act(() => {
      window.history.replaceState(
        null,
        '',
        '/admin/permissions?page=1&per_page=1&sort=Created&order=asc'
      );
      window.dispatchEvent(new PopStateEvent('popstate'));
    });
    expect(await screen.findByText('Super Admin only — not delegable')).toBeVisible();
    await act(() => {
      settle?.(page([safe], { page: 2, perPage: 1, total: 2 }));
      return Promise.resolve();
    });
    expect(screen.queryByText('VIEW_DASHBOARD')).not.toBeInTheDocument();
    expect(screen.queryByRole('searchbox')).not.toBeInTheDocument();
    expect(document.body).not.toHaveTextContent('volatile-credential');
    expect(localStorage.length + sessionStorage.length).toBe(0);
  });

  it.each([
    ['State conflict.', /operation conflicts/],
    ['private-response-detail', /operation could not be confirmed/]
  ])('cancels without a write and refetches after a 409 with %s', async (message, notice) => {
    const { cache, catalog, mutations, fetch, getPrincipal } = await setup(all, (_url, init) =>
      init.method === 'DELETE' ? response({ message }, 409) : page([custom])
    );
    render(<RolesPage cache={cache} catalog={catalog} mutations={mutations} />);
    const trigger = await screen.findByRole('button', {
      name: 'Remove role for ROLE_CUSTOM'
    });
    fireEvent.click(trigger);
    fireEvent.click(
      within(await screen.findByRole('dialog')).getByRole('button', {
        name: 'Cancel'
      })
    );
    expect(fetch).toHaveBeenCalledOnce();
    fireEvent.click(trigger);
    fireEvent.click(
      within(await screen.findByRole('dialog')).getByRole('button', {
        name: 'Remove role'
      })
    );
    expect(await screen.findByText(notice)).toBeVisible();
    expect(screen.queryByText('private-response-detail')).not.toBeInTheDocument();
    expect(getPrincipal).toHaveBeenCalledTimes(2);
    await waitFor(() =>
      expect(fetch.mock.calls.filter(([url]) => url.startsWith('/api/v1/roles?'))).toHaveLength(2)
    );
  });

  it('never publishes an old mutation outcome after the authentication context ends', async () => {
    let settle: ((result: Response) => void) | undefined;
    const { cache, catalog, mutations, fetch, getPrincipal } = await setup(all, (_url, init) =>
      init.method === 'DELETE'
        ? new Promise<Response>((resolve) => {
            settle = resolve;
          })
        : page([custom])
    );
    const outcome = vi.fn();
    render(<RolesPage cache={cache} catalog={catalog} mutations={mutations} onOutcome={outcome} />);
    fireEvent.click(
      await screen.findByRole('button', {
        name: 'Remove role for ROLE_CUSTOM'
      })
    );
    fireEvent.click(
      within(await screen.findByRole('dialog')).getByRole('button', {
        name: 'Remove role'
      })
    );
    await waitFor(() => expect(fetch).toHaveBeenCalledTimes(2));
    await act(() => cache.signal('logout'));
    await act(() => {
      settle?.(response(null));
      return Promise.resolve();
    });
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.queryByText(custom.name)).not.toBeInTheDocument();
    expect(outcome).not.toHaveBeenCalled();
    expect(getPrincipal).toHaveBeenCalledOnce();
  });

  it('corrects a shrunken catalog, stops after a second shrink, and reloads on request', async () => {
    window.history.replaceState(null, '', '/admin/permissions?page=3&per_page=1');
    const services = await setup(['READ_PERMISSIONS'], (url) => {
      const requested = Number(new URL(url, window.location.origin).searchParams.get('page'));
      return page(requested === 1 ? [safe] : [], {
        page: requested,
        perPage: 1,
        total: requested === 3 ? 2 : requested === 2 ? 1 : 2
      });
    });
    render(<PermissionsPage {...services} />);
    expect(await screen.findByText('The catalog changed again')).toBeVisible();
    expect(services.fetch).toHaveBeenCalledTimes(2);
    fireEvent.click(screen.getByRole('button', { name: 'Reload catalog' }));
    expect(await screen.findByText(safe.name)).toBeVisible();
    expect(new URLSearchParams(window.location.search).get('page')).toBe('1');
    fireEvent.click(screen.getByRole('button', { name: 'Next page' }));
    await waitFor(() => expect(services.fetch).toHaveBeenCalledTimes(6));
    expect(await screen.findByText(safe.name)).toBeVisible();
    expect(new URLSearchParams(window.location.search).get('page')).toBe('1');
  });

  it.each([
    ['Create role', 'POST', 200, null, 'The server confirmed the operation.'],
    [
      'Rename role',
      'PATCH',
      403,
      { message: 'Permission denied.' },
      'The server denied the operation.'
    ],
    [
      'Rename role',
      'PATCH',
      400,
      { fields: { name: ['Invalid name.'] } },
      'The server did not accept the submitted values.'
    ]
  ] as const)(
    'reports the server result for %s (%s %s)',
    async (action, method, status, data, notice) => {
      const services = await setup(all, (_url, init) => {
        if (init.method !== method) return page([custom]);
        return method === 'POST'
          ? new Response(
              JSON.stringify({
                status: 'success',
                data: { role_id: custom.role_id }
              }),
              {
                status: 201,
                headers: {
                  'Content-Type': 'application/json',
                  'Cache-Control': 'no-store'
                }
              }
            )
          : response(data, status);
      });
      render(<RolesPage {...services} />);
      const trigger = await screen.findByRole('button', {
        name: method === 'POST' ? action : `${action} for ${custom.name}`
      });
      fireEvent.click(trigger);
      let dialog = within(await screen.findByRole('dialog'));
      fireEvent.keyDown(dialog.getByRole('button', { name: 'Cancel' }), {
        key: 'Escape',
        code: 'Escape',
        keyCode: 27
      });
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      expect(services.fetch.mock.calls.some(([, init]) => init.method === method)).toBe(false);
      fireEvent.click(trigger);
      dialog = within(await screen.findByRole('dialog'));
      expect(dialog.getByRole('button', { name: action })).toBeDisabled();
      fireEvent.change(dialog.getByRole('textbox'), {
        target: { value: 'ROLE_NEW' }
      });
      fireEvent.click(dialog.getByRole('button', { name: action }));
      expect(await screen.findByText(notice)).toBeVisible();
      const write = services.fetch.mock.calls.find(([, init]) => init.method === method);
      expect(write?.[1].body).toBe(
        JSON.stringify(
          method === 'POST'
            ? { name: 'ROLE_NEW' }
            : { name: 'ROLE_NEW', expected_revision: custom.revision }
        )
      );
    }
  );

  it('shows actual membership after a confirmed add, denied removal, and confirmed removal', async () => {
    const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
    let assigned = false;
    let deny = true;
    const services = await setup(all, (url, init) => {
      if (init.method === 'PUT') {
        assigned = true;
        return response({ revision: custom.revision });
      }
      if (init.method === 'DELETE') {
        if (deny) return response({ message: 'Permission denied.' }, 403);
        assigned = false;
        return response({ revision: custom.revision });
      }
      if (url === membershipPath)
        return response({
          role_id: custom.role_id,
          revision: custom.revision,
          permissions: assigned ? [safe] : []
        });
      return url.startsWith('/api/v1/permissions?')
        ? page([safe, protectedPermission, future])
        : page([custom]);
    });
    render(<RolesPage {...services} />);
    const trigger = await screen.findByRole('button', {
      name: 'Manage permissions for ROLE_CUSTOM'
    });
    expect(trigger).toHaveAttribute('title', 'Manage permissions');
    fireEvent.click(trigger);
    const dialog = () => within(screen.getByRole('dialog'));
    const available = () => within(dialog().getByRole('region', { name: 'Available permissions' }));
    const assignedList = () =>
      within(dialog().getByRole('region', { name: 'Assigned permissions' }));
    const writes = () => services.fetch.mock.calls.filter(([, init]) => init.method !== 'GET');
    const stage = async (kind: 'additions' | 'removals') => {
      const list = kind === 'additions' ? available() : assignedList();
      const checkbox = await list.findByRole('checkbox', { name: `Select ${safe.name}` });
      await waitFor(() => expect(checkbox).toBeEnabled());
      fireEvent.click(checkbox);
      fireEvent.click(dialog().getByRole('button', { name: `Stage selected ${kind}` }));
    };
    const apply = () => fireEvent.click(dialog().getByRole('button', { name: 'Apply changes' }));
    await available().findByText(safe.name);
    expect(available().queryByText(protectedPermission.name)).not.toBeInTheDocument();
    expect(available().queryByText(future.name)).not.toBeInTheDocument();
    expect(assignedList().getByText('No permissions are assigned.')).toBeVisible();
    await stage('additions');
    expect(assignedList().getByText('Pending addition')).toBeVisible();
    expect(writes()).toHaveLength(0);
    await stage('removals');
    expect(dialog().getByRole('button', { name: 'Apply changes' })).toBeDisabled();
    await stage('additions');
    apply();
    await waitFor(() => expect(dialog().getByText('1 permission change confirmed.')).toBeVisible());
    await assignedList().findByText(safe.name);
    expect(available().queryByText(safe.name)).not.toBeInTheDocument();
    await stage('removals');
    apply();
    await waitFor(() =>
      expect(dialog().getByText(/The server denied the operation/)).toBeVisible()
    );
    deny = false;
    await stage('removals');
    apply();
    await waitFor(() =>
      expect(assignedList().getByText('No permissions are assigned.')).toBeVisible()
    );
    expect(writes().map(([url, init]) => [url, init.method, init.body])).toEqual(
      ['PUT', 'DELETE', 'DELETE'].map((method) => [
        `${membershipPath}/${safe.permission_id}`,
        method,
        JSON.stringify({ confirm: true, expected_revision: custom.revision })
      ])
    );
    expect(services.fetch.mock.calls.filter(([url]) => url === membershipPath)).toHaveLength(4);
  });

  it('does not send a permission write when the host declines Apply before its busy state renders', async () => {
    const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
    const services = await setup(all, (url) => {
      if (url === membershipPath)
        return response({ role_id: custom.role_id, revision: custom.revision, permissions: [] });
      return url.startsWith('/api/v1/permissions?') ? page([safe]) : page([custom]);
    });
    const beginPermissionApply = vi.fn(() => undefined);
    render(<RolesPage {...services} beginPermissionApply={beginPermissionApply} />);
    fireEvent.click(
      await screen.findByRole('button', { name: `Manage permissions for ${custom.name}` })
    );
    fireEvent.click(await screen.findByRole('checkbox', { name: `Select ${safe.name}` }));
    fireEvent.click(screen.getByRole('button', { name: 'Stage selected additions' }));
    const apply = screen.getByRole('button', { name: 'Apply changes' });
    expect(apply).toBeEnabled();
    fireEvent.click(apply);
    expect(beginPermissionApply).toHaveBeenCalledOnce();
    expect(services.fetch.mock.calls.every(([, init]) => init.method === 'GET')).toBe(true);
  });

  it('does not show a confirmed permission change in a different role panel', async () => {
    const customPath = `/api/v1/roles/${custom.role_id}/permissions`;
    const managedPath = `/api/v1/roles/${managed.role_id}/permissions`;
    const confirmation = '1 permission change confirmed.';
    let assigned = false;
    const services = await setup(all, (url, init) => {
      if (url === `${customPath}/${safe.permission_id}` && init.method === 'PUT') {
        assigned = true;
        return response({ revision: custom.revision });
      }
      if (url === customPath || url === managedPath)
        return response({
          role_id: url === customPath ? custom.role_id : managed.role_id,
          revision: custom.revision,
          permissions: url === customPath && assigned ? [safe] : []
        });
      return url.startsWith('/api/v1/permissions?') ? page([safe]) : page([custom, managed]);
    });
    render(<RolesPage {...services} />);
    fireEvent.click(
      await screen.findByRole('button', {
        name: `Manage permissions for ${custom.name}`
      })
    );
    fireEvent.click(await screen.findByRole('checkbox', { name: `Select ${safe.name}` }));
    fireEvent.click(screen.getByRole('button', { name: 'Stage selected additions' }));
    fireEvent.click(screen.getByRole('button', { name: 'Apply changes' }));
    const currentPanel = () =>
      within(screen.getByRole('dialog', { name: `Manage permissions: ${custom.name}` }));
    await waitFor(() => expect(currentPanel().getByText(confirmation)).toBeVisible());
    fireEvent.click(currentPanel().getByRole('button', { name: 'Close' }));

    fireEvent.click(
      screen.getByRole('button', {
        name: `Manage permissions for ${managed.name}`
      })
    );
    const managedPanel = within(
      screen.getByRole('dialog', {
        name: `Manage permissions: ${managed.name}`
      })
    );
    expect(await managedPanel.findByText('No permissions are assigned.')).toBeVisible();
    expect(managedPanel.queryByText(confirmation)).not.toBeInTheDocument();
    expect(
      services.fetch.mock.calls.filter(([, init]) => init.method !== 'GET').map(([url]) => url)
    ).toEqual([`${customPath}/${safe.permission_id}`]);
  });

  it('loads another catalog page on request and shows six eligible choices at a time', async () => {
    const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
    const blocked = Array.from({ length: 25 }, () => ({
      ...protectedPermission,
      permission_id: crypto.randomUUID()
    }));
    const other = Array.from({ length: 6 }, (_, index) => ({
      ...safe,
      name: `PERMISSION_${String.fromCharCode(65 + index)}`,
      permission_id: crypto.randomUUID()
    }));
    const services = await setup(all, (url) => {
      if (url === membershipPath)
        return response({
          role_id: custom.role_id,
          revision: custom.revision,
          permissions: []
        });
      if (url.startsWith('/api/v1/permissions?')) {
        const requested = Number(new URL(url, window.location.origin).searchParams.get('page'));
        return page(requested === 1 ? blocked : [safe, ...other], {
          page: requested,
          total: 32
        });
      }
      return page([custom]);
    });
    render(<RolesPage {...services} />);
    fireEvent.click(
      await screen.findByRole('button', {
        name: `Manage permissions for ${custom.name}`
      })
    );
    const available = within(screen.getByRole('region', { name: 'Available permissions' }));
    const previous = () => available.getByRole('button', { name: 'Previous available page' });
    const next = () => available.getByRole('button', { name: 'Next available page' });
    expect(
      await available.findByText('No eligible permissions in the loaded catalog pages.')
    ).toBeVisible();
    expect(available.queryByText('No permissions available to add.')).not.toBeInTheDocument();
    fireEvent.click(available.getByRole('button', { name: 'Load more permissions' }));
    expect(await available.findByText(safe.name)).toBeVisible();
    expect(available.queryByText(protectedPermission.name)).not.toBeInTheDocument();
    expect(available.getAllByRole('checkbox')).toHaveLength(6);
    expect(available.getByText('1 of 2')).toBeVisible();
    expect(previous()).toBeDisabled();
    fireEvent.click(next());
    expect(await available.findByText('PERMISSION_F')).toBeVisible();
    expect(available.queryByText(safe.name)).not.toBeInTheDocument();
    expect(available.getByText('2 of 2')).toBeVisible();
    expect(next()).toBeDisabled();
    fireEvent.click(previous());
    expect(await available.findByText(safe.name)).toBeVisible();
    expect(previous()).toBeDisabled();
  });

  it.each([1001, 25001])(
    'stages from a %i-record catalog without scanning it before Apply',
    async (total) => {
      const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
      const other = { ...safe, permission_id: crypto.randomUUID(), name: 'READ_PROJECTS' };
      const blocked = Array.from({ length: 48 }, () => ({
        ...protectedPermission,
        permission_id: crypto.randomUUID()
      }));
      const catalogPages: number[] = [];
      const assigned: (typeof safe)[] = [];
      const services = await setup(all, (url, init) => {
        if (init.method === 'PUT') {
          assigned.push(url.endsWith(safe.permission_id) ? safe : other);
          return response({ revision: custom.revision.replace(/:1$/, `:${assigned.length + 1}`) });
        }
        if (url === membershipPath)
          return response({
            role_id: custom.role_id,
            revision: custom.revision,
            permissions: assigned
          });
        if (!url.startsWith('/api/v1/permissions?')) return page([custom]);
        const requested = Number(new URL(url, window.location.origin).searchParams.get('page'));
        catalogPages.push(requested);
        return page(
          requested === 1 ? [safe, ...blocked.slice(0, 24)] : [other, ...blocked.slice(24)],
          {
            page: requested,
            total
          }
        );
      });
      render(<RolesPage {...services} />);
      fireEvent.click(
        await screen.findByRole('button', { name: `Manage permissions for ${custom.name}` })
      );
      const available = within(screen.getByRole('region', { name: 'Available permissions' }));
      const stage = () => screen.getByRole('button', { name: 'Stage selected additions' });
      const first = await available.findByRole('checkbox', { name: `Select ${safe.name}` });
      const totalPages = Math.ceil(total / 25);
      fireEvent.click(first);
      fireEvent.click(first);
      expect(stage()).toBeDisabled();
      fireEvent.click(first);
      fireEvent.click(stage());
      expect(available.getByText(`1 of ${totalPages} catalog pages loaded.`)).toBeVisible();
      if (totalPages > 1000)
        expect(available.getByText('The server cannot return every catalog page.')).toBeVisible();
      expect(catalogPages).toEqual([1]);
      fireEvent.click(available.getByRole('button', { name: 'Load more permissions' }));
      fireEvent.click(await available.findByRole('checkbox', { name: `Select ${other.name}` }));
      fireEvent.click(stage());
      expect(available.getByText(`2 of ${totalPages} catalog pages loaded.`)).toBeVisible();
      expect(catalogPages).toEqual([1, 2]);
      const writes = () => services.fetch.mock.calls.filter(([, init]) => init.method === 'PUT');
      expect(writes()).toHaveLength(0);
      fireEvent.click(screen.getByRole('button', { name: 'Apply changes' }));
      await waitFor(() =>
        expect(
          within(screen.getByRole('dialog')).getByText('2 permission changes confirmed.')
        ).toBeVisible()
      );
      const assignments = within(screen.getByRole('region', { name: 'Assigned permissions' }));
      expect(await assignments.findByText(safe.name)).toBeVisible();
      expect(assignments.getByText(other.name)).toBeVisible();
      expect(writes().map(([url, init]) => [url, init.body])).toEqual([
        [
          `${membershipPath}/${safe.permission_id}`,
          JSON.stringify({ confirm: true, expected_revision: custom.revision })
        ],
        [
          `${membershipPath}/${other.permission_id}`,
          JSON.stringify({ confirm: true, expected_revision: custom.revision.replace(/:1$/, ':2') })
        ]
      ]);
    }
  );

  it.each(['failed read', 'changed total', 'short page', 'duplicate ID'] as const)(
    'keeps verified choices without accepting a later %s',
    async (failure) => {
      const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
      const other = { ...safe, permission_id: crypto.randomUUID(), name: 'READ_PROJECTS' };
      const blocked = Array.from({ length: 24 }, () => ({
        ...protectedPermission,
        permission_id: crypto.randomUUID()
      }));
      const services = await setup(all, (url) => {
        if (url === membershipPath)
          return response({ role_id: custom.role_id, revision: custom.revision, permissions: [] });
        if (!url.startsWith('/api/v1/permissions?')) return page([custom]);
        const requested = new URL(url, window.location.origin).searchParams.get('page');
        if (requested === '1') return page([safe, ...blocked], { total: 27 });
        if (failure === 'failed read') return response({ message: 'Catalog unavailable' }, 503);
        if (failure === 'changed total') return page([other], { page: 2, total: 26 });
        if (failure === 'short page') return page([other], { page: 2, total: 27 });
        return page([other, safe], { page: 2, total: 27 });
      });
      render(<RolesPage {...services} />);
      fireEvent.click(
        await screen.findByRole('button', { name: `Manage permissions for ${custom.name}` })
      );
      const available = within(screen.getByRole('region', { name: 'Available permissions' }));
      fireEvent.click(await available.findByRole('button', { name: 'Load more permissions' }));
      expect(await available.findByRole('alert')).toHaveTextContent(
        'The next catalog page could not be verified.'
      );
      expect(available.getByText('1 of 2 catalog pages loaded.')).toBeVisible();
      expect(available.queryByText(other.name)).not.toBeInTheDocument();
      expect(
        available.queryByRole('button', { name: 'Load more permissions' })
      ).not.toBeInTheDocument();
      fireEvent.click(available.getByRole('checkbox', { name: `Select ${safe.name}` }));
      fireEvent.click(screen.getByRole('button', { name: 'Stage selected additions' }));
      expect(screen.getByRole('button', { name: 'Apply changes' })).toBeEnabled();
      expect(
        available.getByText('No eligible permissions in the loaded catalog pages.')
      ).toBeVisible();
      expect(services.fetch.mock.calls.filter(([, init]) => init.method !== 'GET')).toHaveLength(0);
    }
  );

  it.each(['denial', 'lost response'] as const)(
    'reports a partial batch and rereads membership without replay after %s',
    async (failure) => {
      const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
      const denied = {
        ...safe,
        permission_id: crypto.randomUUID(),
        name: 'READ_PROJECTS'
      };
      const skipped = {
        ...safe,
        permission_id: crypto.randomUUID(),
        name: 'REGISTER_PROJECTS'
      };
      const assigned: (typeof safe)[] = [];
      const services = await setup(all, (url, init) => {
        if (init.method === 'PUT') {
          if (url.endsWith(safe.permission_id)) {
            assigned.push(safe);
            return response({ revision: custom.revision });
          }
          if (url.endsWith(denied.permission_id) && failure === 'lost response') {
            assigned.push(denied);
            throw new TypeError('Connection lost after commit');
          }
          return response({ message: 'Permission denied.' }, 403);
        }
        if (url === membershipPath)
          return response({
            role_id: custom.role_id,
            revision: custom.revision,
            permissions: assigned
          });
        return url.startsWith('/api/v1/permissions?')
          ? page([safe, denied, skipped])
          : page([custom]);
      });
      render(<RolesPage {...services} />);
      fireEvent.click(
        await screen.findByRole('button', {
          name: `Manage permissions for ${custom.name}`
        })
      );
      for (const permission of [safe, denied, skipped]) {
        fireEvent.click(
          await screen.findByRole('checkbox', {
            name: `Select ${permission.name}`
          })
        );
      }
      fireEvent.click(screen.getByRole('button', { name: 'Stage selected additions' }));
      expect(services.fetch.mock.calls.filter(([, init]) => init.method === 'PUT')).toHaveLength(0);
      fireEvent.click(screen.getByRole('button', { name: 'Apply changes' }));
      await waitFor(() =>
        expect(
          within(screen.getByRole('dialog')).getByText(
            `Confirmed: Add ${safe.name}. ${failure === 'denial' ? 'Rejected' : 'Could not confirm'}: Add ${denied.name}. Not sent: Add ${skipped.name}.`,
            { exact: false }
          )
        ).toBeVisible()
      );
      const assignedList = within(screen.getByRole('region', { name: 'Assigned permissions' }));
      expect(await assignedList.findByText(safe.name)).toBeVisible();
      if (failure === 'lost response') {
        expect(assignedList.getByText(denied.name)).toBeVisible();
        expect(screen.getByText(/The operation could not be confirmed/)).toBeVisible();
      } else {
        expect(assignedList.queryByText(denied.name)).not.toBeInTheDocument();
        expect(screen.getByText(/The server denied the operation/)).toBeVisible();
      }
      expect(assignedList.queryByText(skipped.name)).not.toBeInTheDocument();
      expect(
        services.fetch.mock.calls.filter(([, init]) => init.method === 'PUT').map(([url]) => url)
      ).toEqual([
        `${membershipPath}/${safe.permission_id}`,
        `${membershipPath}/${denied.permission_id}`
      ]);
    }
  );

  it('does not send another staged change after the originating Roles visit unmounts', async () => {
    const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
    const other = { ...safe, permission_id: crypto.randomUUID(), name: 'READ_PROJECTS' };
    const firstWrite = deferred<Response>();
    const firstPath = `${membershipPath}/${safe.permission_id}`;
    const services = await setup(all, (url, init) => {
      if (init.method === 'PUT') return url === firstPath ? firstWrite.promise : response(null);
      if (url === membershipPath)
        return response({ role_id: custom.role_id, revision: custom.revision, permissions: [] });
      return url.startsWith('/api/v1/permissions?') ? page([safe, other]) : page([custom]);
    });
    const { unmount } = render(<RolesPage {...services} />);
    fireEvent.click(
      await screen.findByRole('button', { name: `Manage permissions for ${custom.name}` })
    );
    for (const item of [safe, other]) {
      fireEvent.click(await screen.findByRole('checkbox', { name: `Select ${item.name}` }));
    }
    fireEvent.click(screen.getByRole('button', { name: 'Stage selected additions' }));
    fireEvent.click(screen.getByRole('button', { name: 'Apply changes' }));
    const writes = () =>
      services.fetch.mock.calls.filter(([, init]) => init.method === 'PUT').map(([url]) => url);
    await waitFor(() => expect(writes()).toEqual([firstPath]));
    unmount();
    await act(() => {
      firstWrite.resolve(response({ revision: custom.revision }));
      return Promise.resolve();
    });
    expect(writes()).toEqual([firstPath]);
  });

  it('reports a partial batch without reopening the old panel after Roles history restoration', async () => {
    window.history.replaceState(null, '', '/admin/roles?page=2&per_page=1&sort=Name&order=asc');
    const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
    const other = { ...safe, permission_id: crypto.randomUUID(), name: 'READ_PROJECTS' };
    const firstPath = `${membershipPath}/${safe.permission_id}`;
    const firstWrite = deferred<Response>();
    const services = await setup(all, (url, init) => {
      if (init.method === 'PUT') return url === firstPath ? firstWrite.promise : response(null);
      if (url === membershipPath)
        return response({ role_id: custom.role_id, revision: custom.revision, permissions: [] });
      if (url.startsWith('/api/v1/permissions?')) return page([safe, other]);
      const secondPage = new URL(url, window.location.origin).searchParams.get('page') === '2';
      return page(secondPage ? [custom] : [managed], {
        page: secondPage ? 2 : 1,
        perPage: 1,
        total: 2
      });
    });
    render(<RolesPage {...services} />);
    fireEvent.click(
      await screen.findByRole('button', { name: `Manage permissions for ${custom.name}` })
    );
    for (const item of [safe, other]) {
      fireEvent.click(await screen.findByRole('checkbox', { name: `Select ${item.name}` }));
    }
    fireEvent.click(screen.getByRole('button', { name: 'Stage selected additions' }));
    fireEvent.click(screen.getByRole('button', { name: 'Apply changes' }));
    const writes = () =>
      services.fetch.mock.calls
        .filter(([, init]) => init.method !== 'GET')
        .map(([url, init]) => [url, init.method, init.body]);
    const expected = [
      [firstPath, 'PUT', JSON.stringify({ confirm: true, expected_revision: custom.revision })]
    ];
    await waitFor(() => expect(writes()).toEqual(expected));
    act(() => {
      window.history.replaceState(
        null,
        '',
        '/admin/roles?page=1&per_page=1&sort=Created&order=asc'
      );
      window.dispatchEvent(new PopStateEvent('popstate'));
    });
    expect(await screen.findByRole('rowheader', { name: managed.name })).toBeVisible();
    await act(() => {
      firstWrite.resolve(response({ revision: custom.revision }));
      return Promise.resolve();
    });
    expect(
      await screen.findByText(`Confirmed: Add ${safe.name}. Not sent: Add ${other.name}.`, {
        exact: false
      })
    ).toBeVisible();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('rowheader', { name: managed.name })).toBeVisible();
    expect(services.fetch.mock.calls.filter(([url]) => url === membershipPath)).toHaveLength(1);
    expect(writes()).toEqual(expected);
  });

  it('does not send another staged removal after delegation authority retires', async () => {
    const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
    const other = { ...safe, permission_id: crypto.randomUUID(), name: 'READ_PROJECTS' };
    const permissionPath = `${membershipPath}/${safe.permission_id}`;
    const firstWrite = deferred<Response>();
    let assigned = [safe, other];
    const services = await setup(all, (url, init) => {
      if (url === permissionPath && init.method === 'DELETE') return firstWrite.promise;
      if (url === membershipPath)
        return response({
          role_id: custom.role_id,
          revision: custom.revision,
          permissions: assigned
        });
      return url.startsWith('/api/v1/permissions?') ? page([safe, other]) : page([custom]);
    });
    render(<RolesPage {...services} />);
    fireEvent.click(
      await screen.findByRole('button', { name: `Manage permissions for ${custom.name}` })
    );
    for (const item of assigned)
      fireEvent.click(await screen.findByRole('checkbox', { name: `Select ${item.name}` }));
    fireEvent.click(screen.getByRole('button', { name: 'Stage selected removals' }));
    fireEvent.click(screen.getByRole('button', { name: 'Apply changes' }));
    const writes = () =>
      services.fetch.mock.calls.filter(([, init]) => init.method === 'DELETE').map(([url]) => url);
    await waitFor(() => expect(writes()).toEqual([permissionPath]));

    services.getPrincipal.mockResolvedValue({
      status: 'principal',
      principal: { ...principal, permissions: ['READ_ROLES', 'READ_PERMISSIONS'] }
    });
    await act(() => services.cache.signal('authority-changed'));
    assigned = [other];
    await act(() => {
      firstWrite.resolve(response({ revision: custom.revision }));
      return Promise.resolve();
    });
    await waitFor(() =>
      expect(
        within(screen.getByRole('dialog')).getByText(
          `Confirmed: Remove ${safe.name}. Not sent: Remove ${other.name}.`,
          { exact: false }
        )
      ).toBeVisible()
    );
    const assignments = within(screen.getByRole('region', { name: 'Assigned permissions' }));
    expect(await assignments.findByText(other.name)).toBeVisible();
    expect(assignments.getByRole('checkbox')).toBeDisabled();
    expect(assignments.queryByText(safe.name)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Apply changes' })).not.toBeInTheDocument();
    expect(writes()).toEqual([permissionPath]);
  });

  it('can stage and revoke a known eligible assignment when the available catalog fails', async () => {
    const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
    const permissionPath = `${membershipPath}/${safe.permission_id}`;
    let assigned = true;
    const services = await setup(all, (url, init) => {
      if (url === permissionPath && init.method === 'DELETE') {
        assigned = false;
        return response({ revision: custom.revision });
      }
      if (url === membershipPath)
        return response({
          role_id: custom.role_id,
          revision: custom.revision,
          permissions: assigned ? [safe, protectedPermission] : [protectedPermission]
        });
      return url.startsWith('/api/v1/permissions?')
        ? response({ message: 'Catalog unavailable' }, 503)
        : page([custom]);
    });
    render(<RolesPage {...services} />);
    const open = () =>
      fireEvent.click(
        screen.getByRole('button', { name: `Manage permissions for ${custom.name}` })
      );
    await screen.findByRole('button', { name: `Manage permissions for ${custom.name}` });
    const panel = () => within(screen.getByRole('dialog'));
    const writes = () => services.fetch.mock.calls.filter(([, init]) => init.method !== 'GET');
    const stageRemoval = async () => {
      expect(await panel().findByRole('alert')).toHaveTextContent(
        'Available permissions are unavailable'
      );
      expect(
        panel().queryByRole('button', { name: 'Stage selected additions' })
      ).not.toBeInTheDocument();
      expect(
        panel().queryByRole('checkbox', { name: `Select ${protectedPermission.name}` })
      ).not.toBeInTheDocument();
      const choice = panel().getByRole('checkbox', { name: `Select ${safe.name}` });
      expect(choice).toBeEnabled();
      fireEvent.click(choice);
      fireEvent.click(panel().getByRole('button', { name: 'Stage selected removals' }));
      expect(panel().getByText(`Remove: ${safe.name}`)).toBeVisible();
      expect(writes()).toHaveLength(0);
    };
    open();
    await stageRemoval();
    const available = within(panel().getByRole('region', { name: 'Available permissions' }));
    expect(available.getByText('Pending removal')).toBeVisible();
    fireEvent.click(available.getByRole('checkbox', { name: `Select ${safe.name}` }));
    fireEvent.click(panel().getByRole('button', { name: 'Stage selected additions' }));
    expect(panel().getByRole('button', { name: 'Apply changes' })).toBeDisabled();
    fireEvent.click(panel().getByRole('button', { name: 'Close' }));
    expect(writes()).toHaveLength(0);

    open();
    await stageRemoval();
    fireEvent.click(panel().getByRole('button', { name: 'Apply changes' }));
    await waitFor(() => expect(panel().getByText('1 permission change confirmed.')).toBeVisible());
    expect(await panel().findByText(protectedPermission.name)).toBeVisible();
    expect(panel().queryByText(safe.name)).not.toBeInTheDocument();
    expect(writes().map(([url, init]) => [url, init.method, init.body])).toEqual([
      [
        permissionPath,
        'DELETE',
        JSON.stringify({ confirm: true, expected_revision: custom.revision })
      ]
    ]);
    expect(services.fetch.mock.calls.filter(([url]) => url === membershipPath)).toHaveLength(3);
  });

  it('does not treat a failed membership read as an empty or editable role', async () => {
    const membershipPath = `/api/v1/roles/${custom.role_id}/permissions`;
    const services = await setup(all, (url) =>
      url === membershipPath ? response({ message: 'Permission denied.' }, 403) : page([custom])
    );
    render(<RolesPage {...services} />);
    fireEvent.click(
      await screen.findByRole('button', {
        name: 'Manage permissions for ROLE_CUSTOM'
      })
    );
    const dialog = within(screen.getByRole('dialog'));
    expect(await dialog.findByText(/Assigned permissions are unavailable/)).toBeVisible();
    expect(dialog.queryByText('No permissions are assigned.')).not.toBeInTheDocument();
    expect(dialog.queryByRole('button', { name: /add|remove/i })).not.toBeInTheDocument();
  });
});
