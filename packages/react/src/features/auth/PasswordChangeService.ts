import { apiFailure, type ApiResult } from '../../api/ApiResult.js';
import { hasExactKeys } from '../../api/decodeResponse.js';
import {
  isUnconfirmedPasswordResult,
  UnconfirmedPasswordSubmission
} from './UnconfirmedPasswordSubmission.js';

import type { ApiClient } from '../../api/ApiClient.js';
import type { AuthorityCache } from '../authority/AuthorityCache.js';

const recoveryKey = 'fight.account.password-change.pending';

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
  readonly #recoveryStorage: (() => Storage) | undefined;
  #pending = false;
  #completed = false;
  constructor(
    api: ApiClient,
    authority: AuthorityCache,
    terminal: () => void,
    changed: () => void = terminal,
    recoveryStorage?: () => Storage
  ) {
    this.#api = api;
    this.#authority = authority;
    this.#terminal = terminal;
    this.#changed = changed;
    this.#recoveryStorage = recoveryStorage;
  }
  completed(): boolean {
    return this.#completed;
  }
  clearCompletion(): void {
    this.#completed = false;
  }
  unconfirmed = (): boolean => {
    if (this.#outcome.getSnapshot()) return true;
    // The sending document still waits for the result; a reopened one has to assume it was lost.
    if (this.#pending) return false;
    try {
      return (this.#recoveryStorage?.().getItem(recoveryKey) ?? null) !== null;
    } catch {
      // If storage is unavailable, dispatch admission will fail before sending anything.
      return false;
    }
  };

  freshSignIn = (): void => {
    try {
      this.#recoveryStorage?.().removeItem(recoveryKey);
    } catch {
      // Storage must not prevent sign-in itself.
    }
  };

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
    let releaseRecovery: (() => void) | undefined;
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
          const storage = this.#recoveryStorage?.();
          if (storage) {
            if (storage.getItem(recoveryKey) !== null) throw new Error('Password change pending');
            // Write before fetch so losing the whole document cannot erase the decision.
            // This ID only distinguishes attempts; it contains no credentials or account data.
            const attempt = crypto.randomUUID();
            storage.setItem(recoveryKey, attempt);
            releaseRecovery = () => {
              try {
                if (storage.getItem(recoveryKey) === attempt) storage.removeItem(recoveryKey);
              } catch {
                // Retain the block if we cannot remove it; do not discard a confirmed result.
              }
            };
          }
          dispatched = true;
        }
      );
      const uncertain = dispatched && !result.ok && isUnconfirmedPasswordResult(result);
      if (!uncertain) releaseRecovery?.();
      if (result.ok) {
        // A committed mutation is terminal even after edits, reset, navigation or routine /me renewal.
        this.#completed = true;
        this.#changed();
      } else if (uncertain) {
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
