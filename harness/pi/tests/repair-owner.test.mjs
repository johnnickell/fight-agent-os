import assert from 'node:assert/strict';
import test from 'node:test';
import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { appendFileSync, mkdtempSync, mkdirSync, writeFileSync, rmSync, realpathSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { claimBuild, checkBuildOwner, releaseBuilds, resolveBuild } from '../src/build/repair-owner.mjs';

function fixture(t) {
  const base = realpathSync(mkdtempSync(join(tmpdir(), 'build recovery ')));
  t.after(() => rmSync(base, { recursive: true, force: true }));
  const task = 'TASK-00317', taskDir = join(base, '.runs/build', task), files = new Map();
  const git = (...args) => execFileSync('git', ['-C', base, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
  git('init', '-b', 'develop');
  git('-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Disposable candidate');
  const checkout = join(base, 'work'), branch = 'feature/disposable', head = git('rev-parse', 'HEAD');
  git('worktree', 'add', '-b', branch, checkout);
  const resolve = () => resolveBuild({ cwd: base, task, find: (_cwd, id) => files.get(id) });
  const custom = (customType, data, id = randomUUID()) => ({ type: 'custom', customType, data, id });
  const attemptEntry = data => custom('fight-build-sdk-attempt-v1', data);
  function build(name, patch = {}) {
    const parent = randomUUID(), run = join(taskDir, name), attempt = join(run, '24-reviewer');
    mkdirSync(attempt, { recursive: true });
    const context = join(run, 'context.md'), ledger = join(run, 'ledger.md'), file = join(base, parent + '.jsonl');
    writeFileSync(ledger, 'Review 24 requests R18.'); writeFileSync(context, 'Disposable target.');
    const row = { workflow: 'build', parent, task, base, attempt, context, repairsUsed: 10, repairLimit: 10,
      checkout, branch, head, role: 'reviewer', state: 'completed', executionSettled: true, admitted: true, ...patch };
    const receipt = join(attempt, 'sdk-outcome.json');
    writeFileSync(receipt, JSON.stringify(row));
    const entry = attemptEntry(row), approval = custom('fight-build-repair-allowance-v1',
      { task, afterEntry: entry.id, previousLimit: 10, repairsUsed: 10, limit: 15, branch });
    files.set(parent, file);
    writeFileSync(file, [{ type: 'session', id: parent, cwd: checkout }, entry, approval].map(value => JSON.stringify(value) + '\n').join(''));
    return { file, parent, ledger, run, row, approval, receipt };
  }
  return { taskDir, resolve, build, attemptEntry, checkout, git };
}

test('resolves a pre-existing run without transferring its approved repair total', async t => {
  const { resolve, build, taskDir } = fixture(t);
  assert.deepEqual(await resolve(), { taskDir });
  build('sync', { workflow: 'sync' });
  assert.deepEqual(await resolve(), { taskDir });
  const { parent, file, ledger, row, approval } = build('original');
  assert.deepEqual(await resolve(), { taskDir, parent, file, ledger, previous: row, repairsUsed: 10, limit: 15, checkpoint: approval.id });
  build('second');
  await assert.rejects(resolve, /Multiple Build runs.*original.*second/);
});

test('holds an uncertain dispatch, a conflicting receipt, and a drifted checkout', async t => {
  const { resolve, build, checkout, git, attemptEntry } = fixture(t);
  const { file, row, receipt } = build('original');
  writeFileSync(receipt, JSON.stringify({ ...row, repairsUsed: 9 }));
  await assert.rejects(resolve, /outcomes disagree/);
  writeFileSync(receipt, JSON.stringify(row));
  git('-C', checkout, 'switch', '-c', 'incorrect');
  await assert.rejects(resolve, /checkout branch or HEAD differs/);
  git('-C', checkout, 'switch', row.branch);
  appendFileSync(file, JSON.stringify(attemptEntry({ ...row, executionSettled: false })) + '\n');
  await assert.rejects(resolve, /dispatch has not settled/);
});

test('the active lock identifies another coordinator until the owner releases it', async t => {
  const { taskDir } = fixture(t), owner = randomUUID(), other = randomUUID();
  claimBuild(taskDir, owner);
  try {
    assert.doesNotThrow(() => checkBuildOwner(taskDir, owner));
    assert.throws(() => checkBuildOwner(taskDir, other), new RegExp(`Active Build owner: Pi session ${owner}`));
    assert.throws(() => claimBuild(taskDir, other), new RegExp(`Active Build owner: Pi session ${owner}`));
    releaseBuilds(other);
    assert.throws(() => claimBuild(taskDir, other), /Active Build owner/);
  } finally { releaseBuilds(owner); }
  claimBuild(taskDir, other); releaseBuilds(other);
});
