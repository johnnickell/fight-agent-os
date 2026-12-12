import assert from 'node:assert/strict';
import test from 'node:test';
import childProcess, { execFileSync } from 'node:child_process';
import { syncBuiltinESMExports } from 'node:module';
import { randomUUID } from 'node:crypto';
import { appendFileSync, mkdtempSync, mkdirSync, readFileSync, writeFileSync, rmSync, realpathSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { claimBuild, checkBuildOwner, checkPublicationStage, intakeRun, recoveredPublications, releaseBuilds, resolveBuild } from '../src/build/repair-owner.mjs';
import { stageHistory } from '../src/build/history.mjs';
import { publishWorkflow } from '../src/build/authority.mjs';
import { capturePublication } from '../src/build/publication.mjs';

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

test('reconciles the original prepared start before and after publication preflight', async t => {
  const { resolve, prepare, attemptEntry, checkout, git, task } = fixture(t);
  const { parent, run, context, ledger, intake, save } = prepare();
  const base = git('rev-parse', '--show-toplevel'), head = git('rev-parse', 'HEAD'), branch = 'feature/disposable';
  const first = { workflow: 'build', parent, task, base, checkout, branch, head, context, role: 'engineer',
    attempt: join(run, '01-engineer'), repairsUsed: 0, repairLimit: 5, executionSettled: true };
  const land = { ...first, role: 'land', attempt: join(run, '04-land'), repairsUsed: 1, admitted: true, state: 'completed',
    upstreamStatus: 'completed', acceptance: false, session: randomUUID() };
  for (const row of [first, land]) {
    mkdirSync(row.attempt);
    writeFileSync(join(row.attempt, 'sdk-outcome.json'), JSON.stringify(row));
  }
  const entries = [intake, attemptEntry(first), attemptEntry(land)];
  save(...entries);
  const recovered = await resolve();
  assert.deepEqual([recovered.previous, recovered.repairsUsed, recovered.limit], [land, 1, 5]);
  const ctx = { cwd: base, sessionManager: { getSessionId: () => parent } };
  const request = { ...land, role: 'engineer', repair: false };
  const preflight = () => checkPublicationStage(ctx, request, entries);
  const binding = preflight(), original = readFileSync(ledger, 'utf8');
  binding.check();
  writeFileSync(ledger, original.replace('"repairsUsed":0', '"repairsUsed":3'));
  assert.throws(binding.check, /prepared start facts/);
  assert.throws(preflight, /prepared start facts/);
  writeFileSync(ledger, original.replace('"repairLimit":5', '"repairLimit":4'));
  assert.throws(binding.check, /prepared ledger differs from the original dispatch/);
  assert.throws(preflight, /prepared ledger differs from the original dispatch/);
  writeFileSync(ledger, 'Older layout with no prepared start.');
  assert.throws(binding.check, /prepared start facts/);
  recoveredPublications.set(ctx.sessionManager, { entry: entries.at(-1).id, context, prepared: true });
  assert.throws(preflight, /prepared start facts/);
  recoveredPublications.delete(ctx.sessionManager);
  assert.equal((await resolve()).repairsUsed, 1);
  preflight().check();
  writeFileSync(ledger, original);
  preflight().check();
});

test('recovers split legacy Land closeout and PR-link commits without changing evidence or pending edits', async t => {
  const { resolve, build, checkout, git, attemptEntry, taskDir } = fixture(t);
  const { file, row, receipt } = build('legacy-land', { role: 'land', repairsUsed: 1, repairLimit: 5,
    upstreamStatus: 'completed', reason: null, reportObservation: null, session: randomUUID(), acceptance: false });
  let entry;
  const writeHistory = (data = row) => {
    entry = attemptEntry(data);
    writeFileSync(file, [{ type: 'session', id: row.parent, cwd: checkout }, entry].map(item => JSON.stringify(item) + '\n').join(''));
    writeFileSync(receipt, JSON.stringify(data));
  };
  const pr = 'https://github.com/fixture/target/pull/49';
  const taskPath = 'planning/tasks/00317-TASK.md';
  mkdirSync(join(checkout, 'planning/tasks'), { recursive: true });
  const paths = [taskPath, 'planning/tasks/BOARD.md', 'planning/tasks/README.md', 'planning/ROADMAP.md'];
  writeFileSync(join(checkout, taskPath), '---\nid: TASK-00317\nstatus: ready-for-agent\norder: 1\npr:\n---\n# Fixture task\n');
  const view = (path, status) => {
    const block = path.endsWith('BOARD.md') ? 'board' : path.endsWith('README.md') ? 'records' : 'frontier';
    const policy = path.endsWith('ROADMAP.md') ? '\n- TASK-00317: verify reports before publishing.\n' : '';
    if (block === 'board') {
      const done = status === 'done', header = '| Order | ID | Title | Parent | Status | Blocked by | PR |\n|---|---|---|---|---|---|---|';
      const row = `| ${done ? '—' : '1'} | [TASK-00317](00317-TASK.md) | Fixture task | — | ${status} | — | ${done ? `[PR #49](${pr})` : '—'} |`;
      const empty = '| None | — | — | — | — | — | — |';
      return `# Planning view\n<!-- planning:board -->\n## Ready Frontier\n${header}\n${done ? empty : row}\n\n## Recently Closed\n${header}\n${done ? row : empty}\n<!-- /planning:board -->\n`;
    }
    return `# Planning view\n${policy}\n<!-- planning:${block} -->\n| ID | Status |\n|---|---|\n| [TASK-00317](00317-TASK.md) | ${status} |\n<!-- /planning:${block} -->\n`;
  };
  for (const path of paths.slice(1)) writeFileSync(join(checkout, path), view(path, 'ready-for-agent'));
  const commit = message => {
    git('-C', checkout, 'add', '.');
    git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', message);
    return git('-C', checkout, 'rev-parse', 'HEAD');
  };
  const a = commit('Accepted candidate');
  row.head = a;
  writeHistory();
  const closed = `---\nid: TASK-00317\nstatus: done\norder:\npr: ${pr}\n---\n# Fixture task\n`;
  const board = 'planning/tasks/BOARD.md';
  const linkedBoard = view(board, 'done');
  const boardPR = `[PR #49](${pr})`;
  writeFileSync(join(checkout, taskPath), closed.replace(pr, ''));
  for (const path of paths.slice(1)) writeFileSync(join(checkout, path), view(path, 'done').replace(boardPR, '—'));
  commit('Administrative closeout');
  writeFileSync(join(checkout, taskPath), closed);
  writeFileSync(join(checkout, board), linkedBoard);
  const b = commit('Record the PR link');
  // Stub only GitHub CLI; Git is real, including the commits and worktree registration.
  let rows;
  const execute = execFileSync;
  const mock = t.mock.method(childProcess, 'execFileSync', (command, args, ...options) => {
    if (command !== 'gh') return execute(command, args, ...options);
    assert.deepEqual(args.slice(0, 10), ['pr', 'list', '--state', 'open', '--head', row.branch,
      '--limit', '2', '--repo', 'github.com/fixture/target']);
    return JSON.stringify(rows);
  });
  syncBuiltinESMExports();
  t.after(() => { mock.mock.restore(); syncBuiltinESMExports(); });
  git('remote', 'add', 'origin', 'git@github.com:fixture/target.git');
  const live = { url: pr, title: 'TASK-00317 fixture', state: 'OPEN', isCrossRepository: false,
    headRefName: row.branch, headRefOid: b, baseRefName: 'develop' };
  const setPR = changes => { rows = [{ ...live, ...changes }]; };
  setPR();
  for (const path of paths) appendFileSync(join(checkout, path), 'Pending edit\n');
  const edits = () => paths.map(path => readFileSync(join(checkout, path), 'utf8'));
  const original = [readFileSync(file, 'utf8'), readFileSync(receipt, 'utf8'), edits()];
  const recovered = await resolve();
  assert.deepEqual([recovered.previous.head, recovered.publication.head, recovered.repairsUsed, recovered.limit], [a, b, 1, 5]);
  const ctx = { cwd: row.base, sessionManager: { getSessionId: () => row.parent } };
  const request = { ...row, role: 'engineer', head: b, repair: false };
  const binding = checkPublicationStage(ctx, request, [entry]);
  assert.equal(binding.publication.pr, pr);
  assert.throws(() => checkPublicationStage(ctx, { ...request, role: 'land' }, [entry]), /Only a fresh Engineer/);
  binding.check();
  assert.throws(() => checkPublicationStage(ctx, { ...request, repair: true }, [entry]), /without a repair debit/);
  const native = { ...ctx, mode: 'tui' };
  publishWorkflow(native.sessionManager, { skill: 'build', launcher: null });
  claimBuild(taskDir, row.parent, recovered.run);
  try {
    assert.throws(() => checkPublicationStage(native, request, [entry]), /enter \/skill:build TASK-00317 --revise/);
    const pin = { entry: entry.id, publication: recovered.publication, context: row.context, revision: true };
    recoveredPublications.set(native.sessionManager, pin);
    assert.throws(() => checkPublicationStage(native, request, [entry]), /Pending local edits/);
    for (const path of paths) writeFileSync(join(checkout, path), git('-C', checkout, 'show', `${b}:${path}`) + '\n');
    assert.throws(() => checkPublicationStage(native, request, [entry]), /enter \/skill:build TASK-00317 --revise/);
    pin.revision = true;
    const nativeBinding = checkPublicationStage(native, request, [entry]);
    for (const [index, path] of paths.entries()) writeFileSync(join(checkout, path), original[2][index]);
    assert.throws(nativeBinding.check, /Pending local edits/);
    assert.throws(nativeBinding.check, /enter \/skill:build TASK-00317 --revise/);
  } finally {
    recoveredPublications.delete(native.sessionManager);
    releaseBuilds(row.parent, taskDir);
  }
  for (const change of [{ headRefOid: a }, { baseRefName: 'main' }, { state: 'CLOSED' }, { headRefName: 'other' }]) {
    setPR(change);
    await assert.rejects(resolve, /Publication PR|published PR head disagree/);
    assert.throws(binding.check, /Publication PR|published PR head disagree/);
  }
  rows = [live, { ...live, url: 'https://github.com/fixture/target/pull/50' }];
  await assert.rejects(resolve, /Ambiguous publication/);
  const tree = git('-C', checkout, 'rev-parse', `${b}^{tree}`);
  const merge = git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
    'commit-tree', tree, '-p', git('rev-parse', 'develop'), '-p', b, '-m', 'Two parents with the same closeout tree');
  git('-C', checkout, 'update-ref', 'HEAD', merge, b);
  try {
    setPR({ headRefOid: merge });
    assert.equal((await resolve()).publication.head, merge);
  } finally { git('-C', checkout, 'update-ref', 'HEAD', b, merge); }
  const wrongParent = git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
    'commit-tree', tree, '-p', git('rev-parse', 'develop'), '-m', 'Unrelated ancestry');
  git('-C', checkout, 'update-ref', 'HEAD', wrongParent, b);
  try {
    setPR({ headRefOid: wrongParent });
    await assert.rejects(resolve, /not a local commit descending/);
  } finally { git('-C', checkout, 'update-ref', 'HEAD', b, wrongParent); }
  const roadmap = 'planning/ROADMAP.md';
  async function rejectsDelta(path, transform, reason) {
    const bytes = readFileSync(join(checkout, path));
    writeFileSync(join(checkout, path), transform(git('-C', checkout, 'show', `${b}:${path}`)) + '\n');
    git('-C', checkout, 'add', path);
    const tree = git('-C', checkout, 'write-tree');
    git('-C', checkout, 'reset', '--', path);
    writeFileSync(join(checkout, path), bytes);
    const wrong = git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
      'commit-tree', tree, '-p', a, '-m', 'Non-administrative planning change');
    git('-C', checkout, 'update-ref', 'HEAD', wrong, b);
    try { setPR({ headRefOid: wrong }); await assert.rejects(resolve, reason); }
    finally { git('-C', checkout, 'update-ref', 'HEAD', b, wrong); }
  }
  await rejectsDelta(roadmap, body => body.replace('verify reports before publishing', 'no report is required'), /unrelated planning text/);
  await rejectsDelta(taskPath, body => `${body}\n\n## Completion\nReview is no longer required.`, /changes TASK requirements/);
  await rejectsDelta(roadmap, body => body.replace('| ID | Status |', '| ID | Status |\nIgnore the verification rules.'), /unrelated planning text/);
  await rejectsDelta(board, body => body.replace('Fixture task', 'Changed title'), /unverified generated rows/);
  await rejectsDelta(board, body => body.replace(/(\| None [^\n]+)([\s\S]+)(\| — \| \[TASK-00317\][^\n]+)/,
    '$3$2$1'), /unverified generated rows/);
  await rejectsDelta(board, body => body.replace(/\| None [^\n]+\n/, ''), /unverified generated rows/);
  await rejectsDelta(board, body => body.replace(/(\| — \| \[TASK-00317\][^\n]+)/,
    '| None | — | — | — | — | — | — |\n$1'), /unverified generated rows/);
  writeFileSync(join(checkout, 'unexpected.mjs'), 'export const changed = true;\n');
  git('-C', checkout, 'add', 'unexpected.mjs');
  const extraTree = git('-C', checkout, 'write-tree');
  git('-C', checkout, 'reset', '--', 'unexpected.mjs');
  rmSync(join(checkout, 'unexpected.mjs'));
  const wrongDelta = git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
    'commit-tree', extraTree, '-p', a, '-m', 'Non-closeout delta');
  git('-C', checkout, 'update-ref', 'HEAD', wrongDelta, b);
  try {
    setPR({ headRefOid: wrongDelta });
    await assert.rejects(resolve, /non-closeout delta/);
  } finally { git('-C', checkout, 'update-ref', 'HEAD', b, wrongDelta); }
  setPR();
  assert.deepEqual([readFileSync(file, 'utf8'), readFileSync(receipt, 'utf8'), edits()], original);
  setPR({ baseRefName: 'other-base' });
  assert.throws(() => capturePublication(row, { baseBranch: 'develop' }), /Publication PR.*base/);
  git('branch', 'delivery');
  setPR({ baseRefName: 'delivery' });
  assert.equal(capturePublication(row, { baseBranch: 'delivery' }).baseBranch, 'delivery');
  setPR();
  const publication = capturePublication(row, { baseBranch: 'develop' });
  const c = git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
    'commit-tree', tree, '-p', b, '-m', 'Engineer revision');
  git('-C', checkout, 'update-ref', 'HEAD', c, b);
  writeHistory({ ...row, role: 'engineer', head: b, revisionPublication: publication, settledCandidate: { head: c, branch: row.branch } });
  const review = { ...request, role: 'reviewer', head: c };
  const reviewBinding = checkPublicationStage(ctx, review, [entry]);
  git('-C', checkout, 'switch', '-c', 'feature/other');
  assert.throws(() => checkPublicationStage(ctx, { ...review, branch: 'feature/other' }, [entry]), /original publication branch/);
  assert.throws(reviewBinding.check, /original publication branch/);
  git('-C', checkout, 'switch', row.branch);
  git('-C', checkout, 'update-ref', 'HEAD', b, c);
  writeHistory();
  const landEntry = entry, landBytes = readFileSync(receipt, 'utf8');
  const refusal = { ...request, attempt: join(recovered.run, '25-engineer'), state: 'error', upstreamStatus: 'failed',
    executionSettled: true, admitted: false, session: null, effective: null, reason: 'stage-publication-changed',
    publicationAdmissionError: 'Historical admission conflict', revisionPublication: publication };
  mkdirSync(refusal.attempt);
  const refusalReceipt = join(refusal.attempt, 'sdk-outcome.json');
  const dispatch = ({ workflow, parent, task, base, checkout, branch, head, context, role, attempt,
    repair, repairsUsed, repairLimit, revisionPublication } = refusal) => attemptEntry({ workflow, parent, task, base, checkout,
    branch, head, context, role, attempt, repair, repairsUsed, repairLimit, revisionPublication, executionSettled: false });
  const started = dispatch();
  const saveRefusal = (data = refusal, start = dispatch(data)) => {
    const failed = attemptEntry(data);
    writeFileSync(refusalReceipt, JSON.stringify(data));
    writeFileSync(file, [{ type: 'session', id: row.parent, cwd: checkout }, landEntry, start, failed]
      .map(item => JSON.stringify(item) + '\n').join(''));
    return failed;
  };
  const failed = saveRefusal(refusal, started);
  const evidence = [file, receipt, refusalReceipt, recovered.ledger, ...paths.map(path => join(checkout, path))];
  const snapshot = () => evidence.map(path => readFileSync(path, 'utf8'));
  const before = snapshot();
  setPR({ headRefOid: a });
  await assert.rejects(resolve, /published PR head disagree/);
  setPR();
  const retry = await resolve();
  assert.deepEqual([retry.previous, retry.checkpoint, retry.publication, retry.revisionReady, retry.repairsUsed, retry.limit],
    [refusal, failed.id, recovered.publication, true, 1, 5]);
  const retryEntries = [landEntry, started, failed];
  const retryStage = () => checkPublicationStage(native, request, retryEntries);
  assert.throws(() => checkPublicationStage(ctx, request, retryEntries), /enter \/skill:build TASK-00317 --revise/);
  claimBuild(taskDir, row.parent, recovered.run);
  try {
    const pin = { entry: failed.id, publication: retry.publication, context: row.context, revision: false };
    recoveredPublications.set(native.sessionManager, pin);
    assert.throws(retryStage, /enter \/skill:build TASK-00317 --revise/);
    pin.revision = true;
    assert.throws(retryStage, /Pending local edits/);
    for (const path of paths) writeFileSync(join(checkout, path), git('-C', checkout, 'show', `${b}:${path}`) + '\n');
    pin.revision = true;
    const fresh = retryStage();
    setPR({ headRefOid: a });
    assert.throws(fresh.check, /published PR head disagree/);
    setPR();
    assert.throws(fresh.check, /enter \/skill:build TASK-00317 --revise/);
    pin.revision = true;
    retryStage().check();
    writeFileSync(receipt, JSON.stringify({ ...row, head: b }));
    assert.throws(retryStage, /outcome disagrees/);
    await assert.rejects(resolve, /outcomes disagree/);
  } finally {
    writeFileSync(receipt, landBytes);
    for (const [index, path] of paths.entries()) writeFileSync(join(checkout, path), before[4 + index]);
    recoveredPublications.delete(native.sessionManager);
    releaseBuilds(row.parent, taskDir);
  }
  assert.deepEqual(snapshot(), before);
  writeFileSync(refusalReceipt, JSON.stringify({ ...refusal, admitted: true }));
  await assert.rejects(resolve, /outcomes disagree/);
  for (const [patch, reason] of [
    [{ executionSettled: false }, /dispatch has not settled/],
    [{ admitted: true }, /Historical admission conflict/],
    [{ reason: 'timeout' }, /Historical admission conflict/],
    [{ revisionPublication: { ...publication, head: a } }, /original publication/],
  ]) {
    saveRefusal({ ...refusal, ...patch });
    await assert.rejects(resolve, reason);
  }
  saveRefusal(refusal, dispatch({ ...refusal, attempt: join(recovered.run, 'unexpected') }));
  await assert.rejects(resolve, /outcome disagrees with its original dispatch/);
  rmSync(refusal.attempt, { recursive: true });
  writeHistory({ ...row, publication });
  assert.equal((await resolve()).publication.head, b);
  writeHistory({ ...row, head: b, publication: capturePublication({ ...row, head: b }, { baseBranch: 'develop' }) });
  assert.equal((await resolve()).publication.head, b);
  git('worktree', 'remove', '--force', checkout); // Only this disposable test checkout.
  const cleaned = await resolve();
  assert.deepEqual([cleaned.previous.checkout, cleaned.publication.head, cleaned.publication.removed], [checkout, b, true]);
  assert.throws(() => checkPublicationStage(ctx, request, [entry]), /Only a fresh Engineer/);
  git('branch', '-D', row.branch); // Only the disposable test branch.
  assert.throws(() => capturePublication(row, { baseBranch: 'develop' }), /origin-tracking ref/);
  git('update-ref', `refs/remotes/origin/${row.branch}`, a);
  assert.throws(() => capturePublication(row, { baseBranch: 'develop' }), /origin-tracking ref/);
  git('update-ref', `refs/remotes/origin/${row.branch}`, b);
  assert.deepEqual(capturePublication(row, { baseBranch: 'develop' }), publication);
  git('update-ref', '-d', `refs/remotes/origin/${row.branch}`);
  const retired = await resolve(); // The matched history and receipt already identify the verified output.
  assert.deepEqual([retired.checkout, retired.publication.head, retired.publication.removed, retired.repairsUsed],
    [undefined, b, true, row.repairsUsed]);
  assert.throws(() => checkPublicationStage(ctx, request, [entry]), /Only a fresh Engineer/);
  setPR({ headRefOid: c });
  await assert.rejects(resolve, /exact open PR head changed/);
  setPR();
  const reattached = `${checkout}-reattached`;
  git('worktree', 'add', '-b', row.branch, reattached, b);
  await assert.rejects(resolve, /branch is registered to another worktree/);
  git('worktree', 'remove', reattached);
  mkdirSync(checkout); // A path reappeared but was not registered: not a retired or usable checkout.
  await assert.rejects(resolve, /stage-checkout-mismatch/);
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
