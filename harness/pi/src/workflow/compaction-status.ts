import { createHash, randomUUID } from 'node:crypto';
import { closeSync, constants, fstatSync, fsyncSync, lstatSync, openSync, readSync } from 'node:fs';
import { SettingsManager, VERSION, type ExtensionAPI, type ExtensionContext } from '@earendil-works/pi-coding-agent';
import { Type } from 'typebox';
import { newActiveCheckpoint, unresolvedTimingAttempts } from './compaction-attempt.mjs';
import { decideEarlyRequest, evaluateTiming, resolveTimingProfile, snoozeRecommendation, timingNotice } from './compaction-timing.mjs';

const statusKey = 'fight-compaction';
const entryType = 'fight-compaction-timing-v1';
const command = 'fight-compact-at-idle';
const result = (text: string) => ({ content: [{ type: 'text' as const, text }], details: {} });

type Request = { id: string; authority: string; profile: string; checkpoint?: string; started?: boolean };
type Snooze = { profile: string; until: number; actor: string; authority: string; checkpoint?: string; reasonDigest: string };
type TimingEntry = { session: string; request?: Request; snooze?: Snooze; event: string; attempt?: string };
type Mode = 'manual' | 'threshold' | 'overflow';

function targets() {
  const value = process.env.FIGHT_COMPACTION_TARGETS;
  if (value === undefined) return {};
  try { return JSON.parse(value); } catch { return null; }
}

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
  let persistenceFailed = false;
  let nativeAttempt: { id: string; mode: Mode; owner?: string; start?: { leaf?: string; entryCount: number } } | undefined;
  let observedTier: string | undefined;

  const checkpoint = (ctx: ExtensionContext) => ctx.sessionManager.getBranch().findLast(entry => entry.type === 'compaction')?.id;
  function sample(ctx: ExtensionContext) {
    const { model } = ctx;
    let native;
    try { native = SettingsManager.inMemory(pi.getSettings()).getCompactionSettings(model); } catch { /* Unavailable limits */ }
    const profile = resolveTimingProfile(model, native, targets());
    const leaf = ctx.sessionManager.getLeafId();
    const reported = ctx.getContextUsage();
    const usage = reported && reported.contextWindow === model?.contextWindow
      ? { leaf, profile: profile.id, kind: 'estimated', tokens: reported.tokens } : undefined;
    const deferral = snooze?.authority === authority(ctx) && snooze?.checkpoint === checkpoint(ctx) ? snooze : undefined;
    return { profile, leaf, usage, timing: evaluateTiming(profile, usage, leaf, deferral) };
  }

  function observe(ctx: ExtensionContext, event: string, attempt: string | null | undefined = request?.id,
    facts: { mode?: Mode; nativeAttempt?: string; checkpoint?: string; actor?: string; reason?: string; question?: string } = {}) {
    const { profile, leaf, usage, timing } = sample(ctx);
    try {
      pi.events.emit('fight:compaction', { event, attempt, session: ctx.sessionManager.getSessionId(), role: role(), policy: entryType, runtime: VERSION,
        profile: profile.id, leaf, checkpoint: checkpoint(ctx), tier: timing.tier, tokens: usage?.tokens,
        usageKind: usage?.tokens == null ? 'unavailable' : usage.kind, ...facts });
    } catch { /* Observations are not authority or recovery state. */ }
  }

  function observeNative(ctx: ExtensionContext, event: string, mode: Mode, saved?: string) {
    const active = nativeAttempt?.mode === mode ? nativeAttempt : undefined;
    observe(ctx, event, active?.owner ?? null, { nativeAttempt: active?.id, mode, checkpoint: saved });
  }

  function save(ctx: ExtensionContext, event: string, attempt = request?.id) {
    if (persistenceFailed) return false;
    const session = ctx.sessionManager.getSessionId();
    const path = ctx.sessionManager.getSessionFile();
    let fd: number | undefined;
    try {
      if (!path) throw Error('no persisted session');
      fd = openSync(path, constants.O_RDWR | constants.O_NOFOLLOW | constants.O_NONBLOCK);
      const before = fstatSync(fd);
      if (!before.isFile() || before.uid !== process.getuid?.() || before.nlink !== 1) throw Error('invalid session file');
      const parentId = ctx.sessionManager.getLeafId();
      pi.appendEntry(entryType, { session, request, snooze, event, attempt } satisfies TimingEntry);
      const entry = ctx.sessionManager.getLeafEntry();
      const expected = Buffer.from(`${JSON.stringify(entry)}\n`);
      const observed = Buffer.alloc(expected.length);
      const after = lstatSync(path);
      if (entry?.type !== 'custom' || entry.customType !== entryType || entry.parentId !== parentId
        || after.dev !== before.dev || after.ino !== before.ino || after.size !== before.size + expected.length
        || readSync(fd, observed, 0, observed.length, before.size) !== observed.length || !observed.equals(expected)) {
        throw Error('timing append unconfirmed');
      }
      fsyncSync(fd);
      const nativeOutcome = ['checkpoint-saved', 'native-cancelled', 'native-failed'].includes(event);
      observe(ctx, nativeOutcome ? 'early-request-settled' : event, attempt ?? null,
        nativeOutcome ? { mode: nativeAttempt?.mode, nativeAttempt: nativeAttempt?.id, reason: event }
          : event === 'snoozed' ? { actor: snooze?.actor, reason: 'reasoned-deferral' }
          : event === 'requested' || event === 'starting' ? { actor: 'agent', mode: 'manual' } : undefined);
      return true;
    } catch {
      persistenceFailed = true;
      outcome = 'Fight could not record compaction state. Inspect session storage before retrying.';
      return false;
    } finally { if (fd !== undefined) closeSync(fd); }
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
    if (snooze && (profile.state !== 'resolved' || profile.id !== snooze.profile || authority(ctx) !== snooze.authority
      || checkpoint(ctx) !== snooze.checkpoint || (timing.tokens != null && timing.tokens >= snooze.until))) {
      snooze = undefined;
      save(ctx, 'snooze-ended');
    }
    const advice = timingNotice(profile, timing) ?? (timing.tier === 'recommendation' && snooze
      ? 'Compaction recommendation snoozed.' : undefined);
    const pending = interrupted ? 'Earlier compaction request interrupted; reconcile its original outcome before retrying.'
      : request ? 'Early compaction requested; waiting for Pi to settle.' : undefined;
    const message = [pending, advice].filter(Boolean).join(' ') || undefined;
    const tier = JSON.stringify([profile.id, profile.reason, timing.tier]);
    if (tier !== observedTier) { observedTier = tier; observe(ctx, 'tier', null, { reason: profile.reason }); }
    if (ctx.hasUI && message !== displayed) ctx.ui.setStatus(statusKey, displayed = message);
    if (ctx.hasUI && outcome !== displayedOutcome) ctx.ui.setStatus(`${statusKey}-outcome`, displayedOutcome = outcome);
    return message;
  }

  function restore(ctx: ExtensionContext) {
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
      const { profile, usage, leaf, timing } = sample(ctx);
      if (args.action === 'inspect') return result(JSON.stringify({ timing, profile, advice: timingNotice(profile, timing),
        sample: usage ? { source: 'Pi current context estimate', leaf, tokens: usage.tokens } : null,
        checkpoint: checkpoint(ctx), request: request ? { id: request.id, checkpoint: request.checkpoint,
          state: interrupted ? 'interrupted' : request.started ? 'starting' : 'pending' } : null, outcome }));
      const currentAuthority = authority(ctx);
      if (!currentAuthority || signal?.aborted || persistenceFailed) return result('Current session authority or timing storage unavailable.');
      if (args.action === 'cancel') {
        if (request?.started) return result('Cannot clear an attempt that may have started. Reconcile its original outcome first.');
        if (request) finish(ctx, 'cancelled');
        display(ctx);
        return result(persistenceFailed ? outcome! : 'No pending early request will start. Native compaction is unchanged.');
      }
      if (profile.state !== 'resolved') return result(timingNotice(profile, timing)!);
      if (args.action === 'snooze') {
        const deferral = snoozeRecommendation(profile, usage, leaf, args.until, 'agent', args.reason);
        if (!deferral) return result('Snooze needs a current recommendation, a reason and a token bound no later than the final tier.');
        const { reason, ...safe } = deferral;
        snooze = { ...safe, authority: currentAuthority, checkpoint: checkpoint(ctx),
          reasonDigest: createHash('sha256').update(reason.trim()).digest('hex') };
        if (!save(ctx, 'snoozed')) return result(outcome!);
        display(ctx);
        return result(`Recommendation snoozed until ${snooze.until} estimated context tokens, at most.`);
      }
      if (request) return result('An earlier request is unresolved. Inspect its original outcome before requesting again.');
      if (!timing.earlyRequest || !profile.id) return result('Early compaction is only available from notice and recommendation.');
      if (!ctx.sessionManager.getSessionFile() || (ctx.sessionManager.getHeader()?.parentSession && !boundChild(ctx))) {
        return result('Early compaction needs an original persisted Pi session or a live bound child.');
      }
      request = { id: randomUUID(), authority: currentAuthority, profile: profile.id, checkpoint: checkpoint(ctx) };
      nativeAttempted = false;
      if (!save(ctx, 'requested')) return result(outcome!);
      display(ctx);
      return { ...result('Early native compaction requested. End this run without starting dependent work; inspect the checkpoint on continuation.'), terminate: true };
    } });

  // Pi awaits this deferred command before the settled run resolves.
  pi.registerCommand(command, { description: 'Internal final-idle compaction handoff', async handler(args, ctx) {
    if (!request || !dispatch || args !== dispatch || persistenceFailed) return;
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
    if (!save(ctx, 'starting')) return;
    const owner = request.id;
    // Pi can report manual preparation failure before the start hook.
    const invocation = nativeAttempt = { id: randomUUID(), mode: 'manual', owner };
    await new Promise<void>(resolve => ctx.compact({ onComplete: () => resolve(), onError: () => resolve() }));
    if (nativeAttempt === invocation) nativeAttempt = undefined;
    if (request?.id === owner && !persistenceFailed) {
      interrupted = true;
      observe(ctx, 'native-outcome-unconfirmed', owner, { mode: 'manual' });
      outcome = 'Pi did not confirm this early compaction attempt; inspect its original outcome.';
      display(ctx);
    }
  } });
  pi.on('session_start', (_event, ctx) => {
    persistenceFailed = nativeAttempted = false;
    displayed = displayedOutcome = outcome = guidance = outcomeGuidance = observedTier = undefined;
    nativeAttempt = undefined;
    restore(ctx);
  });
  pi.on('session_tree', (_event, ctx) => {
    if (nativeAttempt) nativeAttempt.start = undefined;
    restore(ctx);
  });
  pi.on('model_select', (_event, ctx) => {
    if (request && !interrupted && !request.started) finish(ctx, 'profile-changed');
    display(ctx);
  });
  pi.on('turn_end', (_event, ctx) => { display(ctx); });
  pi.on('before_agent_start', (event, ctx) => {
    const message = display(ctx);
    const updates = [message !== guidance && message, outcome !== outcomeGuidance && outcome].filter(Boolean);
    guidance = message;
    outcomeGuidance = outcome;
    if (updates.length) return { systemPrompt: `${event.systemPrompt}\n\nFight compaction: ${updates.join(' ')}` };
  });
  pi.on('agent_settled', (event, ctx) => {
    if (!request || request.started || interrupted || persistenceFailed) return;
    if (event.aborted) { finish(ctx, 'run-aborted'); display(ctx); return; }
    dispatch = request.id;
    pi.sendUserMessage(`/${command} ${dispatch}`, { expandPromptTemplates: true });
  });
  pi.on('session_before_compact', (event, ctx) => {
    if (request && !interrupted) nativeAttempted = true;
    if (event.reason !== 'manual' || nativeAttempt?.mode !== 'manual' || !nativeAttempt.owner) {
      nativeAttempt = { id: randomUUID(), mode: event.reason };
    }
    nativeAttempt.start = { leaf: event.branchEntries.at(-1)?.id, entryCount: ctx.sessionManager.getEntries().length };
    observeNative(ctx, 'native-start', event.reason);
  });
  pi.on('session_compact', (event, ctx) => {
    // Pi's manual event can name an older entry when two summaries match.
    const saved = nativeAttempt?.mode === event.reason && ctx.sessionManager.getSessionFile()
      ? newActiveCheckpoint(ctx.sessionManager.getEntries(), checkpoint(ctx), nativeAttempt.start) : undefined;
    observeNative(ctx, saved ? 'native-checkpoint' : 'native-checkpoint-unconfirmed', event.reason, saved);
    if (saved) {
      outcome = undefined;
      if (request && nativeAttempt?.owner === request.id && event.reason === nativeAttempt.mode) finish(ctx, 'checkpoint-saved');
    }
    nativeAttempt = undefined;
    display(ctx);
  });
  pi.on('session_compact_failed', (event, ctx) => {
    const end = event.aborted ? 'native-cancelled' : 'native-failed';
    observeNative(ctx, end, event.reason);
    outcome = `Pi compaction ${event.aborted ? 'was cancelled' : 'failed'}. No checkpoint was confirmed by this attempt; Pi may continue.`;
    if (request && nativeAttempt?.owner === request.id && event.reason === nativeAttempt.mode) finish(ctx, end);
    nativeAttempt = undefined;
    display(ctx);
  });

  return (ctx: ExtensionContext, question?: string, checkedCheckpoint?: string) => {
    if (question) observe(ctx, 'question-evidence-checked', null, { question, checkpoint: checkedCheckpoint, actor: 'agent' });
    observe(ctx, 'continuation-unresolved', null, { question, checkpoint: checkedCheckpoint, actor: 'agent',
      reason: question ? 'operation-owner-check-required' : 'question-evidence-unavailable' });
  };
}
