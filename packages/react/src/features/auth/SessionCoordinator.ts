import { apiFailure, type ApiResult } from '../../api/ApiResult.js';
import { AuthAttempt, type AuthDeadline } from './AuthAttempt.js';
import { grantRenewAt, grantValidAt, readRealtimeGrant, sameGrantScope } from './RealtimeGrant.js';
import {
  decodeSessionMessage,
  type SessionChannel,
  sessionLockName,
  type SessionMessage
} from './SessionChannel.js';

import type { AuthorityCache, AuthoritySignal } from '../authority/AuthorityCache.js';
import type { LoginService } from './LoginService.js';
import type { MemoryAccessToken } from './MemoryAccessToken.js';
import type { GrantBinding, RealtimeGrant } from './RealtimeGrant.js';
import type { SessionService } from './SessionService.js';

export type SessionState = Readonly<{
  status:
    | 'unknown'
    | 'restoring'
    | 'authenticated'
    | 'anonymous'
    | 'conflict'
    | 'network-degraded'
    | 'terminal'
    | 'logout';
  signOutUnconfirmed?: boolean;
  passwordChanged?: true;
  refreshDeadline?: AuthDeadline;
}>;
export type SessionLocks = {
  request: (
    name: string,
    options: { mode: 'exclusive'; signal: AbortSignal },
    work: () => Promise<void>
  ) => Promise<void>;
};
type SignalBody =
  | { kind: 'session-revoked'; sessionId: string }
  | { kind: 'request'; round: string }
  | { kind: 'token'; round: string; token: string; remaining: number }
  | {
      kind:
        | 'terminal'
        | 'refresh-unconfirmed'
        | 'invalidate'
        | 'authority-changed'
        | 'logout'
        | 'password-change'
        | 'sessions-invalidated';
    };
type Round = { id: string; generation: number; started: number; abort: AbortController };
const success = (): ApiResult<true> => ({ ok: true, value: true, correlationId: null });
// Legacy tabs accept any hex sender and increasing sequence but generate UUIDv4 only.
// UUIDv8 senders use even invalidate sequences for refresh and odd ones for replacement.
const grantAwareSenderVersion = '8';

function refreshDeadline(result: ApiResult<true>): AuthDeadline | undefined {
  if (result.ok) return;
  const { kind } = result.error;
  if (kind === 'deadline-sent' || kind === 'deadline-unsent') return kind;
}

/** Owns volatile credential progress, not a principal/permission cache or mutation replay interceptor. */
export class SessionCoordinator {
  readonly #session: Pick<SessionService, 'refresh' | 'logout' | 'dispose' | 'invalidate'>;
  readonly #login: Pick<LoginService, 'submit' | 'dispose'>;
  readonly #tokens: MemoryAccessToken;
  readonly #locks: SessionLocks | undefined;
  readonly #channel: SessionChannel | undefined;
  readonly #authority: AuthorityCache | undefined;
  readonly #clearIntent: (() => void) | undefined;
  readonly #onSignIn: (() => void) | undefined;
  readonly #coldAnonymous: boolean;
  #established = false;
  readonly #unsubscribeAuthority: (() => void) | undefined;
  readonly #now: () => number;
  readonly #realtimeRenewalLeadMs: number | undefined;
  readonly #id: () => string;
  readonly #sender: string;
  readonly #listeners = new Set<() => void>();
  readonly #peers = new Map<string, number>();
  #untrackedUnconfirmed: { sender: string; sequence: number } | undefined;
  readonly #requests = new Set<string>();
  #state: SessionState = Object.freeze({ status: 'unknown' });
  #generation = 0;
  #sequence = 0;
  #active = true;
  #barrier = false;
  #round: Round | null = null;
  #pending: Promise<ApiResult<true>> | null = null;
  #expiry: ReturnType<typeof setTimeout> | undefined;
  #lastClock: number;
  #foreground = true;
  #currentSessionId: string | null = null;
  #realtimeGrant: string | null = null;
  #grantHandle: RealtimeGrant | null = null;
  #grantBindings = new WeakMap<RealtimeGrant, GrantBinding>();
  #lastScheduledRenewal = 0;
  #replacementPending: { loginPeer: string | null } | null = null;
  readonly #realtimeGrantListeners = new Set<{ listener: () => void }>();
  readonly #sessionListeners = new Set<() => void>();

