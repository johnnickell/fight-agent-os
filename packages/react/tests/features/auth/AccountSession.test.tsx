import { StrictMode } from 'react';

import {
  apiFailure,
  createAccountSession,
  MemoryAccessToken,
  useAccountSession
} from '@fight-systems/react-foundation/account';
import { jsonResponse } from '@fixtures/activationFixtures';
import { deferred } from '@fixtures/apiFixtures';
import { principal } from '@fixtures/authorityFixtures';
import { loginRejected, loginSuccess } from '@fixtures/loginFixtures';
import { ApiClient } from '@fixtures/transport';
import { directoryPage, directoryResponse, directoryUser } from '@fixtures/userDirectoryFixtures';
import { act, renderHook } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import type { PermissionChange } from '@fight-systems/react-foundation/account';

const runtime = {
  schemaVersion: 2,
  apiBasePath: '/api/v1',
  appDebug: false,
  swaggerAvailable: false
} as const;

function setup() {
  const intent = { clear: vi.fn(), dispose: vi.fn() };
  const session = createAccountSession(runtime, () => intent);
  const restore = vi
    .spyOn(session.coordinator, 'restore')
    .mockResolvedValue(apiFailure('cancelled'));
  return { session, intent, restore };
}

describe('password change across account graphs', () => {
  it.each([
    'lost response',
    'invalid JSON',
    'document closed while pending',
    'definitive rejection',
    'storage unavailable'
  ])('preserves the correct admission after %s', async (failure) => {
    const pending = deferred<Response>();
    const post = vi.fn(() => {
      if (failure === 'lost response') return Promise.reject(new Error('Synthetic loss'));
      if (failure === 'document closed while pending') return pending.promise;
      if (failure === 'definitive rejection') {
        return Promise.resolve(
          jsonResponse({ status: 'fail', data: { message: 'State conflict.' } }, 409, false)
        );
      }
      return Promise.resolve(
        new Response('{', {
          headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }
        })
      );
    });
    const login = vi.fn(loginSuccess);
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      switch (input) {
        case '/api/v1/auth/csrf': {
          const expiry = Math.floor(Date.now() / 1000) + 900;
          return jsonResponse({ proof: `${expiry}.${'a'.repeat(64)}`, expires_at: expiry });
        }
        case '/api/v1/auth/refresh':
          return loginSuccess();
        case '/api/v1/auth/login':
          return login();
        case '/api/v1/auth/logout':
          return jsonResponse(null);
        case '/api/v1/me':
          return jsonResponse({
            user_id: principal.userId,
            email: principal.email,
            roles: principal.roles,
            permissions: principal.permissions
          });
        case '/api/v1/auth/password/change':
          return post();
        default:
          throw new Error('Unexpected account request');
      }
    });
    const create = () => createAccountSession(runtime, () => ({ clear() {}, dispose() {} }));
    const first = create();
    let reopened: ReturnType<typeof create> | undefined;
    const retire = (account: ReturnType<typeof create>) => {
      account.coordinator.dispose();
      account.authority.dispose();
    };
    const restore = async (account: ReturnType<typeof create>) => {
      expect(await account.coordinator.restore()).toMatchObject({ ok: true });
      await account.authority.load();
      expect(account.authority.getSnapshot()).toMatchObject({ status: 'authenticated' });
    };
    try {
      await restore(first);
      if (failure === 'storage unavailable') {
        vi.spyOn(Storage.prototype, 'setItem').mockImplementationOnce(() => {
          throw new DOMException('Storage full', 'QuotaExceededError');
        });
      }
      const submission = first.passwordChange.submit({});
      if (failure === 'storage unavailable') {
        expect(await submission).toEqual(apiFailure('network'));
        expect(post).not.toHaveBeenCalled();
      } else {
        expect(post).toHaveBeenCalledOnce();
        if (failure !== 'document closed while pending') {
          expect(await submission).toEqual(
            apiFailure(failure === 'definitive rejection' ? 'conflict' : 'uncertain')
          );
        }
      }
      retire(first);

      reopened = create();
      await restore(reopened);
      expect(login).not.toHaveBeenCalled();
      if (failure === 'definitive rejection' || failure === 'storage unavailable') {
        expect(reopened.passwordChange.unconfirmed()).toBe(false);
        post.mockResolvedValueOnce(jsonResponse({ changed: true }));
        expect(await reopened.passwordChange.submit({})).toMatchObject({ ok: true });
        expect(post).toHaveBeenCalledTimes(failure === 'definitive rejection' ? 2 : 1);
        return;
      }
      // A browser can abandon delivery before the original document handles the result.
      post.mockResolvedValueOnce(jsonResponse({ changed: true }));
      const repeat = await reopened.passwordChange.submit({});
      expect(post).toHaveBeenCalledOnce();
      expect(repeat).toEqual(apiFailure('uncertain'));
      expect(reopened.passwordChange.unconfirmed()).toBe(true);

      expect(await reopened.coordinator.logout()).toMatchObject({ ok: true });
      login.mockReturnValueOnce(loginRejected());
      expect(await reopened.coordinator.submit({}, false)).toMatchObject({ ok: false });
      expect(reopened.passwordChange.unconfirmed()).toBe(true);
      expect(await reopened.coordinator.submit({}, false)).toMatchObject({ ok: true });
      await reopened.authority.load();
      expect(reopened.passwordChange.unconfirmed()).toBe(false);
      expect(await reopened.passwordChange.submit({})).toMatchObject({ ok: true });
      expect(post).toHaveBeenCalledTimes(2);
    } finally {
      pending.resolve(new Response('{'));
      retire(first);
      if (reopened) retire(reopened);
      window.localStorage.clear();
    }
  });
});

