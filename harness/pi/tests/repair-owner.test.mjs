import assert from 'node:assert/strict';
import test from 'node:test';
import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { appendFileSync, mkdtempSync, mkdirSync, writeFileSync, rmSync, realpathSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { claimBuild, checkBuildOwner, intakeRun, releaseBuilds, resolveBuild } from '../src/build/repair-owner.mjs';
import { stageHistory } from '../src/build/history.mjs';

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
  function prepare() {
    const parent = randomUUID(), run = intakeRun(taskDir, parent), file = join(taskDir, `${parent}.jsonl`);
    const ledger = join(run, 'ledger.md'), context = join(run, 'context.md');
    const facts = { checkout, branch, head, repairsUsed: 0, repairLimit: 5 };
    mkdirSync(run, { recursive: true });
    writeFileSync(ledger, `- Prepared start: ${JSON.stringify(facts)}\n`);
    writeFileSync(context, 'Original prepared context.');
    files.set(parent, file);
    const intake = custom('fight-build-intake-v1', { task, run });
    const save = (...entries) => writeFileSync(file, [{ type: 'session', id: parent, cwd: checkout }, ...entries]
      .map(entry => JSON.stringify(entry) + '\n').join(''));
    save(intake);
    return { parent, run, file, ledger, context, intake, save };
  }
  return { task, taskDir, files, resolve, build, prepare, attemptEntry, checkout, git };
}

test('resolves a pre-existing run without transferring its approved repair total', async t => {
  const { resolve, build, taskDir, task } = fixture(t);
  assert.deepEqual(await resolve(), { taskDir });
  build('sync', { workflow: 'sync' });
  assert.deepEqual(await resolve(), { taskDir });
  const { parent, file, ledger, row, run, approval } = build('original');
  assert.deepEqual(await resolve(), { taskDir, run, task, parent, file, ledger, context: row.context,
    previous: row, repairsUsed: 10, limit: 15, checkpoint: approval.id });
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

test('recovers an advanced legacy Engineer only for independent Review at unchanged accounting', async t => {
  const { resolve, build, checkout, git, attemptEntry } = fixture(t);
  const { row, parent, approval } = build('legacy-engineer', { role: 'engineer' });
  git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Engineer output');
  const head = git('-C', checkout, 'rev-parse', 'HEAD');
  const recovered = await resolve();
  assert.deepEqual([recovered.parent, recovered.previous, recovered.reviewHead, recovered.repairsUsed, recovered.limit],
    [parent, row, head, 10, 10]);
  const review = { ...row, head, role: 'reviewer', repair: false };
  const old = { ...attemptEntry(row), id: approval.data.afterEntry };
  for (const entries of [[old], [old, approval]]) {
    assert.doesNotThrow(() => stageHistory(entries, review, parent));
    for (const patch of [{ role: 'qa' }, { role: 'land' }, { role: 'engineer' }, { repairLimit: 15 }]) {
      assert.throws(() => stageHistory(entries, { ...review, ...patch }, parent), /review-required/);
    }
    const unbound = attemptEntry({ ...review, admitted: false });
    assert.throws(() => stageHistory([...entries, unbound], { ...review, role: 'qa' }, parent), /review-required/);
    assert.doesNotThrow(() => stageHistory([...entries, unbound], review, parent));
    assert.doesNotThrow(() => stageHistory([...entries, attemptEntry(review)], { ...review, role: 'qa' }, parent));
  }
  git('-C', checkout, 'switch', '-c', 'incorrect');
  await assert.rejects(resolve, /checkout branch or HEAD differs/);
});

test('recovers an unbound legacy Review without applying its historical approval', async t => {
  const { resolve, build, checkout, git, attemptEntry } = fixture(t);
  const { row, parent, approval, run, file } = build('legacy-unbound', { admitted: false });
  const old = { ...attemptEntry(row), id: approval.data.afterEntry };
  const review = { ...row, repair: false };
  assert.doesNotThrow(() => stageHistory([old, approval], review, parent));
  const recovered = await resolve();
  assert.deepEqual([recovered.run, recovered.parent, recovered.previous.checkout, recovered.reviewHead, recovered.repairsUsed,
    recovered.limit, recovered.checkpoint], [run, parent, checkout, row.head, 10, 10, approval.id]);
  for (const patch of [{ repairLimit: 15 }, { role: 'qa' }, { branch: 'incorrect' }]) {
    assert.throws(() => stageHistory([old, approval], { ...review, ...patch }, parent), /accounting-changed/);
  }
  git('-C', checkout, 'switch', '-c', 'incorrect');
  await assert.rejects(resolve, /checkout branch or HEAD differs/);
  git('-C', checkout, 'switch', row.branch);
  const conflict = { ...approval, data: { ...approval.data, repairsUsed: 9 } };
  writeFileSync(file, [{ type: 'session', id: parent, cwd: checkout }, old, conflict].map(value => JSON.stringify(value) + '\n').join(''));
  await assert.rejects(resolve, /repair allowance disagrees/);
  appendFileSync(file, JSON.stringify(approval) + '\n');
  git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Unrelated output');
  await assert.rejects(resolve, /checkout branch or HEAD differs/);
});

test('prepared recovery holds if the registered branch advances before the first dispatch', async t => {
  const { prepare, resolve, checkout, git } = fixture(t);
  const { parent } = prepare();
  assert.equal((await resolve()).parent, parent);
  git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Changed prepared HEAD');
  await assert.rejects(resolve, /prepared checkout branch or HEAD differs/);
});

test('recovers the native intake without a stage receipt and holds conflicting evidence', async t => {
  const { task, files, resolve, checkout, build, prepare, attemptEntry } = fixture(t);
  const { parent, run, file, ledger, context, intake, save } = prepare();
  const recovered = await resolve();
  assert.deepEqual([recovered.parent, recovered.file, recovered.run, recovered.ledger, recovered.context, recovered.checkpoint],
    [parent, file, run, ledger, context, intake.id]);
  save();
  await assert.rejects(resolve, /intake.*does not match/);
  save(intake);
  rmSync(context);
  await assert.rejects(resolve, /prepared ledger or project context is missing/);
  writeFileSync(context, 'Original prepared context.');
  save(intake, attemptEntry({ task, executionSettled: false }));
  await assert.rejects(resolve, /dispatch has not settled/);
  save(intake);
  mkdirSync(join(run, 'first', 'dispatch.lock'), { recursive: true });
  await assert.rejects(resolve, /dispatch has no saved outcome/);
  rmSync(join(run, 'first'), { recursive: true });
  build('second');
  await assert.rejects(resolve, /Multiple Build runs/);
  assert.equal((await resolveBuild({ cwd: checkout, task, current: parent, find: (_cwd, id) => files.get(id) })).run, run);
});

test('the active lock identifies another coordinator until the owner releases it', async t => {
  const { taskDir } = fixture(t), owner = randomUUID(), other = randomUUID();
  claimBuild(taskDir, owner, intakeRun(taskDir, owner));
  try {
    assert.doesNotThrow(() => checkBuildOwner(taskDir, owner));
    assert.throws(() => claimBuild(taskDir, owner, intakeRun(taskDir, other)), /bound to another run/);
    assert.throws(() => checkBuildOwner(taskDir, other), new RegExp(`Active Build owner: Pi session ${owner}`));
    assert.throws(() => claimBuild(taskDir, other), new RegExp(`Active Build owner: Pi session ${owner}`));
    releaseBuilds(other);
    assert.throws(() => claimBuild(taskDir, other), /Active Build owner/);
  } finally { releaseBuilds(owner); }
  claimBuild(taskDir, other); releaseBuilds(other);
});