  constructor(dependencies: {
    session: Pick<SessionService, 'refresh' | 'logout' | 'dispose' | 'invalidate'>;
    login: Pick<LoginService, 'submit' | 'dispose'>;
    tokens: MemoryAccessToken;
    locks?: SessionLocks;
    channel?: SessionChannel;
    authority?: AuthorityCache;
    clearIntent?: () => void;
    onSignIn?: () => void;
    coldAnonymous?: boolean;
    realtimeRenewalLeadMs?: number | undefined;
    now?: () => number;
    id?: () => string;
  }) {
    this.#session = dependencies.session;
    this.#login = dependencies.login;
    this.#tokens = dependencies.tokens;
    this.#locks = dependencies.locks;
    this.#channel = dependencies.channel;
    this.#authority = dependencies.authority;
    this.#unsubscribeAuthority = this.#authority?.subscribe(() => {
      // The cache fences results first. A superseded /me rejection must not clear new credentials.
      if (this.#authority?.getSnapshot().status === 'terminal' && !this.#barrier) this.terminal();
    });
    this.#clearIntent = dependencies.clearIntent;
    this.#onSignIn = dependencies.onSignIn;
    this.#coldAnonymous = dependencies.coldAnonymous ?? false;
    this.#now = dependencies.now ?? (() => performance.now());
    const lead = dependencies.realtimeRenewalLeadMs;
    this.#realtimeRenewalLeadMs = lead && Number.isSafeInteger(lead) && lead > 0 ? lead : undefined;
    this.#id = dependencies.id ?? (() => crypto.randomUUID().replaceAll('-', ''));
    const sender = this.#id();
    this.#sender = `${sender.slice(0, 12)}${grantAwareSenderVersion}${sender.slice(13)}`;
    this.#lastClock = this.#now();
    if (this.#channel) this.#channel.onmessage = (event) => this.#receive(event.data);
  }

  subscribe = (listener: () => void): (() => void) => {
    this.#listeners.add(listener);
    return () => this.#listeners.delete(listener);
  };
  getSnapshot = (): SessionState => this.#state;

  /** Reads only the current optional, opaque realtime credential. */
  getRealtimeGrant = (): string | null => this.#realtimeGrant;

  /** Captures a valid grant for a handoff without exposing its comparison metadata. */
  captureRealtimeGrant = (): RealtimeGrant | null => {
    const handle = this.#grantHandle;
    const binding = handle && this.#grantBindings.get(handle);
    return this.#active &&
      !this.#barrier &&
      !this.#replacementPending &&
      binding &&
      grantValidAt(binding, Date.now())
      ? handle
      : null;
  };

  /** Compares only handles issued by this live owner; this is not an authorization decision. */
  canOverlapRealtimeGrants = (
    previous: RealtimeGrant | null,
    next: RealtimeGrant | null
  ): boolean => {
    if (
      this.#state.status !== 'authenticated' ||
      !this.captureRealtimeGrant() ||
      !previous ||
      !next
    )
      return false;
    const first = this.#grantBindings.get(previous);
    const second = this.#grantBindings.get(next);
    const now = Date.now();
    return (
      !!first &&
      !!second &&
      previous.credential !== next.credential &&
      grantValidAt(first, now) &&
      grantValidAt(second, now)
    );
  };

