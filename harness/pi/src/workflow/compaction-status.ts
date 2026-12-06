import { createHash, randomUUID } from 'node:crypto';
import { SettingsManager, VERSION, type ExtensionAPI, type ExtensionContext } from '@earendil-works/pi-coding-agent';
import { Type } from 'typebox';
import { dispatchedEarlyRequest, earlyRequestDenial, earlySessionAvailable, explicitEarlyCancellation, keepsManualInvocation,
  matchingNativeAttempt, newActiveCheckpoint, ownsNativeOutcome, pendingEarlyRequest, settledEarlyRequest, tracksEarlyRequest,
  unconfirmedEarlyRequest, unresolvedTimingAttempts } from './compaction-attempt.mjs';
import { fitsNativeAppend, timingStorageDenial } from './compaction-history.mjs';
import { withNativeHistory } from './compaction-native-file.mjs';
import { changedNotices, compactionGuidance, compactionObservation, continuationObservations, nativeFailure,
  timingInspection, timingStatus, timingTierKey, timingWriteObservation } from './compaction-notices.mjs';
import { currentTimingEstimate, decideEarlyRequest, evaluateTiming, parseTimingTargets, resolveTimingProfile,
  scopedSnooze, shouldExpireSnooze, snoozeRecommendation, timingNotice } from './compaction-timing.mjs';

const statusKey = 'fight-compaction';
const entryType = 'fight-compaction-timing-v1';
const command = 'fight-compact-at-idle';
const result = (text: string) => ({ content: [{ type: 'text' as const, text }], details: {} });

type Request = { id: string; authority: string; profile: string; checkpoint?: string; started?: boolean };
type Snooze = { profile: string; until: number; actor: string; authority: string; checkpoint?: string; reasonDigest: string };
type TimingEntry = { session: string; request?: Request; snooze?: Snooze; event: string; attempt?: string };
type Mode = 'manual' | 'threshold' | 'overflow';

