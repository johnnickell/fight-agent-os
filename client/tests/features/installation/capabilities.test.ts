import { expect, it } from 'vitest';

import {
  capabilityRows,
  decodeCapabilityReport,
  diagnosticText
} from '@/features/installation/capabilities';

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
    { key: 'application', state: 'healthy', version: '8.5.12' }
  ]);
  expect(capabilityRows(decoded, now + 15_000, false)).toMatchObject([
    { key: 'application', state: 'stale', version: null }
  ]);
  expect(capabilityRows(decoded, now - 1, false)[0]?.state).toBe('stale');
  const text = diagnosticText(decoded, now, true);
  expect(text).toContain('Source: GET /api/v1/installation/capabilities | schema 1');
  expect(text).toContain('Application | Stale | 2026-12-05T17:00:00.000Z');
  expect(text).not.toMatch(/\/a\/private|private-name|8\.5\.12/);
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
    { key: 'persistence', state: 'unsupported', version: null },
    { key: 'application', state: 'stale', version: null }
  ]);
});

it.each([
  { ...payload, schema_version: 2 },
  { ...payload, reported_at: 'not a timestamp' },
  { ...payload, capabilities: [application, application] },
  { ...payload, capabilities: [{ ...application, key: 'unknown' }] },
  { ...payload, capabilities: [{ ...application, reason_code: 'unreachable' }] }
])('does not adopt an incompatible or contradictory result', (value) => {
  expect(decodeCapabilityReport(value)).toBeNull();
});
