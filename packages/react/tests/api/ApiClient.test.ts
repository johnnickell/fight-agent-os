import {
  apiFailure,
  createAccountSession,
  decodeCsrfProof,
  MemoryAccessToken
} from '@fight-systems/react-foundation/account';
import {
  configuration,
  correlationId,
  csrfData,
  deferred,
  expiresAt,
  jsonResponse
} from '@fixtures/apiFixtures';
import { ApiClient, type ApiTransport } from '@fixtures/transport';
import { describe, expect, expectTypeOf, it, vi } from 'vitest';

import type { ApiFailure } from '@fight-systems/react-foundation/account';

function setup(response = jsonResponse()) {
  const fetch = vi.fn<ApiTransport>().mockResolvedValue(response);
  const client = new ApiClient(configuration, { fetch });
  return { client, fetch };
}

describe('ordinary invitation transport', () => {
  const emailOnly = { email: 'invitee@example.test' };
  const symfonyError = (data: unknown) => ({
    status: 'error',
    message:
      'Invitation may have been recorded. Use the original User ID for authorized inspection.',
    data
  });

  async function issue(path = '/invitations', body: Readonly<Record<string, unknown>> = emailOnly) {
    vi.spyOn(MemoryAccessToken.prototype, 'getAccessToken').mockReturnValue('synthetic.token');
    const { transport, coordinator, authority } = createAccountSession(configuration, () => ({
      clear: vi.fn(),
      dispose: vi.fn()
    }));
    try {
      return await transport.mutate('POST', path, body, () => null, 201);
    } finally {
      coordinator.dispose();
      authority.dispose();
    }
  }

  it.each([
    { name: 'Symfony email-only', body: emailOnly },
    { name: 'explicit ordinary', body: { ...emailOnly, mode: 'ordinary' } }
  ])('retains the original ID from a 503 for $name issuance without retrying', async ({ body }) => {
    const userId = crypto.randomUUID();
    const fetch = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValue(jsonResponse(symfonyError({ user_id: userId }), 503));

    expectTypeOf<ApiFailure['error']['invitationUserId']>().toEqualTypeOf<string | undefined>();
    expect(await issue('/invitations', body)).toStrictEqual({
      ok: false,
      error: { kind: 'uncertain', correlationId, invitationUserId: userId }
    });
    expect(fetch).toHaveBeenCalledExactlyOnceWith(
      '/api/v1/invitations',
      expect.objectContaining({ method: 'POST', body: JSON.stringify(body) })
    );
  });

  it.each([
    { name: 'an invalid ID', path: '/invitations', data: { user_id: 'not-a-uuid' } },
    {
      name: 'additional data',
      path: '/invitations',
      data: { user_id: crypto.randomUUID(), extra: 'not part of the contract' }
    },
    { name: 'an unrelated endpoint', path: '/roles', data: { user_id: crypto.randomUUID() } },
    {
      name: 'elevated issuance',
      path: '/invitations',
      body: { ...emailOnly, mode: 'super_admin', confirm_super_admin: true },
      data: { user_id: crypto.randomUUID() }
    }
  ])('returns no invitation ID for $name', async ({ path, body, data }) => {
    const fetch = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValue(jsonResponse(symfonyError(data), 503));

    expect(await issue(path, body)).toStrictEqual(apiFailure('protocol', correlationId));
    expect(fetch).toHaveBeenCalledOnce();
  });

  it('does not treat a generic 503 on the invitation endpoint as invitation uncertainty', async () => {
    const fetch = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValue(jsonResponse({ status: 'error', message: 'Service unavailable.' }, 503));

    expect(await issue()).toStrictEqual(apiFailure('unavailable', correlationId));
    expect(fetch).toHaveBeenCalledOnce();
  });

  it('returns no invitation ID when the response is missing', async () => {
    const fetch = vi.spyOn(globalThis, 'fetch').mockRejectedValue(new Error('No response'));

    expect(await issue()).toStrictEqual(apiFailure('network'));
    expect(fetch).toHaveBeenCalledOnce();
  });
});

