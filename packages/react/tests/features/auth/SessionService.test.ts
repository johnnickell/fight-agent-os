import { CsrfProofService } from '@fight/react/account';
import { LoginService } from '@fight/react/account';
import { MemoryAccessToken } from '@fight/react/account';
import { decodeSessionMessage } from '@fight/react/account';
import { SessionCoordinator } from '@fight/react/account';
import { SessionService } from '@fight/react/account';
import { jsonResponse } from '@fixtures/activationFixtures';
import { deferred } from '@fixtures/apiFixtures';
import { loginSuccess } from '@fixtures/loginFixtures';
import { ApiClient } from '@fixtures/transport';
import { describe, expect, it, vi } from 'vitest';

import type { ApiTransport } from '@fight/react/account';
import type { SessionChannel } from '@fight/react/account';
import type { SessionLocks } from '@fight/react/account';

function proofResponse() {
  const expires = Math.floor(Date.now() / 1000) + 900;
  return jsonResponse({ proof: `${expires}.${'c'.repeat(64)}`, expires_at: expires });
}

function dependencies(post: ApiTransport, proof = () => Promise.resolve(proofResponse())) {
  const tokens = new MemoryAccessToken();
  const csrfCalls: string[] = [];
  const api = new ApiClient(
    { schemaVersion: 2, apiBasePath: '/api/v1' },
    {
      accessTokens: tokens,
      fetch: (url, init) => {
        if (url.endsWith('/auth/csrf')) {
          csrfCalls.push(url);
          return proof();
        }
        return post(url, init);
      }
    }
  );
  const csrf = new CsrfProofService(api);
  return { service: new SessionService(api, csrf, tokens), tokens, csrf, csrfCalls, api };
}

