import assert from 'node:assert/strict';
import test from 'node:test';
import { currentTimingEstimate, decideEarlyRequest, evaluateTiming, parseTimingTargets, resolveTimingProfile, scopedSnooze,
  shouldExpireSnooze, snoozeRecommendation, timingNotice } from '../src/workflow/compaction-timing.mjs';

const model = { provider: 'fixture', id: 'wide', contextWindow: 500_000, maxTokens: 128_000 };
const settings = { enabled: true, reserveTokens: 260_000, keepRecentTokens: 20_000 };
const profile = resolveTimingProfile(model, settings);
const sample = (tokens, extra = {}) => ({ profile: profile.id, leaf: 'current-projection', kind: 'measured', tokens, ...extra });
const evaluate = (tokens, snooze) => evaluateTiming(profile, sample(tokens), 'current-projection', snooze);

test('invalid overrides and mismatched estimates cannot supply a timing profile or sample', () => {
  assert.deepEqual(parseTimingTargets(), {});
  assert.deepEqual(parseTimingTargets('{"notice":165000}'), { notice: 165_000 });
  assert.equal(parseTimingTargets('{partial'), null);
  const reported = { contextWindow: 500_000, tokens: 210_001 };
  assert.deepEqual(currentTimingEstimate(reported, model, profile, 'current-projection'), sample(210_001, { kind: 'estimated' }));
  assert.equal(currentTimingEstimate(reported, { contextWindow: 100_000 }, profile, 'current-projection'), undefined);
  assert.equal(currentTimingEstimate(undefined, model, profile, 'current-projection'), undefined);
});

test('snooze scope and expiry follow the current authority, profile, checkpoint and fresh count', () => {
  const snooze = { authority: 'live', checkpoint: 'original', profile: profile.id, until: 220_000 };
  assert.equal(scopedSnooze(snooze, 'live', 'original'), snooze);
  assert.equal(scopedSnooze(snooze, 'drift', 'original'), undefined);
  assert.equal(scopedSnooze(snooze, 'live', 'other'), undefined);
  assert.equal(shouldExpireSnooze(undefined, profile, {}, 'live', 'original'), false);
  assert.equal(shouldExpireSnooze(snooze, profile, {}, 'live', 'original'), false);
  assert.equal(shouldExpireSnooze(snooze, profile, { tokens: 219_999 }, 'live', 'original'), false);
  assert.equal(shouldExpireSnooze(snooze, profile, { tokens: 220_000 }, 'live', 'original'), true);
  assert.equal(shouldExpireSnooze(snooze, profile, {}, 'live', 'other'), true);
  assert.equal(shouldExpireSnooze(snooze, profile, {}, 'drift', 'original'), true);
  assert.equal(shouldExpireSnooze(snooze, { ...profile, id: 'other' }, {}, 'live', 'original'), true);
  assert.equal(shouldExpireSnooze(snooze, { ...profile, state: 'held' }, {}, 'live', 'original'), true);
});

test('Fight request is inclusive; the native boundary is reported separately', () => {
  assert.deepEqual([profile.notice, profile.recommendation, profile.request, profile.nativeBoundary,
    profile.recommendedNativeReserve], [180_000, 210_000, 240_000, 240_000, 260_000]);
  assert.deepEqual([179_999, 180_000, 209_999, 210_000, 239_999, 240_000, 240_001, 247_649].map(n => evaluate(n).tier),
    ['below', 'notice', 'notice', 'recommendation', 'recommendation', 'request', 'request', 'request']);
  assert.equal(evaluate(180_000).earlyRequest, true);
  assert.equal(evaluate(240_000).earlyRequest, false);
});

test('notices do not promise that Fight changes a different native threshold', () => {
  assert.equal(timingNotice(profile, evaluate(179_999)), undefined);
  assert.match(timingNotice(profile, evaluate(180_000)), /Consider compacting/);
  assert.match(timingNotice(profile, evaluate(210_000)), /next idle point/);
  for (const tokens of [240_000, 240_001]) {
    assert.match(timingNotice(profile, evaluate(tokens)), /checks above 240000.*requires eligible history.*verify the original outcome/);
  }
  const different = resolveTimingProfile(model, { ...settings, reserveTokens: 16_384 });
  assert.equal(different.state, 'held');
  assert.equal(different.reason, 'native-boundary-mismatch');
  assert.equal(evaluateTiming(different, sample(240_001, { profile: different.id }), 'current-projection').tier, 'unavailable');
  assert.match(timingNotice(different, { tier: 'unavailable' }), /modelOverrides\["fixture\/wide"\]\.reserveTokens = 260000/);
});