  /** Notifies only on grant changes; read the current value with getRealtimeGrant. */
  subscribeRealtimeGrant = (listener: () => void): (() => void) => {
    const subscription = { listener };
    if (this.#active) this.#realtimeGrantListeners.add(subscription);
    return () => this.#realtimeGrantListeners.delete(subscription);
  };

  /** One cold restoration or explicit retry; terminal/logout barriers require explicit login. */
  restore = (): Promise<ApiResult<true>> => {
    if (!this.#active || this.#barrier) return Promise.resolve(apiFailure('cancelled'));
    if (this.#pending) return this.#pending;
    const round: Round = {
      id: this.#id(),
      generation: ++this.#generation,
      started: this.#now(),
      abort: new AbortController()
    };
    this.#round = round;
    this.#currentSessionId = null;
    this.#tokens.clear();
    clearTimeout(this.#expiry);
    this.#signal('refresh-started');
    this.#publish('restoring');
    const pending = this.#restore(round).finally(() => {
      if (this.#pending === pending) this.#pending = null;
      if (this.#round === round) this.#round = null;
      round.abort.abort();
    });
    this.#pending = pending;
    return pending;
  };

  async #restore(round: Round): Promise<ApiResult<true>> {
    this.#send({ kind: 'request', round: round.id });
    // Give an already-current sibling one bounded chance to answer the fresh challenge.
    if (this.#channel) await this.#pause(50, round.abort.signal);
    if (this.#tokens.getAccessToken()) return success();
    let result = apiFailure('network') as ApiResult<true>;
    // Only lock acquisition loss permits one successor election. A dispatched mutation is not replayed.
    for (let election = 0; election < 2 && this.#current(round); election++) {
      let entered = false;
      const acquire = new AbortController();
      const abort = () => acquire.abort();
      round.abort.signal.addEventListener('abort', abort, { once: true });
      const timer = setTimeout(abort, 2_000);
      const work = async () => {
        entered = true;
        clearTimeout(timer);
        try {
          // A winner posts before releasing its lock, but cross-agent message delivery may lag it.
          if (this.#channel && this.#locks) await this.#pause(50, round.abort.signal);
          if (!this.#current(round) || this.#tokens.getAccessToken()) return;
          result = await this.#rotate(round);
        } finally {
          // Returning releases Web Locks even after timeout/terminal/disposal.
          acquire.abort();
        }
      };
      try {
        if (this.#locks)
          await this.#locks.request(
            sessionLockName,
            { mode: 'exclusive', signal: acquire.signal },
            work
          );
        else await work();
      } catch {
        result = apiFailure('network');
      } finally {
        clearTimeout(timer);
        round.abort.signal.removeEventListener('abort', abort);
      }
      if (entered || this.#tokens.getAccessToken()) break;
    }
    if (this.#tokens.getAccessToken() && this.#state.status === 'authenticated') return success();
    if (!this.#current(round))
      return refreshDeadline(result) === 'deadline-sent' ? result : apiFailure('cancelled');
    if (result.ok) {
      if (this.#tokens.remaining() <= 0) result = apiFailure('network');
      else {
        this.#replacementPending = null;
        this.#adopt();
        this.#answerRequests();
        return result;
      }
    }
    this.#tokens.clear();
    if (result.error.kind === 'authentication' && this.#coldAnonymous && !this.#established) {
      // A cold browser cannot distinguish an absent from an expired cookie. Fence all
      // work, require explicit login, and retain only its classified navigation intent.
      this.#retire();
      this.#barrier = true;
      this.#session.invalidate();
      this.#signal('terminal');
      this.#publish('anonymous');
    } else if (result.error.kind === 'authentication' || result.error.kind === 'conflict') {
      this.terminal();
    } else {
      this.#signal('refresh-failed');
      this.#publish('network-degraded', refreshDeadline(result));
    }
    return result;
  }

  async #rotate(round: Round): Promise<ApiResult<true>> {
    this.#invalidatePeers('refresh');
    let result = await this.#boundedRefresh(round.abort.signal);
    if (!this.#current(round)) return apiFailure('cancelled');
    if (!result.ok && result.error.kind === 'conflict') {
      this.#publish('conflict');
      this.#send({ kind: 'request', round: round.id });
      await this.#pause(250, round.abort.signal);
      if (this.#tokens.getAccessToken()) return success();
      if (!this.#current(round)) return apiFailure('cancelled');
      // Exactly one package-conflict recovery, using only the browser's current HttpOnly cookie.
      result = await this.#boundedRefresh(round.abort.signal);
      if (!result.ok && this.#current(round)) this.#terminal(refreshDeadline(result));
    }
    return result;
  }

  /** Explicit login crosses a terminal barrier with its own local generation. No form values retained. */
  submit: LoginService['submit'] = async (values, remember) => {
    if (!this.#active || this.#state.status === 'restoring' || this.#state.status === 'logout')
      return apiFailure('cancelled');
    this.#retire();
    // Retire deferred service mutations too, before a replacement login can change the cookie.
    this.#session.invalidate();
    this.#barrier = true;
    const generation = this.#generation;
    const attempt = this.#authority?.beginAuthentication();
    this.#invalidatePeers('login');
    this.#replacementPending = null;
    this.#setRealtimeGrant(null);
    if (!this.#active || generation !== this.#generation) return apiFailure('cancelled');
    const result = await this.#login.submit(values, remember);
    if (!this.#active || generation !== this.#generation) return apiFailure('cancelled');
    if (result.ok && this.#tokens.getAccessToken()) {
      this.#barrier = false;
      this.#onSignIn?.();
      this.#adopt();
      void attempt?.acceptCredentials();
    } else {
      this.#tokens.clear();
      this.#barrier = false;
      attempt?.fail();
      this.#publish('anonymous');
    }
    return result;
  };

  logout = async (): Promise<ApiResult<true>> => {
    if (!this.#active || this.#state.status === 'logout') return apiFailure('cancelled');
    this.#end('logout');
    this.#send({ kind: 'logout' });
    const generation = this.#generation;
    const result = await this.#withLogoutLock(generation);
    if (!this.#active || generation !== this.#generation) return apiFailure('cancelled');
    this.#state = Object.freeze({ status: 'anonymous', signOutUnconfirmed: !result.ok });
    this.#notify();
    return result;
  };

  async #withLogoutLock(generation: number): Promise<ApiResult<true>> {
    let result: ApiResult<true> = apiFailure('network');
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), 2_000);
    const work = async () => {
      clearTimeout(timer);
      // A peer session end/new login can retire this queued operation before lock entry.
      // Fence the service call itself: logout clears memory and selects the current browser cookie.
      if (!this.#active || generation !== this.#generation) {
        result = apiFailure('cancelled');
        return;
      }
      result = await this.#bounded(this.#session.logout(), 8_000, new AbortController().signal);
    };
    try {
      if (this.#locks)
        await this.#locks.request(
          sessionLockName,
          { mode: 'exclusive', signal: abort.signal },
          work
        );
      else await work();
    } catch {
      // Failure to acquire is uncertainty, never proof of server revocation.
    } finally {
      clearTimeout(timer);
    }
    return result;
  }

  /** Retires current authority locally and asks peers to refetch their own /me, without token exchange. */
  authorityChanged = (): void => {
    if (!this.#active || this.#barrier) return;
    this.#signal(this.#tokens.getAccessToken() ? 'authority-changed' : 'refresh-started');
    this.#send({ kind: 'authority-changed' });
  };

  /** Learns only a server-marked current row inside the caller's live authority scope, never JWT claims. */
  identifyCurrentSession = (sessionId: string): void => {
    if (this.#active && !this.#barrier && this.#state.status === 'authenticated')
      this.#currentSessionId = sessionId;
  };

  subscribeSessions = (listener: () => void): (() => void) => {
    this.#sessionListeners.add(listener);
    return () => this.#sessionListeners.delete(listener);
  };

  /** Asks every same-origin list to refetch without asserting a target commit or changing authority. */
  sessionsInvalidated = (): void => {
    if (!this.#active || this.#barrier) return;
    this.#send({ kind: 'sessions-invalidated' });
    for (const listener of this.#sessionListeners) listener();
  };

  /** Broadcasts only after an observed commit; other target failures only invalidate lists. */
  sessionRevoked = (sessionId: string): void => {
    if (!this.#active || this.#barrier) return;
    this.#send({ kind: 'session-revoked', sessionId });
    this.#sessionRevoked(sessionId);
  };

  #sessionRevoked(sessionId: string): void {
    if (sessionId === this.#currentSessionId) this.#end('terminal');
    for (const listener of this.#sessionListeners) listener();
  }

  terminal = (): void => this.#terminal();

  #terminal(deadline?: AuthDeadline): void {
    if (!this.#active) return;
    this.#end('terminal', deadline);
    this.#send({ kind: deadline === 'deadline-sent' ? 'refresh-unconfirmed' : 'terminal' });
  }

  /** Ends every local authority owner and broadcasts only the non-secret fresh-login outcome. */
  passwordChanged = (): void => {
    if (!this.#active) return;
    this.#passwordChanged();
    this.#send({ kind: 'password-change' });
  };

  #passwordChanged(): void {
    this.#end('terminal');
    this.#state = Object.freeze({ status: 'terminal', passwordChanged: true });
    this.#notify();
  }

  /** Pauses routine renewal while hidden; conservative memory expiry still applies at dispatch */
  pause = (): void => {
    this.#foreground = false;
    clearTimeout(this.#expiry);
  };

  /** Rechecks the volatile budget; visibility alone does not discard usable credentials */
  resume = (): void => {
    this.#foreground = true;
    const now = this.#now();
    const discontinuous = now < this.#lastClock || !Number.isFinite(now);
    this.#lastClock = now;
    if (!this.#active || this.#barrier || this.#pending) return;
    if (this.#state.status === 'authenticated' && !discontinuous && this.#tokens.getAccessToken()) {
      this.#authority?.resume();
      this.#schedule();
    } else if (this.#state.status === 'authenticated' || discontinuous) {
      this.#retire();
      void this.restore();
    }
  };

  showLogin = (): void => {
    if (!this.#active) return;
    this.#retire();
    // Showing a form does not admit peer tokens or start refresh across a terminal barrier.
    this.#publish('anonymous');
  };

  #receive(value: unknown): void {
    const message = decodeSessionMessage(value);
    if (!this.#active || !message || message.sender === this.#sender) return;
    const prior = this.#peers.get(message.sender) ?? 0;
    if (message.sequence <= prior) return;
    if (!this.#peers.has(message.sender) && this.#peers.size >= 64) {
      // Bound replay bookkeeping, not fail-closed safety signals from later tabs.
      // Untracked senders can remove authority, but cannot supply credentials or progress.
      const unconfirmed = this.#untrackedUnconfirmed;
      if (
        message.kind === 'terminal' &&
        message.sender === unconfirmed?.sender &&
        message.sequence === unconfirmed.sequence
      )
        return;
      if (message.kind === 'refresh-unconfirmed') this.#untrackedUnconfirmed = message;
      if (
        message.kind !== 'invalidate' &&
        message.kind !== 'authority-changed' &&
        message.kind !== 'logout' &&
        message.kind !== 'terminal' &&
        message.kind !== 'refresh-unconfirmed' &&
        message.kind !== 'password-reset' &&
        message.kind !== 'password-change' &&
        message.kind !== 'session-revoked' &&
        message.kind !== 'sessions-invalidated'
      )
        return;
    } else this.#peers.set(message.sender, message.sequence);
    if (message.kind === 'sessions-invalidated') {
      for (const listener of this.#sessionListeners) listener();
      return;
    }
    if (message.kind === 'session-revoked') {
      this.#sessionRevoked(message.sessionId);
      return;
    }
    if (message.kind === 'password-change') {
      this.#passwordChanged();
      return;
    }
    if (message.kind === 'password-reset') {
      const principal = this.#authority?.getPresentationSnapshot();
      if (principal?.status === 'authenticated' && principal.principal.userId === message.userId)
        this.#end('terminal');
      return;
    }
    if (message.kind === 'refresh-unconfirmed') {
      this.#end('terminal', 'deadline-sent');
      return;
    }
    if (message.kind === 'logout' || message.kind === 'terminal') {
      this.#end(message.kind);
      if (message.kind === 'logout') {
        // The peer notice clears access but carries no server result.
        this.#state = Object.freeze({ status: 'anonymous', signOutUnconfirmed: true });
        this.#notify();
      }
      return;
    }
    if (message.kind === 'authority-changed') {
      this.#signal(this.#tokens.getAccessToken() ? 'authority-changed' : 'refresh-started');
      return;
    }
    if (message.kind === 'invalidate') {
      const grantAware = message.sender[12] === grantAwareSenderVersion;
      const keepGrant = grantAware && message.sequence % 2 === 0;
      if (!keepGrant) this.#replacementPending = { loginPeer: grantAware ? message.sender : null };
      this.#currentSessionId = null;
      this.#tokens.clear();
      // Peer context changes must fence deferred cookie mutations, not only token adoption.
      this.#session.invalidate();
      this.#signal('refresh-started');
      const round = this.#round;
      if (round && this.#current(round)) {
        // Retire pre-invalidation peer replies without restarting the bounded mutation/retry flow.
        round.id = this.#id();
        round.started = this.#now();
        this.#send({ kind: 'request', round: round.id });
      }
      if (this.#state.status === 'authenticated') {
        this.#retire();
        this.#publish('unknown', undefined, keepGrant);
        if (!this.#barrier) void this.restore();
      } else if (!keepGrant) {
        this.#setRealtimeGrant(null);
      }
      return;
    }
    if (message.kind === 'request') {
      if (this.#requests.size < 64) this.#requests.add(message.round);
      this.#answerRequests();
      return;
    }
    if (message.kind !== 'token') return;
    const round = this.#round;
    if (this.#barrier || !round || !this.#current(round) || message.round !== round.id) return;
    const elapsed = this.#now() - round.started;
    if (!Number.isFinite(elapsed) || elapsed < 0) return;
    const lead = this.#realtimeRenewalLeadMs;
    const fromLoginPeer = this.#replacementPending?.loginPeer === message.sender;
    const incoming =
      lead !== undefined || fromLoginPeer ? readRealtimeGrant(message.token)?.binding : null;
    const now = Date.now();
    // The login peer can only answer the new challenge after its authentication barrier opens.
    const confirmsReplacement = fromLoginPeer && incoming && grantValidAt(incoming, now);
    if (lead !== undefined) {
      const current = this.#grantHandle && this.#grantBindings.get(this.#grantHandle);
      // A peer reply is not a renewal when its issuer deadline is already due or older.
      if (
        (this.#replacementPending && !confirmsReplacement) ||
        (current && !incoming) ||
        (incoming &&
          (!grantValidAt(incoming, now) ||
            grantRenewAt(incoming, lead) <= now ||
            (current && incoming.issuedAt < current.issuedAt)))
      )
        return;
    }
    // Subtract the full challenge elapsed time; delayed delivery never renews the leader's budget.
    this.#tokens.clear();
    if (
      !this.#tokens.accept(
        message.token,
        this.#now(),
        this.#tokens.generation,
        message.remaining - elapsed
      )
    )
      return;
    if (confirmsReplacement) this.#replacementPending = null;
    this.#adopt();
    round.abort.abort();
  }

  #answerRequests(): void {
    if (this.#barrier || this.#state.status !== 'authenticated') return;
    const token = this.#tokens.getAccessToken();
    if (!token) return;
    for (const round of this.#requests)
      this.#send({ kind: 'token', round, token, remaining: this.#tokens.remaining() });
    this.#requests.clear();
  }
  #adopt(): void {
    this.#established = true;
    this.#signal('credentials-changed');
    this.#publish('authenticated');
    this.#schedule();
  }
  #schedule(): void {
    clearTimeout(this.#expiry);
    if (!this.#foreground) return;
    const lead = this.#realtimeRenewalLeadMs;
    const binding = this.#grantHandle && this.#grantBindings.get(this.#grantHandle);
    const access = this.#tokens.remaining();
    const deadline = binding && lead !== undefined ? grantRenewAt(binding, lead) : 0;
    // A backend repeating an already-attempted deadline must not cause a zero-delay refresh loop.
    const renewIn = deadline > this.#lastScheduledRenewal ? deadline - Date.now() : Infinity;
    this.#expiry = setTimeout(
      () => {
        if (!this.#active || this.#barrier) return;
        if (renewIn <= access) this.#lastScheduledRenewal = Math.max(deadline, Date.now());
        void this.restore();
      },
      Math.min(access, Math.ceil(Math.max(0, renewIn)))
    );
  }
  #invalidatePeers(cause: 'refresh' | 'login'): void {
    if ((this.#sequence + 1) % 2 !== (cause === 'refresh' ? 0 : 1)) ++this.#sequence;
    this.#send({ kind: 'invalidate' });
  }
  #send(body: SignalBody): void {
    const message: SessionMessage = {
      version: 1,
      sender: this.#sender,
      sequence: ++this.#sequence,
      ...body
    };
    this.#post(message);
    // Older tabs ignore the new kinds. Tracked current tabs already applied this sequence.
    if (message.kind === 'refresh-unconfirmed') this.#post({ ...message, kind: 'terminal' });
  }
  #post(message: SessionMessage): void {
    try {
      this.#channel?.postMessage(message);
    } catch {
      /* Best-effort, no persistent queue. */
    }
  }
  #current(round: Round): boolean {
    return (
      this.#active &&
      !this.#barrier &&
      round.generation === this.#generation &&
      !round.abort.signal.aborted
    );
  }
  #retire(): void {
    this.#currentSessionId = null;
    ++this.#generation;
    this.#round?.abort.abort();
    this.#round = null;
    this.#pending = null;
    this.#tokens.clear();
    this.#requests.clear();
    clearTimeout(this.#expiry);
  }
  #end(status: 'logout' | 'terminal', deadline?: AuthDeadline): void {
    this.#retire();
    this.#barrier = true;
    this.#session.invalidate();
    this.#clearIntent?.();
    this.#signal(status);
    this.#publish(status, deadline);
  }
  #signal(signal: AuthoritySignal): void {
    void this.#authority?.signal(signal);
  }
  #publish(status: SessionState['status'], deadline?: AuthDeadline, keepGrant = false): void {
    this.#state = Object.freeze({ status, ...(deadline ? { refreshDeadline: deadline } : {}) });
    if (status === 'authenticated') {
      const grant = readRealtimeGrant(this.#tokens.getAccessToken());
      this.#setRealtimeGrant(
        grant?.credential ?? null,
        this.#replacementPending ? null : grant?.binding
      );
    } else if (
      status === 'anonymous' ||
      status === 'terminal' ||
      status === 'logout' ||
      (status === 'unknown' && !keepGrant)
    )
      this.#setRealtimeGrant(null);
    this.#notify();
  }
  #setRealtimeGrant(grant: string | null, binding?: GrantBinding | null): void {
    const previous = this.#grantHandle && this.#grantBindings.get(this.#grantHandle);
    if (
      previous &&
      binding &&
      this.#realtimeGrant === grant &&
      sameGrantScope(previous, binding) &&
      previous.issuedAt === binding.issuedAt &&
      previous.expiresAt === binding.expiresAt
    )
      return;
    if (
      !previous ||
      !binding ||
      !sameGrantScope(previous, binding) ||
      this.#realtimeGrant === grant
    ) {
      this.#grantBindings = new WeakMap();
      if (grant === null) this.#lastScheduledRenewal = 0;
    }
    this.#grantHandle = grant !== null && binding ? Object.freeze({ credential: grant }) : null;
    if (this.#grantHandle && binding) this.#grantBindings.set(this.#grantHandle, binding);
    if (this.#realtimeGrant === grant) return;
    this.#realtimeGrant = grant;
    for (const subscription of [...this.#realtimeGrantListeners]) {
      if (!this.#realtimeGrantListeners.has(subscription)) continue;
      try {
        subscription.listener();
      } catch {
        // Host observers must not interrupt credential adoption or clearing.
      }
    }
  }
  #notify(): void {
    for (const listener of this.#listeners) listener();
  }
  #pause(ms: number, signal: AbortSignal): Promise<void> {
    return this.#bounded(new Promise<ApiResult<true>>(() => {}), ms, signal).then(() => {});
  }
  async #boundedRefresh(signal: AbortSignal): Promise<ApiResult<true>> {
    const ms = 8_000;
    const deadline = this.#now() + ms;
    let waiting = true;
    // A resumed tab can run a proof/body continuation before an overdue timeout callback.
    const attempt = new AuthAttempt(() => waiting && !signal.aborted && this.#now() < deadline);
    try {
      return await this.#bounded(this.#session.refresh(attempt), ms, signal, () =>
        attempt.deadlineFailure()
      );
    } finally {
      waiting = false;
    }
  }
  #bounded(
    promise: Promise<ApiResult<true>>,
    ms: number,
    signal?: AbortSignal,
    onTimeout = () => apiFailure('network')
  ): Promise<ApiResult<true>> {
    return new Promise((resolve) => {
      let settled = false;
      const finish = (result: ApiResult<true>) => {
        if (settled) return;
        settled = true;
        clearTimeout(timer);
        signal?.removeEventListener('abort', abort);
        resolve(result);
      };
      const abort = () => finish(apiFailure('cancelled'));
      const timer = setTimeout(() => finish(onTimeout()), ms);
      signal?.addEventListener('abort', abort, { once: true });
      if (signal?.aborted) abort();
      void promise.then(finish, () => finish(apiFailure('network')));
    });
  }
  dispose = (): void => {
    if (!this.#active) return;
    this.#active = false;
    this.#unsubscribeAuthority?.();
    this.#retire();
    if (this.#channel) {
      this.#channel.onmessage = null;
      this.#channel.close();
    }
    this.#session.dispose();
    this.#login.dispose();
    this.#setRealtimeGrant(null);
    this.#realtimeGrantListeners.clear();
    this.#listeners.clear();
    this.#sessionListeners.clear();
  };
}
