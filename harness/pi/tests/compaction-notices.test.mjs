import assert from 'node:assert/strict';
import test from 'node:test';
import { changedNotices, compactionGuidance, compactionObservation, continuationObservations, nativeFailure,
  timingInspection, timingStatus, timingTierKey, timingWriteObservation } from '../src/workflow/compaction-notices.mjs';

const profile = { state: 'resolved', id: 'profile' };

test('observations correlate the actual attempt and active sample without copying context or native error text', () => {
  const sample = { session: 'session', role: 'reviewer', policy: 'policy', runtime: 'runtime', profile, leaf: 'leaf',
    checkpoint: 'previous', timing: { tier: 'recommendation' }, usage: { tokens: 219000, kind: 'estimated' }, summary: 'private' };
  assert.deepEqual(compactionObservation(sample, 'native-checkpoint', 'request', { mode: 'manual', nativeAttempt: 'native', checkpoint: 'new' }), {
    event: 'native-checkpoint', attempt: 'request', session: 'session', role: 'reviewer', policy: 'policy', runtime: 'runtime', profile: 'profile',
    leaf: 'leaf', checkpoint: 'new', tier: 'recommendation', tokens: 219000, usageKind: 'estimated', mode: 'manual', nativeAttempt: 'native',
  });
  const absent = compactionObservation({ ...sample, usage: { tokens: null, kind: 'estimated' } }, 'native-checkpoint-unconfirmed', null, { checkpoint: undefined });
  assert.deepEqual([absent.usageKind, absent.tokens, absent.checkpoint, absent.attempt], ['unavailable', null, undefined, null]);
});

test('settling a persisted request is distinct from reporting native failure or checkpoint', () => {
  for (const event of ['checkpoint-saved', 'native-cancelled', 'native-failed']) {
    assert.deepEqual(timingWriteObservation(event, { mode: 'manual', id: 'native' }),
      ['early-request-settled', { mode: 'manual', nativeAttempt: 'native', reason: event }]);
  }
  for (const event of ['requested', 'starting']) {
    assert.deepEqual(timingWriteObservation(event), [event, { actor: 'agent', mode: 'manual' }]);
  }
  assert.deepEqual(timingWriteObservation('snoozed', undefined, { actor: 'agent', reason: 'private' }),
    ['snoozed', { actor: 'agent', reason: 'reasoned-deferral' }]);
  assert.deepEqual(timingWriteObservation('cancelled'), ['cancelled', undefined]);
});

test('question evidence never validates continuation; missing evidence cannot be reported checked', () => {
  assert.deepEqual(continuationObservations('question-id', 'checkpoint-id'), [
    ['question-evidence-checked', { question: 'question-id', checkpoint: 'checkpoint-id', actor: 'agent' }],
    ['continuation-unresolved', { question: 'question-id', checkpoint: 'checkpoint-id', actor: 'agent', reason: 'operation-owner-check-required' }],
  ]);
  assert.deepEqual(continuationObservations(), [['continuation-unresolved',
    { question: undefined, checkpoint: undefined, actor: 'agent', reason: 'question-evidence-unavailable' }]]);
});

test('inspection suppresses unverified history but can still report a sample and the last outcome', () => {
  const sample = { profile, timing: { tier: 'notice' }, leaf: 'leaf', usage: { tokens: 190000 } };
  const request = { id: 'request', checkpoint: 'prior', authority: 'private' };
  const checkpoint = () => 'checkpoint';
  const held = timingInspection(sample, 'storage held', () => assert.fail('did not verify history'), request, true, 'failed');
  assert.deepEqual([held.storage, held.request, held.checkpoint, held.advice, held.outcome], ['storage held', undefined, undefined, undefined, 'failed']);
  assert.deepEqual(held.sample, { source: 'Pi current context estimate', leaf: 'leaf', tokens: 190000 });
  const inspect = (req, interrupted = false) => timingInspection({ ...sample, usage: undefined }, undefined, checkpoint, req, interrupted);
  assert.deepEqual(inspect(request).request, { id: 'request', checkpoint: 'prior', state: 'pending' });
  assert.equal(inspect({ ...request, started: true }).request.state, 'starting');
  assert.equal(inspect(request, true).request.state, 'interrupted');
  assert.equal(inspect(undefined).request, null);
  assert.equal(inspect(undefined).sample, null);
  assert.equal(inspect(undefined).checkpoint, 'checkpoint');
});

test('tier change detection ignores token movement within a tier but notices changes in profile or availability', () => {
  const tier = { tier: 'notice', tokens: 180000 };
  const original = timingTierKey(profile, tier);
  assert.equal(timingTierKey(profile, { ...tier, tokens: 199000 }), original);
  assert.notEqual(timingTierKey(profile, { tier: 'recommendation' }), original);
  assert.notEqual(timingTierKey({ ...profile, id: 'changed' }, tier), original);
  assert.notEqual(timingTierKey({ ...profile, reason: 'changed' }, tier), original);
});

test('quiet status distinguishes storage hold, interruption, pending, snooze and no advice', () => {
  assert.equal(timingStatus(profile, { tier: 'notice' }, 'Storage held', true, {}), 'Storage held');
  assert.match(timingStatus(profile, { tier: 'notice' }, undefined, true, {}), /interrupted.*Context is getting full/);
  assert.match(timingStatus(profile, { tier: 'below' }, undefined, false, {}), /waiting for Pi to settle/);
  assert.equal(timingStatus(profile, { tier: 'recommendation', recommend: false }, undefined, false, undefined, {}),
    'Compaction recommendation snoozed.');
  assert.equal(timingStatus(profile, { tier: 'below' }), undefined);
});

test('changing or clearing one status does not repeat the other or re-inject cleared guidance', () => {
  assert.deepEqual(changedNotices(undefined, 'failed', 'notice', 'failed'), [true, false]);
  assert.deepEqual(changedNotices('notice', undefined, 'notice', 'failed'), [false, true]);
  assert.equal(compactionGuidance('notice', 'failed', 'notice', undefined), 'failed');
  assert.equal(compactionGuidance('recommendation', 'failed', 'notice', 'failed'), 'recommendation');
  assert.equal(compactionGuidance('recommendation', 'failed', 'recommendation', 'failed'), '');
  assert.equal(compactionGuidance('recommendation', undefined, 'recommendation', 'failed'), '');
});

test('native failure or cancellation reports no confirmed checkpoint and does not claim Pi stopped', () => {
  assert.deepEqual(nativeFailure(true), { event: 'native-cancelled', message: 'Pi compaction was cancelled. No checkpoint was confirmed by this attempt; Pi may continue.' });
  assert.deepEqual(nativeFailure(false), { event: 'native-failed', message: 'Pi compaction failed. No checkpoint was confirmed by this attempt; Pi may continue.' });
});