describe('shared account refusal and invalidation policy', () => {
  it('does not send a protected raw JSON read without an access token', async () => {
    const fetch = vi.spyOn(globalThis, 'fetch');
    const { session } = setup();
    try {
      expect(
        await session.transport.getProtectedJson(
          '/reports/summary',
          () => true,
          new AbortController().signal
        )
      ).toEqual(apiFailure('authentication'));
      expect(fetch).not.toHaveBeenCalled();
    } finally {
      session.authority.dispose();
      session.coordinator.dispose();
    }
  });

  it('requests local session recovery rather than loading principal without an access token', async () => {
    const get = vi.spyOn(ApiClient.prototype, 'get');
    const { session, restore } = setup();
    try {
      await session.authority.load();
      expect(restore).toHaveBeenCalledOnce();
      expect(get).not.toHaveBeenCalled();
      expect(session.authority.getSnapshot()).toEqual({ status: 'error', reason: 'network' });
    } finally {
      session.authority.dispose();
      session.coordinator.dispose();
    }
  });

  it('uses the verified principal read without restoring when access is usable', async () => {
    vi.spyOn(MemoryAccessToken.prototype, 'getAccessToken').mockReturnValue('synthetic.token');
    const get = vi.spyOn(ApiClient.prototype, 'get').mockResolvedValue({
      ok: true,
      value: principal,
      correlationId: null
    });
    const { session, restore } = setup();
    try {
      await session.authority.load();
      expect(session.authority.getSnapshot()).toEqual({ status: 'authenticated', principal });
      expect(get).toHaveBeenCalledExactlyOnceWith('/me', expect.any(Function), {
        access: 'required',
        signal: expect.any(AbortSignal) as unknown
      });
      expect(restore).not.toHaveBeenCalled();
    } finally {
      session.authority.dispose();
      session.coordinator.dispose();
    }
  });

  it.each([
    ['users', 'authentication'],
    ['users', 'authorization'],
    ['invitations', 'authentication'],
    ['invitations', 'authorization'],
    ['sessions', 'authentication'],
    ['sessions', 'authorization']
  ] as const)('routes %s %s rejection to the matching owner', async (feature, kind) => {
    vi.spyOn(ApiClient.prototype, 'get').mockResolvedValue(apiFailure(kind));
    const { session, restore } = setup();
    const changed = vi.spyOn(session.coordinator, 'authorityChanged').mockImplementation(() => {});
    vi.spyOn(session.authority, 'getSnapshot').mockReturnValue({
      status: 'authenticated',
      principal: { ...principal, permissions: ['READ_USERS'] }
    });
    vi.spyOn(session.authority, 'captureScope').mockReturnValue({
      signal: new AbortController().signal,
      isCurrent: () => true
    });
    try {
      const result =
        feature === 'invitations'
          ? await session.invitations.load(principal.userId)
          : await session[feature].load();
      expect(result).toEqual(apiFailure(kind));
      expect(restore).toHaveBeenCalledTimes(kind === 'authentication' ? 1 : 0);
      expect(changed).toHaveBeenCalledTimes(kind === 'authorization' ? 1 : 0);
    } finally {
      session.authority.dispose();
      session.coordinator.dispose();
    }
  });

  it.each(['users', 'sessions', 'invitations'] as const)(
    'allows a replacement account to make a fresh %s read without replaying for the same account',
    async (feature) => {
      const first = { user_id: crypto.randomUUID(), email: 'first@example.test' };
      const second = { user_id: crypto.randomUUID(), email: 'second@example.test' };
      const target = directoryUser();
      let current = first;
      const retired = deferred<Response>();
      const reads = vi.fn((path: string): Response | Promise<Response> => {
        if (current === first) return directoryResponse(null, 403);
        if (path.startsWith('/api/v1/me/sessions?') || path.startsWith('/api/v1/users?'))
          return jsonResponse(directoryPage([]));
        if (path === `/api/v1/invitations/${target.user_id}`) return jsonResponse(null);
        if (path === `/api/v1/users/${target.user_id}`) return jsonResponse(target);
        throw new Error('Unexpected protected read');
      });
      vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
        if (input === '/api/v1/auth/csrf') {
          const expiry = Math.floor(Date.now() / 1000) + 900;
          return jsonResponse({ proof: `${expiry}.${'a'.repeat(64)}`, expires_at: expiry });
        }
        if (input === '/api/v1/auth/login') return loginSuccess();
        if (input === '/api/v1/auth/logout') return jsonResponse(null);
        if (input === '/api/v1/me') {
          return jsonResponse({
            ...current,
            roles: principal.roles,
            permissions: ['READ_USERS', 'READ_OWN_SESSIONS']
          });
        }
        if (typeof input !== 'string') throw new Error('Unexpected request');
        return reads(input);
      });
      const { session } = setup();
      const read = () =>
        feature === 'invitations'
          ? session.invitations.load(target.user_id)
          : session[feature].load();
      const signIn = async (account: typeof first) => {
        current = account;
        expect(await session.coordinator.submit({ email: account.email }, false)).toMatchObject({
          ok: true
        });
        await session.authority.load();
        expect(session.authority.getSnapshot()).toMatchObject({
          status: 'authenticated',
          principal: { userId: account.user_id }
        });
      };
      try {
        await signIn(first);
        reads.mockImplementationOnce(() => retired.promise);
        const pending = read();
        expect(await read()).toEqual(apiFailure('authorization'));
        await session.authority.load();
        expect(await read()).toEqual(apiFailure('authorization'));
        expect(reads).toHaveBeenCalledTimes(2);

        expect(await session.coordinator.logout()).toMatchObject({ ok: true });
        await signIn(second);
        retired.resolve(directoryResponse(null, 403));
        expect(await pending).toEqual(apiFailure('cancelled'));
        expect(reads).toHaveBeenCalledTimes(2);
        expect(await read()).toMatchObject({ ok: true });
        expect(reads).toHaveBeenCalledTimes(feature === 'invitations' ? 4 : 3);
      } finally {
        retired.resolve(directoryResponse(null, 403));
        session.coordinator.dispose();
        session.authority.dispose();
      }
    }
  );

  it.each(['authentication', 'authorization'] as const)(
    'routes issuance %s rejection to the matching owner',
    async (kind) => {
      vi.spyOn(ApiClient.prototype, 'mutate').mockResolvedValue(apiFailure(kind));
      const { session, restore } = setup();
      const changed = vi
        .spyOn(session.coordinator, 'authorityChanged')
        .mockImplementation(() => {});
      vi.spyOn(session.authority, 'getSnapshot').mockReturnValue({
        status: 'authenticated',
        principal: { ...principal, permissions: ['INVITE_USERS'] }
      });
      vi.spyOn(session.authority, 'captureScope').mockReturnValue({
        signal: new AbortController().signal,
        isCurrent: () => true
      });
      try {
        expect(await session.invitationIssuance.submit('recipient@example.test')).toEqual({
          kind: 'rejected',
          reason: kind
        });
        expect(restore).toHaveBeenCalledTimes(kind === 'authentication' ? 1 : 0);
        expect(changed).toHaveBeenCalledTimes(kind === 'authorization' ? 1 : 0);
      } finally {
        session.authority.dispose();
        session.coordinator.dispose();
      }
    }
  );

  it('invalidates only the issued target status and the directory after committed issuance', async () => {
    const userId = crypto.randomUUID();
    vi.spyOn(ApiClient.prototype, 'mutate').mockResolvedValue({
      ok: true,
      correlationId: null,
      value: { userId }
    });
    const { session } = setup();
    vi.spyOn(session.authority, 'getSnapshot').mockReturnValue({
      status: 'authenticated',
      principal: { ...principal, permissions: ['INVITE_USERS'] }
    });
    vi.spyOn(session.authority, 'captureScope').mockReturnValue({
      signal: new AbortController().signal,
      isCurrent: () => true
    });
    const directory = vi.fn();
    const target = vi.fn();
    const unrelated = vi.fn();
    const unsubscribes = [
      session.users.subscribe(directory),
      session.invitations.subscribe(userId, target),
      session.invitations.subscribe(crypto.randomUUID(), unrelated)
    ];
    try {
      expect(await session.invitationIssuance.submit('recipient@example.test')).toEqual({
        kind: 'accepted',
        userId
      });
      expect(directory).toHaveBeenCalledOnce();
      expect(target).toHaveBeenCalledOnce();
      expect(unrelated).not.toHaveBeenCalled();
    } finally {
      for (const unsubscribe of unsubscribes) unsubscribe();
      session.authority.dispose();
      session.coordinator.dispose();
    }
  });
});