describe.each(['login', 'refresh'] as const)('%s browser deadline', (action) => {
  it('lets an explicit retry send once before the expired proof request returns', async () => {
    vi.useFakeTimers();
    const oldProof = deferred<Response>();
    const newProof = deferred<Response>();
    const post = vi.fn<ApiTransport>(() => Promise.resolve(loginSuccess()));
    const proof = vi.fn(() => newProof.promise).mockImplementationOnce(() => oldProof.promise);
    const { service, tokens, csrf, api, csrfCalls } = dependencies(post, proof);
    const lockReleased = vi.fn();
    const coordinator = new SessionCoordinator({
      session: service,
      login: new LoginService(api, csrf, tokens),
      tokens,
      locks: {
        request: async (_name, _options, work) => {
          await work();
          lockReleased();
        }
      }
    });
    const start = () =>
      action === 'login' ? coordinator.submit({}, false) : coordinator.restore();
    try {
      const first = start();
      expect(csrfCalls).toHaveLength(1);
      await vi.advanceTimersByTimeAsync(8_000);
      expect(await first).toMatchObject({ ok: false });
      expect(post).not.toHaveBeenCalled();
      if (action === 'refresh') expect(lockReleased).toHaveBeenCalledOnce();

      const retry = start();
      newProof.resolve(proofResponse());
      await vi.advanceTimersByTimeAsync(0);
      expect(csrfCalls).toHaveLength(2);
      expect(post).toHaveBeenCalledExactlyOnceWith(
        `/api/v1/auth/${action}`,
        expect.objectContaining({ method: 'POST' })
      );
      expect(await retry).toMatchObject({ ok: true });
      oldProof.resolve(proofResponse());
      await vi.advanceTimersByTimeAsync(0);
      expect(post).toHaveBeenCalledOnce();
      expect(tokens.getAccessToken()).toBe('header.payload.signature');
    } finally {
      oldProof.resolve(proofResponse());
      newProof.resolve(proofResponse());
      coordinator.dispose();
      vi.useRealTimers();
    }
  });

  it.each([
    'waiting for proof',
    'past deadline before timer callback',
    'already sent',
    'timely'
  ] as const)('handles an auth attempt that is %s', async (timing) => {
    vi.useFakeTimers();
    const proof = deferred<Response>();
    const response = deferred<Response>();
    const post = vi.fn<ApiTransport>(() => response.promise);
    const { service, tokens, csrf, api, csrfCalls } = dependencies(post, () => proof.promise);
    const lockReleased = vi.fn();
    const locks: SessionLocks = {
      request: async (_name, _options, work) => {
        await work();
        lockReleased();
      }
    };
    let now = 0;
    const coordinator = new SessionCoordinator({
      session: service,
      login: new LoginService(api, csrf, tokens),
      tokens,
      locks,
      now: () => now
    });
    try {
      const pending = action === 'login' ? coordinator.submit({}, false) : coordinator.restore();
      expect(csrfCalls).toEqual(['/api/v1/auth/csrf']);
      if (timing === 'past deadline before timer callback') {
        now = 8_000;
        proof.resolve(proofResponse());
        response.resolve(loginSuccess());
        // Flush proof processing without firing the coordinator's timeout callback.
        await vi.advanceTimersByTimeAsync(0);
        expect(post).not.toHaveBeenCalled();
      } else if (timing !== 'waiting for proof') {
        proof.resolve(proofResponse());
        await vi.advanceTimersByTimeAsync(0);
        expect(post).toHaveBeenCalledExactlyOnceWith(
          `/api/v1/auth/${action}`,
          expect.objectContaining({ method: 'POST' })
        );
        expect(post.mock.calls[0]?.[1].signal).toBeUndefined();
      }

      if (timing === 'timely') {
        response.resolve(loginSuccess());
        expect(await pending).toMatchObject({ ok: true });
        expect(tokens.getAccessToken()).toBe('header.payload.signature');
        expect(coordinator.getSnapshot().status).toBe('authenticated');
      } else {
        await vi.advanceTimersByTimeAsync(8_000);
        expect(await pending).toMatchObject({
          ok: false,
          error: { kind: timing === 'already sent' ? 'deadline-sent' : 'deadline-unsent' }
        });
        if (action === 'refresh') expect(lockReleased).toHaveBeenCalledOnce();
        if (timing === 'already sent') {
          const retry = action === 'login' ? coordinator.submit({}, false) : coordinator.restore();
          await vi.advanceTimersByTimeAsync(8_000);
          expect(await retry).toMatchObject({ ok: false, error: { kind: 'deadline-sent' } });
          expect(post).toHaveBeenCalledOnce();
        }
        proof.resolve(proofResponse());
        response.resolve(loginSuccess());
        await vi.advanceTimersByTimeAsync(0);
        expect(post).toHaveBeenCalledTimes(timing === 'already sent' ? 1 : 0);
        expect(tokens.getAccessToken()).toBeNull();
        expect(coordinator.getSnapshot().status).toBe(
          action === 'login' ? 'anonymous' : 'network-degraded'
        );
      }
    } finally {
      coordinator.dispose();
      vi.useRealTimers();
    }
  });
});

function connectTabs(
  first: ReturnType<typeof dependencies>,
  second: ReturnType<typeof dependencies>,
  now?: () => number
) {
  const channels: SessionChannel[] = [];
  const messages: unknown[] = [];
  let locked = false;
  const locks: SessionLocks = {
    request: async (_name, _options, work) => {
      expect(locked).toBe(false);
      locked = true;
      try {
        await work();
      } finally {
        locked = false;
      }
    }
  };
  const connect = ({ service, tokens, api, csrf }: ReturnType<typeof dependencies>) => {
    const channel: SessionChannel = {
      onmessage: null,
      close: () => {},
      postMessage: (data: unknown) => {
        messages.push(data);
        for (const peer of channels) {
          if (peer !== channel)
            queueMicrotask(() => peer.onmessage?.(new MessageEvent('message', { data })));
        }
      }
    };
    channels.push(channel);
    return new SessionCoordinator({
      session: service,
      login: new LoginService(api, csrf, tokens),
      tokens,
      channel,
      locks,
      ...(now ? { now } : {})
    });
  };
  const leader = connect(first);
  const peer = connect(second);
  return { leader, peer, messages };
}

