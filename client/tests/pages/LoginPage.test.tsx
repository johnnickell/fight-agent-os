import { LoginPage, SessionCoordinator } from '@fight-systems/react-foundation/account';
import { jsonResponse } from '@fixtures/activationFixtures';
import { deferred } from '@fixtures/apiFixtures';
import { authenticatedCache, matchReportRoute } from '@fixtures/authorityFixtures';
import {
  loginDependencies,
  loginRejected,
  loginSchemaSource,
  loginSuccess
} from '@fixtures/loginFixtures';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import { IntendedRoute } from '@/routes/IntendedRoute';

function fill() {
  fireEvent.change(screen.getByLabelText('Email (required)'), {
    target: { value: 'person@example.test' }
  });
  fireEvent.change(screen.getByLabelText('Password (required)'), { target: { value: 'é' } });
}
function submit() {
  fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));
}
const structuralFailure = () =>
  jsonResponse(
    {
      status: 'fail',
      data: {
        fields: {
          'body.email': [
            'Email must contain no less than 1 characters',
            'Email must contain no more than 254 characters'
          ],
          'body.password': ['Password must contain no less than 1 characters']
        }
      }
    },
    400,
    false
  );

describe('schema-backed production login', () => {
  it.each(['success', 'gateway timeout'] as const)(
    'keeps sign-in pending until a slow %s response arrives',
    async (outcome) => {
      const response = deferred<Response>();
      const post = vi.fn(() => response.promise);
      vi.useFakeTimers();
      const { service: login, sessionService: session, schemas, tokens } = loginDependencies(post);
      const coordinator = new SessionCoordinator({ login, session, tokens });
      const onAuthenticated = vi.fn();
      try {
        render(
          <LoginPage schemas={schemas} service={coordinator} onAuthenticated={onAuthenticated} />
        );
        await act(() => vi.advanceTimersByTimeAsync(0));
        fill();
        submit();
        await act(() => vi.advanceTimersByTimeAsync(0));
        expect(post).toHaveBeenCalledOnce();
        await act(() => vi.advanceTimersByTimeAsync(8_001));
        expect(screen.getByRole('button', { name: 'Signing in…' })).toHaveAttribute(
          'aria-busy',
          'true'
        );
        expect(screen.queryByText('Sign-in status')).not.toBeInTheDocument();
        expect(onAuthenticated).not.toHaveBeenCalled();

        await act(async () => {
          response.resolve(
            outcome === 'success'
              ? loginSuccess()
              : jsonResponse({ status: 'error', message: 'Gateway timeout.' }, 504, false)
          );
          await response.promise;
        });
        if (outcome === 'success') {
          expect(screen.getByRole('heading', { name: 'You’re signed in' })).toBeVisible();
          expect(onAuthenticated).toHaveBeenCalledOnce();
          expect(tokens.getAccessToken()).not.toBeNull();
        } else {
          expect(screen.getByText('Sign-in is unavailable. Please try again.')).toBeVisible();
          expect(screen.getByRole('button', { name: 'Sign in' })).toHaveAttribute(
            'aria-busy',
            'false'
          );
          expect(onAuthenticated).not.toHaveBeenCalled();
          expect(tokens.getAccessToken()).toBeNull();
        }
        expect(post).toHaveBeenCalledOnce();
      } finally {
        coordinator.dispose();
        vi.useRealTimers();
      }
    }
  );

  it('keeps the shared session result without notifying a sign-in form that has left', async () => {
    const response = deferred<Response>();
    const post = vi.fn(() => response.promise);
    const { service: login, sessionService: session, schemas, tokens } = loginDependencies(post);
    const coordinator = new SessionCoordinator({ login, session, tokens });
    const onAuthenticated = vi.fn();
    function SessionOwner({ showLogin }: { showLogin: boolean }) {
      return showLogin ? (
        <LoginPage schemas={schemas} service={coordinator} onAuthenticated={onAuthenticated} />
      ) : null;
    }
    const { rerender } = render(<SessionOwner showLogin />);
    try {
      await screen.findByLabelText('Password (required)');
      fill();
      submit();
      await waitFor(() => expect(post).toHaveBeenCalledOnce());
      rerender(<SessionOwner showLogin={false} />);
      expect(screen.queryByLabelText('Password (required)')).not.toBeInTheDocument();
      await act(async () => {
        response.resolve(loginSuccess());
        await response.promise;
      });
      expect(tokens.getAccessToken()).not.toBeNull();
      expect(post).toHaveBeenCalledOnce();
      expect(onAuthenticated).not.toHaveBeenCalled();
    } finally {
      coordinator.dispose();
    }
  });

  it('does not notify or restore credentials when the sign-in context has been left', async () => {
    const response = deferred<Response>();
    const post = vi.fn(() => response.promise);
    const { service: login, sessionService: session, schemas, tokens } = loginDependencies(post);
    const coordinator = new SessionCoordinator({ login, session, tokens });
    const onAuthenticated = vi.fn();
    const { unmount } = render(
      <LoginPage schemas={schemas} service={coordinator} onAuthenticated={onAuthenticated} />
    );
    try {
      await screen.findByLabelText('Password (required)');
      fill();
      submit();
      await waitFor(() => expect(post).toHaveBeenCalledOnce());
      unmount();
      coordinator.dispose();
      await act(async () => {
        response.resolve(loginSuccess());
        await response.promise;
      });
      expect(onAuthenticated).not.toHaveBeenCalled();
      expect(tokens.getAccessToken()).toBeNull();
      expect(post).toHaveBeenCalledOnce();
    } finally {
      coordinator.dispose();
    }
  });
  it('distinguishes failed request protection from invalid credentials without retrying automatically', async () => {
    const post = vi
      .fn()
      .mockResolvedValue(
        jsonResponse({ status: 'fail', data: { message: 'Permission denied.' } }, 403, false)
      );
    const deps = loginDependencies(post);
    render(<LoginPage {...deps} />);
    await screen.findByLabelText('Password (required)');
    fill();
    submit();
    expect(await screen.findByText(/renew request protection/)).toBeVisible();
    expect(post).toHaveBeenCalledOnce();
    deps.service.dispose();
  });
  it('provides managers, paste, labels, first-invalid focus and no password-setting gate', async () => {
    const post = vi.fn().mockResolvedValue(loginRejected());
    const deps = loginDependencies(post);
    render(<LoginPage {...deps} />);
    const email = await screen.findByLabelText('Email (required)');
    const password = screen.getByLabelText('Password (required)');
    expect(email).toHaveAttribute('autocomplete', 'username');
    expect(password).toHaveAttribute('autocomplete', 'current-password');
    expect(password).not.toHaveAttribute('minlength');
    expect(password).toHaveAttribute('type', 'password');
    expect(screen.getByRole('checkbox')).not.toBeChecked();
    submit();
    await waitFor(() => expect(email).toHaveFocus());
    expect(password).toHaveAttribute('aria-invalid', 'true');
    fill();
    fireEvent.click(screen.getByRole('checkbox'));
    submit();
    expect(await screen.findByText(/We couldn’t sign you in/)).toBeVisible();
    expect(email).not.toHaveAttribute('aria-invalid');
    expect(password).not.toHaveAttribute('aria-invalid');
    expect(post).toHaveBeenCalledOnce();
    expect(JSON.parse((post.mock.calls[0]?.[1] as RequestInit).body as string)).toMatchObject({
      remember: true,
      password: 'é'
    });
    expect(screen.getByRole('link', { name: 'Forgot your password?' })).toHaveAttribute(
      'href',
      '/reset-password'
    );
    deps.service.dispose();
  });

  it('retains only current neighboring errors and drops A to B to A field responses without stealing focus', async () => {
    const pending = deferred<Response>();
    const post = vi.fn().mockImplementation(() => pending.promise);
    const deps = loginDependencies(post);
    render(<LoginPage {...deps} />);
    const email = await screen.findByLabelText('Email (required)');
    const password = screen.getByLabelText('Password (required)');
    fill();
    submit();
    await waitFor(() => expect(post).toHaveBeenCalledOnce());
    fireEvent.change(password, { target: { value: 'changed' } });
    fireEvent.change(password, { target: { value: 'é' } });
    password.focus();
    await act(async () => {
      pending.resolve(structuralFailure());
      await pending.promise;
    });
    expect(password).not.toHaveAttribute('aria-invalid');
    expect(password).toHaveFocus();
    expect(email).toHaveAttribute('aria-invalid', 'true');
    expect(email).toHaveAccessibleDescription(/no less.*no more/);
    fireEvent.change(email, { target: { value: 'edited@example.test' } });
    expect(email).not.toHaveAttribute('aria-invalid');
    deps.service.dispose();
  });

  it('does not restore obsolete generic failure after edits and permits an explicit retry', async () => {
    const pending = deferred<Response>();
    const post = vi
      .fn()
      .mockImplementationOnce(() => pending.promise)
      .mockResolvedValue(loginSuccess());
    const deps = loginDependencies(post);
    render(<LoginPage {...deps} />);
    const email = await screen.findByLabelText('Email (required)');
    fill();
    submit();
    await waitFor(() => expect(post).toHaveBeenCalledOnce());
    expect(screen.getByRole('button', { name: 'Signing in…' })).toHaveAttribute(
      'aria-busy',
      'true'
    );
    expect(screen.getByRole('checkbox')).toBeDisabled();
    fireEvent.change(email, { target: { value: 'other@example.test' } });
    await act(async () => {
      pending.resolve(loginRejected());
      await pending.promise;
    });
    expect(screen.queryByText('Sign-in status')).not.toBeInTheDocument();
    submit();
    const success = await screen.findByRole('heading', { name: 'You’re signed in' });
    await waitFor(() => expect(success).toHaveFocus());
    expect(screen.queryByLabelText('Password (required)')).not.toBeInTheDocument();
    deps.service.dispose();
  });

  it('preserves genuine mutation success after an edit and prevents duplicate POST', async () => {
    const pending = deferred<Response>();
    const post = vi.fn().mockImplementation(() => pending.promise);
    const deps = loginDependencies(post);
    const onAuthenticated = vi.fn();
    render(<LoginPage {...deps} onAuthenticated={onAuthenticated} />);
    await screen.findByLabelText('Email (required)');
    fill();
    submit();
    await waitFor(() => expect(post).toHaveBeenCalledOnce());
    fireEvent.change(screen.getByLabelText('Password (required)'), {
      target: { value: 'changed' }
    });
    fireEvent.submit(screen.getByRole('button', { name: 'Signing in…' }).closest('form')!);
    await act(async () => {
      pending.resolve(loginSuccess());
      await pending.promise;
    });
    expect(await screen.findByRole('heading', { name: 'You’re signed in' })).toBeVisible();
    const notice = screen.getByRole('status');
    expect(notice).toHaveTextContent('Your password has been cleared from this page.');
    expect(notice).not.toHaveTextContent(/dashboard|account controls/);
    expect(screen.queryByLabelText('Password (required)')).not.toBeInTheDocument();
    expect(post).toHaveBeenCalledOnce();
    expect(deps.tokens.getAccessToken()).not.toBeNull();
    expect(onAuthenticated).toHaveBeenCalledExactlyOnceWith();
    deps.service.dispose();
  });

  it('requires schema failure recovery before any form is available', async () => {
    let unavailable = true;
    const deps = loginDependencies(undefined, () =>
      unavailable ? jsonResponse(null) : jsonResponse(loginSchemaSource)
    );
    render(<LoginPage {...deps} />);
    expect(await screen.findByText('Validation is unavailable')).toBeVisible();
    expect(screen.queryByLabelText('Password (required)')).not.toBeInTheDocument();
    unavailable = false;
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByLabelText('Password (required)')).toBeVisible();
    deps.service.dispose();
  });

  it.each([429, 500])(
    'offers safe form-level %s recovery without field or account detail',
    async (status) => {
      const deps = loginDependencies(() =>
        Promise.resolve(
          jsonResponse(
            status === 429
              ? { status: 'fail', data: { message: 'Too many requests.' } }
              : { status: 'error', message: 'Internal server error.' },
            status,
            false
          )
        )
      );
      render(<LoginPage {...deps} />);
      await screen.findByLabelText('Email (required)');
      fill();
      submit();
      expect(
        await screen.findByText(status === 429 ? /Too many attempts/ : /Sign-in is unavailable/)
      ).toBeVisible();
      expect(screen.getByLabelText('Password (required)')).not.toHaveAttribute('aria-invalid');
      deps.service.dispose();
    }
  );

  it('retains classified navigation through failure and token success until fresh authority permits restoration', async () => {
    const cache = authenticatedCache();
    const intent = new IntendedRoute(cache, matchReportRoute, 'https://example.test');
    expect(intent.capture('/reports?password=private')).toBe(false);
    expect(intent.capture('/reports?page=2')).toBe(true);
    const deps = loginDependencies(
      vi.fn().mockResolvedValueOnce(loginRejected()).mockResolvedValue(loginSuccess())
    );
    const onAuthenticated = vi.fn();
    render(<LoginPage {...deps} onAuthenticated={onAuthenticated} />);
    await screen.findByLabelText('Email (required)');
    fill();
    submit();
    await screen.findByText(/We couldn’t sign you in/);
    expect(onAuthenticated).not.toHaveBeenCalled();
    expect(intent.capture('/reports?page=1')).toBe(false);
    submit();
    await screen.findByRole('heading', { name: 'You’re signed in' });
    expect(
      screen.queryByRole('link', { name: 'Continue to your requested page' })
    ).not.toBeInTheDocument();
    expect(onAuthenticated).toHaveBeenCalledExactlyOnceWith();
    expect(intent.consume()).toBeNull();
    await cache.beginAuthentication().acceptCredentials();
    expect(intent.consume()).toEqual({ target: '/reports?page=2', invalid: false });
    expect(intent.consume()).toBeNull();
    intent.dispose();
    cache.dispose();
    deps.service.dispose();
  });

  it('does not consume intent using authority cached before the new login', async () => {
    const cache = authenticatedCache();
    await cache.beginAuthentication().acceptCredentials();
    const intent = new IntendedRoute(cache, matchReportRoute, 'https://example.test');
    expect(intent.capture('/reports?page=2')).toBe(true);
    const deps = loginDependencies(() => Promise.resolve(loginSuccess()));
    render(<LoginPage {...deps} />);
    await screen.findByLabelText('Email (required)');
    fill();
    submit();
    await screen.findByRole('heading', { name: 'You’re signed in' });
    expect(
      screen.queryByRole('link', { name: 'Continue to your requested page' })
    ).not.toBeInTheDocument();
    expect(intent.capture('/reports?page=1')).toBe(false);
    intent.dispose();
    cache.dispose();
    deps.service.dispose();
  });
});
