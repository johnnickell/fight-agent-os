import { useState } from 'react';

import { apiFailure } from '@fight-systems/react-foundation/account';
import {
  CatalogService,
  CustomRoleService,
  OwnedSessionsService
} from '@fight-systems/react-foundation/account';
import { UserDirectoryService } from '@fight-systems/react-foundation/account';
import { ApiClient } from '@fixtures/transport';
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { ApplicationView } from '@/routes/ApplicationJourney';
import { applicationRoutes } from '@/routes/applicationRoutes';
import { useApplicationNavigation } from '@/routes/useApplicationNavigation';

import { deferred } from '../apiFixtures';
import { applicationSession } from '../applicationFixtures';
import { principal } from '../authorityFixtures';
import { directoryPage, directoryResponse, directoryUser } from '../userDirectoryFixtures';

import type { PrincipalLoadResult } from '@fight-systems/react-foundation/account';

const owned: ReturnType<typeof applicationSession>[] = [];
function session(...args: Parameters<typeof applicationSession>) {
  const value = applicationSession(...args);
  owned.push(value);
  return value;
}
afterEach(() => {
  owned.splice(0).forEach((value) => value.dispose());
  window.history.replaceState(null, '', '/');
  vi.unstubAllGlobals();
});

function Mounted({
  owner,
  initial = '/',
  changed = vi.fn()
}: {
  owner: ReturnType<typeof applicationSession>;
  initial?: string;
  changed?: (target: string, replace?: boolean) => void;
}) {
  const [path, setPath] = useState(initial);
  return (
    <ApplicationView
      session={owner}
      pathname={path}
      navigate={(target, replace) => {
        changed(target, replace);
        setPath(target);
      }}
    />
  );
}

function Navigable({
  owner,
  destination,
  invalidDestination
}: {
  owner: ReturnType<typeof applicationSession>;
  destination?: string;
  invalidDestination?: string;
}) {
  const navigation = useApplicationNavigation(window.location.pathname);
  return (
    <>
      {destination && (
        <button type="button" onClick={() => navigation.navigate(destination)}>
          Open saved view
        </button>
      )}
      {invalidDestination && (
        <button type="button" onClick={() => navigation.navigate(invalidDestination)}>
          Open invalid saved view
        </button>
      )}
      <ApplicationView session={owner} {...navigation} />
    </>
  );
}

