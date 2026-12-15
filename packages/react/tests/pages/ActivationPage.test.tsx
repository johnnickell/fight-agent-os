import {
  AccountLinksProvider,
  ActivationPage,
  apiFailure
} from '@fight-systems/react-foundation/account';
import {
  activationDependencies,
  activationSchemaSource,
  jsonResponse,
  passwordGuidance
} from '@fixtures/activationFixtures';
import { deferred } from '@fixtures/apiFixtures';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

function fill() {
  fireEvent.change(screen.getByLabelText('New password (required)'), {
    target: { value: 'Éclair! ٩ Test' }
  });
  fireEvent.change(screen.getByLabelText('Confirm new password (required)'), {
    target: { value: 'Éclair! ٩ Test' }
  });
}
const complete = () =>
  jsonResponse({ access_token: 'header.payload.signature', issued_at: 1000, expires_at: 1900 });

describe('production invitation form', () => {
  it.each([
    ['rate-limited', /Wait 15 minutes/],
    ['authorization', /renew request protection/]
  ] as const)('shows safe %s recovery without automatic resubmission', async (kind, message) => {
    const deps = activationDependencies(vi.fn());
    const submit = vi.spyOn(deps.service, 'submit').mockResolvedValue(apiFailure(kind));
    render(<ActivationPage {...deps} />);
    await screen.findByLabelText('New password (required)');
    fill();
    await userEvent.click(screen.getByRole('button', { name: 'Activate account' }));
    expect(await screen.findByText(message)).toBeVisible();
    expect(submit).toHaveBeenCalledOnce();
    deps.service.dispose();
  });
  it('loads explicit schema, announces validation and refreshes dependent confirmation without blocking Unicode or paste', async () => {
    const post = vi.fn().mockResolvedValue(complete());
    const deps = activationDependencies(post);
    render(<ActivationPage {...deps} />);
    const password = await screen.findByLabelText('New password (required)');
    const confirm = screen.getByLabelText('Confirm new password (required)');
    expect(password).toHaveAttribute('autocomplete', 'new-password');
    expect(password).toHaveAttribute('type', 'password');
    expect(password).toHaveAccessibleDescription(/Spaces and Unicode/);
    const user = userEvent.setup();
    await user.click(screen.getByRole('button', { name: 'Activate account' }));
    expect(password).toHaveFocus();
    expect(password).toHaveAttribute('aria-invalid', 'true');
    expect(confirm).toHaveAttribute('aria-invalid', 'true');
    fill();
    expect(password).not.toHaveAttribute('aria-invalid');
    expect(confirm).not.toHaveAttribute('aria-invalid');
    fireEvent.change(password, { target: { value: 'Different! ٩ Unicode' } });
    expect(confirm).toHaveAccessibleDescription(/same as the value/);
    expect(post).not.toHaveBeenCalled();
    deps.service.dispose();
  });

  it('preserves actual success despite an edit while pending, then removes all secret fields', async () => {
    const pending = deferred<Response>();
    const post = vi.fn().mockImplementation(() => pending.promise);
    const deps = activationDependencies(post);
    render(<ActivationPage {...deps} />);
    await screen.findByLabelText('New password (required)');
    fill();
    fireEvent.click(screen.getByRole('button', { name: 'Activate account' }));
    await waitFor(() => expect(post).toHaveBeenCalledOnce());
    expect(screen.getByRole('button', { name: /Activating account/ })).toHaveAttribute(
      'aria-busy',
      'true'
    );
    fireEvent.change(screen.getByLabelText('New password (required)'), {
      target: { value: 'Edited while pending!9' }
    });
    await act(async () => {
      pending.resolve(complete());
      await pending.promise;
    });
    expect(await screen.findByText('Account activated')).toBeVisible();
    expect(screen.queryByLabelText('New password (required)')).not.toBeInTheDocument();
    expect(deps.credential.current()).toBeNull();
    expect(screen.getByRole('link', { name: 'Continue' })).toHaveAttribute('href', '/');
    deps.service.dispose();
  });

  it('continues to the host home after confirmed activation', async () => {
    const deps = activationDependencies(() => Promise.resolve(complete()));
    const user = userEvent.setup();
    render(
      <AccountLinksProvider
        resolve={(to) => {
          if (to === 'home') return { href: '/workspace', requirements: [{ kind: 'public' }] };
          if (to === 'signIn') return { href: '/login', requirements: [{ kind: 'public' }] };
          return null;
        }}
      >
        <ActivationPage {...deps} />
      </AccountLinksProvider>
    );
    await screen.findByLabelText('New password (required)');
    fill();
    await user.click(screen.getByRole('button', { name: 'Activate account' }));
    expect(await screen.findByRole('heading', { name: 'Account activated' })).toBeVisible();
    expect(screen.queryByText(/dashboard|account controls|session/i)).not.toBeInTheDocument();
    const link = screen.getByRole('link', { name: 'Continue' });
    expect(link).toHaveAttribute('href', '/workspace');
    await user.tab();
    expect(link).toHaveFocus();
    deps.service.dispose();
  });

  it.each(['custom sign-in', 'withdrawn sign-in'])(
    'retires the form after a lost response and does not replay on Enter with %s',
    async (navigation) => {
      const pending = deferred<Response>();
      const post = vi.fn(() => pending.promise);
      const deps = activationDependencies(post);
      const user = userEvent.setup();
      const withSignIn = (available: boolean) => (
        <AccountLinksProvider
          resolve={(to) =>
            available && to === 'signIn'
              ? { href: '/welcome/sign-in', requirements: [{ kind: 'public' }] }
              : null
          }
        >
          <ActivationPage {...deps} />
        </AccountLinksProvider>
      );
      const { rerender } = render(withSignIn(true));
      const password = await screen.findByLabelText('New password (required)');
      const confirmation = screen.getByLabelText('Confirm new password (required)');
      fill();
      await user.click(confirmation);
      await user.keyboard('{Enter}');
      await waitFor(() => expect(post).toHaveBeenCalledOnce());
      fireEvent.change(password, { target: { value: 'Edited while pending!9' } });
      fireEvent.change(confirmation, { target: { value: 'Edited while pending!9' } });
      if (navigation === 'withdrawn sign-in') rerender(withSignIn(false));
      await act(async () => {
        pending.reject(new TypeError('Synthetic transport loss'));
        await pending.promise.catch(() => undefined);
      });

      await user.keyboard('{Enter}');
      expect(post).toHaveBeenCalledOnce();
      expect(screen.getByText(/activation may already have completed/i)).toBeVisible();
      expect(screen.getByRole('heading', { name: 'Activation outcome unconfirmed' })).toHaveFocus();
      expect(password).not.toBeInTheDocument();
      expect(confirmation).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: 'Activate account' })).not.toBeInTheDocument();
      expect(screen.getByRole('link', { name: 'Go to sign-in' })).toHaveAttribute(
        'href',
        '/welcome/sign-in'
      );
      expect(deps.credential.current()).toBeNull();
      expect(deps.tokens.getAccessToken()).toBeNull();
      deps.service.dispose();
    }
  );

  it('does not offer an activation form when the host omits the sign-in destination', async () => {
    const post = vi.fn();
    const deps = activationDependencies(post);
    const user = userEvent.setup();
    render(
      <AccountLinksProvider resolve={() => null}>
        <ActivationPage {...deps} />
      </AccountLinksProvider>
    );
    expect(await screen.findByText('Activation is unavailable')).toBeVisible();
    expect(screen.getByText(/contact your administrator/i)).toBeVisible();
    expect(screen.queryByRole('link', { name: 'Go to sign-in' })).not.toBeInTheDocument();
    expect(screen.queryByLabelText('New password (required)')).not.toBeInTheDocument();
    await user.keyboard('{Enter}');
    expect(post).not.toHaveBeenCalled();
    deps.service.dispose();
  });

  it('keeps the form retryable when CSRF preparation fails before dispatch', async () => {
    const post = vi.fn().mockResolvedValue(complete());
    const csrf = vi.fn().mockRejectedValueOnce(new TypeError('Synthetic preparation failure'));
    const deps = activationDependencies(post, undefined, csrf);
    render(<ActivationPage {...deps} />);
    const password = await screen.findByLabelText('New password (required)');
    fill();
    await userEvent.click(screen.getByRole('button', { name: 'Activate account' }));
    expect(await screen.findByText('Activation not completed')).toBeVisible();
    expect(screen.queryByText(/activation may already have completed/i)).not.toBeInTheDocument();
    expect(password).toHaveValue('Éclair! ٩ Test');
    expect(deps.service.usable()).toBe(true);
    expect(post).not.toHaveBeenCalled();
    deps.service.dispose();
  });

  it('presents specific safe common-password feedback, then accepts a correction', async () => {
    const post = vi
      .fn()
      .mockResolvedValueOnce(
        jsonResponse(
          { status: 'fail', data: { fields: { 'body.password': [passwordGuidance] } } },
          422,
          false
        )
      )
      .mockResolvedValueOnce(complete());
    const deps = activationDependencies(post);
    render(<ActivationPage {...deps} />);
    const password = await screen.findByLabelText('New password (required)');
    fill();
    fireEvent.click(screen.getByRole('button', { name: 'Activate account' }));
    await waitFor(() => expect(password).toHaveAttribute('aria-invalid', 'true'));
    expect(password).toHaveAccessibleDescription(/Known-common passwords cannot be used/);
    expect(password).toHaveFocus();
    fireEvent.change(password, { target: { value: 'Changed password!9' } });
    expect(password).not.toHaveAttribute('aria-invalid');
    fireEvent.change(screen.getByLabelText('Confirm new password (required)'), {
      target: { value: 'Changed password!9' }
    });
    await userEvent.click(screen.getByRole('button', { name: 'Activate account' }));
    expect(await screen.findByText('Account activated')).toBeVisible();
    expect(post).toHaveBeenCalledTimes(2);
    deps.service.dispose();
  });

  it('ignores an actual activation-form A to B to A obsolete rejection without suppressing future success', async () => {
    const pending = deferred<Response>();
    const post = vi.fn().mockImplementation(() => pending.promise);
    const deps = activationDependencies(post);
    render(<ActivationPage {...deps} />);
    const password = await screen.findByLabelText('New password (required)');
    fill();
    fireEvent.click(screen.getByRole('button', { name: 'Activate account' }));
    await waitFor(() => expect(post).toHaveBeenCalledOnce());
    fireEvent.change(password, { target: { value: 'Changed! 9 password' } });
    fireEvent.change(password, { target: { value: 'Éclair! ٩ Test' } });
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
    expect(password).not.toHaveAttribute('aria-invalid');
    expect(screen.queryByText('Activation not completed')).not.toBeInTheDocument();
    deps.service.dispose();
  });

  it('retains unchanged neighboring server errors and revalidates edited confirmation locally', async () => {
    const pending = deferred<Response>();
    const post = vi.fn().mockImplementation(() => pending.promise);
    const deps = activationDependencies(post);
    render(<ActivationPage {...deps} />);
    const password = await screen.findByLabelText('New password (required)');
    const confirmation = screen.getByLabelText('Confirm new password (required)');
    fill();
    fireEvent.click(screen.getByRole('button', { name: 'Activate account' }));
    await waitFor(() => expect(post).toHaveBeenCalledOnce());
    fireEvent.change(confirmation, { target: { value: 'Different 9!' } });
    await act(async () => {
      pending.resolve(
        jsonResponse(
          {
            status: 'fail',
            data: {
              fields: {
                'body.password': [passwordGuidance],
                'body.password_confirmation': [
                  'Confirmation must be the same as the value in the password field'
                ]
              }
            }
          },
          422,
          false
        )
      );
      await pending.promise;
    });
    expect(password).toHaveAttribute('aria-invalid', 'true');
    expect(confirmation).toHaveAccessibleDescription(/same as the value/);
    fireEvent.change(confirmation, { target: { value: 'Éclair! ٩ Test' } });
    expect(confirmation).not.toHaveAttribute('aria-invalid');
    expect(password).toHaveAttribute('aria-invalid', 'true');
    deps.service.dispose();
  });

  it('shows generic terminal recovery and clears the transient owner after a conflict', async () => {
    const deps = activationDependencies(() =>
      Promise.resolve(
        jsonResponse({ status: 'fail', data: { message: 'State conflict.' } }, 409, false)
      )
    );
    render(<ActivationPage {...deps} />);
    await screen.findByLabelText('New password (required)');
    fill();
    fireEvent.click(screen.getByRole('button', { name: 'Activate account' }));
    expect(await screen.findByText('This link cannot be used')).toBeVisible();
    expect(screen.queryByLabelText('New password (required)')).not.toBeInTheDocument();
    expect(deps.credential.current()).toBeNull();
    deps.service.dispose();
  });

  it('requires an explicit schema retry rather than treating unavailable validation as valid', async () => {
    let failed = true;
    const deps = activationDependencies(
      () => Promise.resolve(complete()),
      () => {
        if (failed)
          return jsonResponse({ status: 'error', message: 'Internal server error.' }, 500, false);
        return jsonResponse(activationSchemaSource);
      }
    );
    render(<ActivationPage {...deps} />);
    expect(await screen.findByText('Validation is unavailable')).toBeVisible();
    expect(screen.queryByLabelText('New password (required)')).not.toBeInTheDocument();
    failed = false;
    fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByLabelText('New password (required)')).toBeVisible();
    deps.service.dispose();
  });
});
