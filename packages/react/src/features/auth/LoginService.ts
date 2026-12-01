import { apiFailure, type ApiResult } from '../../api/ApiResult.js';
import { AuthAttempt } from './AuthAttempt.js';
import { decodeSessionAccess } from './SessionAccess.js';

import type { ApiClient } from '../../api/ApiClient.js';
import type { CsrfProofService } from './CsrfProofService.js';
import type { MemoryAccessToken } from './MemoryAccessToken.js';

/** Owns one explicit login at a time, with no saved credentials, retry or principal fabrication. */
export class LoginService {
  readonly #api: ApiClient;
  readonly #csrf: CsrfProofService;
  readonly #tokens: MemoryAccessToken;
  #active = true;
  #pending: AuthAttempt | null = null;

  constructor(api: ApiClient, csrf: CsrfProofService, tokens: MemoryAccessToken) {
    this.#api = api;
    this.#csrf = csrf;
    this.#tokens = tokens;
  }

  async submit(
    values: Readonly<Record<string, string>>,
    remember: boolean,
    attempt = new AuthAttempt()
  ): Promise<ApiResult<true>> {
    if (!this.#active || this.#pending?.withinDeadline()) return apiFailure('cancelled');
    if (this.#pending?.sent) return this.#pending.deadlineFailure();
    this.#pending = attempt;
    this.#tokens.clear();
    const generation = this.#tokens.generation;
    try {
      const current = this.#csrf.current();
      const proof = current ? { ok: true as const, value: current } : await this.#csrf.bootstrap();
      if (!this.#active || generation !== this.#tokens.generation) return apiFailure('cancelled');
      if (!attempt.withinDeadline()) return attempt.deadlineFailure();
      if (!proof.ok) return proof;
      const startedAt = performance.now();
      attempt.sent = true;
      const result = await this.#api.post(
        '/auth/login',
        {
          // PHP EmailAddress::canonical uses ASCII lowercase, not locale/Unicode folding.
          email: (values.email ?? '').replace(/[A-Z]/g, (letter) => letter.toLowerCase()),
          password: values.password ?? '',
          remember
        },
        proof.value.proof,
        decodeSessionAccess
      );
      if (!this.#active || generation !== this.#tokens.generation) return apiFailure('cancelled');
      if (!attempt.withinDeadline()) return attempt.deadlineFailure();
      if (result.ok) {
        this.#csrf.clear();
        if (!this.#tokens.accept(result.value.accessToken, startedAt, generation))
          return apiFailure('cancelled');
        return { ok: true, value: true, correlationId: result.correlationId };
      }
      if (result.error.kind === 'authorization') this.#csrf.clear();
      return result;
    } finally {
      if (this.#pending === attempt) this.#pending = null;
    }
  }

  dispose(): void {
    this.#active = false;
    this.#csrf.clear();
    this.#tokens.clear();
  }
}
