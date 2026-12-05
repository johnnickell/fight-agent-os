import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it, vi } from 'vitest';

import { apiFailure } from '../../../src/api/ApiResult.js';
import { AuthorityCache } from '../../../src/features/authority/AuthorityCache.js';
import { ManageUserRoles, roleApplyNotice } from '../../../src/features/users/ManageUserRoles.js';

import type { ComponentProps } from 'react';

async function mount(options: Partial<ComponentProps<typeof ManageUserRoles>> = {}) {
  const cache = new AuthorityCache(() =>
    Promise.resolve({
      status: 'principal',
      principal: {
        userId: crypto.randomUUID(),
        email: 'operator@example.test',
        roles: ['ROLE_USER'],
        permissions: ['READ_USERS', 'READ_ROLES', 'MANAGE_USER_ROLES', 'ASSIGN_SUPER_ADMIN']
      }
    })
  );
  await cache.load();
  const target = {
    userId: crypto.randomUUID(),
    email: 'target@example.test',
    state: 'active' as const,
    roles: [{ name: 'ROLE_USER', managed: true }],
    createdAt: '2026-10-25T12:00:00+00:00',
    updatedAt: '2026-10-25T12:00:00+00:00'
  };
  const role = { id: crypto.randomUUID(), name: 'ROLE_TEST', managed: false };
  const detail = vi
    .fn<ComponentProps<typeof ManageUserRoles>['directory']['detail']>()
    .mockResolvedValue({ ok: true, value: target, correlationId: null });
  const roles = vi
    .fn<ComponentProps<typeof ManageUserRoles>['administration']['roles']>()
    .mockResolvedValue({ ok: true, value: { rows: [role], totalPages: 1 }, correlationId: null });
  const props = {
    target,
    cache,
    scope: cache.captureScope(),
    directory: { detail },
    administration: { roles, retryRead: vi.fn() },
    apply: vi.fn(),
    close: vi.fn(),
    busy: false,
    ...options
  };
  const view = render(<ManageUserRoles {...props} />);
  return {
    target,
    role,
    props,
    roles,
    view,
    dispose: () => {
      view.unmount();
      cache.dispose();
    }
  };
}

it('undoes a staged removal and submits only the visible addition', async () => {
  const { target, role, props, dispose } = await mount();
  try {
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Remove ROLE_USER' }));
    expect(screen.getByText('Removal staged')).toBeVisible();
    await user.click(screen.getByRole('button', { name: 'Discard staged removal of ROLE_USER' }));
    expect(screen.getByRole('button', { name: 'Cancel' })).toHaveFocus();
    expect(screen.getByRole('button', { name: 'Apply' })).toBeDisabled();
    await user.click(screen.getByRole('button', { name: 'Add ROLE_TEST' }));
    expect(screen.getByText('Addition staged')).toBeVisible();
    expect(props.apply).not.toHaveBeenCalled();
    await user.click(screen.getByRole('button', { name: 'Apply' }));
    expect(props.apply).toHaveBeenCalledExactlyOnceWith(target, [{ kind: 'assign', role }], false);
  } finally {
    dispose();
  }
});

it.each(['refused', 'failed'])(
  'does not edit without current assignments: %s',
  async (scenario) => {
    const detail = vi.fn<ComponentProps<typeof ManageUserRoles>['directory']['detail']>();
    if (scenario === 'refused') detail.mockResolvedValue(apiFailure('authorization'));
    else detail.mockRejectedValue(new Error('not available'));
    const { roles, props, dispose } = await mount({ directory: { detail } });
    try {
      expect(await screen.findByRole('alert')).toHaveTextContent(
        'Current assignments cannot be managed'
      );
      expect(screen.getByRole('button', { name: 'Apply' })).toBeDisabled();
      expect(roles).not.toHaveBeenCalled();
      await userEvent.click(screen.getByRole('button', { name: 'Close' }));
      expect(props.close).toHaveBeenCalledOnce();
    } finally {
      dispose();
    }
  }
);

it('keeps Apply blocked if its scope retires before the dialog updates', async () => {
  const { props, dispose } = await mount();
  try {
    await userEvent.click(await screen.findByRole('button', { name: 'Add ROLE_TEST' }));
    await act(() => props.cache.signal('refresh-started'));
    await userEvent.click(screen.getByRole('button', { name: 'Apply' }));
    expect(props.apply).not.toHaveBeenCalled();
  } finally {
    dispose();
  }
});

it.each([
  [undefined, '2 role changes confirmed.'],
  ['denied', 'The server declined a change.'],
  ['unconfirmed', 'The next change could not be confirmed.'],
  ['interrupted', 'Apply stopped because current access or target state could not be verified.'],
  ['unavailable', 'Current role IDs could not be verified.']
] as const)('describes the known outcome separately from membership: %s', (stop, text) => {
  const result = roleApplyNotice(stop ? { confirmed: 1, stop } : { confirmed: 2 });
  expect(result.message).toContain(text);
  expect(result.message).toMatch(stop ? /^1 role change confirmed/ : /^2 role changes confirmed/);
  expect(result.error).toBe(Boolean(stop));
});
