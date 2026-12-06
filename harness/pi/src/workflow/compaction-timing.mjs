const defaults = [180_000, 210_000, 240_000];
const minimumReserve = 16_384;
const positive = value => Number.isSafeInteger(value) && value > 0;
const nonnegative = value => Number.isSafeInteger(value) && value >= 0;

export function parseTimingTargets(value) {
  if (value === undefined) return {};
  try { return JSON.parse(value); } catch { return null; }
}

export function currentTimingEstimate(reported, model, profile, leaf) {
  return reported && reported.contextWindow === model?.contextWindow
    ? { leaf, profile: profile.id, kind: 'estimated', tokens: reported.tokens } : undefined;
}

export function scopedSnooze(snooze, authority, checkpoint) {
  return snooze?.authority === authority && snooze?.checkpoint === checkpoint ? snooze : undefined;
}

export function shouldExpireSnooze(snooze, profile, timing, authority, checkpoint) {
  return !!snooze && (profile.state !== 'resolved' || profile.id !== snooze.profile || !scopedSnooze(snooze, authority, checkpoint)
    || (timing.tokens != null && timing.tokens >= snooze.until));
}

/** Resolve absolute targets without changing the native model, reserve or retention settings */
export function resolveTimingProfile(model, native, overrides = {}) {
  if (!model?.provider || !model.id || !positive(model.contextWindow) || !positive(model.maxTokens)
    || native?.enabled !== true || !nonnegative(native.reserveTokens) || !nonnegative(native.keepRecentTokens)) {
    return { state: 'held', reason: 'unverified-native-limits' };
  }
  const ceiling = model.contextWindow - Math.max(minimumReserve, model.maxTokens);
  const nativeBoundary = model.contextWindow - native.reserveTokens;
  const scaledRequest = Math.floor(Math.min(1, model.contextWindow / 500_000) * defaults[2]);
  const defaultRequest = Math.min(scaledRequest, ceiling);
  if (defaultRequest < 3 || nativeBoundary < 3) return { state: 'held', reason: 'insufficient-headroom' };
  if (!overrides || typeof overrides !== 'object' || Array.isArray(overrides)
    || Object.keys(overrides).some(key => !['notice', 'recommendation', 'request'].includes(key))) {
    return { state: 'held', reason: 'unsafe-targets' };
  }
  const [notice, recommendation, request] = ['notice', 'recommendation', 'request'].map((key, index) =>
    Object.hasOwn(overrides, key) ? overrides[key] : Math.floor(defaultRequest * defaults[index] / defaults[2]));
  if (!positive(notice) || !positive(recommendation) || !positive(request)
    || !(notice < recommendation && recommendation < request && request <= ceiling)) {
    return { state: 'held', reason: 'unsafe-targets' };
  }
  const modelId = `${model.provider}/${model.id}`;
  const alignment = nativeBoundary === request ? { state: 'resolved' }
    : { state: 'held', reason: 'native-boundary-mismatch' };
  return { ...alignment, id: JSON.stringify([modelId, model.contextWindow, model.maxTokens, native.reserveTokens,
    native.keepRecentTokens, notice, recommendation, request]), modelId, contextWindow: model.contextWindow,
    notice, recommendation, request, nativeBoundary, recommendedNativeReserve: model.contextWindow - request };
}

/** Show the active advice or explain why staged timing is held */
export function timingNotice(profile, timing) {
  if (profile.reason === 'native-boundary-mismatch') return `Fight tiers held: Pi checks above ${profile.nativeBoundary} tokens. To align, set compaction.modelOverrides[${JSON.stringify(profile.modelId)}].reserveTokens = ${profile.recommendedNativeReserve}.`;
  if (profile.state !== 'resolved') return `Fight tiers held (${profile.reason}); verify Pi settings and recovery before relying on compaction.`;
  if (timing.tier === 'unavailable') return 'Fight timing unavailable; native Pi settings still apply.';
  if (timing.tier === 'notice') return 'Context is getting full. Consider compacting when idle.';
  if (timing.tier === 'recommendation' && timing.recommend) return 'Compact at the next idle point.';
  if (timing.tier === 'request') return `Pi checks above ${profile.nativeBoundary} tokens. A summary requires eligible history under Pi's retention settings. If no checkpoint appears, verify the original outcome and available context before continuing.`;
}

/** Classify only usage from the current projection and profile; a snooze never masks request */
export function evaluateTiming(profile, usage, leaf, snooze) {
  if (profile.state !== 'resolved' || !leaf || usage?.leaf !== leaf || usage.profile !== profile.id
    || !['measured', 'estimated'].includes(usage.kind) || !nonnegative(usage.tokens)) {
    return { tier: 'unavailable', earlyRequest: false, recommend: false };
  }
  const { tokens, kind } = usage;
  const tier = tokens >= profile.request ? 'request' : tokens >= profile.recommendation ? 'recommendation'
    : tokens >= profile.notice ? 'notice' : 'below';
  const deferred = tier === 'recommendation' && snooze?.profile === profile.id && tokens < snooze.until;
  return { tier, tokens, kind, earlyRequest: tier === 'notice' || tier === 'recommendation',
    recommend: tier === 'recommendation' && !deferred };
}

/** Reconcile the explicit request at Pi's final idle point, not at agent_end */
export function decideEarlyRequest(request, current) {
  if (current.aborted || !current.authority || current.authority !== request.authority
    || current.profile !== request.profile || !current.idle || current.pending) return 'cancel';
  if (current.checkpoint !== request.checkpoint) return 'superseded';
  if (current.nativeAttempted) return 'native-attempted';
  return current.earlyRequest ? 'start' : 'cancel';
}

/** Bound a recommendation deferral; the caller supplies the current actor from its live authority */
export function snoozeRecommendation(profile, usage, leaf, until, actor, reason) {
  if (evaluateTiming(profile, usage, leaf).tier !== 'recommendation' || !positive(until)
    || until <= usage.tokens || until > profile.request || !['agent', 'operator'].includes(actor)
    || typeof reason !== 'string' || !reason.trim() || reason.length > 400) return undefined;
  return { profile: profile.id, until, actor, reason };
}
