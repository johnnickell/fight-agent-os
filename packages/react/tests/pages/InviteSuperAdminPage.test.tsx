import { AuthorityCache } from '@fight-systems/react-foundation/account';
import { InviteSuperAdminPage } from '@fight-systems/react-foundation/account';
import { deferred } from '@fixtures/apiFixtures';
import { authenticatedCache, principal } from '@fixtures/authorityFixtures';
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

import type { PrincipalLoadResult } from '@fight-systems/react-foundation/account';
import type { InvitationIssuanceOutcome } from '@fight-systems/react-foundation/account';

const caches: AuthorityCache[] = [];
afterEach(() => caches.splice(0).forEach((cache) => cache.dispose()));
async function setup(
  permissions = ['INVITE_USERS', 'ASSIGN_SUPER_ADMIN', 'READ_USERS'],
  result: InvitationIssuanceOutcome = { kind: 'accepted', userId: crypto.randomUUID() }
) {
  const cache = authenticatedCache({ ...principal, permissions });
  caches.push(cache);
  await cache.load();
  const submitElevated = vi.fn(() => Promise.resolve(result));
  const rendered = render(<InviteSuperAdminPage service={{ submitElevated }} cache={cache} />);
  return { ...rendered, cache, submitElevated };
}
async function review(email = ' Person@EXAMPLE.test ') {
  const user = userEvent.setup();
  await user.click(screen.getByLabelText('Email (required)'));
  await user.paste(email);
  await user.keyboard('{Enter}');
  return screen.findByRole('dialog');
}
async function confirm() {
  await userEvent.click(screen.getByRole('button', { name: 'Confirm Super Admin invitation' }));
}