describe('role permission batch invalidation', () => {
  it.each(['partial', 'no confirmation', 'access rejected', 'retired'] as const)(
    'keeps the session and peer refresh policy for %s',
    async (outcome) => {
      const post = vi.fn();
      const channels = new Set<TestChannel>();
      class TestChannel {
        onmessage: ((event: MessageEvent<unknown>) => void) | null = null;

        constructor() {
          channels.add(this);
        }

        postMessage(data: unknown) {
          post(data);
          for (const peer of channels) {
            if (peer !== this) peer.onmessage?.(new MessageEvent('message', { data }));
          }
        }

        close() {
          channels.delete(this);
        }
      }
      vi.stubGlobal('isSecureContext', true);
      vi.stubGlobal('BroadcastChannel', TestChannel);
      vi.spyOn(MemoryAccessToken.prototype, 'getAccessToken').mockReturnValue('synthetic.token');
      const roleId = crypto.randomUUID();
      const role = {
        roleId,
        name: 'ROLE_CUSTOM',
        managed: false,
        revision: `${crypto.randomUUID()}:1`
      };
      const changes = [
        'VIEW_DASHBOARD',
        'READ_PROJECTS',
        'REGISTER_PROJECTS'
      ].map<PermissionChange>((name) => ({
        kind: 'grant',
        permission: { permissionId: crypto.randomUUID(), tier: 'ADMIN_SAFE', managed: true, name }
      }));
      const second = deferred<Response>();
      const secondStarted = deferred<void>();
      const reply = (data: unknown, status = 200) =>
        new Response(JSON.stringify(data), {
          status,
          headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }
        });
      const settled = role.revision.replace(/:1$/, ':2');
      const noConfirmation = outcome === 'no confirmation';
      const authentication = outcome === 'access rejected';
      const writes: unknown[] = [];
      let fresh = principal;
      const me = vi.spyOn(ApiClient.prototype, 'get').mockResolvedValue({
        ok: true,
        value: fresh,
        correlationId: null
      });
      vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
        expect(typeof input).toBe('string');
        writes.push([input, init?.method, init?.body]);
        if (writes.length === 1 && !noConfirmation) {
          fresh = { ...principal, permissions: [] };
          me.mockResolvedValue({ ok: true, value: fresh, correlationId: null });
          return Promise.resolve(reply({ status: 'success', data: { revision: settled } }));
        }
        secondStarted.resolve();
        return second.promise;
      });
      const { session, restore } = setup();
      const { session: peer } = setup();
      try {
        await Promise.all([session.authority.load(), peer.authority.load()]);
        me.mockClear();
        const operation = session.customRoles.applyPermissions(role, changes, () => true);
        await expect(Promise.race([secondStarted.promise, operation])).resolves.toBeUndefined();
        if (outcome === 'retired') {
          await session.authority.signal('credentials-changed');
          me.mockClear();
        }
        if (authentication)
          second.resolve(
            reply({ status: 'fail', data: { message: 'Authentication required.' } }, 401)
          );
        else second.reject(new TypeError('Connection lost'));
        const expected = noConfirmation ? 1 : 2;
        expect(await operation).toMatchObject({
          attempted: expected,
          confirmed: expected - 1,
          failure: { ok: false, error: { kind: authentication ? 'authentication' : 'network' } }
        });
        expect(writes).toEqual(
          changes.slice(0, expected).map(({ permission }, index) => [
            `/api/v1/roles/${roleId}/permissions/${permission.permissionId}`,
            'PUT',
            JSON.stringify({
              confirm: true,
              expected_revision: index === 0 ? role.revision : settled
            })
          ])
        );
        expect(restore).toHaveBeenCalledTimes(authentication ? 1 : 0);
        if (outcome === 'partial') {
          expect(post).toHaveBeenCalledExactlyOnceWith(
            expect.objectContaining({ kind: 'authority-changed' })
          );
          expect(me).toHaveBeenCalledTimes(2);
          await peer.authority.load();
          expect(me).toHaveBeenCalledTimes(2);
          expect(peer.authority.getSnapshot()).toEqual({
            status: 'authenticated',
            principal: fresh
          });
        } else {
          expect(post).not.toHaveBeenCalled();
          expect(me).toHaveBeenCalledTimes(noConfirmation ? 1 : 0);
          expect(peer.authority.getSnapshot()).toEqual({ status: 'authenticated', principal });
        }
      } finally {
        for (const owner of [session, peer]) {
          owner.coordinator.dispose();
          owner.authority.dispose();
        }
      }
    }
  );
});

