import assert from 'node:assert/strict';
import test from 'node:test';
import { dispatchedEarlyRequest, earlyRequestDenial, earlySessionAvailable, explicitEarlyCancellation, keepsManualInvocation,
  matchingNativeAttempt, ownsNativeOutcome, pendingEarlyRequest, settledEarlyRequest, tracksEarlyRequest, unconfirmedEarlyRequest } from '../src/workflow/compaction-attempt.mjs';
import { fitsNativeAppend, matchesNativeAppend, privateNativeFile, timingStorageDenial } from '../src/workflow/compaction-history.mjs';
import { questionAppendResult, questionEvidence, questionInspection, questionStorageResult, questionStoreDenial,
  questionToolAvailable, replyDialogAvailable, replyNotice, replyOriginDenial } from '../src/workflow/compaction-question-policy.mjs';

test('a manual preparation failure belongs to the original explicit request even without a start hook', () => {
  const manual = { id: 'native', owner: 'original', mode: 'manual' };
  assert.equal(keepsManualInvocation(manual, 'manual'), true);
  assert.equal(ownsNativeOutcome({ id: 'original' }, matchingNativeAttempt(manual, 'manual')), true);
  assert.equal(ownsNativeOutcome({ id: 'newer' }, matchingNativeAttempt(manual, 'manual')), false);
  assert.equal(ownsNativeOutcome(undefined, manual), false);
  assert.equal(keepsManualInvocation({ mode: 'manual' }, 'manual'), false);
  assert.equal(keepsManualInvocation(manual, 'threshold'), false);
  assert.equal(matchingNativeAttempt(manual, 'overflow'), undefined);
  assert.equal(ownsNativeOutcome({ id: 'original' }, matchingNativeAttempt(manual, 'threshold')), false);
});

test('an explicit request cannot be replaced or dispatched without its current final-idle handoff', () => {
  const request = { id: 'original' };
  assert.match(earlyRequestDenial(request, { earlyRequest: true }, { id: 'profile' }), /earlier request is unresolved/);
  assert.match(earlyRequestDenial(undefined, { earlyRequest: false }, { id: 'profile' }), /only available from notice/);
  assert.match(earlyRequestDenial(undefined, { earlyRequest: true }, {}), /only available from notice/);
  assert.equal(earlyRequestDenial(undefined, { earlyRequest: true }, { id: 'profile' }), undefined);
  assert.equal(pendingEarlyRequest(request, false), true);
  assert.equal(pendingEarlyRequest(request, true), false);
  assert.equal(pendingEarlyRequest({ ...request, started: true }, false), false);
  assert.equal(pendingEarlyRequest(undefined, false), false);
  assert.equal(dispatchedEarlyRequest(request, 'original', 'original'), true);
  assert.equal(dispatchedEarlyRequest(request, 'original', 'stale'), false);
  assert.equal(dispatchedEarlyRequest(request, 'original', 'original', 'held'), false);
  assert.equal(dispatchedEarlyRequest(request, undefined, undefined), false);
  assert.equal(dispatchedEarlyRequest(undefined, 'original', 'original'), false);
  assert.equal(unconfirmedEarlyRequest(request, 'original'), true);
  assert.equal(unconfirmedEarlyRequest(request, 'newer'), false);
  assert.equal(unconfirmedEarlyRequest(request, 'original', 'held'), false);
});

test('explicit cancellation preserves a possibly started request but can settle a recovered unstarted one', () => {
  const recovered = { id: 'original', started: false };
  assert.equal(pendingEarlyRequest(recovered, true), false);
  assert.equal(explicitEarlyCancellation(recovered), 'cancelled');
  assert.equal(explicitEarlyCancellation({ ...recovered, started: true }), 'reconcile');
  assert.equal(explicitEarlyCancellation(undefined), 'none');
});

test('only a current unstarted request dispatches at settlement, and abort settles without dispatch', () => {
  const request = { id: 'original' };
  assert.deepEqual(settledEarlyRequest(request, false, undefined, false), { action: 'dispatch', id: 'original' });
  assert.deepEqual(settledEarlyRequest(request, false, undefined, true), { action: 'run-aborted' });
  for (const [candidate, interrupted, storageHold] of [
    [undefined, false, undefined], [request, true, undefined],
    [{ ...request, started: true }, false, undefined], [request, false, 'held'],
  ]) {
    assert.equal(settledEarlyRequest(candidate, interrupted, storageHold, false), undefined);
    assert.equal(settledEarlyRequest(candidate, interrupted, storageHold, true), undefined);
  }
});

test('native compaction is tracked for the current request, not a recovered request awaiting reconciliation', () => {
  const request = { id: 'original' };
  assert.equal(tracksEarlyRequest(request, false), true);
  assert.equal(tracksEarlyRequest({ ...request, started: true }, false), true);
  assert.equal(tracksEarlyRequest(request, true), false);
  assert.equal(tracksEarlyRequest(undefined, false), false);
});

test('a parent session link is not live child authority, and a session needs a file', () => {
  const noChild = () => false;
  assert.equal(earlySessionAvailable(undefined, undefined, noChild), false);
  assert.equal(earlySessionAvailable('native-file', undefined, noChild), true);
  assert.equal(earlySessionAvailable('native-file', 'parent', noChild), false);
  assert.equal(earlySessionAvailable('native-file', 'parent', () => true), true);
});

