import { apiFailure, type ApiResult } from '../../api/ApiResult.js';
import { AuthAttempt } from './AuthAttempt.js';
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
  #refresh: (Mutation & { readonly attempt: AuthAttempt }) | null = null;
  #logout: Mutation | null = null;

  constructor(api: ApiClient, csrf: CsrfProofService, tokens: MemoryAccessToken) {
    this.#api = api;
    this.#csrf = csrf;
    this.#tokens = tokens;
  }

  refresh(attempt = new AuthAttempt()): Promise<ApiResult<true>> {
    if (!this.#active || (this.#logout && this.#current(this.#logout.generation)))
      return Promise.resolve(apiFailure('cancelled'));
    const previous = this.#refresh;
    if (previous) {
      if (this.#current(previous.generation) && previous.attempt.withinDeadline())
        return previous.pending;
      // Retiring local credentials cannot settle a POST still in flight.
      if (previous.attempt.sent) return Promise.resolve(previous.attempt.deadlineFailure());
    }
    this.#tokens.clear();
    const generation = ++this.#generation;
    const tokenGeneration = this.#tokens.generation;
    const pending = this.#rotate(generation, tokenGeneration, attempt).finally(() => {
      if (this.#refresh?.pending === pending) this.#refresh = null;
    });
    this.#refresh = { generation, pending, attempt };
    return pending;
  }

  async #rotate(
    generation: number,
    tokenGeneration: number,
    attempt: AuthAttempt
  ): Promise<ApiResult<true>> {
    const proof = await this.#proof();
    if (!this.#current(generation)) return apiFailure('cancelled');
    if (!attempt.withinDeadline()) return attempt.deadlineFailure();
    if (!proof.ok) return proof;
    const startedAt = performance.now();
    attempt.sent = true;
    const result = await this.#api.post(
      '/auth/refresh',
      {},
      proof.value.proof,
      decodeSessionAccess
    );
    // Classify the sent request before checking whether this generation can adopt its reply.
    if (!attempt.withinDeadline()) return attempt.deadlineFailure();
    if (!this.#current(generation)) return apiFailure('cancelled');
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
