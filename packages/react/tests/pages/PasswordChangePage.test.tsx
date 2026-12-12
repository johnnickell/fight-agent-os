import { apiFailure, PasswordChangePage } from '@fight-systems/react-foundation/account';
import { jsonResponse, passwordGuidance } from '@fixtures/activationFixtures';
import { deferred } from '@fixtures/apiFixtures';
import { passwordChangeDependencies, passwordChangeSchema } from '@fixtures/passwordChangeFixtures';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

async function enter() {
  fireEvent.change(await screen.findByLabelText('Current password (required)'), {
    target: { value: ' old value ' }
  });
  fireEvent.change(screen.getByLabelText('New password (required)'), {
    target: { value: ' Example!9 ' }
  });
  fireEvent.change(screen.getByLabelText('Confirm new password (required)'), {
    target: { value: ' Example!9 ' }
  });
}
const submit = () =>
  userEvent.click(screen.getByRole('button', { name: 'Change password and sign out' }));
describe('real authenticated change form', () => {
  it('presents rate limit recovery without replay', async () => {
    const post = vi.fn();
    const d = passwordChangeDependencies(post);
    const change = vi.spyOn(d.service, 'submit').mockResolvedValue(apiFailure('rate-limited'));
    try {
      render(<PasswordChangePage {...d} />);
      await enter();
      await submit();
      expect(await screen.findByText(/Too many attempts/)).toBeVisible();
      expect(screen.getByLabelText('Current password (required)')).toHaveValue('');
      expect(screen.getByLabelText('New password (required)')).toHaveValue('');
      expect(change).toHaveBeenCalledOnce();
      expect(post).not.toHaveBeenCalled();
    } finally {
      d.authority.dispose();
    }
  });
  it.each(['lost response', 'invalid JSON'])(
    'retires a change after %s across clear and return',
    async (failure) => {
      const pending = deferred<Response>();
      const post = vi.fn(() => pending.promise);
      const terminal = vi.fn();
      const d = passwordChangeDependencies(post, undefined, terminal);
      try {
        await d.authority.load();
        const view = render(<PasswordChangePage {...d} />);
        await enter();
        await submit();
        expect(post).toHaveBeenCalledOnce();
        await userEvent.click(screen.getByRole('button', { name: 'Clear password fields' }));
        view.unmount();
        render(<PasswordChangePage {...d} />);
        await screen.findByRole('button', { name: 'Change password and sign out' });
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
        await act(() => d.authority.signal('credentials-changed'));
        if (screen.queryByRole('button', { name: 'Change password and sign out' })) {
          await enter();
          await submit();
        }
        expect(post).toHaveBeenCalledOnce();
        expect(terminal).not.toHaveBeenCalled();
        expect(screen.queryByLabelText('Current password (required)')).not.toBeInTheDocument();
        expect(
          screen.queryByRole('button', { name: 'Change password and sign out' })
        ).not.toBeInTheDocument();
        expect(screen.getByText(/sign out.*sign in again/i)).toBeVisible();
        expect(screen.getByRole('region', { name: 'Password change result' })).toHaveFocus();
        await act(async () => {
          await d.authority.beginAuthentication().acceptCredentials();
        });
        expect(
          await screen.findByRole('button', { name: 'Change password and sign out' })
        ).toBeVisible();
      } finally {
        d.authority.dispose();
      }
    }
  );
  it('uses named metadata, accessible current/new autocomplete, focus, dependent confirmation and show/hide', async () => {
    const post = vi.fn();
    const d = passwordChangeDependencies(post);
    render(<PasswordChangePage {...d} />);
    await screen.findByRole('button', { name: 'Change password and sign out' });
    await submit();
    expect(screen.getByLabelText('Current password (required)')).toHaveFocus();
    expect(screen.getByLabelText('Current password (required)')).toHaveAttribute(
      'autocomplete',
      'current-password'
    );
    expect(screen.getByLabelText('New password (required)')).toHaveAttribute(
      'autocomplete',
      'new-password'
    );
    expect(screen.getByLabelText('New password (required)')).toHaveAccessibleDescription(
      /uppercase/
    );
    await enter();
    fireEvent.change(screen.getByLabelText('New password (required)'), {
      target: { value: ' Unicode É!9 ' }
    });
    expect(await screen.findByText(/Confirmation must be the same/)).toBeVisible();
    await userEvent.click(screen.getByRole('button', { name: 'Show passwords' }));
    expect(screen.getByLabelText('Current password (required)')).toHaveAttribute('type', 'text');
    await userEvent.click(screen.getByRole('button', { name: 'Hide passwords' }));
    expect(screen.getByLabelText('New password (required)')).toHaveAttribute('type', 'password');
    expect(post).not.toHaveBeenCalled();
    d.authority.dispose();
  });
  it('clears secrets on current-proof rejection, keeps session and permits explicit repeated submission', async () => {
    const post = vi.fn(() =>
      Promise.resolve(
        jsonResponse({ status: 'fail', data: { message: 'State conflict.' } }, 409, false)
      )
    );
    const d = passwordChangeDependencies(post);
    await d.authority.load();
    render(<PasswordChangePage {...d} />);
    await enter();
    await submit();
    expect(await screen.findByText(/Check your current password/)).toBeVisible();
    expect(screen.getByLabelText('Current password (required)')).toHaveValue('');
    expect(screen.getByLabelText('New password (required)')).toHaveValue('');
    expect(d.tokens.getAccessToken()).not.toBeNull();
    await enter();
    await submit();
    await waitFor(() => expect(post).toHaveBeenCalledTimes(2));
    d.authority.dispose();
  });
  it('fences A-B-A late feedback, retains unrelated errors, and honors success after edits or unmount', async () => {
    const pending = deferred<Response>();
    const terminal = vi.fn();
    const d = passwordChangeDependencies(() => pending.promise, undefined, terminal);
    await d.authority.load();
    const view = render(<PasswordChangePage {...d} />);
    await enter();
    await submit();
    const field = screen.getByLabelText('New password (required)');
    fireEvent.change(field, { target: { value: 'Other!9 value' } });
    fireEvent.change(field, { target: { value: ' Example!9 ' } });
    view.unmount();
    await act(async () => {
      pending.resolve(jsonResponse({ changed: true }));
      await pending.promise;
    });
    expect(terminal).toHaveBeenCalledOnce();
    expect(d.tokens.getAccessToken()).toBeNull();
    expect(document.querySelector('input')).toBeNull();
    d.authority.dispose();
  });
  it('focuses current-password feedback without retiring the session', async () => {
    const d = passwordChangeDependencies(() =>
      Promise.resolve(
        jsonResponse(
          {
            status: 'fail',
            data: { fields: { 'body.current_password': ['Current password is incorrect.'] } }
          },
          422,
          false
        )
      )
    );
    await d.authority.load();
    render(<PasswordChangePage {...d} />);
    await enter();
    await submit();
    expect(await screen.findByText(/Current password is incorrect/)).toBeVisible();
    expect(screen.getByLabelText('Current password (required)')).toHaveFocus();
    expect(d.tokens.getAccessToken()).not.toBeNull();
    d.authority.dispose();
  });
  it('ignores superseded server feedback without clearing edited fields or exposing private messages', async () => {
    const pending = deferred<Response>();
    const d = passwordChangeDependencies(() => pending.promise);
    await d.authority.load();
    render(<PasswordChangePage {...d} />);
    await enter();
    await submit();
    const field = screen.getByLabelText('New password (required)');
    fireEvent.change(field, { target: { value: 'Other!9 value' } });
    fireEvent.change(field, { target: { value: ' Example!9 ' } });
    await act(async () => {
      pending.resolve(
        jsonResponse(
          { status: 'fail', data: { fields: { 'body.password': [passwordGuidance] } } },
          422,
          false
        )
      );
      await pending.promise;
    });
    expect(field).not.toHaveAttribute('aria-invalid', 'true');
    expect(field).toHaveValue(' Example!9 ');
    d.authority.dispose();
  });
  it('fails closed on schema failure with explicit retry and clears a local reset', async () => {
    let ready = false;
    const d = passwordChangeDependencies(vi.fn(), () =>
      ready ? jsonResponse(passwordChangeSchema) : jsonResponse(null)
    );
    render(<PasswordChangePage {...d} />);
    expect(await screen.findByText('Validation is unavailable')).toBeVisible();
    expect(screen.queryByLabelText('Current password (required)')).not.toBeInTheDocument();
    ready = true;
    await userEvent.click(screen.getByRole('button', { name: /try again/i }));
    await enter();
    await userEvent.click(screen.getByRole('button', { name: 'Clear password fields' }));
    expect(screen.getByLabelText('Current password (required)')).toHaveValue('');
    expect(screen.getByLabelText('Confirm new password (required)')).toHaveValue('');
    d.authority.dispose();
  });
});
