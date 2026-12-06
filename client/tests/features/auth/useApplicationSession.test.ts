import { afterEach, expect, it, vi } from 'vitest';

import { createApplicationSession } from '@/features/auth/useApplicationSession';

import { jsonResponse } from '../../activationFixtures';

const origin = '/api/v1';
const capabilities = `${origin}/installation/capabilities`;
const refresh = `${origin}/auth/refresh`;
const me = `${origin}/me`;

afterEach(() => vi.unstubAllGlobals());

it.each([
  {
    status: 401,
    kind: 'authentication',
    message: 'Authentication required.',
    recoveryRefreshes: 1
  },
  { status: 403, kind: 'authorization', message: 'Permission denied.', recoveryRefreshes: 0 }
])(
  'recovers from a capability $kind failure with $recoveryRefreshes token exchanges',
  async ({ status, kind, message, recoveryRefreshes }) => {
    const identity = crypto.randomUUID();
    let refreshes = 0;
    let capabilityRejected = false;
    const fetch = vi.fn((url: string) => {
      switch (url) {
        case `${origin}/auth/csrf`: {
          const expiresAt = Math.floor(Date.now() / 1000) + 900;
          return Promise.resolve(
            jsonResponse({ proof: `${expiresAt}.${'c'.repeat(64)}`, expires_at: expiresAt })
          );
        }
        case refresh:
          return Promise.resolve(
            jsonResponse({
              access_token: `header.payload.signature${++refreshes}`,
              issued_at: 1000,
              expires_at: 1900
            })
          );
        case me:
          return Promise.resolve(
            jsonResponse({
              user_id: identity,
              email: 'reader@example.test',
              roles: ['ROLE_USER'],
              permissions: capabilityRejected
                ? ['VIEW_DASHBOARD']
                : ['READ_INSTALLATION_INFORMATION']
            })
          );
        case capabilities:
          capabilityRejected = true;
          return Promise.resolve(
            jsonResponse({ status: 'fail', data: { message } }, status, false)
          );
        default:
          throw new Error('Unexpected application request');
      }
    });
    vi.stubGlobal('fetch', fetch);
    const owner = createApplicationSession({
      schemaVersion: 2,
      apiBasePath: origin,
      appDebug: false,
      swaggerAvailable: false
    });

    try {
      await owner.coordinator.restore();
      await owner.authority.load();
      const scope = owner.authority.captureScope();
      fetch.mockClear();

      await expect(owner.readInstallation(scope)).resolves.toMatchObject({
        ok: false,
        error: { kind }
      });

      expect(scope.isCurrent()).toBe(false);
      await vi.waitFor(() =>
        expect(owner.authority.getSnapshot()).toMatchObject({
          status: 'authenticated',
          principal: { permissions: ['VIEW_DASHBOARD'] }
        })
      );
      const paths = fetch.mock.calls.map(([url]) => url);
      expect(paths.filter((url) => url === me)).toHaveLength(1);
      expect(paths.filter((url) => url === refresh)).toHaveLength(recoveryRefreshes);
      expect(paths.filter((url) => url === capabilities)).toHaveLength(1);
    } finally {
      owner.coordinator.dispose();
      owner.authority.dispose();
      owner.intent.dispose();
    }
  }
);
