import { apiFailure, type ApiResult } from '../../api/ApiResult.js';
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
  #pending = false;

  constructor(api: ApiClient, csrf: CsrfProofService, tokens: MemoryAccessToken) {
    this.#api = api;
    this.#csrf = csrf;
    this.#tokens = tokens;
  }

  async submit(
    values: Readonly<Record<string, string>>,
    remember: boolean,
    withinDeadline?: () => boolean
  ): Promise<ApiResult<true>> {
    if (!this.#active || this.#pending) return apiFailure('cancelled');
    this.#pending = true;
    this.#tokens.clear();
    const generation = this.#tokens.generation;
    try {
      const current = this.#csrf.current();
      const proof = current ? { ok: true as const, value: current } : await this.#csrf.bootstrap();
      if (!this.#active || generation !== this.#tokens.generation) return apiFailure('cancelled');
      if (withinDeadline && !withinDeadline()) return apiFailure('network');
      if (!proof.ok) return proof;
      const startedAt = performance.now();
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
      if (withinDeadline && !withinDeadline()) return apiFailure('network');
      if (result.ok) {
        this.#csrf.clear();
        if (!this.#tokens.accept(result.value.accessToken, startedAt, generation))
          return apiFailure('cancelled');
        return { ok: true, value: true, correlationId: result.correlationId };
      }
      if (result.error.kind === 'authorization') this.#csrf.clear();
      return result;
    } finally {
      this.#pending = false;
    }
  }

  dispose(): void {
    this.#active = false;
    this.#csrf.clear();
    this.#tokens.clear();
  }
}
