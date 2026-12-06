import { apiFailure, evaluateAccess, hasExactKeys } from '@fight-systems/react-foundation/account';

import { guideRevision, guideSource } from '@/features/installation/guide';

import type {
  ApiClient,
  AuthorityCache,
  AuthorityScope
} from '@fight-systems/react-foundation/account';

export const installationPermission = 'READ_INSTALLATION_INFORMATION';
const requirements = [{ kind: 'permissions', all: [installationPermission] }] as const;
export const capabilityPath = '/installation/capabilities';
const freshnessWindow = 15_000;

const labels = {
  application: 'Application',
  postgresql: 'PostgreSQL',
  migrations: 'Schema migrations',
  https_ingress: 'HTTPS ingress',
  approved_roots: 'Approved roots',
  planning_storage: 'Private Planning storage',
  mailpit: 'Local mail readiness',
  persistence: 'Persistence and recovery'
} as const;
export const capabilityCount = Object.keys(labels).length;
const states = {
  healthy: 'Check passed',
  degraded: 'Degraded',
  unavailable: 'Unavailable',
  stale: 'Stale',
  unsupported: 'Unsupported',
  not_checkable: 'Not checkable'
} as const;
const reasons = {
  available: 'The stated read-only check passed.',
  not_configured: 'No installation setting was observed.',
  not_mounted: 'Check the approved root mount in the selected installation.',
  unreachable: 'The application could not reach the declared service.',
  timeout: 'The check timed out; inspect the service with its operator tools.',
  unhealthy: 'The service did not return the expected result.',
  migration_required: 'An operator should review the pending migrations.',
  migration_mismatch: 'The migration history does not match this release.',
  malformed_response: 'The service returned an unexpected response.',
  unsupported: 'Outside the supported diagnostic scope.',
  not_checkable: 'The application cannot verify this capability.',
  host_ingress_not_checkable:
    'Not checkable from inside the container. Run ./bin/https check-ingress on the host for HTTPS reachability only, not application health or installation readiness.',
  stale: 'Request a fresh observation before treating this as current.',
  anonymous_access_refused:
    'Anonymous access refused; signed access and durability are unverified.',
  persistence_not_verified: 'Use the operator tools to verify persistence and recovery.',
  https_unverified: 'Check the exact origin from the host using the ingress tools.',
  internal_unavailable: 'The application check did not complete.'
} as const;

type Reading = Readonly<{
  key: keyof typeof labels;
  state: keyof typeof states;
  reason: keyof typeof reasons;
  observedAt: number;
  version: string | null;
}>;
export type CapabilityReport = Readonly<{ reportedAt: number; readings: readonly Reading[] }>;

function known<T extends object>(values: T, key: unknown): key is keyof T {
  return typeof key === 'string' && Object.hasOwn(values, key);
}

function timestamp(value: unknown) {
  return typeof value === 'string' && /^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/.test(value)
    ? Date.parse(value)
    : NaN;
}

/** Retain a closed projection; supplier prose, root names and unknown fields never reach copy or display. */
export function decodeCapabilityReport(value: unknown): CapabilityReport | null {
  if (
    !hasExactKeys(value, ['schema_version', 'reported_at', 'capabilities']) ||
    value.schema_version !== 1
  )
    return null;
  const reportedAt = timestamp(value.reported_at);
  const rows: unknown = value.capabilities;
  if (!Number.isFinite(reportedAt) || !Array.isArray(rows) || rows.length > capabilityCount)
    return null;
  const readings: Reading[] = [];
  for (const row of rows as unknown[]) {
    if (
      !hasExactKeys(row, [
        'key',
        'observed_state',
        'support_state',
        'freshness',
        'reason_code',
        'observed_at',
        'version',
        'explanation',
        'approved_roots'
      ])
    )
      return null;
    const observedAt = timestamp(row.observed_at);
    if (
      !known(labels, row.key) ||
      !known(states, row.observed_state) ||
      !known(reasons, row.reason_code) ||
      !Number.isFinite(observedAt) ||
      readings.some((reading) => reading.key === row.key) ||
      (row.support_state !== 'supported' && row.support_state !== 'unsupported') ||
      (row.freshness !== 'fresh' && row.freshness !== 'stale')
    )
      return null;
    const key = row.key;
    const state =
      row.freshness === 'stale'
        ? 'stale'
        : row.support_state === 'unsupported'
          ? 'unsupported'
          : row.observed_state;
    if ((state === 'healthy') !== (row.reason_code === 'available')) return null;
    readings.push({
      key,
      state,
      reason: row.reason_code,
      observedAt,
      version:
        (key === 'application' || key === 'postgresql') &&
        typeof row.version === 'string' &&
        /^\d{1,4}\.\d{1,4}(?:\.\d{1,4})?$/.test(row.version)
          ? row.version
          : null
    });
  }
  return { reportedAt, readings };
}

export function capabilityRows(report: CapabilityReport, now: number, retained: boolean) {
  return report.readings.map((row) => {
    // PHP records whole seconds, so use the earlier edge of that interval.
    const stale = retained || now < row.observedAt || now - row.observedAt >= freshnessWindow;
    const state = stale ? 'stale' : row.state;
    return {
      key: row.key,
      label: labels[row.key],
      state,
      status: states[state],
      note: stale || state === 'stale' ? reasons.stale : reasons[row.reason],
      release:
        !stale && state === 'healthy' && row.version
          ? `${row.key === 'application' ? 'PHP runtime release' : 'PostgreSQL server release'} ${row.version}`
          : null,
      observedAt: new Date(row.observedAt).toISOString()
    };
  });
}

export function diagnosticText(report: CapabilityReport, now: number, retained: boolean) {
  return [
    `Fight Planning guide r${guideRevision} | ${guideSource}`,
    `Source: GET /api/v1${capabilityPath} | schema 1`,
    `Reported: ${new Date(report.reportedAt).toISOString()}`,
    ...capabilityRows(report, now, retained).map(
      ({ label, status, note, release, observedAt }) =>
        `${label} | ${status} | ${observedAt} | ${note}${release ? ` | ${release}` : ''}`
    )
  ].join('\n');
}

export function installationReader(
  api: Pick<ApiClient, 'get'>,
  cache: AuthorityCache,
  accessLost: (kind: 'authentication' | 'authorization') => void
) {
  return async (scope: AuthorityScope) => {
    if (!scope.isCurrent() || evaluateAccess(cache.getSnapshot(), requirements) !== 'allowed')
      return apiFailure('authorization');
    const result = await api.get(capabilityPath, decodeCapabilityReport, {
      access: 'required',
      signal: scope.signal
    });
    if (!scope.isCurrent()) return apiFailure('cancelled');
    if (
      !result.ok &&
      (result.error.kind === 'authentication' || result.error.kind === 'authorization')
    )
      accessLost(result.error.kind);
    return result;
  };
}

export type InstallationReader = ReturnType<typeof installationReader>;
