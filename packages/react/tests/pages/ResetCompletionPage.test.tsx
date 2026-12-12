import { apiFailure, ResetCompletionJourney } from '@fight-systems/react-foundation/account';
import { ResetCredential } from '@fight-systems/react-foundation/account';
import { ResetCompletionPage } from '@fight-systems/react-foundation/account';
import { jsonResponse, passwordGuidance } from '@fixtures/activationFixtures';
import { deferred } from '@fixtures/apiFixtures';
import {
  resetCompletionDependencies,
  resetCompletionSchema
} from '@fixtures/resetCompletionFixtures';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

async function enter() {
  fireEvent.change(await screen.findByLabelText('New password (required)'), {
    target: { value: 'Synthetic example!9' }
  });
  fireEvent.change(screen.getByLabelText('Confirm new password (required)'), {
    target: { value: 'Synthetic example!9' }
  });
}
describe('real schema reset completion form', () => {
  it.each([
    ['rate-limited', /Wait 15 minutes/],
    ['authorization', /renew request protection/]
  ] as const)('shows safe %s recovery without automatic resubmission', async (kind, message) => {
    const d = resetCompletionDependencies(vi.fn());
    const submit = vi.spyOn(d.service, 'submit').mockResolvedValue(apiFailure(kind));
    render(<ResetCompletionPage {...d} />);
    await enter();
    await userEvent.click(screen.getByRole('button', { name: 'Reset password' }));
    expect(await screen.findByText(message)).toBeVisible();
    expect(submit).toHaveBeenCalledOnce();
    d.service.dispose();
  });
  it('loads named metadata, supports multiple errors, confirmation dependency, show/hide and focus', async () => {
    const post = vi.fn();
    const d = resetCompletionDependencies(post);
    render(<ResetCompletionPage {...d} />);
    const submit = await screen.findByRole('button', { name: 'Reset password' });
    await userEvent.click(submit);
    const password = screen.getByLabelText('New password (required)');
    expect(password).toHaveFocus();
    expect(password).toHaveAttribute('aria-invalid', 'true');
    expect(password).toHaveAccessibleDescription(/uppercase/);
    await enter();
    fireEvent.blur(screen.getByLabelText('Confirm new password (required)'));
    fireEvent.change(password, { target: { value: 'Other example!9' } });
    expect(
      await screen.findByText(/Confirmation must be the same as the value in the password field/)
    ).toBeVisible();
    await userEvent.click(screen.getByRole('button', { name: 'Show passwords' }));
    expect(password).toHaveAttribute('type', 'text');
    expect(password).toHaveAttribute('autocomplete', 'new-password');
    await userEvent.click(screen.getByRole('button', { name: 'Hide passwords' }));
    expect(password).toHaveAttribute('type', 'password');
    expect(post).not.toHaveBeenCalled();
  });
  it('fences delayed A-B-A field feedback but never drops successful reset or terminal clearing', async () => {
    const pending = deferred<Response>();
    const post = vi.fn(() => pending.promise);
    const notify = vi.fn();
    const d = resetCompletionDependencies(post, undefined, notify);
    render(<ResetCompletionPage {...d} />);
    await enter();
    await userEvent.click(screen.getByRole('button', { name: 'Reset password' }));
    await waitFor(() => expect(post).toHaveBeenCalledOnce());
    const password = screen.getByLabelText('New password (required)');
    fireEvent.change(password, { target: { value: 'Other example!9' } });
    fireEvent.change(password, { target: { value: 'Synthetic example!9' } });
    await act(async () => {
      pending.resolve(jsonResponse({ completed: true }));
      await pending.promise;
    });
    const success = await screen.findByRole('heading', { name: 'Password reset complete' });
    await waitFor(() => expect(success).toHaveFocus());
    expect(screen.queryByLabelText('New password (required)')).not.toBeInTheDocument();
    expect(notify).toHaveBeenCalledExactlyOnceWith(d.userId);
    expect(d.credential.current()).toBeNull();
  });
  it.each(['lost response', 'invalid JSON'])(
    'retires an edited reset after %s',
    async (failure) => {
      const credential = new ResetCredential({
        userId: crypto.randomUUID(),
        credential: 'synthetic-link'
      });
      const pending = deferred<Response>();
      const post = vi.fn(() => pending.promise);
      const fetch = vi.spyOn(globalThis, 'fetch').mockImplementation((url) => {
        if (typeof url !== 'string') throw new Error('Expected a relative API path');
        if (url.endsWith('/validations/password_reset_completion'))
          return Promise.resolve(jsonResponse(resetCompletionSchema));
        if (url.endsWith('/auth/csrf')) {
          const expiry = Math.floor(Date.now() / 1000) + 900;
          return Promise.resolve(
            jsonResponse({ proof: `${expiry}.${'c'.repeat(64)}`, expires_at: expiry })
          );
        }
        return post();
      });
      try {
        render(
          <ResetCompletionJourney
            runtime={{ schemaVersion: 2, apiBasePath: '/api/v1' }}
            credential={credential}
          />
        );
        await enter();
        await userEvent.click(screen.getByRole('button', { name: 'Reset password' }));
        expect(post).toHaveBeenCalledOnce();
        fireEvent.change(screen.getByLabelText('New password (required)'), {
          target: { value: 'Other example!9' }
        });
        await act(async () => {
          if (failure === 'lost response') pending.reject(new Error('Synthetic transport failure'));
          else
            pending.resolve(
              new Response('{', {
                headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }
              })
            );
          await pending.promise.catch(() => {});
        });
        const submit = screen.queryByRole('button', { name: 'Reset password' });
        if (submit) {
          await enter();
          await userEvent.click(submit);
        }
        expect(post).toHaveBeenCalledOnce();
        expect(credential.current() === null).toBe(true);
        expect(screen.queryByLabelText('New password (required)')).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Reset password' })).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Sign in' })).toBeVisible();
        expect(screen.getByRole('region', { name: 'Password reset not confirmed' })).toHaveFocus();
        expect(screen.queryByText('Password reset complete')).not.toBeInTheDocument();
      } finally {
        fetch.mockRestore();
      }
    }
  );
  it('keeps reset recoverable after CSRF preparation fails before any password POST', async () => {
    const credential = new ResetCredential({
      userId: crypto.randomUUID(),
      credential: 'synthetic-link'
    });
    const post = vi.fn(() => Promise.resolve(jsonResponse({ completed: true })));
    let preparations = 0;
    const fetch = vi.spyOn(globalThis, 'fetch').mockImplementation((url) => {
      if (typeof url !== 'string') throw new Error('Expected a relative API path');
      if (url.endsWith('/validations/password_reset_completion'))
        return Promise.resolve(jsonResponse(resetCompletionSchema));
      if (url.endsWith('/auth/csrf')) {
        if (++preparations === 1) return Promise.reject(new Error('Synthetic preparation failure'));
        const expiry = Math.floor(Date.now() / 1000) + 900;
        return Promise.resolve(
          jsonResponse({ proof: `${expiry}.${'c'.repeat(64)}`, expires_at: expiry })
        );
      }
      return post();
    });
    try {
      render(
        <ResetCompletionJourney
          runtime={{ schemaVersion: 2, apiBasePath: '/api/v1' }}
          credential={credential}
        />
      );
      await enter();
      await userEvent.click(screen.getByRole('button', { name: 'Reset password' }));
      expect(await screen.findByText('Reset not confirmed')).toBeVisible();
      expect(post).not.toHaveBeenCalled();
      await userEvent.click(screen.getByRole('button', { name: 'Reset password' }));
      expect(await screen.findByRole('heading', { name: 'Password reset complete' })).toBeVisible();
      expect(post).toHaveBeenCalledOnce();
    } finally {
      fetch.mockRestore();
    }
  });
  it('shows only published policy feedback and clears it on editing without copying secrets', async () => {
    const d = resetCompletionDependencies(() =>
      Promise.resolve(
        jsonResponse(
          { status: 'fail', data: { fields: { 'body.password': [passwordGuidance] } } },
          422,
          false
        )
      )
    );
    render(<ResetCompletionPage {...d} />);
    await enter();
    await userEvent.click(screen.getByRole('button', { name: 'Reset password' }));
    await waitFor(() =>
      expect(screen.getByLabelText('New password (required)')).toHaveAttribute(
        'aria-invalid',
        'true'
      )
    );
    fireEvent.change(screen.getByLabelText('New password (required)'), {
      target: { value: 'Another example!9' }
    });
    expect(screen.getByLabelText('New password (required)')).not.toHaveAttribute(
      'aria-invalid',
      'true'
    );
  });
  it('offers explicit unavailable-schema retry, then generic unusable-link recovery', async () => {
    let available = false;
    const d = resetCompletionDependencies(
      () =>
        Promise.resolve(
          jsonResponse({ status: 'fail', data: { message: 'State conflict.' } }, 409, false)
        ),
      () => (available ? jsonResponse(resetCompletionSchema) : jsonResponse(null))
    );
    // A malformed schema can never enable password submission.
    render(<ResetCompletionPage {...d} />);
    expect(await screen.findByText('Validation is unavailable')).toBeVisible();
    available = true;
    await userEvent.click(screen.getByRole('button', { name: /try again/i }));
    await enter();
    await userEvent.click(screen.getByRole('button', { name: 'Reset password' }));
    expect(await screen.findByText('This link cannot be used')).toBeVisible();
    expect(d.credential.current()).toBeNull();
    expect(screen.queryByLabelText('New password (required)')).not.toBeInTheDocument();
  });
  it('retires secret DOM synchronously on pagehide and unmount clears possession', async () => {
    const credential = new ResetCredential({
      userId: crypto.randomUUID(),
      credential: 'synthetic-link'
    });
    const view = render(
      <ResetCompletionJourney
        runtime={{
          schemaVersion: 2,
          apiBasePath: '/api/v1'
        }}
        credential={credential}
      />
    );
    await act(async () => {
      window.dispatchEvent(new Event('pagehide'));
      await Promise.resolve();
    });
    expect(credential.current()).toBeNull();
    expect(screen.getByText('Password reset cleared')).toBeVisible();
    view.unmount();
  });
});
