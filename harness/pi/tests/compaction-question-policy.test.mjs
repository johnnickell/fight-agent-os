import assert from 'node:assert/strict';
import test from 'node:test';
import { answerQuestion, openQuestion, questionDialogIsCurrent, questionEntryType, resolveQuestion, restoreQuestion,
  safeQuestionDisplay } from '../src/workflow/compaction-question-policy.mjs';

const owner = 'a'.repeat(64);
const other = 'b'.repeat(64);
const index = new Map([['source', 0], ['question', 1], ['reply', 2]]);
const opening = { state: 'open', text: ' Exact evidence?\nDetails. ', refs: ['source'] };
const entry = (id, data) => ({ id, type: 'custom', customType: questionEntryType, data: { session: 'session', authority: owner, ...data } });
const asked = entry('question', opening);
const answered = entry('reply', { state: 'answered', question: 'question', answer: ' Exact reply. ' });
const restore = (entries, branch = index, authority = owner) => restoreQuestion(entries, branch, 'session', authority);

test('admits one exact open question with bounded earlier references', () => {
  assert.deepEqual(openQuestion({ state: 'none' }, opening.text, opening.refs, index), opening);
  assert.equal(openQuestion(opening, 'Replacement?', [], index), undefined);
  for (const refs of [null, ['foreign'], ['source', 'source'], Array(9).fill('source'), [5]]) {
    assert.equal(openQuestion({ state: 'none' }, 'Fixture?', refs, index), undefined);
  }
  for (const text of [null, '   ', 'é'.repeat(2049)]) assert.equal(openQuestion({ state: 'none' }, text, [], index), undefined);
});

test('admits only an exact-ID nonempty answer to the open question', () => {
  const current = restore([asked]);
  assert.deepEqual(answerQuestion(current, 'question', ' Exact reply. '),
    { state: 'answered', question: 'question', answer: ' Exact reply. ' });
  for (const [state, id, answer] of [[{ state: 'none' }, 'question', 'No'], [current, 'wrong-id', 'No'], [current, 'question', ' ']]) {
    assert.equal(answerQuestion(state, id, answer), undefined);
  }
});

test('restores exact history without accepting abandoned, foreign or invalid records', () => {
  assert.deepEqual(restore([{ type: 'message' }, { type: 'custom', customType: 'other' }]), { state: 'none' });
  assert.deepEqual(restore([asked, answered]), { ...opening, state: 'answered', id: 'question', authority: owner,
    answer: ' Exact reply. ', reply: 'reply' });
  assert.equal(restore([asked], new Map()).reason, 'question-lineage-mismatch');
  assert.equal(restore([entry('question', { ...opening, session: 'other' })]).reason, 'question-lineage-mismatch');
  assert.equal(restore([entry('question', { ...opening, authority: 'invalid' })]).reason, 'question-lineage-mismatch');
  assert.equal(restore([asked], index, other).reason, 'question-authority-changed');
  for (const entries of [[entry('question', { ...opening, refs: ['reply'] })], [asked, entry('reply', opening)], [answered],
    [asked, entry('reply', { ...answered.data, authority: other })], [asked, entry('reply', { ...answered.data, question: 'other' })]]) {
    assert.equal(restore(entries).reason, 'question-history-mismatch');
  }
});

test('resolves only the requested ID and requires the active native checkpoint in the projection', () => {
  const checkpoint = { type: 'compaction', id: 'checkpoint', firstKeptEntryId: 'source' };
  const current = restore([asked]);
  const resolve = (saved, id, branch = [], first) => resolveQuestion(saved, id, () => branch, () => first);
  const held = restore([asked], index, other);
  assert.equal(resolve(held, 'question'), held);
  assert.equal(resolve(current, 'other').reason, 'question-id-mismatch');
  assert.equal(resolve(current, 'question').checkpoint, undefined);
  assert.equal(resolve(current, 'question', [checkpoint], checkpoint).reason, 'question-checkpoint-unconfirmed');
  assert.equal(resolve(current, 'question', [checkpoint]).reason, 'question-checkpoint-unconfirmed');
  assert.equal(resolve(current, 'question', [checkpoint, { id: 'source' }], checkpoint).checkpoint, 'checkpoint');
  assert.equal(resolve(current, 'question', [{ ...checkpoint, firstKeptEntryId: 'checkpoint' }], checkpoint).checkpoint, 'checkpoint');
});

test('renders control characters as text without changing saved evidence', () => {
  assert.equal(safeQuestionDisplay(' A\n\u007f\u202e? '), '" A\\n\\u007f\\u202e? "');
});

test('a changed leaf, input revision or idle state invalidates the dialog', () => {
  const opened = { revision: 3, leaf: 'current' };
  const idle = { ...opened, compacting: false, idle: true, pending: false };
  assert.equal(questionDialogIsCurrent(opened, idle), true);
  for (const change of [{ revision: 4 }, { leaf: 'other' }, { compacting: true }, { idle: false }, { pending: true }]) {
    assert.equal(questionDialogIsCurrent(opened, { ...idle, ...change }), false);
  }
});
