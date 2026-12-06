import assert from 'node:assert/strict';
import test from 'node:test';
import { awaitingFirstConversation, nativeHistoryMatches } from '../src/workflow/compaction-history.mjs';

const header = { type: 'session', id: 'session' };
const root = { type: 'message', id: 'root', parentId: null, message: { role: 'user' } };
const child = { type: 'custom', id: 'child', parentId: 'root' };
const raw = (...entries) => Buffer.from([header, ...entries].map(entry => JSON.stringify(entry) + '\n').join(''));

test('requires the entire native history in file order and rejects discarded lines', () => {
  assert.equal(nativeHistoryMatches(raw(root, child), header, [root, child]), true);
  const partial = Buffer.concat([raw(root, child), Buffer.from('{partial\n')]);
  assert.equal(nativeHistoryMatches(partial, header, [root, child]), false);
  assert.equal(nativeHistoryMatches(raw(root, child), header, [root]), false);
});

test('rejects missing identity, duplicate IDs, and dangling parents but supports branches and new roots', () => {
  for (const entries of [[null], [{ ...root, id: '' }], [root, root], [child]]) {
    assert.equal(nativeHistoryMatches(raw(...entries), header, entries), false);
  }
  const entries = [root, child, { ...child, id: 'other' }, { ...root, id: 'second' }];
  assert.equal(nativeHistoryMatches(raw(...entries), header, entries), true);
});

test('a lazy first write may include setup entries but not a recorded conversation', () => {
  assert.equal(awaitingFirstConversation([child, { type: 'message', message: { role: 'system' } }]), true);
  assert.equal(awaitingFirstConversation([root]), false);
  assert.equal(awaitingFirstConversation([{ ...root, message: { role: 'assistant' } }]), false);
});
