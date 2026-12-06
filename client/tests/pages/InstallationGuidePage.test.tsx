import { apiFailure, AuthorityCache } from '@fight-systems/react-foundation/account';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';

import { installationPermission } from '@/features/installation/capabilities';
import InstallationGuidePage from '@/pages/InstallationGuidePage';
import { matchApplicationRoute } from '@/routes/applicationRoutes';
import { GuardedRoute } from '@/routes/GuardedRoute';

import { deferred } from '../apiFixtures';
import { principal } from '../authorityFixtures';

import type { CapabilityReport, InstallationReader } from '@/features/installation/capabilities';
import type { ApiResult } from '@fight-systems/react-foundation/account';

const caches: AuthorityCache[] = [];
afterEach(() => {
  caches.splice(0).forEach((cache) => cache.dispose());
  vi.restoreAllMocks();
  Reflect.deleteProperty(navigator, 'clipboard');
});

async function fixture(permissions: string[] = [installationPermission]) {
  const lookup = vi.fn(() =>
    Promise.resolve({ status: 'principal' as const, principal: { ...principal, permissions } })
  );
  const cache = new AuthorityCache(lookup);
  caches.push(cache);
  await cache.load();
  const observedAt = Date.now();
  const report: CapabilityReport = {
    reportedAt: observedAt,
    readings: [
      { key: 'application', state: 'healthy', reason: 'available', observedAt, version: '8.5.12' }
    ]
  };
  const read = vi
    .fn<InstallationReader>()
    .mockResolvedValue({ ok: true, value: report, correlationId: null });
  const route = matchApplicationRoute('/installation-guide');
  if (!route) throw new Error('Guide route missing');
  render(
    <GuardedRoute cache={cache} route={route}>
      <InstallationGuidePage cache={cache} read={read} />
    </GuardedRoute>
  );
  return { cache, read, report };
}

const check = () => screen.getByRole('button', { name: 'Check installation capabilities' });

it('does not open the guide or read private observations without the specific permission', async () => {
  const { read } = await fixture(['VIEW_DASHBOARD', 'READ_SWAGGER']);
  expect(
    screen.queryByRole('heading', { name: 'Planning installation guide' })
  ).not.toBeInTheDocument();
  expect(read).not.toHaveBeenCalled();
});

it('uses the chosen platform, keeping unsupported hosts out of the mutation instructions', async () => {
  const { read } = await fixture();
  const select = screen.getByRole('combobox', { name: 'Host platform and package manager' });
  fireEvent.change(select, { target: { value: 'mac' } });
  expect(screen.getByText('Pending qualification', { exact: false })).toBeVisible();
  expect(select).toHaveDisplayValue('macOS');
  expect(
    screen.getByRole('heading', { name: 'Install only the missing prerequisites' })
  ).toBeVisible();
  fireEvent.change(select, { target: { value: 'other' } });
  expect(screen.getByText('Unsupported by this guide')).toBeVisible();
  expect(
    screen.queryByRole('heading', { name: 'Prepare the selected installation' })
  ).not.toBeInTheDocument();
  expect(read).not.toHaveBeenCalled();
});

it('announces pending and partial results, copies once on request, and keeps offline results visibly stale', async () => {
  const { read, report } = await fixture();
  const clipboard = vi.fn<(text: string) => Promise<void>>().mockResolvedValue();
  Object.defineProperty(navigator, 'clipboard', {
    configurable: true,
    value: { writeText: clipboard }
  });
  const connection = vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(true);
  const response = deferred<ApiResult<CapabilityReport>>();
  read.mockReturnValueOnce(response.promise);
  const button = check();
  button.focus();
  fireEvent.click(button);
  expect(button).toHaveFocus();
  expect(button).toHaveAttribute('aria-disabled', 'true');
  expect(screen.getByText('Checking installation capabilities.')).toHaveAttribute('role', 'status');
  fireEvent.click(button);
  expect(read).toHaveBeenCalledOnce();
  await act(async () => {
    response.resolve({ ok: true, value: report, correlationId: null });
    await response.promise;
  });
  expect(screen.getByText('Partial result.', { exact: false })).toBeVisible();
  const copy = screen.getByRole('button', { name: 'Copy application diagnostic' });
  fireEvent.click(copy);
  expect(await screen.findByText('Application diagnostic copied.')).toBeVisible();
  expect(screen.getByText('PHP runtime release 8.5.12.', { exact: false })).toBeVisible();
  expect(clipboard).toHaveBeenCalledExactlyOnceWith(
    expect.stringContaining('PHP runtime release 8.5.12')
  );
  connection.mockReturnValue(false);
  act(() => {
    window.dispatchEvent(new Event('offline'));
  });
  expect(screen.getByText('Offline.', { exact: false })).toBeVisible();
  expect(screen.getByText('Stale.')).toBeVisible();
  expect(check()).toHaveAttribute('aria-disabled', 'true');
  connection.mockReturnValue(true);
  act(() => {
    window.dispatchEvent(new Event('online'));
  });
  expect(screen.getByText('Connection restored.', { exact: false })).toBeVisible();
  expect(read).toHaveBeenCalledOnce();
  expect(screen.getByText('Stale.')).toBeVisible();
});