function directoryFetch(owner: ReturnType<typeof applicationSession>) {
  const fetch = vi.fn((path: string) =>
    Promise.resolve(
      new Response(
        JSON.stringify({
          status: 'success',
          data: {
            page: Number(new URL(path, window.location.origin).searchParams.get('page')),
            per_page: 1,
            total_pages: 2,
            total_records: 2,
            records: []
          }
        }),
        { headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' } }
      )
    )
  );
  owner.users = new UserDirectoryService(
    new ApiClient(
      { schemaVersion: 2, apiBasePath: '/api/v1' },
      { fetch, accessTokens: { getAccessToken: () => 'synthetic.memory.only' } }
    )
  );
  return fetch;
}

const usersOptions = 'page=2&per_page=1&sort=ID&order=desc';
const resetOptions = 'page=1&per_page=1&sort=ID&order=desc';
const invalidOptions = `${usersOptions}&page=private-marker&search=ignored`;
const resetNotice = /directory options in the URL were invalid or unsupported and were reset/;

describe('authoritative frame transitions', () => {
  it.each([
    [true, false],
    [true, true],
    [false, true]
  ])(
    'restores a signed-out Users link for a reader (%s) and notifies on invalid options (%s)',
    async (allowed, invalid) => {
      window.history.replaceState(
        null,
        '',
        `/admin/users?${invalid ? invalidOptions : usersOptions}&host=private-marker#ignored`
      );
      const entries = window.history.length;
      const owner = session(allowed ? ['READ_USERS'] : ['VIEW_DASHBOARD'], undefined, true);
      const fetch = directoryFetch(owner);
      owner.refresh.mockResolvedValueOnce(apiFailure('authentication'));
      render(<Navigable owner={owner} />);
      await act(() => owner.coordinator.restore());
      expect(await screen.findByLabelText('Password (required)')).toBeVisible();
      expect(window.location.pathname + window.location.search + window.location.hash).toBe(
        '/login'
      );
      expect(fetch).not.toHaveBeenCalled();
      fireEvent.change(screen.getByLabelText('Email (required)'), {
        target: { value: 'reader@example.test' }
      });
      fireEvent.change(screen.getByLabelText('Password (required)'), {
        target: { value: 'synthetic-password' }
      });
      fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));
      if (allowed) {
        const options = invalid ? resetOptions : usersOptions;
        expect(await screen.findByRole('table')).toBeVisible();
        if (invalid) expect(screen.getByText(resetNotice)).toBeVisible();
        else expect(screen.queryByText(resetNotice)).not.toBeInTheDocument();
        expect(window.location.pathname + window.location.search).toBe(`/admin/users?${options}`);
        expect(window.history.state).toBeNull();
        expect(fetch).toHaveBeenCalledExactlyOnceWith(
          `/api/v1/users?${options}`,
          expect.anything()
        );
      } else {
        expect(await screen.findByRole('heading', { name: 'Dashboard', level: 1 })).toBeVisible();
        expect(window.location.pathname + window.location.search).toBe('/');
        expect(fetch).not.toHaveBeenCalled();
        expect(screen.queryByText(resetNotice)).not.toBeInTheDocument();
      }
      expect(window.history.length).toBe(entries);
    }
  );
  it.each([true, false])('restores User detail only for a reader (%s)', async (allowed) => {
    const user = directoryUser();
    const path = `/admin/users/${user.user_id}`;
    window.history.replaceState(null, '', `${path}?${usersOptions}&host=discard#discard`);
    const owner = session(allowed ? ['READ_USERS'] : ['VIEW_DASHBOARD'], undefined, true);
    owner.refresh.mockResolvedValueOnce(apiFailure('authentication'));
    const fetch = vi.fn(() => Promise.resolve(directoryResponse(user)));
    owner.users = new UserDirectoryService(
      new ApiClient(
        { schemaVersion: 2, apiBasePath: '/api/v1' },
        { fetch, accessTokens: { getAccessToken: () => 'synthetic.memory.only' } }
      )
    );
    render(<Navigable owner={owner} />);
    await act(() => owner.coordinator.restore());
    expect(await screen.findByLabelText('Password (required)')).toBeVisible();
    expect(window.location.pathname + window.location.search + window.location.hash).toBe('/login');
    expect(fetch).not.toHaveBeenCalled();
    fireEvent.change(screen.getByLabelText('Email (required)'), {
      target: { value: 'reader@example.test' }
    });
    fireEvent.change(screen.getByLabelText('Password (required)'), {
      target: { value: 'synthetic-password' }
    });
    fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));
    if (allowed) {
      expect(await screen.findByRole('link', { name: 'Back to Users' })).toBeVisible();
      expect(window.location.pathname + window.location.search + window.location.hash).toBe(
        `${path}?${usersOptions}`
      );
      expect(fetch).toHaveBeenCalledExactlyOnceWith(
        `/api/v1/users/${user.user_id}`,
        expect.anything()
      );
    } else {
      expect(await screen.findByRole('heading', { name: 'Dashboard', level: 1 })).toBeVisible();
      expect(window.location.pathname).toBe('/');
      expect(fetch).not.toHaveBeenCalled();
    }
  });

  it('redirects an anonymous root entry to canonical login without exposing Dashboard content', async () => {
    const owner = session(undefined, undefined, true);
    owner.refresh.mockResolvedValueOnce(apiFailure('authentication'));
    const changed = vi.fn();
    render(<Mounted owner={owner} changed={changed} />);
    await act(() => owner.coordinator.restore());
    expect(await screen.findByLabelText('Password (required)')).toBeVisible();
    expect(changed).toHaveBeenCalledExactlyOnceWith('/login', true);
    expect(screen.queryByRole('heading', { name: 'Dashboard' })).not.toBeInTheDocument();
  });
  it('links to Users details from Actions and back to the exact list state', async () => {
    const user = directoryUser();
    const owner = session(['READ_USERS']);
    const path = `/admin/users/${user.user_id}`;
    const list = `/admin/users?${usersOptions}`;
    window.history.replaceState(null, '', list);
    owner.users = new UserDirectoryService(
      new ApiClient(
        { schemaVersion: 2, apiBasePath: '/api/v1' },
        {
          accessTokens: { getAccessToken: () => 'synthetic.memory.only' },
          fetch: (url) =>
            Promise.resolve(
              directoryResponse(
                url === `/api/v1/users/${user.user_id}`
                  ? user
                  : directoryPage([user], {
                      page: 2,
                      per_page: 1,
                      total_records: 2,
                      total_pages: 2
                    })
              )
            )
        }
      )
    );
    render(<Navigable owner={owner} />);
    await act(() => owner.coordinator.restore());
    const row = await screen.findByRole('rowheader', { name: user.email });
    expect(within(row).queryByRole('button')).not.toBeInTheDocument();
    const details = screen.getByRole('link', { name: `View details for ${user.email}` });
    expect(details.closest('td')).toBe(row.parentElement?.lastElementChild);
    expect(details).toHaveAttribute('title', 'View details');
    fireEvent.click(details);
    const back = await screen.findByRole('link', { name: 'Back to Users' });
    expect(window.location.pathname).toBe(path);
    expect(back).toHaveAttribute('href', list);
    fireEvent.click(back);
    await screen.findByRole('rowheader', { name: user.email });
    expect(window.location.pathname + window.location.search).toBe(list);
  });

  it('leaves page focus alone on load and pointer navigation, and focuses the keyboard destination', async () => {
    const owner = session(['VIEW_DASHBOARD', 'READ_PERMISSIONS', 'READ_ROLES']);
    render(<Navigable owner={owner} />);
    await act(() => owner.coordinator.restore());
    await screen.findByRole('heading', { name: 'Dashboard', level: 1 });
    const coldFocus = document.activeElement;
    const roles = screen.getByRole('link', { name: 'Roles' });
    roles.focus();
    fireEvent.click(roles, { detail: 1 });
    await screen.findByRole('heading', { name: 'Roles', level: 1 });
    const pointerFocus = document.activeElement;
    const permissions = screen.getByRole('link', { name: 'Permissions' });
    permissions.focus();
    fireEvent.click(permissions, { detail: 0 });
    expect(await screen.findByRole('heading', { name: 'Permissions', level: 1 })).toHaveFocus();
    expect(coldFocus).toBe(document.body);
    expect(pointerFocus).toBe(document.body);
  });

  it('leaves focus alone on initial login and still lets the keyboard reach the form', async () => {
    window.history.replaceState(null, '', '/login');
    const owner = session(undefined, undefined, true);
    owner.refresh.mockResolvedValueOnce(apiFailure('authentication'));
    render(<Navigable owner={owner} />);
    await act(() => owner.coordinator.restore());
    const email = await screen.findByLabelText('Email (required)');
    expect(document.body).toHaveFocus();
    email.focus();
    expect(email).toHaveFocus();
  });
  it('does not replay a forbidden session read when sole-cache revalidation remounts its guard', async () => {
    const owner = session(['READ_OWN_SESSIONS']);
    const fetch = vi.fn(() =>
      Promise.resolve(
        new Response(JSON.stringify({ status: 'fail', data: { message: 'Permission denied.' } }), {
          status: 403,
          headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }
        })
      )
    );
    owner.sessions = new OwnedSessionsService(
      new ApiClient(
        { schemaVersion: 2, apiBasePath: '/api/v1' },
        { fetch, accessTokens: { getAccessToken: () => 'synthetic.memory.only' } }
      ),
      {
        authorityRejected: () => {
          void owner.coordinator.authorityChanged();
        }
      }
    );
    render(<Mounted owner={owner} initial="/account/sessions" />);
    await act(() => owner.coordinator.restore());
    expect(await screen.findByText('Access forbidden')).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(1);
    expect(owner.load).toHaveBeenCalledTimes(2);
    expect(screen.queryByRole('list', { name: 'Owned active sessions' })).not.toBeInTheDocument();
  });
  it('keeps the current Roles visit outcome when an earlier visit finishes later', async () => {
    window.history.replaceState(null, '', '/admin/roles');
    const owner = session(['VIEW_DASHBOARD', 'READ_ROLES', 'DELETE_ROLES']);
    const first = deferred<Response>();
    const role = {
      role_id: crypto.randomUUID(),
      name: 'ROLE_CUSTOM',
      managed: false,
      revision: `${crypto.randomUUID()}:1`
    };
    const respond = (status: number, body: unknown) =>
      new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }
      });
    const remove = vi.fn(() => Promise.resolve(respond(200, { status: 'success', data: null })));
    remove.mockImplementationOnce(() => first.promise);
    const reads = vi.fn(() =>
      respond(200, {
        status: 'success',
        data: { records: [role], page: 1, per_page: 25, total_pages: 1, total_records: 1 }
      })
    );
    const api = new ApiClient(
      { schemaVersion: 2, apiBasePath: '/api/v1' },
      {
        fetch: async (_url, init) => (init?.method === 'DELETE' ? remove() : reads()),
        accessTokens: { getAccessToken: () => 'synthetic.memory.only' }
      }
    );
    owner.authorityCatalog = new CatalogService(api);
    owner.customRoles = new CustomRoleService(api, owner.authority);
    render(<Navigable owner={owner} />);
    await act(() => owner.coordinator.restore());
    const confirm = async () => {
      fireEvent.click(await screen.findByRole('button', { name: 'Remove role for ROLE_CUSTOM' }));
      fireEvent.click(
        within(screen.getByRole('dialog')).getByRole('button', { name: 'Remove role' })
      );
    };
    await confirm();
    await waitFor(() => expect(remove).toHaveBeenCalledTimes(1));
    fireEvent.click(screen.getByRole('link', { name: 'Dashboard' }));
    expect(await screen.findByRole('heading', { name: 'Dashboard', level: 1 })).toBeVisible();
    fireEvent.click(screen.getByRole('link', { name: 'Roles' }));
    await confirm();
    expect(await screen.findByText('The server confirmed the operation.')).toBeVisible();
    await waitFor(() => expect(reads).toHaveBeenCalledTimes(3));
    await act(() => {
      first.resolve(respond(409, { status: 'fail', data: { message: 'State conflict.' } }));
      return first.promise;
    });
    await waitFor(() => expect(reads).toHaveBeenCalledTimes(4));
    expect(owner.load).toHaveBeenCalledTimes(3);
    expect(screen.getByText('The server confirmed the operation.')).toBeVisible();
    expect(screen.queryByText(/operation conflicts/)).not.toBeInTheDocument();
  });
  it('preserves Users query options through application session restoration', async () => {
    window.history.replaceState(
      null,
      '',
      '/admin/users?page=2&per_page=1&sort=ID&order=desc&host=kept#ignored'
    );
    const owner = session(['READ_USERS']);
    const fetch = directoryFetch(owner);
    const saved = 'page=2&per_page=1&sort=ID&order=asc';
    render(<Navigable owner={owner} destination={`/admin/users?host=saved&${saved}&host=kept`} />);
    expect(window.location.search).toContain('page=2');
    await act(() => owner.coordinator.restore());
    expect(await screen.findByText('Page 2 of 2.')).toBeVisible();
    expect(fetch).toHaveBeenCalledExactlyOnceWith(
      '/api/v1/users?page=2&per_page=1&sort=ID&order=desc',
      expect.anything()
    );
    expect(window.location.search).toContain('host=kept');
    expect(window.location.hash).toBe('');
    const address = window.location.href;
    const entries = window.history.length;
    fireEvent.click(screen.getByRole('link', { name: 'Users' }));
    expect(window.location.href).toBe(address);
    expect(window.history.length).toBe(entries);
    expect(screen.getByText('Page 2 of 2.')).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(1);

    fireEvent.click(screen.getByRole('button', { name: 'Open saved view' }));
    expect(await screen.findByText('Page 2 of 2.')).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(2);
    expect(fetch).toHaveBeenLastCalledWith(`/api/v1/users?${saved}`, expect.anything());
    const savedAddress = `?host=saved&host=kept&${saved}`;
    expect(window.location.search).toBe(savedAddress);
    expect(window.history.length).toBe(entries + 1);
    fireEvent.click(screen.getByRole('button', { name: 'Open saved view' }));
    expect(window.location.search).toBe(savedAddress);
    expect(fetch).toHaveBeenCalledTimes(2);
    expect(window.history.length).toBe(entries + 1);
  });

  it.each([usersOptions, resetOptions])(
    'shows a notice for an invalid explicit Users destination from %s',
    async (initial) => {
      window.history.replaceState(null, '', `/admin/users?host=kept&${initial}`);
      const owner = session(['READ_USERS']);
      const fetch = directoryFetch(owner);
      render(
        <Navigable owner={owner} invalidDestination={`/admin/users?${invalidOptions}&host=kept`} />
      );
      await act(() => owner.coordinator.restore());
      expect(await screen.findByRole('table')).toBeVisible();
      expect(screen.queryByText(resetNotice)).not.toBeInTheDocument();
      expect(fetch).toHaveBeenCalledTimes(1);
      const entries = window.history.length;
      const replace = vi.spyOn(window.history, 'replaceState');
      try {
        fireEvent.click(screen.getByRole('button', { name: 'Open invalid saved view' }));
        expect(await screen.findByText(resetNotice)).toBeVisible();
        const changesQuery = initial !== resetOptions;
        expect(window.location.search).toBe(`?host=kept&${resetOptions}`);
        expect(window.history.length).toBe(entries + Number(changesQuery));
        expect(replace).not.toHaveBeenCalled();
        expect(window.history.state).toBeNull();
        expect(fetch).toHaveBeenCalledTimes(1 + Number(changesQuery));
        expect(fetch).toHaveBeenLastCalledWith(`/api/v1/users?${resetOptions}`, expect.anything());
      } finally {
        replace.mockRestore();
      }
    }
  );

  it('does not replay a denied directory when current-authority revalidation remounts its guard', async () => {
    const owner = session(['READ_USERS']);
    const fetch = vi.fn(() =>
      Promise.resolve(
        new Response(JSON.stringify({ status: 'fail', data: { message: 'Permission denied.' } }), {
          status: 403,
          headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }
        })
      )
    );
    owner.users = new UserDirectoryService(
      new ApiClient(
        { schemaVersion: 2, apiBasePath: '/api/v1' },
        { fetch, accessTokens: { getAccessToken: () => 'synthetic.memory.only' } }
      ),
      {
        authorityRejected: () => {
          void owner.coordinator.authorityChanged();
        }
      }
    );
    render(<Mounted owner={owner} initial="/admin/users" />);
    await act(() => owner.coordinator.restore());
    expect(await screen.findByText('Access forbidden')).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(1);
    expect(owner.load).toHaveBeenCalledTimes(2);
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
  });
  it.each([
    ['/swagger', 'API Docs', 'READ_SWAGGER'],
    ['/admin/invitations', 'Invitation Admin', 'READ_USERS']
  ])('uses the concise destination title throughout %s', async (pathname, title, permission) => {
    const owner = session([permission]);
    render(<Mounted owner={owner} initial={pathname} />);
    await act(() => owner.coordinator.restore());
    expect(await screen.findByRole('heading', { name: title, level: 1 })).toBeVisible();
    expect(screen.getByRole('main', { name: title })).toBeVisible();
    expect(document.title).toBe(`${title} — Fight Agent OS`);
  });
  it('withholds all private DOM through restoration and /me, then renders canonical root without redirect', async () => {
    const pending = deferred<PrincipalLoadResult>();
    const owner = session(undefined, () => pending.promise);
    const changed = vi.fn();
    render(<Mounted owner={owner} changed={changed} />);
    expect(screen.getByText('Restoring your session')).toBeVisible();
    await act(() => owner.coordinator.restore());
    expect(screen.getByText('Checking access')).toBeVisible();
    expect(screen.queryByRole('navigation', { name: 'Primary' })).not.toBeInTheDocument();
    expect(screen.queryByText(principal.email)).not.toBeInTheDocument();
    expect(changed).not.toHaveBeenCalled();
    await act(async () => {
      pending.resolve({
        status: 'principal',
        principal: { ...principal, permissions: ['VIEW_DASHBOARD'] }
      });
      await pending.promise;
    });
    expect(await screen.findByRole('heading', { name: 'Dashboard', level: 1 })).toBeVisible();
    expect(changed).not.toHaveBeenCalled();
    expect(owner.load).toHaveBeenCalledOnce();
  });

  it('uses authenticated 403 without treating a role name as a dashboard grant or looping', async () => {
    const owner = session([]);
    const changed = vi.fn();
    render(<Mounted owner={owner} changed={changed} />);
    await act(() => owner.coordinator.restore());
    expect(await screen.findByText('Access forbidden')).toBeVisible();
    expect(screen.queryByRole('heading', { name: 'Dashboard' })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Dashboard' })).not.toBeInTheDocument();
    expect(screen.queryByLabelText('Password (required)')).not.toBeInTheDocument();
    expect(changed).not.toHaveBeenCalled();
  });

  it.each(applicationRoutes.filter((route) => route.access === 'protected'))(
    'guards $pathname and keeps truthful destination copy',
    async (route) => {
      const all = route.requirements.flatMap((requirement) =>
        requirement.kind === 'permissions' ? [...requirement.all] : []
      );
      const owner = session(all);
      render(<Mounted owner={owner} initial={route.pathname} />);
      await act(() => owner.coordinator.restore());
      expect(await screen.findByRole('heading', { name: route.title, level: 1 })).toBeVisible();
      if (route.destination === 'dashboard')
        expect(screen.getByRole('heading', { name: 'Not installed yet' })).toBeVisible();
      else if (route.destination === 'installation-guide')
        expect(
          screen.getByRole('button', { name: 'Check installation capabilities' })
        ).toBeVisible();
      else if (route.destination === 'swagger')
        expect(screen.getByText('Documentation disabled')).toBeVisible();
      else if (route.destination === 'password-change')
        expect(await screen.findByLabelText('Current password (required)')).toBeVisible();
      else if (route.destination === 'invite-user' || route.destination === 'invite-super-admin')
        expect(await screen.findByLabelText('Email (required)')).toBeVisible();
      else if (route.destination === 'sessions')
        expect(screen.getByText(/Device descriptions are approximate/)).toBeVisible();
      else if (route.destination === 'users')
        expect(
          screen.getByText('Installation-wide identities and current role assignments.')
        ).toBeVisible();
      else if (route.destination === 'roles' || route.destination === 'permissions')
        expect(await screen.findByText('Access denied')).toBeVisible();
      else if (route.pathname === '/account')
        expect(
          screen.getByText(/If you have permission, review your active sessions/)
        ).toBeVisible();
      else expect(screen.getByText(route.availability ?? '')).toBeVisible();
      expect(screen.queryByRole('table')).not.toBeInTheDocument();
      fireEvent.click(screen.getByRole('button', { name: 'User Menu' }));
      expect(screen.getByRole('button', { name: 'Sign Out' })).toBeVisible();
    }
  );

  it.each([
    ['/installation-guide', 'READ_INSTALLATION_INFORMATION'],
    ['/swagger', 'READ_SWAGGER'],
    ['/account/sessions', 'READ_OWN_SESSIONS'],
    ['/admin/users', 'READ_USERS'],
    ['/admin/roles', 'READ_ROLES'],
    ['/admin/permissions', 'READ_PERMISSIONS'],
    ['/admin/invite', 'INVITE_USERS'],
    ['/admin/invite-super-admin', 'ASSIGN_SUPER_ADMIN'],
    ['/admin/invitations', 'READ_USERS']
  ])('denies %s when exact %s is missing, including joint requirements', async (path, missing) => {
    const owner = session(
      [
        'VIEW_DASHBOARD',
        'READ_OWN_SESSIONS',
        'READ_USERS',
        'READ_ROLES',
        'READ_PERMISSIONS',
        'INVITE_USERS',
        'ASSIGN_SUPER_ADMIN',
        'MANAGE_USER_INVITATIONS'
      ].filter((permission) => permission !== missing)
    );
    render(<Mounted owner={owner} initial={path} />);
    await act(() => owner.coordinator.restore());
    expect(await screen.findByText('Access forbidden')).toBeVisible();
    const forbiddenLink = screen
      .queryAllByRole('link')
      .find((link) => link.getAttribute('href') === path);
    expect(forbiddenLink).toBeUndefined();
  });

  it('keeps the focused invitation link during a foreground check without allowing navigation', async () => {
    const permissions = ['READ_USERS'];
    const owner = session(permissions);
    const user = directoryUser();
    const loadUsers = vi.spyOn(owner.users, 'load').mockResolvedValue({
      ok: true,
      correlationId: null,
      value: {
        page: 1,
        perPage: 25,
        totalPages: 1,
        totalRecords: 1,
        records: [
          {
            userId: user.user_id,
            email: user.email,
            state: 'pending_activation',
            roles: [],
            createdAt: user.created_at,
            updatedAt: user.updated_at
          }
        ]
      }
    });
    window.history.replaceState(null, '', '/admin/users');
    render(<Navigable owner={owner} />);
    await act(() => owner.coordinator.restore());
    const name = `Invitation status for ${user.email}`;
    const link = await screen.findByRole('link', { name });
    const href = link.getAttribute('href');
    link.focus();
    const pending = deferred<PrincipalLoadResult>();
    owner.load.mockImplementationOnce(() => pending.promise);
    act(() => owner.authority.resume());
    expect(screen.getByRole('link', { name })).toBe(link);
    expect(link).toHaveFocus();
    expect(link).toHaveAttribute('aria-disabled', 'true');
    expect(link).not.toHaveAttribute('href');
    fireEvent.click(link);
    expect(window.location.pathname).toBe('/admin/users');
    await act(async () => {
      pending.resolve({ status: 'principal', principal: { ...principal, permissions } });
      await pending.promise;
    });
    expect(link).toHaveFocus();
    expect(link).toHaveAttribute('href', href);
    expect(loadUsers).toHaveBeenCalledOnce();
    const denied = deferred<PrincipalLoadResult>();
    owner.load.mockImplementationOnce(() => denied.promise);
    act(() => owner.authority.resume());
    expect(link).toHaveFocus();
    await act(async () => {
      denied.resolve({ status: 'principal', principal: { ...principal, permissions: [] } });
      await denied.promise;
    });
    expect(link).not.toBeInTheDocument();
    expect(await screen.findByText('Access forbidden')).toBeVisible();
  });

  it('keeps a permission page mounted through an unchanged foreground check and clears it on denial', async () => {
    const permissions = ['READ_PERMISSIONS'];
    const owner = session(permissions);
    const fetch = vi.spyOn(owner.authorityCatalog, 'permissions').mockResolvedValue({
      ok: true,
      correlationId: null,
      value: {
        page: 2,
        perPage: 10,
        totalPages: 2,
        totalRecords: 11,
        records: [
          {
            permissionId: crypto.randomUUID(),
            name: 'READ_USERS',
            tier: 'ADMIN_SAFE',
            managed: true
          }
        ]
      }
    });
    const destination = '/admin/permissions?page=2&per_page=10&sort=ID&order=desc';
    window.history.replaceState(null, '', destination);
    render(<Navigable owner={owner} />);
    await act(() => owner.coordinator.restore());
    const row = await screen.findByRole('rowheader', { name: 'READ_USERS' });
    const sort = screen.getByRole('button', { name: 'ID' });
    sort.focus();
    const pending = deferred<PrincipalLoadResult>();
    owner.load.mockImplementationOnce(() => pending.promise);
    act(() => owner.authority.resume());
    expect(screen.getByRole('rowheader', { name: 'READ_USERS' })).toBe(row);
    expect(sort).toHaveFocus();
    expect(
      screen.queryByText(/checking current access in the background/i)
    ).not.toBeInTheDocument();
    fireEvent.click(sort);
    expect(sort.closest('th')).toHaveAttribute('aria-sort', 'descending');
    expect(window.location.pathname + window.location.search).toBe(destination);
    await act(async () => {
      pending.resolve({ status: 'principal', principal: { ...principal, permissions } });
      await pending.promise;
    });
    expect(screen.getByRole('rowheader', { name: 'READ_USERS' })).toBe(row);
    expect(sort).toHaveFocus();
    expect(screen.queryByText(/current access could not be verified/i)).not.toBeInTheDocument();
    expect(fetch).toHaveBeenCalledTimes(1);
    owner.load.mockResolvedValueOnce({
      status: 'principal',
      principal: { ...principal, permissions: [] }
    });
    act(() => owner.authority.resume());
    expect(await screen.findByText('Access forbidden')).toBeVisible();
    expect(row).not.toBeInTheDocument();
  });

  it('retires page, user and controls on invalidation and adopts permission change only after fresh /me', async () => {
    const pending = deferred<PrincipalLoadResult>();
    const owner = session();
    render(<Mounted owner={owner} initial="/" />);
    await act(() => owner.coordinator.restore());
    await screen.findByRole('heading', { name: 'Dashboard' });
    owner.load.mockImplementationOnce(() => pending.promise);
    act(() => owner.coordinator.authorityChanged());
    expect(screen.queryByText(principal.email)).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Dashboard' })).not.toBeInTheDocument();
    await act(async () => {
      pending.resolve({ status: 'principal', principal: { ...principal, permissions: [] } });
      await pending.promise;
    });
    expect(await screen.findByText('Access forbidden')).toBeVisible();
    expect(owner.refresh).toHaveBeenCalledOnce();
  });

  it('removes all protected controls on terminal expiry, clears intent, and offers explicit sign in', async () => {
    const owner = session();
    render(<Mounted owner={owner} initial="/" />);
    await act(() => owner.coordinator.restore());
    await screen.findByRole('heading', { name: 'Dashboard' });
    owner.intent.capture('/account');
    act(() => owner.coordinator.terminal());
    expect(screen.getByText('Your session has expired or ended')).toBeVisible();
    expect(screen.queryByText(principal.email)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Open navigation' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'User Menu' })).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Sign in again' }));
    expect(await screen.findByLabelText('Password (required)')).toBeVisible();
    expect(owner.intent.capture('/account')).toBe(true);
  });

  it.each([
    ['deadline-unsent', 'This page stopped waiting before it sent the session refresh request.'],
    [
      'deadline-sent',
      'The session refresh request was sent and may have completed. This page could not confirm the result.'
    ]
  ] as const)('shows the %s outcome in the refresh notice', async (kind, message) => {
    const owner = session();
    owner.refresh.mockResolvedValueOnce(apiFailure(kind));
    render(<Mounted owner={owner} />);
    await act(() => owner.coordinator.restore());
    expect(screen.getByText(message)).toBeVisible();
    expect(screen.getByRole('button', { name: 'Try again' })).toBeVisible();
    expect(owner.refresh).toHaveBeenCalledOnce();
  });

  it('shows an unconfirmed refresh after conflict recovery without opening another retry', async () => {
    vi.useFakeTimers();
    try {
      const owner = session();
      owner.refresh
        .mockResolvedValueOnce(apiFailure('conflict'))
        .mockResolvedValueOnce(apiFailure('deadline-sent'));
      render(<Mounted owner={owner} />);
      await act(async () => {
        const restore = owner.coordinator.restore();
        await vi.advanceTimersByTimeAsync(250);
        await restore;
      });
      expect(screen.getByText(/refresh request was sent and may have completed/)).toBeVisible();
      expect(screen.getByRole('button', { name: 'Sign in again' })).toBeVisible();
      expect(screen.queryByRole('button', { name: 'Try again' })).not.toBeInTheDocument();
      expect(owner.refresh).toHaveBeenCalledTimes(2);
    } finally {
      vi.useRealTimers();
    }
  });

  it('keeps network recovery explicit and bounded, never displaying retained principal data', async () => {
    const owner = session();
    owner.refresh.mockResolvedValueOnce(apiFailure('network'));
    render(<Mounted owner={owner} />);
    await act(() => owner.coordinator.restore());
    expect(screen.getByText('Session connection unavailable')).toBeVisible();
    expect(owner.refresh).toHaveBeenCalledOnce();
    expect(screen.queryByText(principal.email)).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Use sign in instead' }));
    expect(await screen.findByLabelText('Password (required)')).toBeVisible();
    expect(owner.refresh).toHaveBeenCalledOnce();
  });

  it.each(['network', 'protocol'] as const)(
    'holds a %s projection failure until explicit retry',
    async (status) => {
      const owner = session(undefined, () => Promise.resolve({ status }));
      render(<Mounted owner={owner} initial="/" />);
      await act(() => owner.coordinator.restore());
      expect(await screen.findByText('Access check failed')).toBeVisible();
      expect(owner.load).toHaveBeenCalledOnce();
      expect(screen.queryByText(principal.email)).not.toBeInTheDocument();
      fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
      await waitFor(() => expect(owner.load).toHaveBeenCalledTimes(2));
      expect(owner.refresh).toHaveBeenCalledOnce();
    }
  );

  it('consumes permitted intended path once after login and discards denied intent', async () => {
    const owner = session();
    owner.intent.capture('/account/sessions');
    render(<Mounted owner={owner} initial="/login" />);
    await act(() => owner.coordinator.restore());
    expect(await screen.findByRole('heading', { name: 'Active Sessions' })).toBeVisible();
    expect(owner.intent.consume()).toBeNull();
  });

  it('rejects credential-bearing direct query before sanitizing history', async () => {
    window.history.replaceState(null, '', '/account?token=private-marker#cookie-marker');
    const owner = session();
    render(<Mounted owner={owner} initial="/account" />);
    expect(window.location.search).toBe('');
    expect(window.location.hash).toBe('');
    await act(() => owner.coordinator.restore());
    expect(await screen.findByRole('heading', { name: 'Account & Security' })).toBeVisible();
    expect(owner.intent.consume()).toBeNull();
    expect(document.body.textContent).not.toMatch(/private-marker|cookie-marker/);
  });

  it('clears intent and displays truthful uncertain logout without further restoration', async () => {
    const owner = session();
    owner.logout.mockResolvedValueOnce(apiFailure('network'));
    render(<Mounted owner={owner} initial="/" />);
    await act(() => owner.coordinator.restore());
    await screen.findByRole('heading', { name: 'Dashboard' });
    fireEvent.click(screen.getByRole('button', { name: 'User Menu' }));
    fireEvent.click(screen.getByRole('button', { name: 'Sign Out' }));
    expect(screen.queryByText(principal.email)).not.toBeInTheDocument();
    expect(await screen.findByText(/Server sign-out is unconfirmed/)).toBeVisible();
    expect(owner.refresh).toHaveBeenCalledOnce();
    expect(owner.logout).toHaveBeenCalledOnce();
  });
});