test('smaller windows scale down and unsafe targets or unresolved limits hold', () => {
  const small = { ...model, contextWindow: 100_000, maxTokens: 60_000 };
  const native = { ...settings, reserveTokens: 16_384 };
  const result = resolveTimingProfile(small, native);
  assert.deepEqual([result.notice, result.recommendation, result.request], [30_000, 35_000, 40_000]);
  assert.equal(result.state, 'held');
  assert.equal(resolveTimingProfile(small, { ...native, reserveTokens: 60_000 }).state, 'resolved');
  assert.equal(resolveTimingProfile(small, { ...native, reserveTokens: 62_000 }, { request: 38_000 }).state, 'resolved');
  for (const overrides of [{ request: 40_001 }, { notice: 35_000 }, { recommendation: 1.5 }, { wobble: 1 }, null]) {
    assert.equal(resolveTimingProfile(small, native, overrides).reason, 'unsafe-targets');
  }
  assert.equal(resolveTimingProfile(small, { ...native, reserveTokens: 99_999 }).reason, 'insufficient-headroom');
  for (const limits of [undefined, { ...native, enabled: false }, { ...native, keepRecentTokens: undefined }, { ...native, reserveTokens: NaN }]) {
    assert.equal(resolveTimingProfile(small, limits).reason, 'unverified-native-limits');
  }
});

test('provenance, current projection and profile are required before classifying pressure', () => {
  const leaf = 'current-projection';
  for (const usage of [undefined, sample(null), sample(-1), sample(1, { leaf: 'previous' }), sample(1, { profile: 'old' }),
    sample(1, { kind: 'unavailable' })]) assert.equal(evaluateTiming(profile, usage, leaf).tier, 'unavailable');
  const differentRetention = resolveTimingProfile(model, { ...settings, keepRecentTokens: 1000 });
  assert.equal(differentRetention.request, profile.request);
  assert.equal(evaluateTiming(differentRetention, sample(249_000), leaf).tier, 'unavailable');
  assert.equal(evaluateTiming(profile, sample(249_000, { kind: 'estimated' }), leaf).kind, 'estimated');
});

test('only a current explicit request can start at final idle', () => {
  const request = { authority: 'current-role', profile: profile.id, checkpoint: 'original' };
  const idle = { authority: request.authority, profile: profile.id, checkpoint: request.checkpoint,
    earlyRequest: true, idle: true, pending: false, aborted: false, nativeAttempted: false };
  assert.equal(decideEarlyRequest(request, idle), 'start');
  for (const context of [{ aborted: true }, { idle: false }, { pending: true }, { earlyRequest: false },
    { authority: 'changed' }, { profile: 'changed' }, { authority: undefined }]) {
    assert.equal(decideEarlyRequest(request, { ...idle, ...context }), 'cancel');
  }
  assert.equal(decideEarlyRequest(request, { ...idle, checkpoint: 'new' }), 'superseded');
  assert.equal(decideEarlyRequest(request, { ...idle, nativeAttempted: true }), 'native-attempted');
});

test('a reasoned recommendation snooze expires at its bound without suppressing accounting or early request', () => {
  const snooze = (until, actor, reason) => snoozeRecommendation(profile, sample(210_000), 'current-projection', until, actor, reason);
  for (const invalid of [[210_000, 'agent', 'Finish'], [240_001, 'agent', 'Finish'], [220_000, 'agent', ' '],
    [220_000, 'unknown', 'Finish']]) assert.equal(snooze(...invalid), undefined);
  const deferred = snooze(220_000, 'operator', 'Finish this review');
  assert.deepEqual(evaluate(219_999, deferred), { tier: 'recommendation', kind: 'measured', tokens: 219_999, earlyRequest: true, recommend: false });
  assert.equal(evaluate(220_000, deferred).recommend, true);
  assert.equal(evaluate(239_999, { ...deferred, profile: 'old', until: 240_000 }).recommend, true);
  assert.equal(evaluate(240_000, snooze(240_000, 'agent', 'Finish')).tier, 'request');
});