it.each(['absent', 'rejected'])(
  'offers the same manual diagnostic when clipboard is %s',
  async (mode) => {
    await fixture();
    const clipboard = vi
      .fn<(text: string) => Promise<void>>()
      .mockRejectedValue(new Error('Denied'));
    Object.defineProperty(navigator, 'clipboard', {
      configurable: true,
      value: mode === 'rejected' ? { writeText: clipboard } : undefined
    });
    fireEvent.click(check());
    const copy = await screen.findByRole('button', { name: 'Copy application diagnostic' });
    copy.focus();
    fireEvent.click(copy);
    expect(await screen.findByText(/Clipboard unavailable/)).toHaveAttribute('role', 'status');
    expect(copy).toHaveFocus();
    const summary = screen.getByText('View diagnostic text for manual copy');
    fireEvent.click(summary);
    const diagnostic = summary.parentElement as HTMLDetailsElement;
    expect(diagnostic.open).toBe(true);
    const visible = within(diagnostic).getByText(/Source: GET/);
    expect(visible).toBeVisible();
    if (mode === 'rejected') expect(visible.textContent).toBe(clipboard.mock.calls[0]?.[0]);
  }
);

it('announces an aged report even while connected, without exposing old release values', async () => {
  const { read, report } = await fixture();
  read.mockResolvedValueOnce({
    ok: true,
    value: {
      ...report,
      readings: report.readings.map((row) => ({ ...row, observedAt: row.observedAt - 15_000 }))
    },
    correlationId: null
  });
  fireEvent.click(check());
  expect(await screen.findByText(/observations are stale/)).toHaveAttribute('role', 'status');
  expect(screen.getByText('Stale.')).toBeVisible();
  expect(screen.queryByText(/PHP runtime release/)).not.toBeInTheDocument();
});

it('does not equate a complete passing report with installation success', async () => {
  const { read, report } = await fixture();
  const keys = [
    'application',
    'postgresql',
    'migrations',
    'https_ingress',
    'approved_roots',
    'planning_storage',
    'mailpit',
    'persistence'
  ] as const;
  read.mockResolvedValueOnce({
    ok: true,
    value: {
      ...report,
      readings: keys.map((key) => ({
        key,
        state: 'healthy',
        reason: 'available',
        observedAt: report.reportedAt,
        version: null
      }))
    },
    correlationId: null
  });
  fireEvent.click(check());
  expect(await screen.findByText(/not proof of installation success/)).toHaveAttribute(
    'role',
    'status'
  );
});

it('keeps empty reports, unavailable reads, protocol errors and denied reads honest', async () => {
  const { read, report } = await fixture();
  read.mockResolvedValueOnce({ ok: true, value: { ...report, readings: [] }, correlationId: null });
  fireEvent.click(check());
  expect(
    await screen.findByText('The server returned no observations.', { exact: false })
  ).toBeVisible();
  expect(
    screen.queryByRole('button', { name: 'Copy application diagnostic' })
  ).not.toBeInTheDocument();
  read.mockResolvedValueOnce(apiFailure('unavailable'));
  fireEvent.click(check());
  expect(
    await screen.findByText('Installation observations are unavailable.', { exact: false })
  ).toBeVisible();
  read.mockResolvedValueOnce(apiFailure('protocol'));
  fireEvent.click(check());
  expect(
    await screen.findByText('The check did not return a usable report.', { exact: false })
  ).toBeVisible();
  fireEvent.click(check());
  expect(await screen.findByRole('button', { name: 'Copy application diagnostic' })).toBeVisible();
  read.mockResolvedValueOnce(apiFailure('authorization'));
  fireEvent.click(check());
  expect(await screen.findByText('The server denied this check.', { exact: false })).toBeVisible();
  expect(
    screen.queryByRole('button', { name: 'Copy application diagnostic' })
  ).not.toBeInTheDocument();
});

it('retires private observations and cannot adopt a result after losing current authority', async () => {
  const { cache, read, report } = await fixture();
  fireEvent.click(check());
  expect(await screen.findByRole('button', { name: 'Copy application diagnostic' })).toBeVisible();
  const response = deferred<ApiResult<CapabilityReport>>();
  read.mockReturnValueOnce(response.promise);
  fireEvent.click(check());
  act(() => cache.resume());
  await act(async () => {
    response.resolve({ ok: true, value: report, correlationId: null });
    await response.promise;
  });
  expect(
    screen.queryByRole('button', { name: 'Copy application diagnostic' })
  ).not.toBeInTheDocument();
  expect(read).toHaveBeenCalledTimes(2);
});
