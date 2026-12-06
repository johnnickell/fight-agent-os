import { timingNotice } from './compaction-timing.mjs';

export function compactionObservation({ session, role, policy, runtime, profile, leaf, checkpoint, timing, usage }, event, attempt, facts) {
  return { event, attempt, session, role, policy, runtime, profile: profile.id, leaf, checkpoint, tier: timing.tier,
    tokens: usage?.tokens, usageKind: usage?.tokens == null ? 'unavailable' : usage.kind, ...facts };
}

/** @returns {[string, { mode?: 'manual' | 'threshold' | 'overflow', nativeAttempt?: string, actor?: string, reason?: string } | undefined]} */
export function timingWriteObservation(event, nativeAttempt, snooze) {
  if (['checkpoint-saved', 'native-cancelled', 'native-failed'].includes(event)) {
    return ['early-request-settled', { mode: nativeAttempt?.mode, nativeAttempt: nativeAttempt?.id, reason: event }];
  }
  if (event === 'snoozed') return [event, { actor: snooze?.actor, reason: 'reasoned-deferral' }];
  if (event === 'requested' || event === 'starting') return [event, { actor: 'agent', mode: 'manual' }];
  return [event, undefined];
}

/** @returns {Array<[string, { question?: string, checkpoint?: string, actor: string, reason?: string }]>} */
export function continuationObservations(question, checkpoint) {
  const evidence = { question, checkpoint, actor: 'agent' };
  /** @type {[string, typeof evidence & { reason: string }]} */
  const unresolved = ['continuation-unresolved', { ...evidence,
    reason: question ? 'operation-owner-check-required' : 'question-evidence-unavailable' }];
  return question ? [['question-evidence-checked', evidence], unresolved] : [unresolved];
}

export function timingInspection({ profile, timing, leaf, usage }, storage, checkpoint, request, interrupted, outcome) {
  return { timing, profile, advice: storage ? undefined : timingNotice(profile, timing),
    sample: usage ? { source: 'Pi current context estimate', leaf, tokens: usage.tokens } : null,
    storage, checkpoint: storage ? undefined : checkpoint(),
    request: storage ? undefined : request ? { id: request.id, checkpoint: request.checkpoint,
      state: interrupted ? 'interrupted' : request.started ? 'starting' : 'pending' } : null, outcome };
}

export const timingTierKey = (profile, timing) => JSON.stringify([profile.id, profile.reason, timing.tier]);

export function timingStatus(profile, timing, storageHold, interrupted, request, snooze) {
  const advice = storageHold ? undefined : timingNotice(profile, timing) ?? (timing.tier === 'recommendation' && snooze
    ? 'Compaction recommendation snoozed.' : undefined);
  const pending = storageHold ?? (interrupted ? 'Earlier compaction request interrupted; reconcile its original outcome before retrying.'
    : request ? 'Early compaction requested; waiting for Pi to settle.' : undefined);
  return [pending, advice].filter(Boolean).join(' ') || undefined;
}

/** Compare advice and outcome independently, including clearing visible status */
export function changedNotices(message, outcome, previousMessage, previousOutcome) {
  return [message !== previousMessage, outcome !== previousOutcome];
}

export function compactionGuidance(message, outcome, previousMessage, previousOutcome) {
  const [adviceChanged, outcomeChanged] = changedNotices(message, outcome, previousMessage, previousOutcome);
  return [adviceChanged && message, outcomeChanged && outcome].filter(Boolean).join(' ');
}

export function nativeFailure(aborted) {
  return {
    event: aborted ? 'native-cancelled' : 'native-failed',
    message: `Pi compaction ${aborted ? 'was cancelled' : 'failed'}. No checkpoint was confirmed by this attempt; Pi may continue.`,
  };
}