// Future protected operations below exercise the shared transport only, not a server endpoint.
describe('shared API transport', () => {
  it('decodes raw JSON through the authenticated same-origin transport', async () => {
    const document = { title: 'Synthetic report' };
    const fetch = vi.fn<ApiTransport>().mockResolvedValue(
      new Response(JSON.stringify(document), {
        headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }
      })
    );
    const client = new ApiClient(configuration, {
      fetch,
      accessTokens: { getAccessToken: () => 'synthetic.token' }
    });
    const signal = new AbortController().signal;
    const decode = vi.fn((value: unknown) => value);

    expect(await client.getProtectedJson('/reports/summary', decode, signal)).toEqual({
      ok: true,
      value: document,
      correlationId: null
    });
    expect(decode).toHaveBeenCalledExactlyOnceWith(document);
    const [url, init] = fetch.mock.calls[0]!;
    expect(url).toBe('/api/v1/reports/summary');
    expect(init.signal).toBe(signal);
    expect(new Headers(init.headers).get('Authorization')).toBe('Bearer synthetic.token');
  });

  it('rejects oversized raw JSON before decoding it', async () => {
    const fetch = vi.fn<ApiTransport>().mockResolvedValue(
      new Response(' '.repeat(2_097_153), {
        headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }
      })
    );
    const client = new ApiClient(configuration, {
      fetch,
      accessTokens: { getAccessToken: () => 'synthetic.token' }
    });
    const decode = vi.fn(() => true);

    await expect(
      client.getProtectedJson('/reports/summary', decode, new AbortController().signal)
    ).resolves.toEqual(apiFailure('protocol'));
    expect(decode).not.toHaveBeenCalled();
  });

  it('does not dispatch or leak a protected mutation provider exception', async () => {
    const fetch = vi.fn<ApiTransport>();
    const client = new ApiClient(configuration, {
      fetch,
      accessTokens: {
        getAccessToken: () => {
          throw new Error('synthetic-private-marker');
        }
      }
    });

    await expect(client.mutate('PATCH', '/access/roles', {}, () => true)).resolves.toEqual(
      apiFailure('system')
    );
    expect(fetch).not.toHaveBeenCalled();
  });
  it.each(['invalid', `${csrfData.proof}\n`])(
    'refuses mutation without an exact bounded CSRF proof before dispatch (%#)',
    async (proof) => {
      const { client, fetch } = setup();
      expect(await client.post('/auth/activate', {}, proof, () => true)).toEqual(
        apiFailure('protocol')
      );
      expect(fetch).not.toHaveBeenCalled();
    }
  );

  it('discards unexpected mutation setup exceptions instead of retaining private diagnostics', async () => {
    const { client, fetch } = setup();
    const random = vi.spyOn(crypto, 'randomUUID').mockImplementationOnce(() => {
      throw new Error('private-marker');
    });
    try {
      expect(
        await client.post(
          '/auth/activate',
          { password: 'private-marker' },
          csrfData.proof,
          () => true
        )
      ).toEqual(apiFailure('system'));
      expect(fetch).not.toHaveBeenCalled();
    } finally {
      random.mockRestore();
    }
  });
  it('maps the real bootstrap and sends only permitted same-origin GET metadata', async () => {
    const { client, fetch } = setup();
    expect(await client.get('/auth/csrf', decodeCsrfProof)).toEqual({
      ok: true,
      value: { proof: csrfData.proof, expiresAt },
      correlationId
    });
    expect(fetch).toHaveBeenCalledTimes(1);
    const [url, init] = fetch.mock.calls[0]!;
    expect(url).toBe('/api/v1/auth/csrf');
    expect(init).toMatchObject({
      method: 'GET',
      credentials: 'same-origin',
      mode: 'same-origin',
      cache: 'no-store',
      redirect: 'error',
      referrerPolicy: 'no-referrer'
    });
    expect(init).not.toHaveProperty('body');
    const headers = new Headers(init.headers);
    expect([...headers.keys()]).toEqual(['accept', 'x-correlation-id']);
    expect(headers.get('Accept')).toBe('application/json');
    expect(headers.get('X-Correlation-ID')).toMatch(/^[a-f0-9]{32}$/);
  });

  it('lets the browser send origin-only metadata for a same-origin login POST', async () => {
    const { client, fetch } = setup();
    await client.post('/auth/login', {}, csrfData.proof, () => true);

    expect(fetch).toHaveBeenCalledTimes(1);
    const [url, init] = fetch.mock.calls[0]!;
    expect(url).toBe('/api/v1/auth/login');
    expect(init).toMatchObject({
      method: 'POST',
      credentials: 'same-origin',
      mode: 'same-origin',
      redirect: 'error',
      referrerPolicy: 'strict-origin'
    });
    const headers = new Headers(init.headers);
    expect(headers.get('X-CSRF-Proof')).toBe(csrfData.proof);
    expect(headers.has('Origin')).toBe(false);
  });

  it('uses browser fetch by default and snapshots its validated base configuration', async () => {
    const fetch = vi.spyOn(globalThis, 'fetch').mockResolvedValue(jsonResponse());
    const config = { ...configuration };
    const client = new ApiClient(config);
    Object.assign(config, { apiBasePath: '//example.invalid' });
    expect((await client.get('/auth/csrf', decodeCsrfProof)).ok).toBe(true);
    expect(fetch.mock.calls[0]![0]).toBe('/api/v1/auth/csrf');
  });

  it.each([
    { schemaVersion: 1, apiBasePath: '/api/v1' },
    { schemaVersion: 2, apiBasePath: 'https://example.invalid/secret' }
  ])('rejects a bypassed configuration without echoing it %#', (config) => {
    const error = (() => {
      try {
        new ApiClient(config as typeof configuration);
      } catch (caught) {
        return caught;
      }
    })();
    expect(error).toEqual(new Error('Invalid API configuration'));
  });

  it.each([
    '',
    '/',
    '//example.invalid/private',
    'https://example.invalid',
    '/auth/../secret',
    '/auth/./csrf',
    '/auth/%2e%2e/secret',
    '/auth\\csrf',
    '/auth/csrf?secret=canary',
    '/auth/csrf#canary',
    '/auth/csrf\n',
    '/auth/csrf\r',
    '/auth/csrf\0',
    '/auth//csrf',
    `/${'x'.repeat(2048)}`
  ])('rejects unsafe or unsupported paths without dispatch %#', async (path) => {
    const { client, fetch } = setup();
    expect(await client.get(path, decodeCsrfProof)).toEqual(apiFailure('protocol'));
    expect(fetch).not.toHaveBeenCalled();
  });

  it('reads current memory credentials only for explicitly protected operations', async () => {
    let token = 'synthetic.first';
    const getAccessToken = vi.fn(() => token);
    const fetch = vi.fn<ApiTransport>().mockImplementation(() => Promise.resolve(jsonResponse()));
    const client = new ApiClient(configuration, {
      fetch,
      accessTokens: { getAccessToken }
    });
    await client.get('/auth/csrf', decodeCsrfProof);
    expect(getAccessToken).not.toHaveBeenCalled();
    await client.get('/auth/csrf', decodeCsrfProof, { access: 'required' });
    token = 'synthetic.second';
    await client.get('/auth/csrf', decodeCsrfProof, { access: 'required' });
    expect(
      fetch.mock.calls.map(([, init]) => new Headers(init.headers).get('Authorization'))
    ).toEqual([null, 'Bearer synthetic.first', 'Bearer synthetic.second']);
    expect(JSON.stringify(client)).toBe('{}');
  });

  it.each([null, '', ' ', 'Bearer value', 'value\n', 'value\r\nCookie: canary', 'a'.repeat(8193)])(
    'fails closed on missing or malformed memory access credentials %#',
    async (token) => {
      const fetch = vi.fn<ApiTransport>();
      const client = new ApiClient(configuration, {
        fetch,
        accessTokens: { getAccessToken: () => token }
      });
      expect(await client.get('/auth/csrf', decodeCsrfProof, { access: 'required' })).toEqual(
        apiFailure('authentication')
      );
      expect(fetch).not.toHaveBeenCalled();
    }
  );

  it('does not dispatch a protected request without a provider', async () => {
    const { client, fetch } = setup();
    expect(await client.get('/auth/csrf', decodeCsrfProof, { access: 'required' })).toEqual(
      apiFailure('authentication')
    );
    expect(fetch).not.toHaveBeenCalled();
  });

  it('sanitizes provider exceptions without retaining their cause', async () => {
    const fetch = vi.fn<ApiTransport>();
    const client = new ApiClient(configuration, {
      fetch,
      accessTokens: {
        getAccessToken: () => {
          throw new Error('synthetic-secret');
        }
      }
    });
    expect(await client.get('/auth/csrf', decodeCsrfProof, { access: 'required' })).toEqual(
      apiFailure('system')
    );
    expect(fetch).not.toHaveBeenCalled();
  });

  it.each([
    [400, 'Invalid input.', 'bad-request'],
    [401, 'Authentication required.', 'authentication'],
    [403, 'Permission denied.', 'authorization'],
    [404, 'Resource not found.', 'not-found'],
    [405, 'Method not allowed.', 'method-not-allowed'],
    [409, 'State conflict.', 'conflict'],
    [410, 'Resource gone.', 'gone'],
    [412, 'Precondition failed.', 'precondition'],
    [422, 'Rule violation.', 'rule-violation'],
    [429, 'Too many requests.', 'rate-limited'],
    [500, 'Internal server error.', 'system'],
    [503, 'Service unavailable.', 'unavailable']
  ] as const)('normalizes HTTP %s without returning server text', async (status, message, kind) => {
    const { client, fetch } = setup(
      jsonResponse(
        status >= 500 ? { status: 'error', message } : { status: 'fail', data: { message } },
        status
      )
    );
    expect(await client.get('/auth/csrf', decodeCsrfProof)).toEqual(
      apiFailure(kind, correlationId)
    );
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  it.each([400, 422])(
    'retains only bounded structured validation %s detail for feature-owned safe mapping',
    async (status) => {
      const { client } = setup(
        jsonResponse(
          {
            status: 'fail',
            data: {
              fields: {
                'body.profile_name': ['synthetic-secret', 'Invalid input.']
              }
            }
          },
          status
        )
      );
      expect(await client.get('/auth/csrf', decodeCsrfProof)).toEqual(
        apiFailure('validation', correlationId, {
          'body.profile_name': ['synthetic-secret', 'Invalid input.']
        })
      );
    }
  );

  it.each<readonly [number, unknown]>([
    [200, null],
    [200, []],
    [200, true],
    [200, 1],
    [200, 'success'],
    [200, {}],
    [200, { status: 'success' }],
    [200, { status: 'success', data: csrfData, cookie: 'secret' }],
    [200, { status: 'success', data: null }],
    [200, { status: 'error', message: 'Forbidden.' }],
    [403, { status: 'success', data: csrfData }],
    [401, { status: 'error', message: 'Forbidden.' }],
    [500, { status: 'error', message: 'Internal path /secret' }],
    [500, { status: 'error', message: 'Internal server error.', data: 'secret' }],
    [418, { status: 'error', message: 'Internal server error.' }],
    [201, { status: 'success', data: csrfData }],
    [200, { status: 'fail', data: { fields: { body: ['Invalid input.'] } } }],
    [403, { status: 'fail', data: { fields: { body: ['Invalid input.'] } } }],
    ...[
      null,
      [],
      {},
      { fields: {} },
      { fields: [] },
      { fields: null },
      { fields: { body: [] } },
      { fields: { body: [''] } },
      { fields: { body: [1] } },
      { fields: { body: ['x', 'x'] } },
      { fields: { body: 'x' } },
      { fields: { 'bad field': ['x'] } },
      { fields: { 'body\n': ['x'] } },
      { fields: { body: ['x'] }, secret: 'canary' }
    ].map((data) => [400, { status: 'fail', data }] as const)
  ])('rejects malformed or contradictory envelopes %#', async (status, body) => {
    const { client } = setup(jsonResponse(body, status));
    expect(await client.get('/auth/csrf', decodeCsrfProof)).toEqual(
      apiFailure('protocol', correlationId)
    );
  });

  it.each(['{', '', '<html>synthetic-secret</html>'])(
    'rejects malformed JSON %#',
    async (source) => {
      const response = jsonResponse();
      vi.spyOn(response, 'text').mockResolvedValue(source);
      const { client } = setup(response);
      expect(await client.get('/auth/csrf', decodeCsrfProof)).toEqual(
        apiFailure('protocol', correlationId)
      );
    }
  );

  it.each([
    { 'Content-Type': 'text/html' },
    { 'Content-Type': 'application/problem+json' },
    { 'Content-Type': '' },
    { 'Cache-Control': 'public, max-age=300' },
    { 'Cache-Control': '' }
  ])('requires the documented JSON and no-store response headers %#', async (headers) => {
    const { client } = setup(jsonResponse(undefined, 200, headers));
    expect(await client.get('/auth/csrf', decodeCsrfProof)).toEqual(
      apiFailure('protocol', correlationId)
    );
  });

  it('rejects a followed redirect even from a custom transport', async () => {
    const response = jsonResponse();
    Object.defineProperty(response, 'redirected', { value: true });
    const { client } = setup(response);
    expect(await client.get('/auth/csrf', decodeCsrfProof)).toEqual(
      apiFailure('protocol', correlationId)
    );
  });

  it.each([
    null,
    'canary-secret',
    'a'.repeat(31),
    'A'.repeat(32),
    `${correlationId},${correlationId}`
  ])('discards absent or unsafe correlation %#', async (header) => {
    const response = jsonResponse();
    if (header === null) response.headers.delete('X-Correlation-ID');
    else response.headers.set('X-Correlation-ID', header);
    const { client } = setup(response);
    expect(await client.get('/auth/csrf', decodeCsrfProof)).toEqual({
      ok: true,
      value: { proof: csrfData.proof, expiresAt },
      correlationId: null
    });
  });

  it('sanitizes codec exceptions', async () => {
    const { client } = setup();
    expect(
      await client.get('/auth/csrf', () => {
        throw new Error('synthetic-secret');
      })
    ).toEqual(apiFailure('protocol', correlationId));
  });

  it('normalizes fetch rejection without retry or raw exception', async () => {
    const fetch = vi
      .fn<ApiTransport>()
      .mockRejectedValue(new Error('https://secret.invalid?token=canary'));
    const client = new ApiClient(configuration, { fetch });
    expect(await client.get('/auth/csrf', decodeCsrfProof)).toEqual(apiFailure('network'));
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  it('distinguishes body transport failure from malformed JSON', async () => {
    const response = jsonResponse();
    vi.spyOn(response, 'text').mockRejectedValue(new Error('synthetic-secret'));
    const { client } = setup(response);
    expect(await client.get('/auth/csrf', decodeCsrfProof)).toEqual(
      apiFailure('network', correlationId)
    );
  });
});

describe('catalog ordering', () => {
  it.each([
    { sort: 'Email', order: 'asc' },
    { sort: 'ID', order: 'descending' }
  ])('rejects unsupported ordering before dispatch: %o', async (ordering) => {
    const { client, fetch } = setup();
    expect(
      await client.get('/users', vi.fn(), {
        pagination: { page: 2, perPage: 10, ordering: ordering as { sort: 'ID'; order: 'asc' } }
      })
    ).toEqual(apiFailure('protocol'));
    expect(fetch).not.toHaveBeenCalled();
  });
});

describe('cancellation', () => {
  it('does not dispatch already-aborted work', async () => {
    const { client, fetch } = setup();
    const controller = new AbortController();
    controller.abort('synthetic-secret');
    expect(
      await client.get('/auth/csrf', decodeCsrfProof, {
        signal: controller.signal
      })
    ).toEqual(apiFailure('cancelled'));
    expect(fetch).not.toHaveBeenCalled();
  });

  it.each(['success', 'failure'] as const)(
    'settles before an abort-ignoring fetch, ignores late %s',
    async (outcome) => {
      const pending = deferred<Response>();
      const fetch = vi.fn<ApiTransport>().mockReturnValue(pending.promise);
      const client = new ApiClient(configuration, { fetch });
      const controller = new AbortController();
      const remove = vi.spyOn(controller.signal, 'removeEventListener');
      const decode = vi.fn(decodeCsrfProof);
      const result = client.get('/auth/csrf', decode, {
        signal: controller.signal
      });
      expect(fetch.mock.calls[0]![1].signal).toBe(controller.signal);
      controller.abort(new Error('synthetic-secret'));
      expect(await result).toEqual(apiFailure('cancelled'));
      expect(remove).toHaveBeenCalledWith('abort', expect.any(Function));
      if (outcome === 'success') pending.resolve(jsonResponse());
      else pending.reject(new Error('synthetic-secret'));
      await pending.promise.catch(() => undefined);
      expect(decode).not.toHaveBeenCalled();
      expect(await result).toEqual(apiFailure('cancelled'));
    }
  );

  it('settles during a pending body and never decodes its late result', async () => {
    const body = deferred<string>();
    const response = jsonResponse();
    const text = vi.spyOn(response, 'text').mockReturnValue(body.promise);
    const { client } = setup(response);
    const decode = vi.fn(decodeCsrfProof);
    const controller = new AbortController();
    const result = client.get('/auth/csrf', decode, {
      signal: controller.signal
    });
    await Promise.resolve();
    expect(text).toHaveBeenCalledOnce();
    controller.abort();
    expect(await result).toEqual(apiFailure('cancelled'));
    body.resolve(JSON.stringify({ status: 'success', data: csrfData }));
    await body.promise;
    expect(decode).not.toHaveBeenCalled();
  });

  it('removes the abort listener after ordinary completion', async () => {
    const { client } = setup();
    const controller = new AbortController();
    const remove = vi.spyOn(controller.signal, 'removeEventListener');
    expect(
      (
        await client.get('/auth/csrf', decodeCsrfProof, {
          signal: controller.signal
        })
      ).ok
    ).toBe(true);
    expect(remove).toHaveBeenCalledWith('abort', expect.any(Function));
  });
});
