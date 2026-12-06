import { apiFailure } from '@fight-systems/react-foundation/account';
import { afterEach, expect, it, vi } from 'vitest';

import {
  capabilityRows,
  decodeCapabilityReport,
  diagnosticText,
  installationPermission,
  installationReader
} from '@/features/installation/capabilities';

import { deferred } from '../../apiFixtures';
import { authenticatedCache, principal } from '../../authorityFixtures';

import type { ApiClient } from '@fight-systems/react-foundation/account';

const observed = '2026-12-05T17:00:00+00:00';
const now = Date.parse(observed);
const application = {
  key: 'application',
  support_state: 'supported',
  observed_state: 'healthy',
  version: '8.5.12',
  observed_at: observed,
  freshness: 'fresh',
  reason_code: 'available',
  explanation: '/a/private/checkout',
  approved_roots: [{ locator: 'root:private-name' }]
};
const payload = { schema_version: 1, reported_at: observed, capabilities: [application] };

it('copies only a named safe projection and expires observations even without another request', () => {
  const decoded = decodeCapabilityReport(payload);
  if (!decoded) throw new Error('Expected a report');
  expect(capabilityRows(decoded, now + 14_999, false)).toMatchObject([
    { key: 'application', state: 'healthy', release: 'PHP runtime release 8.5.12' }
  ]);
  expect(capabilityRows(decoded, now + 15_000, false)).toMatchObject([
    { key: 'application', state: 'stale', release: null }
  ]);
  expect(capabilityRows(decoded, now - 1, false)[0]?.state).toBe('stale');
  expect(diagnosticText(decoded, now, false)).toContain('PHP runtime release 8.5.12');
  const text = diagnosticText(decoded, now, true);
  expect(text).toContain('Source: GET /api/v1/installation/capabilities | schema 1');
  expect(text).toContain('Application | Stale | 2026-12-05T17:00:00.000Z');
  expect(text).not.toMatch(/\/a\/private|private-name|8\.5\.12/);
});

it('directs operators to the host ingress check without claiming readiness', () => {
  const decoded = decodeCapabilityReport({
    ...payload,
    capabilities: [
      {
        ...application,
        key: 'https_ingress',
        observed_state: 'not_checkable',
        reason_code: 'host_ingress_not_checkable',
        version: null
      }
    ]
  });
  if (!decoded) throw new Error('Expected a report');
  expect(capabilityRows(decoded, now, false)).toMatchObject([
    { key: 'https_ingress', status: 'Not checkable', release: null }
  ]);
  const text = diagnosticText(decoded, now, false);
  expect(text).toContain('./bin/https check-ingress on the host');
  expect(text).toContain('not application health or installation readiness');
  expect(text).not.toContain('/a/private/checkout');
});

it('keeps unsupported and server-stale observations distinct from passed checks', () => {
  const decoded = decodeCapabilityReport({
    ...payload,
    capabilities: [
      {
        ...application,
        key: 'persistence',
        support_state: 'unsupported',
        observed_state: 'unsupported',
        reason_code: 'unsupported'
      },
      { ...application, observed_state: 'stale', freshness: 'stale', reason_code: 'stale' }
    ]
  });
  if (!decoded) throw new Error('Expected a report');
  expect(capabilityRows(decoded, now, false)).toMatchObject([
    { key: 'persistence', state: 'unsupported', release: null },
    { key: 'application', state: 'stale', release: null }
  ]);
});

it('distinguishes the database release and suppresses nonnumeric release values', () => {
  const decoded = decodeCapabilityReport({
    ...payload,
    capabilities: [
      { ...application, version: '/private/image-tag' },
      { ...application, key: 'postgresql', version: '17.9' }
    ]
  });
  if (!decoded) throw new Error('Expected a report');
  expect(capabilityRows(decoded, now, false)).toMatchObject([
    { key: 'application', release: null },
    { key: 'postgresql', release: 'PostgreSQL server release 17.9' }
  ]);
});

it.each([
  { ...payload, schema_version: 2 },
  { ...payload, reported_at: 'not a timestamp' },
  { ...payload, capabilities: [application, application] },
  { ...payload, capabilities: Array.from({ length: 9 }, () => application) },
  { ...payload, capabilities: [{ ...application, private_path: '/tmp/private' }] },
  { ...payload, capabilities: [{ ...application, key: 'unknown' }] },
  { ...payload, capabilities: [{ ...application, reason_code: 'unreachable' }] }
])('does not adopt an incompatible or contradictory result', (value) => {
  expect(decodeCapabilityReport(value)).toBeNull();
});

const caches: ReturnType<typeof authenticatedCache>[] = [];
afterEach(() => caches.splice(0).forEach((cache) => cache.dispose()));

async function readerFixture(permissions = [installationPermission]) {
  const cache = authenticatedCache({ ...principal, permissions });
  caches.push(cache);
  await cache.load();
  const get =
    vi.fn<(...args: Parameters<ApiClient['get']>) => Promise<ReturnType<typeof apiFailure>>>();
  const accessLost = vi.fn();
  return { cache, get, accessLost, read: installationReader({ get }, cache, accessLost) };
}

it('does not send a capability GET without the installation permission', async () => {
  const { cache, get, read } = await readerFixture(['VIEW_DASHBOARD']);
  expect(await read(cache.captureScope())).toEqual(apiFailure('authorization'));
  expect(get).not.toHaveBeenCalled();
});

it('does not send a capability GET for a retired scope even when the replacement is allowed', async () => {
  const { cache, get, read } = await readerFixture();
  const scope = cache.captureScope();
  cache.resume();
  await cache.load();
  expect(await read(scope)).toEqual(apiFailure('authorization'));
  expect(get).not.toHaveBeenCalled();
});

it('discards an old scope’s response without restoring authority for the new scope', async () => {
  const { cache, get, accessLost, read } = await readerFixture();
  const response = deferred<ReturnType<typeof apiFailure>>();
  get.mockReturnValueOnce(response.promise);
  const scope = cache.captureScope();
  const pending = read(scope);
  expect(get).toHaveBeenCalledExactlyOnceWith('/installation/capabilities', expect.any(Function), {
    access: 'required',
    signal: scope.signal
  });
  cache.resume();
  expect(scope.signal.aborted).toBe(true);
  response.resolve(apiFailure('authentication'));
  expect(await pending).toEqual(apiFailure('cancelled'));
  expect(accessLost).not.toHaveBeenCalled();
});

it.each(['authentication', 'authorization'] as const)(
  'requests authority restoration on a current %s failure',
  async (kind) => {
    const { cache, get, accessLost, read } = await readerFixture();
    get.mockResolvedValueOnce(apiFailure(kind));
    expect(await read(cache.captureScope())).toEqual(apiFailure(kind));
    expect(accessLost).toHaveBeenCalledExactlyOnceWith(kind);
  }
);

it('passes through ordinary failures without requesting authority restoration', async () => {
  const { cache, get, accessLost, read } = await readerFixture();
  get.mockResolvedValueOnce(apiFailure('network'));
  expect(await read(cache.captureScope())).toEqual(apiFailure('network'));
  expect(accessLost).not.toHaveBeenCalled();
});