describe('cross-tab refresh deadline', () => {
  it.each(['timer first', 'overdue response first', 'confirmed rejection'] as const)(
    'requires re-login in both tabs after conflict recovery: %s',
    async (outcome) => {
      vi.useFakeTimers();
      const recovery = deferred<Response>();
      const conflict = jsonResponse(
        { status: 'fail', data: { message: 'State conflict.' } },
        409,
        false
      );
      const rejection = jsonResponse(
        { status: 'fail', data: { message: 'Authentication required.' } },
        401,
        false
      );
      const post = vi.fn<ApiTransport>(() => recovery.promise).mockResolvedValueOnce(conflict);
      const peerProof = deferred<Response>();
      const first = dependencies(post);
      const peerPost = vi.fn<ApiTransport>(() => Promise.resolve(loginSuccess()));
      const second = dependencies(peerPost, () => peerProof.promise);
      let elapsed = 0;
      const { leader, peer, messages } = connectTabs(
        first,
        second,
        () => performance.now() + elapsed
      );
      const peerStates = [peer.getSnapshot()];
      peer.subscribe(() => peerStates.push(peer.getSnapshot()));
      const unconfirmed = outcome !== 'confirmed rejection';
      try {
        const pending = leader.restore();
        await vi.advanceTimersByTimeAsync(350);
        expect(post).toHaveBeenCalledTimes(2);
        expect(post.mock.calls[1]?.[1].signal).toBeUndefined();
        if (unconfirmed) {
          // A genuine peer invalidate retires the service, but not the leader's recovery round.
          const requests = () =>
            messages.filter((m) => decodeSessionMessage(m)?.kind === 'request');
          const requestCount = requests().length;
          const peerLogin = peer.submit({}, false);
          await vi.advanceTimersByTimeAsync(0);
          expect(requests()).toHaveLength(requestCount + 1);
          if (outcome === 'timer first') await vi.advanceTimersByTimeAsync(8_000);
          else {
            elapsed = 8_000;
            recovery.resolve(loginSuccess());
            await vi.advanceTimersByTimeAsync(0);
          }
          expect(await pending).toMatchObject({ ok: false, error: { kind: 'deadline-sent' } });
          peerProof.resolve(proofResponse());
          await peerLogin;
        } else {
          recovery.resolve(rejection);
          await pending;
        }

        const state = unconfirmed
          ? { status: 'terminal', refreshDeadline: 'deadline-sent' }
          : { status: 'terminal' };
        expect(leader.getSnapshot()).toEqual(state);
        expect(peer.getSnapshot()).toEqual(state);
        expect(peerStates.filter(({ status }) => status === 'terminal')).toEqual([state]);

        // Older tabs accept terminal only with these four own keys, not an extended shape.
        const decoded = messages.map(decodeSessionMessage);
        const terminal = decoded.find((m) => m?.kind === 'terminal');
        expect(terminal).toBeDefined();
        expect(Object.keys(terminal ?? {}).sort()).toEqual([
          'kind',
          'sender',
          'sequence',
          'version'
        ]);
        expect(decoded.filter((m) => m?.kind === 'refresh-unconfirmed')).toEqual(
          unconfirmed ? [{ ...terminal, kind: 'refresh-unconfirmed' }] : []
        );
        expect(await peer.restore()).toMatchObject({ ok: false, error: { kind: 'cancelled' } });
        expect(peerPost).not.toHaveBeenCalled();
        recovery.resolve(loginSuccess());
        await vi.advanceTimersByTimeAsync(0);
        expect(post).toHaveBeenCalledTimes(2);
        expect(first.tokens.getAccessToken()).toBeNull();
        expect(second.tokens.getAccessToken()).toBeNull();
        expect(leader.getSnapshot()).toEqual(state);
        expect(peer.getSnapshot()).toEqual(state);
      } finally {
        peerProof.resolve(proofResponse());
        recovery.resolve(loginSuccess());
        leader.dispose();
        peer.dispose();
        vi.useRealTimers();
      }
    }
  );

  it('keeps a pending sent refresh guarded across a peer invalidation', async () => {
    vi.useFakeTimers();
    const response = deferred<Response>();
    const peerProof = deferred<Response>();
    const post = vi
      .fn<ApiTransport>(() => Promise.resolve(loginSuccess()))
      .mockImplementationOnce(() => response.promise);
    const peerPost = vi.fn<ApiTransport>(() => Promise.resolve(loginSuccess()));
    const first = dependencies(post);
    const second = dependencies(peerPost, () => peerProof.promise);
    const { leader, peer } = connectTabs(first, second);
    try {
      const pending = leader.restore();
      await vi.advanceTimersByTimeAsync(8_100);
      expect(await pending).toMatchObject({ ok: false, error: { kind: 'deadline-sent' } });
      expect(post).toHaveBeenCalledOnce();

      const peerPending = peer.restore();
      await vi.advanceTimersByTimeAsync(8_100);
      expect(await peerPending).toMatchObject({ ok: false, error: { kind: 'deadline-unsent' } });
      expect(second.csrfCalls).toHaveLength(1);
      expect(peerPost).not.toHaveBeenCalled();

      const retry = leader.restore();
      await vi.advanceTimersByTimeAsync(100);
      expect(post).toHaveBeenCalledOnce();
      expect(await retry).toMatchObject({ ok: false, error: { kind: 'deadline-sent' } });

      response.resolve(loginSuccess());
      peerProof.resolve(proofResponse());
      await vi.advanceTimersByTimeAsync(0);
      expect(first.tokens.getAccessToken()).toBeNull();
      expect(second.tokens.getAccessToken()).toBeNull();
      expect(peerPost).not.toHaveBeenCalled();

      const next = leader.restore();
      await vi.advanceTimersByTimeAsync(100);
      expect(await next).toMatchObject({ ok: true });
      expect(post).toHaveBeenCalledTimes(2);
    } finally {
      response.resolve(loginSuccess());
      peerProof.resolve(proofResponse());
      leader.dispose();
      peer.dispose();
      vi.useRealTimers();
    }
  });
});

