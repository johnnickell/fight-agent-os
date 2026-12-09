import { apiFailure, type ApiResult } from '../../api/ApiResult.js';
import { decodeSessionAccess } from './SessionAccess.js';

import type { ApiClient } from '../../api/ApiClient.js';
import type { ActivationCredential } from './ActivationCredential.js';
import type { CsrfProofService } from './CsrfProofService.js';
import type { MemoryAccessToken } from './MemoryAccessToken.js';

/** Keeps grant/session handling outside React state, errors and schema caches. */
export class ActivationService {
  readonly #api: ApiClient;
  readonly #csrf: CsrfProofService;
  readonly #credential: ActivationCredential;
  readonly #tokens: MemoryAccessToken;
  #active = true;
  #submitting = false;

  constructor(
    api: ApiClient,
    csrf: CsrfProofService,
    credential: ActivationCredential,
    tokens: MemoryAccessToken
  ) {
    this.#api = api;
    this.#csrf = csrf;
    this.#credential = credential;
    this.#tokens = tokens;
  }

  usable(): boolean {
    return this.#credential.current() !== null;
  }

  async submit(
    values: Readonly<Record<string, string>>,
    onUnconfirmed?: () => void
  ): Promise<ApiResult<true>> {
    const material = this.#credential.current();
    if (!material || !this.#active) return apiFailure('conflict');
    if (this.#submitting) return apiFailure('cancelled');
    this.#submitting = true;
    try {
      const bootstrap = this.#csrf.current();
      const proof = bootstrap
        ? { ok: true as const, value: bootstrap }
        : await this.#csrf.bootstrap();
      if (!proof.ok) return proof;
      if (!this.#active) return apiFailure('cancelled');
      const startedAt = performance.now();
      let dispatched = false;
      const result = await this.#api.post(
        '/auth/activate',
        {
          user_id: material.userId,
          credential: material.credential,
          password: values.password ?? '',
          password_confirmation: values.passwordConfirmation ?? ''
        },
        proof.value.proof,
        decodeSessionAccess,
        () => {
          dispatched = true;
        }
      );
      if (result.ok) {
        this.#credential.clear();
        this.#csrf.clear();
        if (this.#active) this.#tokens.accept(result.value.accessToken, startedAt);
        return { ok: true, value: true, correlationId: result.correlationId };
      }
      if (
        dispatched &&
        ['network', 'protocol', 'system', 'unavailable', 'uncertain'].includes(result.error.kind)
      ) {
        this.#credential.clear();
        this.#csrf.clear();
        if (this.#active) onUnconfirmed?.();
        return apiFailure('uncertain', result.error.correlationId);
      }
      if (['conflict', 'gone', 'not-found'].includes(result.error.kind)) this.#credential.clear();
      if (result.error.kind === 'authorization') this.#csrf.clear();
      return result;
    } finally {
      this.#submitting = false;
    }
  }

  dispose(): void {
    this.#active = false;
    this.#credential.clear();
    this.#csrf.clear();
    this.#tokens.clear();
  }
}
