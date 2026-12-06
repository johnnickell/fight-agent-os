import assert from 'node:assert/strict';
import test from 'node:test';
import * as attempts from '../src/workflow/compaction-attempt.mjs';
const { unresolvedTimingAttempts } = attempts;

const entryType = 'fight-compaction-timing-v1';
const session = 'original-session';
const request = { id: 'first-attempt', authority: 'owner', profile: 'profile', checkpoint: 'older-checkpoint' };
const custom = (id, parentId, data) => ({ id, parentId, type: 'custom', customType: entryType, data: { session, ...data } });
const rewind = { id: 'rewound-leaf', parentId: 'older-checkpoint', type: 'message' };
const requested = custom('requested', 'older-checkpoint', { event: 'requested', request });
const starting = custom('starting', requested.id, { event: 'starting', request });
const read = entries => unresolvedTimingAttempts(entries, session, entryType);

test('a rewind, an unrelated checkpoint and an unconfirmed late result cannot clear a started attempt', () => {
  const history = [requested, starting, rewind, { id: 'new-checkpoint', parentId: rewind.id, type: 'compaction' },
    custom('unconfirmed', 'new-checkpoint', { event: 'native-outcome-unconfirmed', attempt: request.id }),
    custom('other-failure', 'unconfirmed', { event: 'native-failed', attempt: 'other-attempt' }),
    custom('cancel', 'other-failure', { event: 'cancelled', attempt: request.id })];
  assert.deepEqual(read(history), [{ ...request, started: true }]);
  for (const event of ['native-cancelled', 'native-failed', 'checkpoint-saved']) {
    assert.deepEqual(read([...history, custom('owner-outcome', starting.id, { event, attempt: request.id })]), []);
  }
});

test('only one newly persisted checkpoint from the starting leaf can be the active result', () => {
  const older = { id: 'older-checkpoint', type: 'compaction', summary: 'same' };
  const current = { id: 'actual-checkpoint', type: 'compaction', parentId: starting.id, summary: 'same' };
  const offBranch = { ...current, id: 'off-branch', parentId: rewind.id };
  const existing = [older, requested, starting, rewind, offBranch];
  const start = { leaf: starting.id, entryCount: existing.length };
  const newActive = (entries, checkpoint, snapshot = start) => attempts.newActiveCheckpoint(entries, checkpoint, snapshot);
  assert.equal(newActive([...existing, current], current.id), current.id);
  assert.equal(newActive([...existing, current], older.id), undefined);
  assert.equal(newActive([...existing, current], offBranch.id), undefined);
  assert.equal(newActive([...existing, offBranch], offBranch.id), undefined);
  assert.equal(newActive([...existing, current, { ...current, id: 'ambiguous' }], current.id), undefined);
  assert.equal(newActive(existing, older.id, {}), undefined);
});

test('older terminal entries close only their own branch; an interrupted unstarted request can be cancelled', () => {
  assert.deepEqual(read([requested, starting, rewind, custom('unrelated', rewind.id, { event: 'checkpoint-saved' })]),
    [{ ...request, started: true }]);
  assert.deepEqual(read([requested, starting, custom('old-result', starting.id, { event: 'native-failed' })]), []);
  assert.deepEqual(read([requested, rewind, custom('explicit-cancel', rewind.id, { event: 'cancelled', attempt: request.id })]), []);
  assert.deepEqual(unresolvedTimingAttempts([requested, starting], 'a-fork', entryType), []);
});