describe('single-tab cookie-only refresh and logout', () => {
  it('rejects a successful refresh whose memory credential generation has been retired', async () => {
    const pending = deferred<Response>();
    const dispatched = deferred<void>();
    const { service, tokens } = dependencies(() => {
      dispatched.resolve();
      return pending.promise;
    });
    const refresh = service.refresh();
    await dispatched.promise;
    tokens.clear();
    pending.resolve(loginSuccess());

    expect(await refresh).toMatchObject({ ok: false, error: { kind: 'cancelled' } });
    expect(tokens.getAccessToken()).toBeNull();
    service.dispose();
  });
  it('coalesces rotation, retires old access immediately and accepts only the replacement in memory', async () => {
    const pending = deferred<Response>();
    const post = vi.fn().mockImplementation(() => pending.promise);
    const { service, tokens, csrfCalls } = dependencies(post);
    tokens.accept('old.access.token', performance.now());
    const first = service.refresh();
    expect(service.refresh()).toBe(first);
    expect(tokens.getAccessToken()).toBeNull();
    await vi.waitFor(() => expect(post).toHaveBeenCalledOnce());
    const [url, init] = post.mock.calls[0] as [string, RequestInit];
    expect(url).toBe('/api/v1/auth/refresh');
    expect(init.body).toBe('{}');
    expect(init.credentials).toBe('same-origin');
    expect(new Headers(init.headers).has('Authorization')).toBe(false);
    expect(new Headers(init.headers).has('Cookie')).toBe(false);
    pending.resolve(loginSuccess());
    expect(await first).toEqual({ ok: true, value: true, correlationId: null });
    expect(tokens.getAccessToken()).toBe('header.payload.signature');
    expect(csrfCalls).toHaveLength(1);
    expect(localStorage.length).toBe(0);
    expect(sessionStorage.length).toBe(0);
    expect(JSON.stringify(service)).toBe('{}');
    service.dispose();
    expect(tokens.getAccessToken()).toBeNull();
  });

  it.each([
    [401, 'Authentication required.', 'authentication'],
    [409, 'State conflict.', 'conflict'],
    [403, 'Permission denied.', 'authorization'],
    [429, 'Too many requests.', 'rate-limited'],
    [500, 'Internal server error.', 'system']
  ] as const)(
    'maps %s safely without retaining access or automatically retrying',
    async (status, message, kind) => {
      const post = vi
        .fn()
        .mockResolvedValue(
          jsonResponse(
            status >= 500 ? { status: 'error', message } : { status: 'fail', data: { message } },
            status,
            false
          )
        );
      const { service, tokens, csrf } = dependencies(post);
      tokens.accept('old.access.token', performance.now());
      expect(await service.refresh()).toMatchObject({ ok: false, error: { kind } });
      expect(tokens.getAccessToken()).toBeNull();
      expect(post).toHaveBeenCalledOnce();
      expect(csrf.current() !== null).toBe(kind === 'conflict');
      service.dispose();
    }
  );

  it('clears access synchronously and lets an in-flight cookie land before revoking that current session', async () => {
    const pending = deferred<Response>();
    const post = vi
      .fn()
      .mockImplementation((url: string) =>
        url.endsWith('/refresh') ? pending.promise : Promise.resolve(jsonResponse(null))
      );
    const { service, tokens } = dependencies(post);
    const refresh = service.refresh();
    await vi.waitFor(() => expect(post).toHaveBeenCalledOnce());
    const logout = service.logout();
    expect(service.logout()).toBe(logout);
    expect(tokens.getAccessToken()).toBeNull();
    expect(await service.refresh()).toMatchObject({ ok: false, error: { kind: 'cancelled' } });
    expect(post).toHaveBeenCalledOnce();
    pending.resolve(loginSuccess());
    expect(await refresh).toMatchObject({ ok: false, error: { kind: 'cancelled' } });
    expect(await logout).toEqual({ ok: true, value: true, correlationId: null });
    expect(post).toHaveBeenCalledTimes(2);
    const [url, init] = post.mock.calls[1] as [string, RequestInit];
    expect(url).toBe('/api/v1/auth/logout');
    expect(init.body).toBe('{}');
    expect(tokens.getAccessToken()).toBeNull();
  });

  it('keeps newer refresh work pending after retired unsent proof settles', async () => {
    const oldProof = deferred<Response>();
    const newBody = deferred<Response>();
    const post = vi.fn<ApiTransport>(() => newBody.promise);
    const proof = vi
      .fn(() => Promise.resolve(proofResponse()))
      .mockImplementationOnce(() => oldProof.promise);
    const { service, tokens } = dependencies(post, proof);
    try {
      const oldRefresh = service.refresh();
      expect(proof).toHaveBeenCalledOnce();
      service.invalidate();
      const newRefresh = service.refresh();
      await vi.waitFor(() => expect(post).toHaveBeenCalledOnce());
      oldProof.resolve(proofResponse());
      expect(await oldRefresh).toMatchObject({ ok: false, error: { kind: 'cancelled' } });
      expect(service.refresh()).toBe(newRefresh);
      expect(tokens.getAccessToken()).toBeNull();
      newBody.resolve(loginSuccess());
      expect(await newRefresh).toMatchObject({ ok: true });
      expect(tokens.getAccessToken()).toBe('header.payload.signature');
      expect(post).toHaveBeenCalledOnce();
    } finally {
      oldProof.resolve(proofResponse());
      newBody.resolve(loginSuccess());
      service.dispose();
    }
  });

  it('reports failed logout as uncertainty while retaining no local authority or proof', async () => {
    const post = vi.fn().mockRejectedValue(new Error('private-token SQL marker'));
    const { service, tokens, csrf } = dependencies(post);
    tokens.accept('old.access.token', performance.now());
    const pending = service.logout();
    expect(tokens.getAccessToken()).toBeNull();
    const result = await pending;
    expect(result).toMatchObject({ ok: false, error: { kind: 'network' } });
    expect(JSON.stringify(result)).not.toContain('private-token');
    expect(csrf.current()).toBeNull();
    expect(post).toHaveBeenCalledOnce();
  });

  it('fences delayed refresh and login results after teardown or local invalidation', async () => {
    const pending = deferred<Response>();
    const post = vi.fn().mockImplementation(() => pending.promise);
    const { service, tokens, api, csrf } = dependencies(post);
    const refresh = service.refresh();
    await vi.waitFor(() => expect(post).toHaveBeenCalledOnce());
    service.dispose();
    pending.resolve(loginSuccess());
    expect(await refresh).toMatchObject({ ok: false, error: { kind: 'cancelled' } });
    expect(tokens.getAccessToken()).toBeNull();
    expect(await service.refresh()).toMatchObject({ ok: false });
    expect(await service.logout()).toMatchObject({ ok: false });
    const loginPending = deferred<Response>();
    post.mockImplementation(() => loginPending.promise);
    const login = new LoginService(api, csrf, tokens);
    const result = login.submit({ email: 'person@example.test', password: 'synthetic' }, false);
    await vi.waitFor(() => expect(post).toHaveBeenCalledTimes(2));
    tokens.clear();
    loginPending.resolve(loginSuccess());
    expect(await result).toMatchObject({ ok: false, error: { kind: 'cancelled' } });
    expect(tokens.getAccessToken()).toBeNull();
  });

  it('does not dispatch a retired queued logout or clear a newer composed login', async () => {
    const queued = deferred<void>();
    const locks: SessionLocks = {
      request: async (_name, _options, work) => {
        await queued.promise;
        await work();
      }
    };
    let cookieContext = 'old';
    const revokedContexts: string[] = [];
    const post = vi.fn<ApiTransport>().mockImplementation((url) => {
      if (url.endsWith('/auth/login')) {
        cookieContext = 'new';
        return Promise.resolve(loginSuccess());
      }
      if (url.endsWith('/auth/logout')) {
        revokedContexts.push(cookieContext);
        return Promise.resolve(jsonResponse(null));
      }
      throw new Error('Unexpected mutation');
    });
    const { service, tokens, csrf, api } = dependencies(post);
    const channel: SessionChannel = { onmessage: null, postMessage: () => {}, close: () => {} };
    const coordinator = new SessionCoordinator({
      session: service,
      login: new LoginService(api, csrf, tokens),
      tokens,
      locks,
      channel
    });
    try {
      const oldLogout = coordinator.logout();
      channel.onmessage?.({
        data: {
          version: 1,
          sender: crypto.randomUUID().replaceAll('-', ''),
          sequence: 1,
          kind: 'logout'
        }
      } as MessageEvent<unknown>);
      coordinator.showLogin();
      expect(
        await coordinator.submit({ email: 'person@example.test', password: 'synthetic' }, false)
      ).toMatchObject({ ok: true });
      expect(tokens.getAccessToken()).toBe('header.payload.signature');
      queued.resolve();
      expect(await oldLogout).toMatchObject({ ok: false, error: { kind: 'cancelled' } });
      expect(revokedContexts).toEqual([]);
      expect(post).toHaveBeenCalledOnce();
      expect(tokens.getAccessToken()).toBe('header.payload.signature');
      expect(coordinator.getSnapshot().status).toBe('authenticated');
    } finally {
      coordinator.dispose();
    }
  });

  it.each(['login', 'dispose', 'terminal', 'invalidation', 'none', 'new-logout'] as const)(
    'fences a body-deferred logout after %s, preserving same-context revocation',
    async (replacement) => {
      vi.useFakeTimers();
      const body = deferred<void>();
      const response = loginSuccess();
      const read = response.text.bind(response);
      vi.spyOn(response, 'text').mockImplementation(async () => {
        await body.promise;
        return read();
      });
      let cookieContext = 'old';
      const revoked: string[] = [];
      const post = vi.fn<ApiTransport>().mockImplementation((url) => {
        if (url.endsWith('/auth/refresh')) return Promise.resolve(response);
        if (url.endsWith('/auth/login')) {
          cookieContext = 'new';
          return Promise.resolve(loginSuccess());
        }
        if (url.endsWith('/auth/logout')) {
          revoked.push(cookieContext);
          return Promise.resolve(jsonResponse(null));
        }
        throw new Error('Unexpected mutation');
      });
      const { service, tokens, csrf, api } = dependencies(post);
      const sent: unknown[] = [];
      const channel: SessionChannel = {
        onmessage: null,
        postMessage: (message) => {
          sent.push(message);
        },
        close: () => {}
      };
      const coordinator = new SessionCoordinator({
        session: service,
        login: new LoginService(api, csrf, tokens),
        tokens,
        channel
      });
      try {
        const restoration = coordinator.restore();
        await vi.advanceTimersByTimeAsync(50);
        expect(post).toHaveBeenCalledOnce();
        // Refresh headers/cookie have arrived, but application body observation is pending.
        // A valid current peer handoff admits credentials without finishing that service request.
        const demand = sent.map(decodeSessionMessage).find((m) => m?.kind === 'request');
        if (!demand || demand.kind !== 'request') throw new Error('Expected peer challenge');
        channel.onmessage?.({
          data: {
            version: 1,
            sender: crypto.randomUUID().replaceAll('-', ''),
            sequence: 1,
            kind: 'token',
            round: demand.round,
            token: 'peer.current.signature',
            remaining: 800_000
          }
        } as MessageEvent<unknown>);
        await restoration;
        expect(coordinator.getSnapshot().status).toBe('authenticated');
        const logout = coordinator.logout();
        await vi.advanceTimersByTimeAsync(8_000);
        expect(await logout).toMatchObject({ ok: false, error: { kind: 'network' } });
        expect(coordinator.getSnapshot()).toEqual({
          status: 'anonymous',
          signOutUnconfirmed: true
        });
        expect(revoked).toEqual([]);
        let currentLogout: Promise<unknown> | undefined;
        if (replacement === 'login' || replacement === 'new-logout') {
          coordinator.showLogin();
          expect(
            await coordinator.submit({ email: 'person@example.test', password: 'synthetic' }, false)
          ).toMatchObject({ ok: true });
          if (replacement === 'new-logout') currentLogout = coordinator.logout();
        } else if (replacement === 'dispose') coordinator.dispose();
        else if (replacement === 'terminal' || replacement === 'invalidation')
          channel.onmessage?.({
            data: {
              version: 1,
              sender: crypto.randomUUID().replaceAll('-', ''),
              sequence: 1,
              kind: replacement === 'terminal' ? 'terminal' : 'invalidate'
            }
          } as MessageEvent<unknown>);
        body.resolve();
        await vi.advanceTimersByTimeAsync(0);
        if (currentLogout) await currentLogout;
        expect(revoked).toEqual(
          replacement === 'none' ? ['old'] : replacement === 'new-logout' ? ['new'] : []
        );
        if (replacement === 'login') {
          expect(tokens.getAccessToken()).toBe('header.payload.signature');
          expect(coordinator.getSnapshot().status).toBe('authenticated');
          // Completed obsolete work must not prevent a later current-session revocation.
          expect(await coordinator.logout()).toMatchObject({ ok: true });
          expect(revoked).toEqual(['new']);
        } else {
          expect(tokens.getAccessToken()).toBeNull();
          expect(coordinator.getSnapshot().status).toBe(
            replacement === 'terminal' ? 'terminal' : 'anonymous'
          );
        }
      } finally {
        coordinator.dispose();
        vi.useRealTimers();
      }
    }
  );

  it('does not let a late dispatched logout clear proof or credentials of a replacement context', async () => {
    const oldResponse = deferred<Response>();
    const post = vi
      .fn<ApiTransport>()
      .mockImplementation((url) =>
        url.endsWith('/auth/logout') ? oldResponse.promise : Promise.resolve(loginSuccess())
      );
    const { service, tokens, csrf, api } = dependencies(post);
    const coordinator = new SessionCoordinator({
      session: service,
      login: new LoginService(api, csrf, tokens),
      tokens
    });
    try {
      const oldLogout = coordinator.logout();
      await vi.waitFor(() => expect(post).toHaveBeenCalledOnce());
      coordinator.terminal();
      coordinator.showLogin();
      expect(await coordinator.submit({}, false)).toMatchObject({ ok: true });
      expect(await csrf.bootstrap()).toMatchObject({ ok: true });
      const currentProof = csrf.current();
      oldResponse.resolve(jsonResponse(null));
      expect(await oldLogout).toMatchObject({ ok: false, error: { kind: 'cancelled' } });
      expect(csrf.current()).toEqual(currentProof);
      expect(tokens.getAccessToken()).toBe('header.payload.signature');
      expect(coordinator.getSnapshot().status).toBe('authenticated');
    } finally {
      coordinator.dispose();
    }
  });

  it('rejects malformed refresh/logout success without adopting untrusted material', async () => {
    const post = vi
      .fn()
      .mockImplementation(() =>
        Promise.resolve(jsonResponse({ access_token: 'private', refresh: 'forbidden' }))
      );
    const { service, tokens } = dependencies(post);
    expect(await service.refresh()).toMatchObject({ ok: false, error: { kind: 'protocol' } });
    expect(tokens.getAccessToken()).toBeNull();
    expect(await service.logout()).toMatchObject({ ok: false, error: { kind: 'protocol' } });
    expect(tokens.getAccessToken()).toBeNull();
  });
});
