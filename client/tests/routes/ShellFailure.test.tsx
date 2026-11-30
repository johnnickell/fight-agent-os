import { act, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';

import { ShellApplication } from '@/ShellApplication';

import { applicationSession } from '../applicationFixtures';

import type { ApplicationSession } from '@/features/auth/useApplicationSession';

const owner = vi.hoisted(() => ({ session: null as ApplicationSession | null }));
vi.mock('@/features/auth/useApplicationSession', () => ({
  useApplicationSession: () => ({ session: owner.session, retired: false })
}));
const dashboard = vi.hoisted(() => {
  let finishLoading!: () => void;
  const loading = new Promise<void>((resolve) => {
    finishLoading = resolve;
  });
  return { loading, finishLoading };
});
vi.mock('@/pages/DashboardPage', async () => {
  await dashboard.loading;
  throw new Error('token-cookie-password-stack-SQL-private-module-failure');
});

it('removes the entire protected frame on render/import failure and presents safe bounded recovery', async () => {
  const session = applicationSession();
  owner.session = session;
  await session.coordinator.restore();
  const mounted = render(
    <ShellApplication
      configuration={
        '{"schema_version":2,"api_base_path":"/api/v1","app_debug":false,"swagger_available":false}'
      }
      pathname="/"
    />,
    { onCaughtError: () => {} }
  );
  try {
    expect(screen.getByText('Loading application')).toBeVisible();
    expect(screen.getByRole('button', { name: 'User Menu' })).toBeVisible();

    // Settle the lazy import inside act so React commits the boundary before the assertions.
    await act(async () => {
      dashboard.finishLoading();
      await vi.dynamicImportSettled();
    });

    expect(screen.getByRole('heading', { name: 'Application unavailable' })).toBeVisible();
    expect(screen.getByRole('alert')).toBeVisible();
    expect(screen.getByRole('main')).toBeVisible();
    expect(screen.getByRole('link', { name: 'Reload application' })).toHaveAttribute('href', '/');
    expect(screen.queryByRole('button', { name: 'User Menu' })).not.toBeInTheDocument();
    expect(document.body.textContent).not.toContain(
      'token-cookie-password-stack-SQL-private-module-failure'
    );
  } finally {
    mounted.unmount();
    session.dispose();
  }
});