describe('account document lifecycle', () => {
  it('restores through a live graph after Strict Mode replays the mount effect', async () => {
    const get = vi.spyOn(ApiClient.prototype, 'get').mockResolvedValue(apiFailure('network'));
    const dispose = vi.fn();
    const create = vi.fn(() => createAccountSession(runtime, () => ({ clear: vi.fn(), dispose })));
    const { result, unmount } = renderHook(() => useAccountSession(create), {
      wrapper: StrictMode
    });
    const session = result.current.session;
    if (!session) throw new Error('Expected a mounted session');
    expect(create).toHaveBeenCalledTimes(2);
    expect(dispose).toHaveBeenCalledOnce();
    await act(async () => {
      expect(await session.coordinator.restore()).not.toEqual(apiFailure('cancelled'));
    });
    expect(get).toHaveBeenCalled();

    unmount();
    expect(dispose).toHaveBeenCalledTimes(2);
    expect(await session.coordinator.restore()).toEqual(apiFailure('cancelled'));
  });

  it('pauses a hidden document and resumes once when it becomes visible', () => {
    const hidden = vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
    const { session, restore } = setup();
    const pause = vi.spyOn(session.coordinator, 'pause');
    const resume = vi.spyOn(session.coordinator, 'resume');
    const foreground = vi.spyOn(session.authority, 'setForeground');
    const { unmount } = renderHook(() => useAccountSession(() => session));
    expect(pause).toHaveBeenCalledOnce();
    expect(foreground).toHaveBeenLastCalledWith(false);
    expect(restore).toHaveBeenCalledOnce();

    void act(() => window.dispatchEvent(new Event('focus')));
    expect(resume).not.toHaveBeenCalled();
    hidden.mockReturnValue(false);
    void act(() => {
      document.dispatchEvent(new Event('visibilitychange'));
      window.dispatchEvent(new Event('focus'));
    });
    expect(resume).toHaveBeenCalledOnce();
    expect(foreground).toHaveBeenLastCalledWith(true);

    hidden.mockReturnValue(true);
    void act(() => document.dispatchEvent(new Event('visibilitychange')));
    expect(pause).toHaveBeenCalledTimes(2);
    expect(foreground).toHaveBeenLastCalledWith(false);
    unmount();
  });

  it('retires immediately on pagehide and stops listening to foreground changes', () => {
    const hidden = vi.spyOn(document, 'hidden', 'get').mockReturnValue(false);
    const { session, intent } = setup();
    const retireCoordinator = vi.spyOn(session.coordinator, 'dispose');
    const retireAuthority = vi.spyOn(session.authority, 'dispose');
    const clearSchemas = vi.spyOn(session.schemas, 'clear');
    const foreground = vi.spyOn(session.authority, 'setForeground');
    const { result } = renderHook(() => useAccountSession(() => session));
    expect(result.current.retired).toBe(false);

    void act(() => window.dispatchEvent(new Event('pagehide')));
    expect(result.current.retired).toBe(true);
    expect(result.current.session).toBeNull();
    expect(intent.dispose).toHaveBeenCalledOnce();
    expect(retireCoordinator).toHaveBeenCalledOnce();
    expect(retireAuthority).toHaveBeenCalledOnce();
    expect(clearSchemas).toHaveBeenCalledOnce();

    foreground.mockClear();
    hidden.mockReturnValue(true);
    void act(() => document.dispatchEvent(new Event('visibilitychange')));
    expect(foreground).not.toHaveBeenCalled();
  });
});