test('allow lazy history only for reads, and never report a possibly attempted append as a simple file denial', () => {
  const lazy = { state: 'not-yet-persisted' };
  const held = { state: 'held', reason: 'private-file' };
  assert.equal(timingStorageDenial(lazy, { allowLazy: true }), undefined);
  assert.equal(timingStorageDenial(lazy), 'not-yet-persisted');
  assert.equal(timingStorageDenial(held), 'private-file');
  assert.equal(timingStorageDenial(held, { appendStarted: true }), 'unconfirmed-append');
  assert.equal(timingStorageDenial({ state: 'verified' }, { appendStarted: true }), undefined);
});

test('native storage requires a regular unshared owner-only file and a matching bounded append', () => {
  const file = { uid: 10, mode: 0o600, nlink: 1 };
  assert.equal(privateNativeFile(true, file, 10), true);
  assert.equal(privateNativeFile(false, file, 10), false);
  assert.equal(privateNativeFile(true, file, 11), false);
  assert.equal(privateNativeFile(true, { ...file, mode: 0o640 }, 10), false);
  assert.equal(privateNativeFile(true, { ...file, nlink: 2 }, 10), false);
  const data = { state: 'open', text: 'é' }; // 29 encoded bytes including newline
  const remaining = (16 * 1024 * 1024) - 512;
  assert.equal(fitsNativeAppend(data, remaining - 29), true);
  assert.equal(fitsNativeAppend(data, remaining - 28), false);
  const entry = { type: 'custom', customType: 'question', parentId: 'branch', data };
  assert.equal(matchesNativeAppend(entry, 'question', 'branch', { ...data }), true);
  assert.equal(matchesNativeAppend(undefined, 'question', 'branch', data), false);
  assert.equal(matchesNativeAppend(entry, 'other', 'branch', data), false);
  assert.equal(matchesNativeAppend(entry, 'question', 'old', data), false);
  assert.equal(matchesNativeAppend(entry, 'question', 'branch', { ...data, text: 'different' }), false);
});

test('only the current authorized question invocation can run and ordinary input cannot stand in for a reply', () => {
  assert.equal(questionToolAvailable(true, 'current', false, false), true);
  assert.equal(questionToolAvailable(false, 'current', false, false), false);
  assert.equal(questionToolAvailable(true, undefined, false, false), false);
  assert.equal(questionToolAvailable(true, 'current', true, false), false);
  assert.equal(questionToolAvailable(true, 'current', false, true), false);
  assert.equal(replyDialogAvailable(true, true, false, false, false), true);
  assert.equal(replyDialogAvailable(false, true, false, false, false), false);
  assert.equal(replyDialogAvailable(true, false, false, false, false), false);
  assert.equal(replyDialogAvailable(true, true, true, false, false), false);
  assert.equal(replyDialogAvailable(true, true, false, true, false), false);
  assert.equal(replyDialogAvailable(true, true, false, false, true), false);
  assert.deepEqual(replyOriginDenial(false), { state: 'held', reason: 'question-reply-origin-unverified' });
  assert.equal(replyOriginDenial(true), undefined);
});

test('question storage denies each missing identity or authority prerequisite', () => {
  const header = { id: 'session' };
  const authority = 'a'.repeat(64);
  assert.equal(questionStoreDenial(header, 'session', 'native-file', authority), undefined);
  for (const evidence of [[header, 'session', undefined, authority], [undefined, 'session', 'native-file', authority],
    [header, 'other', 'native-file', authority], [{ ...header, parentSession: 'parent' }, 'session', 'native-file', authority],
    [header, 'session', 'native-file', 'unverified']]) {
    assert.equal(questionStoreDenial(...evidence), 'question-lineage-or-authority-unavailable');
  }
});

test('inspection discloses no question content; exact evidence discloses no authority and cannot restart work', () => {
  const saved = { state: 'answered', id: 'question', reply: 'reply', answer: 'exact answer', authority: 'private' };
  assert.deepEqual(questionInspection(saved), { state: 'answered', id: 'question' });
  assert.deepEqual(questionInspection({ state: 'none' }), { state: 'none' });
  const { next, ...evidence } = questionEvidence(saved);
  assert.match(next, /owners before acting/);
  assert.deepEqual(evidence, { state: 'answered', id: 'question', reply: 'reply', answer: 'exact answer', continuation: 'unresolved' });
  const held = { state: 'held', reason: 'uncertain-question-append' };
  assert.deepEqual(questionEvidence(held), held);
  assert.deepEqual(replyNotice(saved, 'question'), ['Answer saved for question. No work was restarted.', 'info']);
  assert.deepEqual(replyNotice(held, 'question'), ['Answer not confirmed (uncertain-question-append).', 'warning']);
});

test('only confirmed question appends supply exact IDs; uncertainty survives a lower-level error', () => {
  assert.deepEqual(questionAppendResult({ state: 'open' }, 'question', true), { state: 'open', id: 'question' });
  assert.deepEqual(questionAppendResult({ state: 'answered', question: 'question' }, 'reply', true), { state: 'answered', id: 'question', reply: 'reply' });
  assert.deepEqual(questionAppendResult({ state: 'open' }, 'unconfirmed', false), { state: 'held', reason: 'uncertain-question-append' });
  assert.deepEqual(questionStorageResult({ state: 'held', reason: 'private-file' }, true), { state: 'held', reason: 'uncertain-question-append' });
  assert.deepEqual(questionStorageResult({ state: 'held', reason: 'history' }, false), { state: 'held', reason: 'question-history-mismatch' });
  for (const result of [{ state: 'held', reason: 'private-file' }, { state: 'held', reason: 'lineage' }, { state: 'not-yet-persisted' }]) {
    assert.deepEqual(questionStorageResult(result, false), { state: 'held', reason: 'private-question-storage-unavailable' });
  }
  assert.deepEqual(questionStorageResult({ state: 'open', id: 'question' }, false), { state: 'open', id: 'question' });
});
