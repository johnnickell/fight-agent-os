import { apiFailure, type ApiResult } from '../../api/ApiResult.js';
import { decodeSessionAccess } from './SessionAccess.js';

import type { ApiClient } from '../../api/ApiClient.js';
import type { CsrfProofService } from './CsrfProofService.js';
import type { MemoryAccessToken } from './MemoryAccessToken.js';

type Mutation = Readonly<{ generation: number; pending: Promise<ApiResult<true>> }>;

/** Owns explicit cookie-only mutations; the coordinator owns bounded scheduling and cross-tab recovery. */
export class SessionService {
  readonly #api: ApiClient;
  readonly #csrf: CsrfProofService;
  readonly #tokens: MemoryAccessToken;
  #active = true;
  #generation = 0;
  #refresh: Mutation | null = null;
  #logout: Mutation | null = null;

  constructor(api: ApiClient, csrf: CsrfProofService, tokens: MemoryAccessToken) {
    this.#api = api;
    this.#csrf = csrf;
    this.#tokens = tokens;
  }

  refresh(withinDeadline?: () => boolean): Promise<ApiResult<true>> {
    if (!this.#active || (this.#logout && this.#current(this.#logout.generation)))
      return Promise.resolve(apiFailure('cancelled'));
    if (this.#refresh && this.#current(this.#refresh.generation)) return this.#refresh.pending;
    this.#tokens.clear();
    const generation = ++this.#generation;
    const tokenGeneration = this.#tokens.generation;
    const pending = this.#rotate(generation, tokenGeneration, withinDeadline).finally(() => {
      if (this.#refresh?.pending === pending) this.#refresh = null;
    });
    this.#refresh = { generation, pending };
    return pending;
  }

  async #rotate(
    generation: number,
    tokenGeneration: number,
    withinDeadline?: () => boolean
  ): Promise<ApiResult<true>> {
    const proof = await this.#proof();
    if (!this.#current(generation)) return apiFailure('cancelled');
    if (withinDeadline && !withinDeadline()) return apiFailure('network');
    if (!proof.ok) return proof;
    const startedAt = performance.now();
    const result = await this.#api.post(
      '/auth/refresh',
      {},
      proof.value.proof,
      decodeSessionAccess
    );
    if (!this.#current(generation)) return apiFailure('cancelled');
    if (withinDeadline && !withinDeadline()) return apiFailure('network');
    if (result.ok) {
      if (!this.#tokens.accept(result.value.accessToken, startedAt, tokenGeneration))
        return apiFailure('cancelled');
      return { ok: true, value: true, correlationId: result.correlationId };
    }
    // Conflict remains a typed safe signal, never a hidden retry or retained old access token.
    if (result.error.kind !== 'conflict') this.#csrf.clear();
    return result;
  }

  logout(): Promise<ApiResult<true>> {
    if (!this.#active) return Promise.resolve(apiFailure('cancelled'));
    if (this.#logout && this.#current(this.#logout.generation)) return this.#logout.pending;
    this.#tokens.clear();
    const generation = ++this.#generation;
    // A dispatched refresh cannot be undone by AbortSignal. Let its browser cookie land before
    // revoking the current cookie, while its stale access result is fenced out immediately.
    const pending = this.#end(generation, this.#refresh?.pending ?? null).finally(() => {
      if (this.#logout?.pending === pending) this.#logout = null;
    });
    this.#logout = { generation, pending };
    return pending;
  }

  async #end(
    generation: number,
    pending: Promise<ApiResult<true>> | null
  ): Promise<ApiResult<true>> {
    await pending;
    if (!this.#current(generation)) return apiFailure('cancelled');
    try {
      const proof = await this.#proof();
      if (!this.#current(generation)) return apiFailure('cancelled');
      if (!proof.ok) return proof;
      const result = await this.#api.post('/auth/logout', {}, proof.value.proof, (value) =>
        value === null ? (true as const) : null
      );
      if (!this.#current(generation)) return apiFailure('cancelled');
      return result;
    } finally {
      // A late result cannot clear the replacement context's proof/bootstrap.
      if (this.#current(generation)) this.#csrf.clear();
    }
  }

  #proof() {
    const proof = this.#csrf.current();
    return proof ? Promise.resolve({ ok: true as const, value: proof }) : this.#csrf.bootstrap();
  }

  #current(generation: number): boolean {
    return this.#active && this.#generation === generation;
  }

  /** Fences results and retires nonce-bound proof without pretending to undo an HTTP mutation. */
  invalidate(): void {
    ++this.#generation;
    this.#tokens.clear();
    this.#csrf.clear();
  }

  dispose(): void {
    this.#active = false;
    this.invalidate();
  }
}
