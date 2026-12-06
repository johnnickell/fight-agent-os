import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { appendFileSync, chmodSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { SessionManager } from '../vendor/pi-subagents/node_modules/@earendil-works/pi-coding-agent/dist/index.js';
import { checkpointQuestions } from '../src/workflow/compaction-question.mjs';

const fingerprint = text => createHash('sha256').update(text).digest('hex');
const owner = fingerprint('live role and instructions');
const question = '  Which revision includes the damaged lot?\nInventory evidence only.  ';
const answer = ' Revision R7.\nDo not use R8. ';
const terminal = Symbol('test operator ingress');

function fixture(t) {
  const dir = mkdtempSync(join(tmpdir(), 'fight-question-'));
  t.after(() => rmSync(dir, { recursive: true, force: true }));
  const manager = SessionManager.create(dir, dir);
  const ref = manager.appendMessage({ role: 'user', content: 'Fixture evidence', timestamp: Date.now() });
  const file = manager.getSessionFile();
  chmodSync(file, 0o600);
  return { manager, ref, file };
}

const journal = (manager, authority = () => owner, append = manager.appendCustomEntry.bind(manager)) =>
  checkpointQuestions(manager, append, authority, provenance => provenance === terminal);

for (const answerFirst of [false, true]) {
  test(`exact question survives compaction and reopen (${answerFirst ? 'reply first' : 'checkpoint first'})`, t => {
    let { manager, ref, file } = fixture(t);
    let wait = journal(manager);
    assert.deepEqual(wait.read(), { state: 'none' });
    const ask = wait.open(question, [ref]);
    assert.equal(ask.state, 'open');
    assert.equal(JSON.parse(readFileSync(file, 'utf8').trimEnd().split('\n').at(-1)).id, ask.id);
    assert.equal(wait.open('Replace existing question?', []).reason, 'question-transition-denied');
    assert.equal(wait.reply(ask.id, 'generic yes', 'interactive').reason, 'question-reply-origin-unverified');
    assert.equal(wait.reply(ref, answer, terminal).reason, 'question-transition-denied');
    if (answerFirst) assert.equal(wait.reply(ask.id, answer, terminal).state, 'answered');
    manager.appendCompaction('Summary omits the exact question', ref, 12);
    manager = SessionManager.open(file, manager.getSessionDir());
    wait = journal(manager);
    const state = wait.read();
    assert.equal(state.state, answerFirst ? 'answered' : 'open');
    assert.deepEqual([state.id, state.text, state.refs], [ask.id, question, [ref]]);
    if (!answerFirst) assert.equal(wait.reply(ask.id, answer, terminal).state, 'answered');
    assert.equal(journal(SessionManager.open(file)).read().answer, answer);
    assert.equal(wait.reply(ask.id, 'Replacement', terminal).reason, 'question-transition-denied');
    assert(!JSON.stringify(manager.buildSessionProjection().messages).includes('damaged lot'));
  });
}

test('a restored answer requires its exact ID and the active native checkpoint', t => {
  const { manager, ref } = fixture(t);
  const wait = journal(manager);
  const ask = wait.open(question, [ref]);
  wait.reply(ask.id, answer, terminal);
  manager.appendCompaction('Summary excluded question contents', ref, 12);
  assert.equal(wait.resolve(ref).reason, 'question-id-mismatch');
  assert.equal(wait.resolve(ask.id).answer, answer);
  manager.buildContextEntries = () => [];
  assert.equal(wait.resolve(ask.id).reason, 'question-checkpoint-unconfirmed');
});

test('authority drift, foreign references and an abandoned branch cannot answer an old wait', t => {
  const { manager, ref } = fixture(t);
  let authority = owner;
  const wait = journal(manager, () => authority);
  assert.equal(wait.open(question, ['foreign-entry']).reason, 'question-transition-denied');
  const ask = wait.open(question, [ref]);
  authority = fingerprint('changed instructions');
  assert.equal(wait.reply(ask.id, answer, terminal).reason, 'question-authority-changed');
  authority = owner;
  manager.branch(ref);
  assert.equal(wait.read().reason, 'question-lineage-mismatch');
  assert.equal(wait.reply(ask.id, answer, terminal).reason, 'question-lineage-mismatch');
});

test('an unconfirmed append never acknowledges or permits a second write in that runtime', t => {
  const { manager } = fixture(t);
  let writes = 0;
  const wait = journal(manager, () => owner, () => { writes++; });
  assert.equal(wait.open(question, []).reason, 'uncertain-question-append');
  assert.equal(wait.read().reason, 'uncertain-question-append');
  assert.equal(wait.open(question, []).reason, 'uncertain-question-append');
  assert.equal(writes, 1);
});

test('missing authority or storage holds without disclosing a saved question', t => {
  const { manager, file } = fixture(t);
  const wait = journal(manager);
  assert.equal(wait.open(question, []).state, 'open');
  assert.deepEqual(journal(manager, () => undefined).read(), { state: 'held', reason: 'question-lineage-or-authority-unavailable' });
  rmSync(file);
  assert.deepEqual(wait.read(), { state: 'held', reason: 'private-question-storage-unavailable' });
});

test('an unowned write during append does not acknowledge the question', t => {
  const { manager, file } = fixture(t);
  const wait = journal(manager, () => owner, (type, data) => {
    manager.appendCustomEntry(type, data);
    appendFileSync(file, '\n');
  });
  assert.equal(wait.open(question, []).reason, 'uncertain-question-append');
  assert.equal(wait.read().reason, 'uncertain-question-append');
});

test('non-private storage and skipped native lines hold instead of exposing content or resetting the wait', t => {
  const { manager, file } = fixture(t);
  const wait = journal(manager);
  chmodSync(file, 0o644);
  assert.equal(wait.open(question, []).reason, 'private-question-storage-unavailable');
  chmodSync(file, 0o600);
  assert.equal(wait.open(question, []).state, 'open');
  appendFileSync(file, '{partial-record\n');
  assert.equal(journal(SessionManager.open(file)).read().reason, 'question-history-mismatch');
});
