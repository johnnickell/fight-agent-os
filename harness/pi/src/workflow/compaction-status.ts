import { createHash, randomUUID } from 'node:crypto';
import { closeSync, constants, fstatSync, fsyncSync, lstatSync, openSync, readSync } from 'node:fs';
import { SettingsManager, VERSION, type ExtensionAPI, type ExtensionContext } from '@earendil-works/pi-coding-agent';
import { Type } from 'typebox';
import { decideEarlyRequest, evaluateTiming, resolveTimingProfile, snoozeRecommendation, timingNotice } from './compaction-timing.mjs';

const statusKey = 'fight-compaction';
const entryType = 'fight-compaction-timing-v1';
const command = 'fight-compact-at-idle';
const result = (text: string) => ({ content: [{ type: 'text' as const, text }], details: {} });

type Request = { id: string; authority: string; profile: string; checkpoint?: string };
type Snooze = { profile: string; until: number; actor: string; authority: string; checkpoint?: string; reasonDigest: string };
type TimingEntry = { session: string; request?: Request; snooze?: Snooze; event: string };

function targets() {
  const value = process.env.FIGHT_COMPACTION_TARGETS;
  if (value === undefined) return {};
  try { return JSON.parse(value); } catch { return null; }
}

/** Use one native automatic trigger and honor explicit early requests only after final settlement */
export function installCompactionStatus(pi: ExtensionAPI, authority: (ctx: ExtensionContext) => string | undefined,
  role: () => string) {
  let displayed: string | undefined;
  let outcome: string | undefined;
  let request: Request | undefined;
  let snooze: Snooze | undefined;
  let dispatch: string | undefined;
  let nativeAttempted = false;
  let interrupted = false;
  let persistenceFailed = false;
  let nativeAttempt: string | undefined;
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

  function observe(ctx: ExtensionContext, event: string, attempt = request?.id, nativeReason?: string) {
    const { profile, leaf, timing } = sample(ctx);
    try {
      pi.events.emit('fight:compaction', { event, attempt, nativeAttempt, nativeReason,
        session: ctx.sessionManager.getSessionId(), role: role(), policy: entryType, runtime: VERSION,
        profile: profile.id, leaf, checkpoint: checkpoint(ctx), tier: timing.tier, tokens: timing.tokens, usageKind: timing.kind ?? 'unavailable' });
    } catch { /* Observations are not authority or recovery state. */ }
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
      pi.appendEntry(entryType, { session, request, snooze, event } satisfies TimingEntry);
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
      observe(ctx, event, attempt);
      return true;
    } catch {
      persistenceFailed = true;
      outcome = 'Fight could not record compaction state. Inspect session storage before retrying.';
      return false;
    } finally { if (fd !== undefined) closeSync(fd); }
  }

  function finish(ctx: ExtensionContext, event: string) {
    const attempt = request?.id;
    request = undefined;
    dispatch = undefined;
    interrupted = false;
    save(ctx, event, attempt);
  }

  function display(ctx: ExtensionContext) {
    const { profile, timing } = sample(ctx);
    if (snooze && (profile.id !== snooze.profile || authority(ctx) !== snooze.authority
      || checkpoint(ctx) !== snooze.checkpoint || (timing.tokens != null && timing.tokens >= snooze.until))) {
      snooze = undefined;
      save(ctx, 'snooze-ended');
    }
    const message = outcome ?? (interrupted ? 'Earlier compaction request interrupted; inspect the saved checkpoint before retrying.'
      : request ? 'Early compaction requested; waiting for Pi to settle.'
      : timingNotice(profile, timing) ?? (timing.tier === 'recommendation' && snooze
        ? 'Compaction recommendation snoozed.' : timing.tier === 'unavailable'
          ? 'Fight timing unavailable; native Pi settings still apply.' : undefined));
    const tier = JSON.stringify([profile.id, timing.tier]);
    if (tier !== observedTier) { observedTier = tier; observe(ctx, 'tier'); }
    if (ctx.hasUI && message !== displayed) ctx.ui.setStatus(statusKey, displayed = message);
    return message;
  }

  function restore(ctx: ExtensionContext) {
    const entry = ctx.sessionManager.getBranch().findLast(item => item.type === 'custom' && item.customType === entryType);
    const data = entry?.type === 'custom' ? entry.data as TimingEntry | undefined : undefined;
    request = data?.session === ctx.sessionManager.getSessionId() ? data?.request : undefined;
    snooze = data?.session === ctx.sessionManager.getSessionId() ? data?.snooze : undefined;
    interrupted = !!request;
    nativeAttempted = false;
    dispatch = displayed = outcome = observedTier = nativeAttempt = undefined;
    if (request && checkpoint(ctx) !== request.checkpoint) finish(ctx, 'superseded');
    observe(ctx, interrupted ? 'interrupted' : 'loaded');
    display(ctx);
  }

  pi.registerTool({ name: 'fight_compaction_timing', label: 'Manage Fight compaction timing',
    description: 'Inspect current estimated context pressure, request early native compaction from notice, snooze a recommendation, or cancel a pending early request. None changes automatic Pi compaction.',
    parameters: Type.Object({ action: Type.Union([Type.Literal('inspect'), Type.Literal('request'), Type.Literal('snooze'), Type.Literal('cancel')]),
      until: Type.Optional(Type.Integer()), reason: Type.Optional(Type.String({ maxLength: 400 })) }, { additionalProperties: false }),
    async execute(_id, args, signal, _update, ctx) {
      const { profile, usage, leaf, timing } = sample(ctx);
      if (args.action === 'inspect') return result(JSON.stringify({ timing, profile,
        sample: usage ? { source: 'Pi current context estimate', leaf } : null,
        checkpoint: checkpoint(ctx), request: interrupted ? 'interrupted' : request ? 'pending' : null, outcome }));
      const currentAuthority = authority(ctx);
      if (!currentAuthority || signal?.aborted || persistenceFailed) return result('Current session authority or timing storage unavailable.');
      if (args.action === 'cancel') {
        if (request) finish(ctx, 'cancelled');
        display(ctx);
        return result(persistenceFailed ? outcome! : 'No pending early request will start. Native compaction is unchanged.');
      }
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
      if (request) return result('An early request already exists. Inspect or cancel it before requesting again.');
      if (!timing.earlyRequest || !profile.id) return result('Early compaction is only available from notice and recommendation.');
      if (!ctx.sessionManager.getSessionFile()) return result('Early compaction needs a persisted Pi session.');
      request = { id: randomUUID(), authority: currentAuthority, profile: profile.id, checkpoint: checkpoint(ctx) };
      outcome = undefined;
      nativeAttempted = false;
      if (!save(ctx, 'requested')) return result(outcome!);
      display(ctx);
      return { ...result('Early native compaction requested. End this run without starting dependent work; inspect the checkpoint on continuation.'), terminate: true };
    } });

  // Pi defers commands sent from agent_settled until all handlers return and awaits the command before the run resolves.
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
    if (!save(ctx, 'starting')) return;
    await new Promise<void>(resolve => ctx.compact({ onComplete: () => resolve(), onError: () => resolve() }));
    if (request) {
      finish(ctx, 'native-outcome-unconfirmed');
      outcome = 'Pi did not confirm this early compaction attempt; inspect the saved checkpoint.';
      display(ctx);
    }
  } });
  pi.on('session_start', (_event, ctx) => { persistenceFailed = false; restore(ctx); });
  pi.on('session_tree', (_event, ctx) => { restore(ctx); });
  pi.on('model_select', (_event, ctx) => { if (request) finish(ctx, 'profile-changed'); display(ctx); });
  pi.on('turn_end', (_event, ctx) => { display(ctx); });
  pi.on('before_agent_start', (event, ctx) => {
    const message = display(ctx);
    if (message) return { systemPrompt: `${event.systemPrompt}\n\nFight compaction: ${message}` };
  });
  pi.on('agent_settled', (event, ctx) => {
    if (!request || interrupted || persistenceFailed) return;
    if (event.aborted) { finish(ctx, 'run-aborted'); display(ctx); return; }
    dispatch = request.id;
    pi.sendUserMessage(`/${command} ${dispatch}`, { expandPromptTemplates: true });
  });
  pi.on('session_before_compact', (event, ctx) => {
    if (request) nativeAttempted = true;
    nativeAttempt = randomUUID();
    observe(ctx, 'native-start', request?.id, event.reason);
  });
  pi.on('session_compact', (event, ctx) => {
    outcome = undefined;
    observe(ctx, ctx.sessionManager.getSessionFile() ? 'native-checkpoint' : 'native-checkpoint-in-memory', request?.id, event.reason);
    if (request && checkpoint(ctx) !== request.checkpoint) finish(ctx, 'checkpoint-saved');
    nativeAttempt = undefined;
    display(ctx);
  });
  pi.on('session_compact_failed', (event, ctx) => {
    observe(ctx, event.aborted ? 'native-cancelled' : 'native-failed', request?.id, event.reason);
    if (request) finish(ctx, event.aborted ? 'native-cancelled' : 'native-failed');
    nativeAttempt = undefined;
    outcome = `Pi compaction ${event.aborted ? 'was cancelled' : 'failed'}. No checkpoint was confirmed by this attempt; Pi may continue.`;
    display(ctx);
  });
}