describe('public account realtime grant', () => {
  function tokenFor(claims: Record<string, unknown>) {
    const payload = btoa(JSON.stringify(claims))
      .replaceAll('+', '-')
      .replaceAll('/', '_')
      .replace(/=+$/, '');
    return `header.${payload}.signature`;
  }

  function access(claims: Record<string, unknown>) {
    return jsonResponse({
      access_token: tokenFor(claims),
      issued_at: 1000,
      expires_at: 1900
    });
  }

  function mockGrantRequests() {
    const login = vi.fn<() => Response | Promise<Response>>(() =>
      access({ rtt: 'synthetic-first' })
    );
    const refresh = vi.fn<() => Response | Promise<Response>>();
    const fetch = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      switch (input) {
        case '/api/v1/auth/csrf': {
          const expiry = Math.floor(Date.now() / 1000) + 900;
          return jsonResponse({ proof: `${expiry}.${'a'.repeat(64)}`, expires_at: expiry });
        }
        case '/api/v1/auth/login':
          return login();
        case '/api/v1/auth/refresh':
          return refresh();
        case '/api/v1/auth/logout':
          return jsonResponse(null);
        case '/api/v1/me':
          return jsonResponse({
            user_id: principal.userId,
            email: principal.email,
            roles: principal.roles,
            permissions: principal.permissions
          });
        default:
          throw new Error('Unexpected account request');
      }
    });
    return { fetch, login, refresh };
  }

  function liveSession(requests = mockGrantRequests(), realtimeRenewalLeadMs?: number) {
    const { authority, coordinator, transport } = createAccountSession(
      runtime,
      () => ({ clear: vi.fn(), dispose: vi.fn() }),
      realtimeRenewalLeadMs === undefined ? {} : { realtimeRenewalLeadMs }
    );
    const { getRealtimeGrant, subscribeRealtimeGrant } = coordinator;
    const observed: (string | null)[] = [];
    const unsubscribe = subscribeRealtimeGrant(() => observed.push(getRealtimeGrant()));
    return {
      ...requests,
      coordinator,
      transport,
      getRealtimeGrant,
      observed,
      unsubscribe,
      signIn: () => coordinator.submit({ email: principal.email }, false),
      dispose: () => {
        coordinator.dispose();
        authority.dispose();
      }
    };
  }

  it('reads and follows only grant changes through login and refresh without requesting anything itself', async () => {
    const session = liveSession();
    try {
      expect(session.getRealtimeGrant()).toBeNull();
      expect(session.observed).toEqual([]);
      expect(session.fetch).not.toHaveBeenCalled();
      expect(await session.signIn()).toMatchObject({ ok: true });
      expect(session.getRealtimeGrant()).toBe('synthetic-first');

      session.refresh.mockReturnValueOnce(access({ rtt: 'synthetic-first', other: 'changed' }));
      expect(await session.coordinator.restore()).toMatchObject({ ok: true });
      expect(session.observed).toEqual(['synthetic-first']);

      session.refresh.mockReturnValueOnce(access({ rtt: 'synthetic-next' }));
      expect(await session.coordinator.restore()).toMatchObject({ ok: true });
      expect(session.getRealtimeGrant()).toBe('synthetic-next');

      session.refresh.mockReturnValueOnce(access({}));
      expect(await session.coordinator.restore()).toMatchObject({ ok: true });
      expect(session.getRealtimeGrant()).toBeNull();
      expect(session.observed).toEqual(['synthetic-first', 'synthetic-next', null]);

      session.unsubscribe();
      session.refresh.mockReturnValueOnce(access({ rtt: 'synthetic-later' }));
      expect(await session.coordinator.restore()).toMatchObject({ ok: true });
      expect(session.getRealtimeGrant()).toBe('synthetic-later');
      expect(session.observed).toHaveLength(3);
      expect(session.refresh).toHaveBeenCalledTimes(4);
    } finally {
      session.dispose();
    }
  });

  it('preserves the grant during a pending or failed recoverable refresh, then clears on terminal rejection', async () => {
    const session = liveSession();
    const started = deferred<undefined>();
    const response = deferred<Response>();
    try {
      expect(await session.signIn()).toMatchObject({ ok: true });
      session.refresh.mockImplementationOnce(() => {
        started.resolve(undefined);
        return response.promise;
      });
      const pending = session.coordinator.restore();
      await started.promise;
      expect(session.getRealtimeGrant()).toBe('synthetic-first');
      response.resolve(jsonResponse({ status: 'error', message: 'Unavailable' }, 503, false));
      expect(await pending).toMatchObject({ ok: false });
      expect(session.coordinator.getSnapshot()).toEqual({ status: 'network-degraded' });
      expect(session.getRealtimeGrant()).toBe('synthetic-first');
      expect(session.observed).toEqual(['synthetic-first']);

      session.refresh.mockReturnValueOnce(loginRejected());
      expect(await session.coordinator.restore()).toEqual(apiFailure('authentication'));
      expect(session.coordinator.getSnapshot()).toEqual({ status: 'terminal' });
      expect(session.getRealtimeGrant()).toBeNull();
      expect(session.observed).toEqual(['synthetic-first', null]);
    } finally {
      session.dispose();
    }
  });

  function usePeerChannels({
    omitRequests = false,
    deferNotice,
    inspect
  }: {
    omitRequests?: boolean;
    deferNotice?: (notice: { sender: string; kind: string }, deliver: () => void) => void;
    inspect?: (notice: { sender: string; kind: string; round?: string }) => void;
  } = {}) {
    const channels = new Set<TestChannel>();
    class TestChannel {
      onmessage: ((event: MessageEvent<unknown>) => void) | null = null;

      constructor() {
        channels.add(this);
      }

      postMessage(data: unknown) {
        const notice = data as { sender: string; kind: string; round?: string };
        inspect?.(notice);
        if (omitRequests && notice.kind === 'request') return;
        const deliver = () => {
          for (const peer of channels) {
            if (peer !== this)
              queueMicrotask(() => peer.onmessage?.(new MessageEvent('message', { data })));
          }
        };
        if (deferNotice && (notice.kind === 'invalidate' || notice.kind === 'refresh-started'))
          deferNotice(notice, deliver);
        else deliver();
      }

      close() {
        channels.delete(this);
      }
    }
    vi.stubGlobal('isSecureContext', true);
    vi.stubGlobal('BroadcastChannel', TestChannel);
    return TestChannel;
  }

  const unavailable = () => jsonResponse({ status: 'error', message: 'Unavailable' }, 503, false);
  const issued = 1_800_000_000_000;
  const binding = {
    issued_at: issued,
    expires_at: issued + 60_000,
    session: 'session-one',
    principal: 'principal-one',
    audience: 'hub-one',
    topics: 'topic-set-one'
  };
  const bound = (rtt: string, metadata: unknown = binding) => ({ rtt, rtt_binding: metadata });

  function startClock() {
    vi.useFakeTimers({ toFake: ['Date', 'performance', 'setTimeout', 'clearTimeout'] });
    vi.setSystemTime(issued);
    vi.stubGlobal('isSecureContext', false);
  }

  it('uses the issuer deadline across tabs and ignores an otherwise usable peer reply once due', async () => {
    startClock();
    usePeerChannels();
    const requests = mockGrantRequests();
    const defaultTab = liveSession(requests);
    let activeTab: ReturnType<typeof liveSession> | undefined;
    try {
      requests.login.mockReturnValueOnce(access(bound('synthetic-first')));
      expect(await defaultTab.signIn()).toMatchObject({ ok: true });
      await vi.advanceTimersByTimeAsync(30_000);
      activeTab = liveSession(requests, 10_000);
      const ready = activeTab.coordinator.restore();
      await vi.advanceTimersByTimeAsync(50);
      expect(await ready).toMatchObject({ ok: true });
      expect(activeTab.getRealtimeGrant()).toBe('synthetic-first');
      expect(requests.refresh).not.toHaveBeenCalled();

      requests.refresh.mockImplementation(() =>
        access(
          bound('synthetic-next', {
            ...binding,
            issued_at: issued + 50_000,
            expires_at: issued + 110_000
          })
        )
      );
      await vi.advanceTimersByTimeAsync(19_949);
      expect(requests.refresh).not.toHaveBeenCalled();
      await vi.advanceTimersByTimeAsync(101);
      expect(requests.refresh).toHaveBeenCalledOnce();
      expect(activeTab.getRealtimeGrant()).toBe('synthetic-next');
      expect(defaultTab.getRealtimeGrant()).toBe('synthetic-next');
    } finally {
      activeTab?.dispose();
      defaultTab.dispose();
      vi.useRealTimers();
    }
  });

  it.each([true, false])('reevaluates on resume only when opted in (%s)', async (optIn) => {
    startClock();
    const requests = mockGrantRequests();
    const session = liveSession(requests, optIn ? 10_000 : undefined);
    try {
      requests.login.mockReturnValueOnce(access(bound('synthetic-first')));
      requests.refresh.mockImplementation(() =>
        access(
          bound('synthetic-next', {
            ...binding,
            issued_at: issued + 55_000,
            expires_at: issued + 115_000
          })
        )
      );
      expect(await session.signIn()).toMatchObject({ ok: true });
      session.coordinator.pause();
      await vi.advanceTimersByTimeAsync(55_000);
      expect(requests.refresh).not.toHaveBeenCalled();
      session.coordinator.resume();
      await vi.advanceTimersByTimeAsync(1);
      expect(requests.refresh).toHaveBeenCalledTimes(optIn ? 1 : 0);
    } finally {
      session.dispose();
      vi.useRealTimers();
    }
  });

  it('compares only distinct live handles from this session and rejects expired or copied handles', async () => {
    startClock();
    const session = liveSession();
    const { captureRealtimeGrant, canOverlapRealtimeGrants } = session.coordinator;
    try {
      expect(captureRealtimeGrant()).toBeNull();
      session.login.mockReturnValueOnce(access(bound('synthetic-first')));
      expect(await session.signIn()).toMatchObject({ ok: true });
      const first = captureRealtimeGrant();
      expect(first).toEqual({ credential: 'synthetic-first' });
      session.refresh.mockReturnValueOnce(
        access(
          bound('synthetic-next', {
            ...binding,
            expires_at: issued + 120_000
          })
        )
      );
      expect(await session.coordinator.restore()).toMatchObject({ ok: true });
      const next = captureRealtimeGrant();
      expect(canOverlapRealtimeGrants(first, next)).toBe(true);
      expect(canOverlapRealtimeGrants(next, next)).toBe(false);
      expect(canOverlapRealtimeGrants(null, next)).toBe(false);
      expect(canOverlapRealtimeGrants({ credential: 'synthetic-first' }, next)).toBe(false);
      await vi.advanceTimersByTimeAsync(60_000);
      expect(captureRealtimeGrant()).toBe(next);
      expect(canOverlapRealtimeGrants(first, next)).toBe(false);
    } finally {
      session.dispose();
      vi.useRealTimers();
    }
  });

  it.each(['session', 'principal', 'audience', 'topics', 'missing', 'invalid'] as const)(
    'rejects overlap after %s binding changes',
    async (field) => {
      startClock();
      const session = liveSession();
      const { captureRealtimeGrant, canOverlapRealtimeGrants } = session.coordinator;
      try {
        session.login.mockReturnValueOnce(access(bound('synthetic-first')));
        expect(await session.signIn()).toMatchObject({ ok: true });
        const first = captureRealtimeGrant();
        const metadata =
          field === 'missing'
            ? null
            : field === 'invalid'
              ? { ...binding, expires_at: 'tomorrow' }
              : { ...binding, [field]: 'changed' };
        session.refresh.mockReturnValueOnce(access(bound('synthetic-next', metadata)));
        expect(await session.coordinator.restore()).toMatchObject({ ok: true });
        expect(session.getRealtimeGrant()).toBe('synthetic-next');
        const next = captureRealtimeGrant();
        if (field === 'missing' || field === 'invalid') expect(next).toBeNull();
        else expect(next).not.toBeNull();
        expect(canOverlapRealtimeGrants(first, next)).toBe(false);
      } finally {
        session.dispose();
        vi.useRealTimers();
      }
    }
  );

  it.each(['sign-out', 'peer replacement'] as const)(
    'retires overlap on %s even with a late peer reply',
    async (reason) => {
      startClock();
      let round: string | undefined;
      const Peer = usePeerChannels({
        inspect(notice) {
          if (notice.kind === 'request') round = notice.round;
        }
      });
      const peer = new Peer();
      const requests = mockGrantRequests();
      const session = liveSession(requests, 10_000);
      const { captureRealtimeGrant, canOverlapRealtimeGrants } = session.coordinator;
      const sender = crypto.randomUUID().replaceAll('-', '');
      try {
        requests.login.mockReturnValueOnce(access(bound('synthetic-first')));
        expect(await session.signIn()).toMatchObject({ ok: true });
        const first = captureRealtimeGrant();
        requests.refresh.mockReturnValueOnce(access(bound('synthetic-next')));
        const renewal = session.coordinator.restore();
        await vi.advanceTimersByTimeAsync(50);
        expect(await renewal).toMatchObject({ ok: true });
        const next = captureRealtimeGrant();
        expect(canOverlapRealtimeGrants(first, next)).toBe(true);
        const pending = session.coordinator.restore();
        const lateRound = round;
        expect(lateRound).toBeDefined();
        if (reason === 'sign-out') await session.coordinator.logout();
        else peer.postMessage({ version: 1, kind: 'invalidate', sender, sequence: 1 });
        peer.postMessage({
          version: 1,
          kind: 'token',
          sender,
          sequence: 2,
          round: lateRound,
          token: tokenFor(bound('synthetic-late')),
          remaining: 700_000
        });
        requests.refresh.mockImplementation(unavailable);
        await vi.advanceTimersByTimeAsync(100);
        expect(await pending).toMatchObject({ ok: false });
        expect(captureRealtimeGrant()).toBeNull();
        expect(canOverlapRealtimeGrants(first, next)).toBe(false);
      } finally {
        session.dispose();
        peer.close();
        vi.useRealTimers();
      }
    }
  );

  it.each([true, false])('captures a replacement peer grant (%s)', async (optIn) => {
    startClock();
    let round: string | undefined;
    let deliverLogin: (() => void) | undefined;
    const Peer = usePeerChannels({
      deferNotice(notice, deliver) {
        if (notice.kind === 'invalidate') deliverLogin = deliver;
      },
      inspect(notice) {
        if (notice.kind === 'request') round = notice.round;
      }
    });
    const history = new Peer();
    const requests = mockGrantRequests();
    const follower = liveSession(requests, optIn ? 10_000 : undefined);
    const issuer = liveSession(requests);
    const { captureRealtimeGrant, canOverlapRealtimeGrants } = follower.coordinator;
    const replacement = { ...binding, session: 'session-two', principal: 'principal-two' };
    try {
      requests.login.mockReturnValueOnce(access(bound('synthetic-first')));
      expect(await follower.signIn()).toMatchObject({ ok: true });
      const first = captureRealtimeGrant();
      expect(first).not.toBeNull();
      const pending = follower.coordinator.restore();
      const retiredRound = round;
      expect(retiredRound).toBeDefined();
      requests.login.mockReturnValueOnce(access(bound('synthetic-replacement', replacement)));
      expect(await issuer.signIn()).toMatchObject({ ok: true });
      if (!deliverLogin) throw new Error('Expected a peer login notice');
      deliverLogin();
      history.postMessage({
        version: 1,
        kind: 'token',
        sender: crypto.randomUUID().replaceAll('-', ''),
        sequence: 1,
        round: retiredRound,
        token: tokenFor(bound('synthetic-late')),
        remaining: 700_000
      });
      await vi.advanceTimersByTimeAsync(50);
      expect(await pending).toMatchObject({ ok: true });
      expect(requests.refresh).not.toHaveBeenCalled();
      expect(follower.getRealtimeGrant()).toBe('synthetic-replacement');
      expect(follower.observed).not.toContain('synthetic-late');
      const current = captureRealtimeGrant();
      expect(current).toEqual({ credential: 'synthetic-replacement' });

      issuer.dispose();
      requests.refresh.mockReturnValueOnce(
        access(
          bound('synthetic-next', {
            ...replacement,
            issued_at: issued + 50_000,
            expires_at: issued + 110_000
          })
        )
      );
      await vi.advanceTimersByTimeAsync(49_949);
      expect(requests.refresh).not.toHaveBeenCalled();
      await vi.advanceTimersByTimeAsync(101);
      expect(requests.refresh).toHaveBeenCalledTimes(optIn ? 1 : 0);
      if (!optIn) {
        const renewal = follower.coordinator.restore();
        await vi.advanceTimersByTimeAsync(50);
        expect(await renewal).toMatchObject({ ok: true });
      }
      const next = captureRealtimeGrant();
      expect(canOverlapRealtimeGrants(current, next)).toBe(true);
      expect(canOverlapRealtimeGrants(first, next)).toBe(false);
    } finally {
      issuer.dispose();
      follower.dispose();
      history.close();
      vi.useRealTimers();
    }
  });

  it('keeps comparison fenced when a different peer answers the replacement challenge', async () => {
    startClock();
    let round: string | undefined;
    const Peer = usePeerChannels({
      inspect(notice) {
        if (notice.kind === 'request') round = notice.round;
      }
    });
    const history = new Peer();
    const requests = mockGrantRequests();
    const follower = liveSession(requests);
    const issuer = liveSession(requests);
    const login = deferred<Response>();
    try {
      requests.login.mockReturnValueOnce(access(bound('synthetic-first')));
      expect(await follower.signIn()).toMatchObject({ ok: true });
      const pending = follower.coordinator.restore();
      const retiredRound = round;
      requests.login.mockReturnValueOnce(login.promise);
      const replacing = issuer.signIn();
      await Promise.resolve();
      expect(round).toBeDefined();
      expect(round).not.toBe(retiredRound);
      history.postMessage({
        version: 1,
        kind: 'token',
        sender: crypto.randomUUID().replaceAll('-', ''),
        sequence: 1,
        round,
        token: tokenFor(bound('synthetic-unconfirmed')),
        remaining: 700_000
      });
      await vi.advanceTimersByTimeAsync(50);
      expect(await pending).toMatchObject({ ok: true });
      expect(requests.refresh).not.toHaveBeenCalled();
      expect(follower.getRealtimeGrant()).toBe('synthetic-unconfirmed');
      expect(follower.coordinator.captureRealtimeGrant()).toBeNull();
      login.resolve(unavailable());
      expect(await replacing).toMatchObject({ ok: false });
    } finally {
      login.resolve(unavailable());
      issuer.dispose();
      follower.dispose();
      history.close();
      vi.useRealTimers();
    }
  });

  it('keeps the 2048-character limit with bindings on both local and peer delivery', async () => {
    startClock();
    const Peer = usePeerChannels({
      inspect({ kind, round }) {
        if (kind === 'request') challenge = round;
      }
    });
    let challenge: string | undefined;
    const peer = new Peer();
    const requests = mockGrantRequests();
    const session = liveSession(requests);
    let restoringTab: ReturnType<typeof liveSession> | undefined;
    const { captureRealtimeGrant, canOverlapRealtimeGrants } = session.coordinator;
    const claims = (length: number) => ({ ...bound('synthetic-bounded'), pad: 'a'.repeat(length) });
    const exact = Array.from({ length: 2048 }, (_, size) => size).find(
      (size) => tokenFor(claims(size)).length === 2048
    );
    try {
      if (exact === undefined) throw new Error('Fixture cannot produce the exact boundary');
      const oversized = claims(exact + 1);
      expect(tokenFor(oversized).length).toBeGreaterThan(2048);
      requests.login.mockReturnValueOnce(access(claims(exact)));
      expect(await session.signIn()).toMatchObject({ ok: true });
      expect(captureRealtimeGrant()).not.toBeNull();
      restoringTab = liveSession(requests);
      const restore = restoringTab.coordinator.restore();
      await vi.advanceTimersByTimeAsync(50);
      expect(await restore).toMatchObject({ ok: true });
      expect(restoringTab.coordinator.captureRealtimeGrant()).not.toBeNull();
      expect(requests.refresh).not.toHaveBeenCalled();
      restoringTab.dispose();
      const previous = captureRealtimeGrant();
      const rejected = session.coordinator.restore();
      expect(challenge).toBeDefined();
      peer.postMessage({
        version: 1,
        kind: 'token',
        sender: crypto.randomUUID().replaceAll('-', ''),
        sequence: 1,
        round: challenge,
        token: tokenFor(oversized),
        remaining: 700_000
      });
      requests.refresh.mockReturnValueOnce(access(oversized));
      await vi.advanceTimersByTimeAsync(50);
      expect(await rejected).toMatchObject({ ok: false });
      expect(requests.refresh).toHaveBeenCalledOnce();
      expect(canOverlapRealtimeGrants(previous, { credential: 'synthetic-bounded' })).toBe(false);
    } finally {
      restoringTab?.dispose();
      session.dispose();
      peer.close();
      vi.useRealTimers();
    }
  });

  it.each([0, 64])('keeps the grant after %i prior senders and a peer refresh', async (count) => {
    // Withhold the initial token challenge so the peer actually sends a refresh notice.
    usePeerChannels({ omitRequests: true });
    const requests = mockGrantRequests();
    const recipient = liveSession(requests);
    const peer = liveSession(requests);
    const recipientStarted = deferred<void>();
    const peerResponse = deferred<Response>();
    const recipientResponse = deferred<Response>();
    try {
      expect(await recipient.signIn()).toMatchObject({ ok: true });
      expect(recipient.coordinator.getSnapshot()).toEqual({ status: 'authenticated' });
      for (let index = 0; index < count; index++) {
        const sibling = liveSession(requests);
        sibling.coordinator.authorityChanged();
        sibling.dispose();
      }
      requests.refresh.mockReturnValueOnce(peerResponse.promise).mockImplementationOnce(() => {
        recipientStarted.resolve();
        return recipientResponse.promise;
      });
      const pendingPeer = peer.coordinator.restore();
      await recipientStarted.promise;
      expect(recipient.coordinator.getSnapshot()).toEqual({ status: 'restoring' });
      expect(recipient.getRealtimeGrant()).toBe('synthetic-first');
      expect(recipient.observed).toEqual(['synthetic-first']);
      expect(
        await recipient.transport.getProtectedJson(
          '/reports/summary',
          () => true,
          new AbortController().signal
        )
      ).toEqual(apiFailure('authentication'));

      const pendingRecipient = recipient.coordinator.restore();
      peerResponse.resolve(unavailable());
      recipientResponse.resolve(unavailable());
      expect(await pendingPeer).toMatchObject({ ok: false });
      expect(await pendingRecipient).toMatchObject({ ok: false });
      expect(recipient.coordinator.getSnapshot()).toEqual({ status: 'network-degraded' });
      expect(recipient.getRealtimeGrant()).toBe('synthetic-first');
      expect(recipient.observed).toEqual(['synthetic-first']);

      requests.refresh.mockReturnValueOnce(access({}));
      expect(await recipient.coordinator.restore()).toMatchObject({ ok: true });
      expect(recipient.getRealtimeGrant()).toBeNull();
      expect(recipient.observed).toEqual(['synthetic-first', null]);
    } finally {
      recipient.dispose();
      peer.dispose();
      peerResponse.resolve(unavailable());
      recipientResponse.resolve(unavailable());
    }
  });

  it('keeps the grant through interleaved peer refresh notices at replay capacity', async () => {
    const notices = new Map<string, (() => void)[]>();
    const PeerChannel = usePeerChannels({
      omitRequests: true,
      deferNotice: ({ sender }, deliver) => {
        const pending = notices.get(sender) ?? [];
        pending.push(deliver);
        notices.set(sender, pending);
      }
    });
    const requests = mockGrantRequests();
    requests.refresh.mockImplementation(unavailable);
    const recipient = liveSession(requests);
    const history = new PeerChannel();
    const peers: ReturnType<typeof liveSession>[] = [];
    try {
      expect(await recipient.signIn()).toMatchObject({ ok: true });
      notices.clear(); // Observe only notices from the refreshes below, not the initial login.
      for (let index = 0; index < 64; index++) {
        history.postMessage({
          version: 1,
          sender: crypto.randomUUID().replaceAll('-', ''),
          sequence: 1,
          kind: 'authority-changed'
        });
      }
      for (let index = 0; index < 65; index++) peers.push(liveSession(requests));
      await Promise.all(
        peers.map(async (peer) => {
          expect(await peer.coordinator.restore()).toMatchObject({ ok: false });
          peer.dispose();
        })
      );
      expect(notices.size).toBe(65);

      // Deliver each sender's first notice before any follow-up, preserving order within each sender.
      for (const [first] of notices.values()) first?.();
      await Promise.resolve();
      expect(recipient.getRealtimeGrant()).toBe('synthetic-first');
      expect(
        await recipient.transport.getProtectedJson(
          '/reports/summary',
          () => true,
          new AbortController().signal
        )
      ).toEqual(apiFailure('authentication'));
      const pendingRecipient = recipient.coordinator.restore();
      for (const [, ...remaining] of notices.values()) for (const deliver of remaining) deliver();
      expect(await pendingRecipient).toMatchObject({ ok: false });
      expect(recipient.coordinator.getSnapshot()).toEqual({ status: 'network-degraded' });
      expect(recipient.getRealtimeGrant()).toBe('synthetic-first');
      expect(recipient.observed).toEqual(['synthetic-first']);
      expect([...notices.values()].every((pending) => pending.length === 1)).toBe(true);
    } finally {
      history.close();
      recipient.dispose();
      for (const peer of peers) peer.dispose();
    }
  });

  it('clears a retained grant on an ambiguous legacy notice', async () => {
    const LegacyPeer = usePeerChannels();
    const session = liveSession();
    const legacyPeer = new LegacyPeer();
    try {
      expect(await session.signIn()).toMatchObject({ ok: true });
      session.refresh.mockImplementationOnce(unavailable);
      expect(await session.coordinator.restore()).toMatchObject({ ok: false });
      expect(session.getRealtimeGrant()).toBe('synthetic-first');
      const cleared = deferred<void>();
      session.coordinator.subscribeRealtimeGrant(cleared.resolve);
      legacyPeer.postMessage({
        version: 1,
        sender: crypto.randomUUID().replaceAll('-', ''),
        sequence: 2,
        kind: 'invalidate'
      });
      await cleared.promise;
      expect(session.getRealtimeGrant()).toBeNull();
      expect(session.observed).toEqual(['synthetic-first', null]);
      expect(session.refresh).toHaveBeenCalledOnce();
    } finally {
      legacyPeer.close();
      session.dispose();
    }
  });

  it.each(['failed', 'pending'] as const)(
    'retires the previous grant on peer replacement with a %s local refresh',
    async (status) => {
      usePeerChannels();
      const requests = mockGrantRequests();
      const first = liveSession(requests);
      const peer = liveSession(requests);
      const started = deferred<void>();
      const response = deferred<Response>();
      const loginStarted = deferred<void>();
      const loginResponse = deferred<Response>();
      try {
        expect(await first.signIn()).toMatchObject({ ok: true });
        requests.refresh.mockImplementationOnce(() => {
          started.resolve();
          return response.promise;
        });
        const pending = first.coordinator.restore();
        await started.promise;
        if (status === 'failed') {
          response.resolve(unavailable());
          expect(await pending).toMatchObject({ ok: false });
          expect(first.coordinator.getSnapshot()).toEqual({ status: 'network-degraded' });

          requests.refresh.mockImplementationOnce(unavailable);
          expect(await peer.coordinator.restore()).toMatchObject({ ok: false });
          expect(first.coordinator.getSnapshot()).toEqual({ status: 'network-degraded' });
          expect(requests.refresh).toHaveBeenCalledTimes(2);
        }
        expect(first.getRealtimeGrant()).toBe('synthetic-first');
        expect(first.observed).toEqual(['synthetic-first']);

        requests.login.mockImplementationOnce(() => {
          loginStarted.resolve();
          return loginResponse.promise;
        });
        const replacement = peer.coordinator.submit({ email: 'replacement@example.test' }, false);
        await loginStarted.promise;
        expect(first.getRealtimeGrant()).toBeNull();
        expect(first.observed).toEqual(['synthetic-first', null]);

        if (status === 'pending') {
          response.resolve(access({ rtt: 'synthetic-late' }));
          expect(await pending).toMatchObject({ ok: false });
          expect(first.getRealtimeGrant()).toBeNull();
          expect(first.observed).toEqual(['synthetic-first', null]);
        }
        loginResponse.resolve(access({ rtt: 'synthetic-replacement' }));
        expect(await replacement).toMatchObject({ ok: true });
        expect(peer.getRealtimeGrant()).toBe('synthetic-replacement');
        expect(requests.refresh).toHaveBeenCalledTimes(status === 'failed' ? 2 : 1);
      } finally {
        first.dispose();
        peer.dispose();
        response.resolve(unavailable());
        loginResponse.resolve(unavailable());
      }
    }
  );

  it('notifies only eligible subscriptions and honors an unsubscribe during delivery', async () => {
    const session = liveSession();
    const late = vi.fn();
    const removed = vi.fn();
    const subscribe = session.coordinator.subscribeRealtimeGrant;
    try {
      const stopFirst = subscribe(() => {
        stopFirst();
        stopRemoved();
        subscribe(late);
        subscribe(removed);
      });
      const stopRemoved = subscribe(removed);
      expect(await session.signIn()).toMatchObject({ ok: true });
      expect(late).not.toHaveBeenCalled();
      expect(removed).not.toHaveBeenCalled();

      session.refresh.mockReturnValueOnce(access({ rtt: 'synthetic-next' }));
      expect(await session.coordinator.restore()).toMatchObject({ ok: true });
      expect(late).toHaveBeenCalledOnce();
      expect(removed).toHaveBeenCalledOnce();
    } finally {
      session.dispose();
    }
  });

  it.each(['logout', 'dispose'] as const)(
    'clears immediately on %s despite a throwing observer',
    async (end) => {
      const session = liveSession();
      try {
        session.coordinator.subscribeRealtimeGrant(() => {
          throw new Error('Host observer failed');
        });
        expect(await session.signIn()).toMatchObject({ ok: true });
        const result = session.coordinator[end]();
        expect(session.getRealtimeGrant()).toBeNull();
        expect(session.observed).toEqual(['synthetic-first', null]);
        if (result) expect(await result).toMatchObject({ ok: true });
      } finally {
        session.dispose();
      }
    }
  );

  it.each([() => access({ rtt: 42 }), loginSuccess])(
    'treats unusable optional claim data as absent without rejecting the session',
    async (unusable) => {
      const session = liveSession();
      try {
        expect(await session.signIn()).toMatchObject({ ok: true });
        session.refresh.mockReturnValueOnce(unusable());
        expect(await session.coordinator.restore()).toMatchObject({ ok: true });
        expect(session.getRealtimeGrant()).toBeNull();
        expect(session.observed).toEqual(['synthetic-first', null]);
      } finally {
        session.dispose();
      }
    }
  );
});