/** Use one native automatic trigger and honor explicit early requests only after final settlement */
export function installCompactionStatus(pi: ExtensionAPI, authority: (ctx: ExtensionContext) => string | undefined,
  role: () => string, boundChild: (ctx: ExtensionContext) => boolean) {
  let displayed: string | undefined;
  let displayedOutcome: string | undefined;
  let guidance: string | undefined;
  let outcomeGuidance: string | undefined;
  let outcome: string | undefined;
  let request: Request | undefined;
  let snooze: Snooze | undefined;
  let dispatch: string | undefined;
  let nativeAttempted = false;
  let interrupted = false;
  let storageHold: string | undefined;
  let nativeAttempt: { id: string; mode: Mode; owner?: string; start?: { leaf?: string; entryCount: number } } | undefined;
  let observedTier: string | undefined;

  const checkpoint = (ctx: ExtensionContext) => ctx.sessionManager.getBranch().findLast(entry => entry.type === 'compaction')?.id;
  function sample(ctx: ExtensionContext) {
    const { model } = ctx;
    let native;
    try { native = SettingsManager.inMemory(pi.getSettings()).getCompactionSettings(model); } catch { /* Unavailable limits */ }
    const profile = resolveTimingProfile(model, native, parseTimingTargets(process.env.FIGHT_COMPACTION_TARGETS));
    const leaf = ctx.sessionManager.getLeafId();
    const usage = currentTimingEstimate(ctx.getContextUsage(), model, profile, leaf);
    const deferral = !storageHold && snooze ? scopedSnooze(snooze, authority(ctx), checkpoint(ctx)) : undefined;
    return { profile, leaf, usage, timing: evaluateTiming(profile, usage, leaf, deferral) };
  }

  function observe(ctx: ExtensionContext, event: string, attempt: string | null | undefined = request?.id,
    facts: { mode?: Mode; nativeAttempt?: string; checkpoint?: string; actor?: string; reason?: string; question?: string } = {}) {
    const { profile, leaf, usage, timing } = sample(ctx);
    try {
      pi.events.emit('fight:compaction', compactionObservation({ session: ctx.sessionManager.getSessionId(), role: role(),
        policy: entryType, runtime: VERSION, profile, leaf, checkpoint: storageHold ? undefined : checkpoint(ctx), timing, usage },
      event, attempt, facts));
    } catch { /* Observations are not authority or recovery state. */ }
  }

  function observeNative(ctx: ExtensionContext, event: string, mode: Mode, saved?: string) {
    const active = matchingNativeAttempt(nativeAttempt, mode);
    observe(ctx, event, active?.owner ?? null, { nativeAttempt: active?.id, mode, checkpoint: saved });
  }

  function holdStorage(ctx: ExtensionContext, reason: string) {
    if (!storageHold) {
      storageHold = 'Fight timing held: private session storage or complete native history is unverified. Reconcile the original session before retrying; native Pi is unchanged.';
      dispatch = undefined;
      observe(ctx, 'timing-storage-held', null, { reason });
    }
    return false;
  }

  function checkStorage(ctx: ExtensionContext, allowLazy = false) {
    if (storageHold) return false;
    const check = withNativeHistory(ctx.sessionManager, false, () => ({ state: 'verified' }));
    const denied = timingStorageDenial(check, { allowLazy });
    return denied === undefined || holdStorage(ctx, denied);
  }

  function save(ctx: ExtensionContext, event: string, attempt = request?.id) {
    if (storageHold) return false;
    const data = { session: ctx.sessionManager.getSessionId(), request, snooze, event, attempt } satisfies TimingEntry;
    let appendStarted = false;
    const write = withNativeHistory(ctx.sessionManager, true, ({ size, confirm }) => {
      if (!fitsNativeAppend(data, size)) return { state: 'held', reason: 'private-file' };
      const parentId = ctx.sessionManager.getLeafId();
      appendStarted = true;
      pi.appendEntry(entryType, data);
      return { state: confirm(ctx.sessionManager.getLeafEntry(), entryType, parentId, data) ? 'verified' : 'held' };
    });
    const denied = timingStorageDenial(write, { appendStarted });
    if (denied !== undefined) return holdStorage(ctx, denied);
    const [observation, facts] = timingWriteObservation(event, nativeAttempt, snooze);
    observe(ctx, observation, attempt ?? null, facts);
    return true;
  }

  const recover = (ctx: ExtensionContext) => unresolvedTimingAttempts(ctx.sessionManager.getEntries(), ctx.sessionManager.getSessionId(), entryType)[0];
  function finish(ctx: ExtensionContext, event: string) {
    const previous = request;
    request = undefined;
    dispatch = undefined;
    request = save(ctx, event, previous?.id) ? recover(ctx) : previous;
    interrupted = !!request;
  }

  function display(ctx: ExtensionContext) {
    const { profile, timing } = sample(ctx);
    if (!storageHold && snooze && shouldExpireSnooze(snooze, profile, timing, authority(ctx), checkpoint(ctx))) {
      snooze = undefined;
      save(ctx, 'snooze-ended');
    }
    const message = timingStatus(profile, timing, storageHold, interrupted, request, snooze);
    const tier = timingTierKey(profile, timing);
    if (tier !== observedTier) { observedTier = tier; observe(ctx, 'tier', null, { reason: profile.reason }); }
    if (ctx.hasUI) {
      const [messageChanged, outcomeChanged] = changedNotices(message, outcome, displayed, displayedOutcome);
      if (messageChanged) ctx.ui.setStatus(statusKey, displayed = message);
      if (outcomeChanged) ctx.ui.setStatus(`${statusKey}-outcome`, displayedOutcome = outcome);
    }
    return message;
  }

  function restore(ctx: ExtensionContext) {
    if (!checkStorage(ctx, true)) { display(ctx); return; }
    const session = ctx.sessionManager.getSessionId();
    const entry = ctx.sessionManager.getBranch().findLast(item => item.type === 'custom' && item.customType === entryType);
    const data = entry?.type === 'custom' ? entry.data as TimingEntry | undefined : undefined;
    request = recover(ctx);
    snooze = data?.session === session ? data?.snooze : undefined;
    interrupted = !!request;
    dispatch = undefined;
    observe(ctx, interrupted ? 'interrupted' : 'loaded');
    display(ctx);
  }

  pi.registerTool({ name: 'fight_compaction_timing', label: 'Manage Fight compaction timing',
    description: 'Inspect current estimated context pressure, request early native compaction from notice, snooze a recommendation, or cancel a pending early request. None changes automatic Pi compaction.',
    parameters: Type.Object({ action: Type.Union([Type.Literal('inspect'), Type.Literal('request'), Type.Literal('snooze'), Type.Literal('cancel')]),
      until: Type.Optional(Type.Integer()), reason: Type.Optional(Type.String({ maxLength: 400 })) }, { additionalProperties: false }),
    async execute(_id, args, signal, _update, ctx) {
      const sampled = sample(ctx);
      const { profile, usage, leaf, timing } = sampled;
      if (args.action === 'inspect') {
        checkStorage(ctx, true);
        display(ctx);
        return result(JSON.stringify(timingInspection(sampled, storageHold, () => checkpoint(ctx), request, interrupted, outcome)));
      }
      const currentAuthority = authority(ctx);
      if (!currentAuthority || signal?.aborted) return result('Current session authority unavailable.');
      if (!checkStorage(ctx)) { display(ctx); return result(storageHold!); }
      if (args.action === 'cancel') {
        const cancellation = explicitEarlyCancellation(request);
        if (cancellation === 'reconcile') return result('Cannot clear an attempt that may have started. Reconcile its original outcome first.');
        if (cancellation === 'cancelled') finish(ctx, cancellation);
        display(ctx);
        return result(storageHold ?? 'No pending early request will start. Native compaction is unchanged.');
      }
      if (profile.state !== 'resolved') return result(timingNotice(profile, timing)!);
      if (args.action === 'snooze') {
        const deferral = snoozeRecommendation(profile, usage, leaf, args.until, 'agent', args.reason);
        if (!deferral) return result('Snooze needs a current recommendation, a reason and a token bound no later than the final tier.');
        const { reason, ...safe } = deferral;
        snooze = { ...safe, authority: currentAuthority, checkpoint: checkpoint(ctx),
          reasonDigest: createHash('sha256').update(reason.trim()).digest('hex') };
        if (!save(ctx, 'snoozed')) { display(ctx); return result(storageHold!); }
        display(ctx);
        return result(`Recommendation snoozed until ${snooze.until} estimated context tokens, at most.`);
      }
      const denied = earlyRequestDenial(request, timing, profile);
      if (denied) return result(denied);
      if (!earlySessionAvailable(ctx.sessionManager.getSessionFile(), ctx.sessionManager.getHeader()?.parentSession, () => boundChild(ctx))) {
        return result('Early compaction needs an original persisted Pi session or a live bound child.');
      }
      request = { id: randomUUID(), authority: currentAuthority, profile: profile.id!, checkpoint: checkpoint(ctx) };
      nativeAttempted = false;
      if (!save(ctx, 'requested')) { display(ctx); return result(storageHold!); }
      display(ctx);
      return { ...result('Early native compaction requested. End this run without starting dependent work; inspect the checkpoint on continuation.'), terminate: true };
    } });

  // Pi awaits this deferred command before the settled run resolves.
  pi.registerCommand(command, { description: 'Internal final-idle compaction handoff', async handler(args, ctx) {
    if (!request || !dispatchedEarlyRequest(request, dispatch, args, storageHold)) return;
    dispatch = undefined;
    const { profile, timing } = sample(ctx);
    const decision = decideEarlyRequest(request, { authority: authority(ctx), profile: profile.id, checkpoint: checkpoint(ctx),
      earlyRequest: timing.earlyRequest, idle: ctx.isIdle(), pending: ctx.hasPendingMessages(), aborted: false, nativeAttempted });
    if (decision !== 'start') {
      finish(ctx, decision);
      display(ctx);
      return;
    }
    request = { ...request, started: true };
    if (!save(ctx, 'starting')) { display(ctx); return; }
    const owner = request.id;
    // Pi can report manual preparation failure before the start hook.
    const invocation = nativeAttempt = { id: randomUUID(), mode: 'manual', owner };
    await new Promise<void>(resolve => ctx.compact({ onComplete: () => resolve(), onError: () => resolve() }));
    if (nativeAttempt === invocation) nativeAttempt = undefined;
    if (unconfirmedEarlyRequest(request, owner, storageHold)) {
      interrupted = true;
      observe(ctx, 'native-outcome-unconfirmed', owner, { mode: 'manual' });
      outcome = 'Pi did not confirm this early compaction attempt; inspect its original outcome.';
      display(ctx);
    }
  } });
  pi.on('session_start', (_event, ctx) => {
    nativeAttempted = interrupted = false;
    displayed = displayedOutcome = outcome = guidance = outcomeGuidance = observedTier = storageHold = dispatch = undefined;
    request = snooze = nativeAttempt = undefined;
    restore(ctx);
  });
  pi.on('session_tree', (_event, ctx) => {
    if (nativeAttempt) nativeAttempt.start = undefined;
    restore(ctx);
  });
  pi.on('model_select', (_event, ctx) => {
    if (pendingEarlyRequest(request, interrupted)) finish(ctx, 'profile-changed');
    display(ctx);
  });
  pi.on('turn_end', (_event, ctx) => { display(ctx); });
  pi.on('before_agent_start', (event, ctx) => {
    const message = display(ctx);
    const updates = compactionGuidance(message, outcome, guidance, outcomeGuidance);
    guidance = message;
    outcomeGuidance = outcome;
    if (updates) return { systemPrompt: `${event.systemPrompt}\n\nFight compaction: ${updates}` };
  });
  pi.on('agent_settled', (event, ctx) => {
    const decision = settledEarlyRequest(request, interrupted, storageHold, event.aborted);
    if (!decision) return;
    if (decision.action === 'run-aborted') { finish(ctx, decision.action); display(ctx); return; }
    dispatch = decision.id;
    pi.sendUserMessage(`/${command} ${dispatch}`, { expandPromptTemplates: true });
  });
  pi.on('session_before_compact', (event, ctx) => {
    if (tracksEarlyRequest(request, interrupted)) nativeAttempted = true;
    if (!keepsManualInvocation(nativeAttempt, event.reason)) {
      nativeAttempt = { id: randomUUID(), mode: event.reason };
    }
    nativeAttempt!.start = { leaf: event.branchEntries.at(-1)?.id, entryCount: ctx.sessionManager.getEntries().length };
    observeNative(ctx, 'native-start', event.reason);
  });
  pi.on('session_compact', (event, ctx) => {
    // Pi's manual event can name an older entry when two summaries match.
    const active = matchingNativeAttempt(nativeAttempt, event.reason);
    const saved = active && checkStorage(ctx)
      ? newActiveCheckpoint(ctx.sessionManager.getEntries(), checkpoint(ctx), active.start) : undefined;
    observeNative(ctx, saved ? 'native-checkpoint' : 'native-checkpoint-unconfirmed', event.reason, saved);
    if (saved) {
      outcome = undefined;
      if (ownsNativeOutcome(request, active)) finish(ctx, 'checkpoint-saved');
    }
    nativeAttempt = undefined;
    display(ctx);
  });
  pi.on('session_compact_failed', (event, ctx) => {
    const failure = nativeFailure(event.aborted);
    observeNative(ctx, failure.event, event.reason);
    outcome = failure.message;
    if (ownsNativeOutcome(request, matchingNativeAttempt(nativeAttempt, event.reason))) finish(ctx, failure.event);
    nativeAttempt = undefined;
    display(ctx);
  });

  return (ctx: ExtensionContext, question?: string, checkedCheckpoint?: string) => {
    for (const [event, facts] of continuationObservations(question, checkedCheckpoint)) observe(ctx, event, null, facts);
  };
}