describe('InviteSuperAdminPage', () => {
  it('keeps invalid email out of confirmation and resets the field and its error on Clear', async () => {
    const { submitElevated } = await setup();
    const email = screen.getByLabelText('Email (required)');
    fireEvent.change(email, { target: { value: 'not an email' } });
    const user = userEvent.setup();
    await user.click(screen.getByRole('button', { name: 'Review Super Admin invitation' }));
    expect(email).toHaveFocus();
    expect(email).toHaveAttribute('aria-invalid', 'true');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Clear email' }));
    expect(email).toHaveFocus();
    expect(email).toHaveValue('');
    expect(email).not.toHaveAttribute('aria-invalid');
    expect(submitElevated).not.toHaveBeenCalled();
  });

  it('starts a separate invitation with a focused empty field and no automatic submission', async () => {
    const { submitElevated } = await setup();
    await review();
    await confirm();
    await userEvent.click(screen.getByRole('button', { name: 'Start a separate invitation' }));
    const email = screen.getByLabelText('Email (required)');
    expect(email).toHaveFocus();
    expect(email).toHaveValue('');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(submitElevated).toHaveBeenCalledOnce();
  });
  it('requires explicit canonical-target confirmation, starts Cancel-focused, traps Tab and returns focus on Escape', async () => {
    const d = await setup();
    const dialog = await review();
    expect(d.submitElevated).not.toHaveBeenCalled();
    expect(within(dialog).getByText('person@example.test')).toBeVisible();
    expect(within(dialog).getByText(/ROLE_SUPER_ADMIN/)).toBeVisible();
    expect(within(dialog).getByText(/installation-wide administrative authority/)).toBeVisible();
    const cancel = within(dialog).getByRole('button', { name: 'Cancel' });
    await waitFor(() => expect(cancel).toHaveFocus());
    await userEvent.tab({ shift: true });
    expect(
      within(dialog).getByRole('button', { name: 'Confirm Super Admin invitation' })
    ).toHaveFocus();
    await userEvent.tab();
    expect(cancel).toHaveFocus();
    await userEvent.keyboard('{Escape}');
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(screen.getByRole('button', { name: 'Review Super Admin invitation' })).toHaveFocus();
    expect(d.submitElevated).not.toHaveBeenCalled();
  });
  it('submits only after confirmation, clears terminal input and focuses safe success', async () => {
    const d = await setup();
    await review();
    await confirm();
    expect(d.submitElevated).toHaveBeenCalledExactlyOnceWith('person@example.test', {
      email: 'person@example.test',
      confirmed: true
    });
    expect(
      await screen.findByRole('heading', { name: 'Super Admin invitation accepted' })
    ).toHaveFocus();
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Read invitation status' })).toBeVisible();
    expect(screen.getByText(/not proof of inbox receipt/)).toBeVisible();
  });
  it.each([[], ['INVITE_USERS'], ['ASSIGN_SUPER_ADMIN'], ['ROLE_SUPER_ADMIN']])(
    'refuses misleading role or incomplete exact permission combination %j',
    async (...permissions) => {
      const d = await setup(permissions);
      expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
      expect(screen.getByText(/Both current INVITE_USERS/)).toBeVisible();
      expect(d.submitElevated).not.toHaveBeenCalled();
    }
  );
  it('invalidates an open confirmation on edits and requires fresh review of the changed target', async () => {
    const d = await setup();
    await review();
    fireEvent.change(screen.getByLabelText('Email (required)'), {
      target: { value: 'other@example.test' }
    });
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(d.submitElevated).not.toHaveBeenCalled();
    await userEvent.click(screen.getByRole('button', { name: 'Review Super Admin invitation' }));
    expect(within(await screen.findByRole('dialog')).getByText('other@example.test')).toBeVisible();
    await confirm();
    expect(d.submitElevated).toHaveBeenCalledWith('other@example.test', {
      email: 'other@example.test',
      confirmed: true
    });
  });
  it('rechecks authority before opening review even if the form has not rerendered', async () => {
    const d = await setup();
    fireEvent.change(screen.getByLabelText('Email (required)'), {
      target: { value: 'person@example.test' }
    });
    vi.spyOn(d.cache, 'getSnapshot').mockReturnValue({ status: 'stale' });
    fireEvent.click(screen.getByRole('button', { name: 'Review Super Admin invitation' }));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(d.submitElevated).not.toHaveBeenCalled();
  });

  it('rechecks authority before dispatch even if the confirmation has not rerendered', async () => {
    const d = await setup();
    await review();
    vi.spyOn(d.cache, 'getSnapshot').mockReturnValue({ status: 'stale' });
    fireEvent.click(screen.getByRole('button', { name: 'Confirm Super Admin invitation' }));
    expect(d.submitElevated).not.toHaveBeenCalled();
  });

  it('removes confirmation on authority loss and never dispatches with stale authority', async () => {
    const d = await setup();
    await review();
    await act(() => d.cache.signal('refresh-started'));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
    expect(d.submitElevated).not.toHaveBeenCalled();
  });
  it('suppresses duplicate confirmation and ignores late completion after unmount', async () => {
    const d = await setup();
    const work = deferred<InvitationIssuanceOutcome>();
    d.submitElevated.mockImplementation(() => work.promise);
    await review();
    await confirm();
    await userEvent.click(screen.getByRole('button', { name: 'Submitting elevated invitation' }));
    expect(d.submitElevated).toHaveBeenCalledOnce();
    expect(screen.getByRole('button', { name: 'Cancel' })).toBeDisabled();
    d.unmount();
    await act(async () => {
      work.resolve({ kind: 'accepted', userId: crypto.randomUUID() });
      await work.promise;
    });
    expect(screen.queryByText('Super Admin invitation accepted')).not.toBeInTheDocument();
  });
  it.each([
    ['INVITE_USERS', 'ASSIGN_SUPER_ADMIN'],
    ['INVITE_USERS', 'ASSIGN_SUPER_ADMIN', 'MANAGE_USER_INVITATIONS']
  ])('grants no reading from issuance or management %j', async (...permissions) => {
    await setup(permissions);
    await review();
    await confirm();
    await screen.findByRole('heading', { name: 'Super Admin invitation accepted' });
    expect(screen.queryByRole('link', { name: 'Read invitation status' })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Read current Users' })).not.toBeInTheDocument();
  });
  it('stops unconfirmed work with operator investigation, no reinvite or assignment-recovery control', async () => {
    await setup(undefined, { kind: 'unconfirmed', userId: crypto.randomUUID() });
    await review();
    await confirm();
    expect(await screen.findByRole('heading', { name: /stop and investigate/ })).toHaveFocus();
    expect(screen.getByText(/Retry or resend is not assignment repair/)).toBeVisible();
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Read invitation status' })).toBeVisible();
  });
  it.each([null, crypto.randomUUID()])(
    'retains unresolved investigation through repeated same-principal foreground verification (%s)',
    async (userId) => {
      const d = await setup(undefined, { kind: 'unconfirmed', userId });
      await review();
      await confirm();
      await screen.findByRole('heading', { name: /stop and investigate/ });
      for (let verification = 0; verification < 2; ++verification) {
        await act(async () => {
          d.cache.resume();
          expect(d.cache.getSnapshot().status).not.toBe('authenticated');
          await d.cache.load();
        });
        expect(screen.getByRole('heading', { name: /stop and investigate/ })).toBeVisible();
        expect(screen.getByText(/Retry or resend is not assignment repair/)).toBeVisible();
        expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
        expect(screen.queryByRole('button')).not.toBeInTheDocument();
        expect(document.body.textContent).not.toContain('person@example.test');
        expect(d.submitElevated).toHaveBeenCalledOnce();
      }
    }
  );
  it.each(['accepted', 'unconfirmed', 'cancelled'] as const)(
    'retires pending target to investigation during verification without adopting late %s',
    async (kind) => {
      const d = await setup();
      const work = deferred<InvitationIssuanceOutcome>();
      d.submitElevated.mockImplementation(() => work.promise);
      await review();
      await confirm();
      await act(async () => {
        d.cache.resume();
        await d.cache.load();
      });
      expect(screen.getByRole('heading', { name: /stop and investigate/ })).toHaveFocus();
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
      expect(document.body.textContent).not.toContain('person@example.test');
      await act(async () => {
        work.resolve(kind === 'cancelled' ? { kind } : { kind, userId: crypto.randomUUID() });
        await work.promise;
      });
      expect(screen.getByRole('heading', { name: /stop and investigate/ })).toBeVisible();
      expect(screen.queryByRole('button')).not.toBeInTheDocument();
      expect(
        screen.queryByRole('link', { name: 'Read invitation status' })
      ).not.toBeInTheDocument();
      expect(d.submitElevated).toHaveBeenCalledOnce();
    }
  );
  it('retires an unsubmitted target on verification without inventing an unresolved operation', async () => {
    const d = await setup();
    await review();
    await act(async () => {
      d.cache.resume();
      await d.cache.load();
    });
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: /stop and investigate/ })).not.toBeInTheDocument();
    expect(screen.getByLabelText('Email (required)')).toHaveValue('');
    expect(d.submitElevated).not.toHaveBeenCalled();
  });
  it('clears unresolved state on logout rather than lending it to a new authentication', async () => {
    const d = await setup(undefined, { kind: 'unconfirmed', userId: crypto.randomUUID() });
    await review();
    await confirm();
    await screen.findByRole('heading', { name: /stop and investigate/ });
    await act(() => d.cache.signal('logout'));
    expect(screen.queryByRole('heading', { name: /stop and investigate/ })).not.toBeInTheDocument();
    await act(() => d.cache.beginAuthentication().acceptCredentials());
    expect(screen.getByLabelText('Email (required)')).toHaveValue('');
    expect(screen.queryByRole('link', { name: 'Read invitation status' })).not.toBeInTheDocument();
  });
  it.each(['foreground', 'freshness expiry'] as const)(
    'retains only safe investigation during delayed %s verification and gates status by fresh READ_USERS',
    async (verification) => {
      let now = 0;
      const actor = {
        ...principal,
        permissions: ['INVITE_USERS', 'ASSIGN_SUPER_ADMIN', 'READ_USERS']
      };
      const refresh = deferred<PrincipalLoadResult>();
      const loader = vi
        .fn()
        .mockResolvedValueOnce({ status: 'principal', principal: actor })
        .mockImplementation(() => refresh.promise);
      const cache = new AuthorityCache(loader, () => now);
      caches.push(cache);
      await cache.load();
      const submitElevated = vi.fn(() =>
        Promise.resolve({ kind: 'unconfirmed' as const, userId: crypto.randomUUID() })
      );
      render(<InviteSuperAdminPage service={{ submitElevated }} cache={cache} />);
      await review();
      await confirm();
      await screen.findByRole('heading', { name: /stop and investigate/ });
      await act(async () => {
        if (verification === 'foreground') cache.resume();
        else {
          now = 60_001;
          cache.getSnapshot();
        }
        await Promise.resolve();
      });
      expect(cache.getSnapshot().status).toBe('loading');
      expect(screen.getByRole('heading', { name: /stop and investigate/ })).toBeVisible();
      expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
      expect(screen.queryByRole('button')).not.toBeInTheDocument();
      expect(
        screen.queryByRole('link', { name: 'Read invitation status' })
      ).not.toBeInTheDocument();
      await act(async () => {
        refresh.resolve({ status: 'principal', principal: actor });
        await cache.load();
      });
      expect(screen.getByRole('heading', { name: /stop and investigate/ })).toBeVisible();
      expect(screen.getByRole('link', { name: 'Read invitation status' })).toBeVisible();
      expect(submitElevated).toHaveBeenCalledOnce();
    }
  );
  it.each(['identity', 'permission'] as const)(
    'clears unresolved target on verified %s replacement and does not resurrect it on regrant',
    async (change) => {
      const initial = {
        ...principal,
        permissions: ['INVITE_USERS', 'ASSIGN_SUPER_ADMIN', 'READ_USERS']
      };
      let current = initial;
      const cache = new AuthorityCache(() =>
        Promise.resolve({ status: 'principal', principal: current })
      );
      caches.push(cache);
      await cache.load();
      const submitElevated = vi.fn(() =>
        Promise.resolve({ kind: 'unconfirmed' as const, userId: crypto.randomUUID() })
      );
      render(<InviteSuperAdminPage service={{ submitElevated }} cache={cache} />);
      await review();
      await confirm();
      await screen.findByRole('heading', { name: /stop and investigate/ });
      current =
        change === 'identity'
          ? { ...initial, userId: crypto.randomUUID() }
          : { ...initial, permissions: ['INVITE_USERS'] };
      await act(async () => {
        cache.resume();
        await cache.load();
      });
      expect(
        screen.queryByRole('heading', { name: /stop and investigate/ })
      ).not.toBeInTheDocument();
      expect(
        screen.queryByRole('link', { name: 'Read invitation status' })
      ).not.toBeInTheDocument();
      if (change === 'permission') {
        expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
        current = initial;
        await act(async () => {
          cache.resume();
          await cache.load();
        });
      }
      expect(screen.getByLabelText('Email (required)')).toHaveValue('');
      expect(
        screen.queryByRole('heading', { name: /stop and investigate/ })
      ).not.toBeInTheDocument();
      expect(submitElevated).toHaveBeenCalledOnce();
    }
  );
  it.each(['conflict', 'rate-limited', 'authorization', 'validation'] as const)(
    'keeps safe rejected %s input but never replays',
    async (reason) => {
      const d = await setup(undefined, { kind: 'rejected', reason });
      await review();
      await confirm();
      await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
      expect(screen.getByLabelText('Email (required)')).toHaveValue('person@example.test');
      expect(d.submitElevated).toHaveBeenCalledOnce();
      expect(screen.getByRole('button', { name: 'Review Super Admin invitation' })).toBeVisible();
    }
  );
  it('focuses invalid email and renders Unicode as text without persistence or diagnostic payloads', async () => {
    const d = await setup();
    await userEvent.click(screen.getByRole('button', { name: 'Review Super Admin invitation' }));
    expect(screen.getByLabelText('Email (required)')).toHaveFocus();
    expect(screen.getByRole('alert')).toBeVisible();
    await review('équipe@example.test');
    expect(
      within(await screen.findByRole('dialog')).getByText('équipe@example.test')
    ).toBeVisible();
    expect(d.submitElevated).not.toHaveBeenCalled();
    expect(window.location.hash).toBe('');
    expect(window.history.state).toBeNull();
  });
});
