import { apiFailure, type ApiResult } from '../../api/ApiResult.js';
import { hasExactKeys } from '../../api/decodeResponse.js';
import {
  isUnconfirmedPasswordResult,
  UnconfirmedPasswordSubmission
} from './UnconfirmedPasswordSubmission.js';

import type { ApiClient } from '../../api/ApiClient.js';
import type { AuthorityCache } from '../authority/AuthorityCache.js';

function decodeChange(value: unknown): true | null {
  return hasExactKeys(value, ['changed']) && value.changed === true ? true : null;
}

/** Uses the sole authority graph; retains neither candidates nor a retry queue. */
export class PasswordChangeService {
  readonly #api: ApiClient;
  readonly #authority: AuthorityCache;
  readonly #terminal: () => void;
  readonly #changed: () => void;
  readonly #outcome = new UnconfirmedPasswordSubmission();
  #pending = false;
  #completed = false;
  constructor(
    api: ApiClient,
    authority: AuthorityCache,
    terminal: () => void,
    changed: () => void = terminal
  ) {
    this.#api = api;
    this.#authority = authority;
    this.#terminal = terminal;
    this.#changed = changed;
  }
  completed(): boolean {
    return this.#completed;
  }
  clearCompletion(): void {
    this.#completed = false;
  }
  unconfirmed = this.#outcome.getSnapshot;

  subscribe = (listener: () => void): (() => void) => {
    const outcome = this.#outcome.subscribe(listener);
    const authority = this.#authority.subscribe(listener);
    return () => {
      outcome();
      authority();
    };
  };

  async submit(values: Readonly<Record<string, string>>): Promise<ApiResult<true>> {
    if (this.unconfirmed()) return apiFailure('uncertain');
    if (this.#pending) return apiFailure('cancelled');
    // Token renewal is not a new sign-in and cannot reopen an unconfirmed attempt.
    const isSameSignIn = this.#authority.capturePrincipalContinuity();
    const scope = this.#authority.captureScope();
    if (!scope.isCurrent()) return apiFailure('authentication');
    const isCurrentAuthentication = this.#authority.captureAuthenticationContext();
    let dispatched = false;
    this.#pending = true;
    try {
      const result = await this.#api.mutate(
        'POST',
        '/auth/password/change',
        {
          current_password: values.currentPassword ?? '',
          password: values.password ?? '',
          password_confirmation: values.passwordConfirmation ?? ''
        },
        decodeChange,
        200,
        () => {
          dispatched = true;
        }
      );
      if (result.ok) {
        // A committed mutation is terminal even after edits, reset, navigation or routine /me renewal.
        this.#completed = true;
        this.#changed();
      } else if (dispatched && isUnconfirmedPasswordResult(result)) {
        if (isSameSignIn()) this.#outcome.retire(isSameSignIn);
        return apiFailure('uncertain', result.error.correlationId);
      } else if (result.error.kind === 'authentication' && isCurrentAuthentication()) {
        this.#terminal();
      }
      return result;
    } finally {
      this.#pending = false;
    }
  }
}
