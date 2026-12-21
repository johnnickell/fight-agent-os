import test from 'node:test';
import assert from 'node:assert/strict';
import childProcess, { execFileSync } from 'node:child_process';
import { syncBuiltinESMExports } from 'node:module';
import { createHash, randomUUID } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { prepareStage, runStage } from '../src/build/stages.mjs';
import { bindStageSession, closeWorkflow, stageDefinitions, stageIdentity, isSdkSession,
  publishWorkflow, sessionWorkflow, stageBinding, rememberSdkSession } from '../src/build/authority.mjs';
import { repairAllowance, stageHistory } from '../src/build/history.mjs';
import { releaseBuilds, resolveBuild } from '../src/build/repair-owner.mjs';
import { taskEvidenceDir } from '../src/build/target.mjs';
import { WorkflowAccess } from '../src/workflow/access.mjs';
import { adapter } from './helpers/workflow-adapter.mjs';

// Controlled owning Harness contracts, not real independent stage acceptance.
function fixture(t, role = 'engineer', linked = false, nativeStart = false) {
  const parentId = nativeStart ? randomUUID() : 'actual-parent';
  const root = realpathSync(mkdtempSync(join(tmpdir(), 'fight-stages-')));
  t.after(() => {
    releaseBuilds(parentId, join(root, '.runs/build/TASK-00561'));
    rmSync(root, { recursive: true, force: true });
  });
  const git = (...args) => execFileSync('git', ['-C', root, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
  git('init', '--initial-branch=topic/consumer');
  writeFileSync(join(root, '.gitignore'), '/.runs/\n/isolated/\n');
  mkdirSync(join(root, 'work-items')); writeFileSync(join(root, 'CLAUDE.md'), 'Controlled governing instructions');
  writeFileSync(join(root, 'work-items/task.md'), '# TASK-00561\nState: approved-to-code (fixture only).\n');
  git('add', '.'); git('-c', 'user.name=Harness fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Controlled fixture');
  const checkout = linked ? join(root, 'isolated') : root;
  const branch = linked ? 'feature/isolated' : 'topic/consumer';
  if (linked) git('worktree', 'add', '-b', branch, checkout);
  const run = join(root, '.runs/build/TASK-00561', nativeStart ? `${parentId}-build` : 'run');
  const attempt = join(run, role);
  mkdirSync(attempt, { recursive: true }); writeFileSync(join(attempt, 'request.md'), 'Fresh bounded request, no inherited dialogue.');
  const entries = [], parent = { getSessionId: () => parentId, getEntries: () => entries };
  const ctx = { cwd: checkout, sessionManager: parent,
    getSystemPrompt: () => '<project_context>\nControlled governing instructions\n</project_context>',
    modelRegistry: { find: (provider, id) => ({ provider, id, reasoning: true }) } };
  const model = { provider: 'qualified', id: 'exact-model', reasoning: true };
  const context = join(run, 'context.md'); writeFileSync(context, 'Resolved fixture context for TASK-00561.');
  const request = { task: 'TASK-00561', role, checkout, base: root, branch, context,
    record: join(checkout, 'work-items/task.md'), attempt, head: git('rev-parse', 'HEAD'),
    ...(role === 'reviewer' && { reviewBase: git('rev-parse', 'HEAD') }),
    provider: model.provider, model: model.id, thinking: 'high', timeout: 10, repair: false, repairsUsed: 0, repairLimit: 5 };
  preparedLedger(request);
  const registry = { capabilities: { beforeSessionStart: true, boundRootSession: true }, hasRunning: () => false, backgroundCapacity: () => 4,
    spawn() { throw new Error('possibly-started'); }, getRecord() {} };
  const options = { registry };
  publishWorkflow(parent, new WorkflowAccess('build', { taskId: request.task, checkout }));
  const child = (attemptPath = attempt) => {
    const sessionDir = join(attemptPath, 'sessions'); mkdirSync(sessionDir, { recursive: true });
    const id = randomUUID();
    return { messages: [], model, thinkingLevel: 'high', systemPrompt: 'Controlled governing instructions',
      isStreaming: false, subscribe() { return () => {}; }, extensionRunner: { hasHandlers: () => true },
      resourceLoader: { getExtensions: () => ({ errors: [], extensions: [] }) },
      sessionManager: { getSessionId: () => id, getCwd: () => checkout, getSessionDir: () => sessionDir,
        getSessionFile: () => join(sessionDir, id + '.jsonl'), getEntries: () => [] } };
  };
  const assignment = { parent: parentId, task: request.task, role, skill: stageDefinitions[role].skill,
    effects: stageDefinitions[role].effects, checkout, attempt, provider: model.provider, model: model.id,
    thinking: 'high', requiredExtensions: [], instructions: ['Controlled governing instructions'], sessionDir: join(attempt, 'sessions') };
  return { root, ctx, request, options, child, assignment, registry, entries };
}

function preparedLedger({ context, checkout, branch, head, repairsUsed, repairLimit }) {
  writeFileSync(join(dirname(context), 'ledger.md'), `- Prepared start: ${JSON.stringify({ checkout, branch, head, repairsUsed, repairLimit })}\n`);
}

test('local verification decisions are bound to the exact run subject and both Review passes', t => {
  const f = fixture(t, 'reviewer');
  const { task, head, branch, context } = f.request;
  const ledger = join(dirname(context), 'ledger.md'), intake = readFileSync(ledger, 'utf8');
  const decision = { task, branch, head, decision: 'Skip PHP, Frontend and HTTPS browser smoke for this change.',
    passes: ['php', 'frontend', 'browser_smoke'], untested: 'Backend, client and browser journeys.' };
  const row = value => `- Local verification decision: ${JSON.stringify(value)}\n`;
  const ready = () => prepareStage(f.ctx, f.request, f.options);
  const original = ready().pair.subject;
  writeFileSync(ledger, intake + row({ ...decision, task: 'TASK-99999' }) + row({ ...decision, head: '0'.repeat(40) }));
  assert.deepEqual(ready().pair.subject, original);
  writeFileSync(ledger, intake + row(decision));
  const excluded = ready();
  assert.deepEqual(excluded.verification, decision);
  assert.deepEqual(excluded.prompt.match(/--exclude=\w+/g), decision.passes.map(pass => `--exclude=${pass}`));
  assert.ok(excluded.prompt.includes(decision.untested), 'Review assignment must carry the operator-recorded untested behavior');
  assert.notDeepEqual(excluded.pair.subject, original);
  const restored = { ...decision, decision: 'Restore normal verification.', passes: [], untested: '' };
  writeFileSync(ledger, intake + row(decision) + row(restored));
  const normal = ready();
  assert.deepEqual(normal.verification, restored);
  assert.doesNotMatch(normal.prompt, /--exclude=/);
  assert.notEqual(normal.pair.subject.inputs, excluded.pair.subject.inputs);
  for (const invalid of [row({ ...decision, passes: ['unknown'] }), row({ ...decision, head: [head] }), '- Local verification decision: \n']) {
    writeFileSync(ledger, intake + invalid);
    assert.throws(ready, /stage-local-verification-decision-invalid/);
  }
});

test('Review prompt and input fingerprint use the same admitted documents', t => {
  const { ctx, request, options } = fixture(t, 'reviewer');
  const { context, record } = request;
  const original = prepareStage(ctx, request, options);
  const getSystemPrompt = () => {
    writeFileSync(context, 'Replacement project context');
    writeFileSync(record, `# ${request.task}\nReplacement requirements\n`);
    return ctx.getSystemPrompt();
  };
  const prepared = prepareStage({ ...ctx, getSystemPrompt }, request, options);
  assert.equal(prepared.prompt, original.prompt);
  assert.equal(prepared.pair.subject.inputs, original.pair.subject.inputs);
  assert.notEqual(prepareStage(ctx, request, options).pair.subject.inputs, original.pair.subject.inputs);
});

test('Review refuses context drift at worker admission without replacing the report', async t => {
  const { ctx, request, options, registry } = fixture(t, 'reviewer');
  const report = join(request.base, '.runs/reviews', request.task, 'review.md');
  mkdirSync(dirname(report), { recursive: true });
  writeFileSync(report, 'Prior independent report bytes.');
  const records = new Map(), refused = [];
  registry.getRecord = id => records.get(id);
  registry.spawn = (_pi, _ctx, _profile, _prompt, { beforeSessionStart, signal }) => {
    const id = randomUUID(), record = { rootSessionId: ctx.sessionManager.getSessionId(), status: 'running', startedAt: 1,
      abortController: new AbortController() };
    records.set(id, record);
    record.promise = Promise.resolve().then(() => {
      try { beforeSessionStart({}, signal); }
      catch (error) { refused.push(error.message); }
      finally { record.status = 'error'; }
    });
    return id;
  };
  const result = await runStage({ events: { on: () => () => {}, emit() {} } }, ctx, request, {
    ...options, dispatched: () => writeFileSync(request.context, 'Changed context after preflight.'),
  });
  assert.deepEqual(refused, ['stage-review-subject-changed', 'stage-review-subject-changed']);
  assert.equal(result.admitted, false);
  assert.deepEqual(result.reviewPair.passes, {});
  assert.equal(readFileSync(report, 'utf8'), 'Prior independent report bytes.');
});

test('native first dispatch uses the prepared allowance, not another valid starting total', t => {
  const f = fixture(t, 'engineer', true, true);
  const { task, context } = f.request, run = dirname(context);
  const request = { ...f.request, repairLimit: 15 };
  f.entries.push({ type: 'custom', customType: 'fight-build-intake-v1', data: { task, run } });
  preparedLedger(request);
  assert.equal(prepareStage(f.ctx, request, f.options).role, 'engineer');
  for (const entries of [[], f.entries]) {
    const sessionManager = { getSessionId: () => randomUUID(), getEntries: () => entries };
    assert.throws(() => prepareStage({ ...f.ctx, sessionManager }, request, f.options), /original native Build run/);
  }
  assert.throws(() => prepareStage(f.ctx, { ...request, repairLimit: 16 }, f.options), /prepared repair accounting differs/);
  assert.throws(() => prepareStage(f.ctx, { ...request, repairsUsed: 1, repair: true }, f.options), /accounting-invalid/);
  for (const repairLimit of [0, 1.5, Number.MAX_SAFE_INTEGER + 1]) {
    preparedLedger({ ...request, repairLimit });
    assert.throws(() => prepareStage(f.ctx, request, f.options), /prepared start facts.*invalid/);
  }
  writeFileSync(join(run, 'ledger.md'), 'Original Build scope, but missing preparation facts.');
  assert.throws(() => prepareStage(f.ctx, request, f.options), /prepared start facts.*missing/);
});

test('before a draft, a QA backup refusal holds QA but not independent same-head Work or Review', async t => {
  const f = fixture(t, 'engineer', true), { request, ctx, entries, options } = f;
  const entry = data => ({ type: 'custom', customType: 'fight-build-sdk-attempt-v1', data });
  const fresh = (role, name) => {
    const attempt = join(dirname(request.attempt), name);
    mkdirSync(attempt);
    writeFileSync(join(attempt, 'request.md'), 'Verify the same head under the original request limits.');
    return { ...request, role, attempt };
  };
  const qa = fresh('qa', 'blocked-qa'), backup = join(qa.attempt, 'prior-report.md');
  writeFileSync(backup, 'Keep the occupied QA backup');
  const refused = await runStage({}, ctx, qa, options);
  entries.push(entry(refused));
  const receipt = join(qa.attempt, 'sdk-outcome.json'), bytes = readFileSync(receipt);
  const retry = fresh('qa', 'retry-qa'), review = { ...fresh('reviewer', 'fresh-review'), reviewBase: request.head };
  assert.equal(prepareStage(ctx, request, options).refusal, undefined);
  assert.equal(prepareStage(ctx, review, options).refusal, undefined);
  await assert.rejects(runStage({}, ctx, retry, options), /backup.*occupied/);
  assert.throws(() => prepareStage(ctx, { ...request, repair: true, repairsUsed: 1 }, options), /fresh qa attempt/);
  writeFileSync(receipt, JSON.stringify({ ...refused, state: 'uncertain' }));
  assert.throws(() => prepareStage(ctx, request, options), /Reconcile the qa SDK attempt/);
  writeFileSync(receipt, bytes);
  const dispatch = { ...request, workflow: 'build', parent: refused.parent, executionSettled: false,
    route: 'upstream-sdk-stage', requestDigest: 'd'.repeat(64) };
  entries.push(entry(dispatch), entry({ ...dispatch, executionSettled: true, admitted: true, state: 'completed', upstreamStatus: 'completed',
    acceptance: false, session: randomUUID(), effective: { provider: request.provider, model: request.model, thinking: request.thinking },
    settledCandidate: { head: request.head, branch: request.branch } }));
  assert.equal(prepareStage(ctx, retry, options).refusal, refused);
  await assert.rejects(runStage({}, ctx, retry, options), /backup.*occupied/);
  assert.deepEqual(readFileSync(receipt), bytes);
  rmSync(backup);
  const qaDispatch = { ...dispatch, role: 'qa', attempt: retry.attempt };
  const settled = { ...qaDispatch, executionSettled: true, admitted: true, state: 'completed', upstreamStatus: 'completed',
    acceptance: false, session: randomUUID(), effective: { provider: request.provider, model: request.model, thinking: request.thinking } };
  entries.push(entry(qaDispatch), entry(settled));
  const settlementReceipt = join(retry.attempt, 'sdk-outcome.json');
  assert.throws(() => prepareStage(ctx, review, options), /Reconcile the qa SDK attempt/);
  writeFileSync(settlementReceipt, JSON.stringify(settled));
  assert.equal(prepareStage(ctx, review, options).refusal, undefined);
});

test('QA extension refusal does not block same-head work, including an older verified backup', async t => {
  const f = fixture(t, 'engineer', true), { request, ctx, entries, options, registry } = f;
  const append = data => entries.push({ type: 'custom', customType: 'fight-build-sdk-attempt-v1', data });
  const fresh = name => {
    const attempt = join(dirname(request.attempt), name);
    mkdirSync(attempt); writeFileSync(join(attempt, 'request.md'), 'Assess the same candidate.');
    return { ...request, role: 'qa', attempt };
  };
  const qa = fresh('blocked-qa'), occupied = join(qa.attempt, 'prior-report.md');
  const report = join(request.base, '.runs/qa', request.task, 'qa.md');
  mkdirSync(dirname(report), { recursive: true });
  const bytes = 'Original canonical QA bytes.';
  writeFileSync(report, bytes);
  writeFileSync(occupied, 'Unrelated retained evidence.');
  append(await runStage({}, ctx, qa, options));
  rmSync(occupied);
  const retry = fresh('qa-extension-refusal');
  let record;
  registry.getRecord = () => record;
  registry.spawn = (_pi, _ctx, _profile, _prompt, { beforeSessionStart, signal }) => {
    record = { id: 'refused-by-extensions', rootSessionId: 'actual-parent', status: 'running', startedAt: 1,
      abortController: new AbortController() };
    record.promise = Promise.resolve().then(() => {
      const child = f.child(retry.attempt);
      child.resourceLoader.getExtensions = () => ({ errors: [new Error('controlled loader error')], extensions: [] });
      assert.throws(() => beforeSessionStart(child, signal), /stage-fight-extensions-unavailable/);
      record.status = 'error';
    });
    return record.id;
  };
  const stopped = await runStage({ events: { on: () => () => {}, emit() {} } }, ctx, retry,
    { ...options, dispatched: identity => append({ ...identity, executionSettled: false }) });
  append(stopped);
  assert.deepEqual([stopped.reason, stopped.executionSettled, stopped.admitted, stopped.session, stopped.repairsUsed],
    ['stage-fight-extensions-unavailable', true, false, null, 0]);
  const next = fresh('qa-after-extension'), backup = join(retry.attempt, 'prior-report.md');
  assert.equal(prepareStage(ctx, request, options).refusal, undefined);
  assert.equal(existsSync(backup), false);
  assert.equal(prepareStage(ctx, next, options).refusal, stopped);
  const legacy = { ...stopped, priorReport: { path: backup, canonical: report,
    digest: createHash('sha256').update(bytes).digest('hex') } };
  writeFileSync(backup, bytes);
  writeFileSync(join(retry.attempt, 'sdk-outcome.json'), JSON.stringify(legacy));
  entries.at(-1).data = legacy;
  assert.equal(prepareStage(ctx, next, options).refusal, legacy);
  assert.equal(prepareStage(ctx, request, options).refusal, undefined);
  for (const path of [backup, report]) {
    writeFileSync(path, 'Conflicting bytes.');
    assert.throws(() => prepareStage(ctx, request, options), /Reconcile the qa SDK attempt/);
    writeFileSync(path, bytes);
  }
  assert.equal(readFileSync(report, 'utf8'), bytes);

  // Invalid successors alone are synthetic; the positive SDK replay uses untouched historical emission.
  const requestDigest = createHash('sha256').update(readFileSync(join(next.attempt, 'request.md'))).digest('hex');
  const dispatch = { ...entries.at(-2).data, attempt: next.attempt, requestDigest };
  const replacement = 'Replacement QA bytes.', session = randomUUID();
  const digest = createHash('sha256').update(replacement).digest('hex');
  const successor = { ...dispatch, id: 'successor', executionSettled: true, admitted: true, state: 'completed',
    upstreamStatus: 'completed', acceptance: false, session,
    effective: { provider: dispatch.provider, model: dispatch.model, thinking: dispatch.thinking },
    reportObservation: { path: report, candidate: request.head, ownerSession: session, digest, changed: true } };
  const candidate = fresh('subsequent-work');
  candidate.role = 'engineer';
  writeFileSync(report, replacement);
  for (const [start, outcome] of [
    [null, successor],
    [dispatch, { ...successor, admitted: false, session: null, effective: null }],
    [dispatch, { ...successor, reportObservation: { ...successor.reportObservation, ownerSession: randomUUID() } }],
    [{ ...dispatch, parent: 'foreign-parent' }, { ...successor, parent: 'foreign-parent' }],
  ]) {
    if (start) append(start);
    append(outcome);
    writeFileSync(join(next.attempt, 'sdk-outcome.json'), JSON.stringify(outcome));
    assert.throws(() => prepareStage(ctx, candidate, options), /Reconcile the qa SDK attempt/);
    entries.splice(start ? -2 : -1);
  }
});

test('a pre-bind dirty checkout refusal preserves QA’s hold and allows fresh same-head work after restoration', async t => {
  const { request, ctx, entries, options, registry } = fixture(t, 'engineer', true);
  const append = data => entries.push({ type: 'custom', customType: 'fight-build-sdk-attempt-v1', data });
  const fresh = (role, name) => {
    const attempt = join(dirname(request.attempt), name);
    mkdirSync(attempt);
    writeFileSync(join(attempt, 'request.md'), 'Check the exact subject without changing source or publication.');
    return { ...request, role, attempt };
  };
  const qa = fresh('qa', 'blocked-qa'), backup = join(qa.attempt, 'prior-report.md');
  writeFileSync(backup, 'Existing QA backup');
  const refusedQA = await runStage({}, ctx, qa, options);
  append(refusedQA);
  const qaReceipt = readFileSync(join(qa.attempt, 'sdk-outcome.json'));
  const dirty = join(request.checkout, 'transient-edit');
  let sdkRecord;
  registry.getRecord = () => sdkRecord;
  registry.spawn = (_pi, _ctx, _profile, _prompt, { beforeSessionStart, signal }) => {
    sdkRecord = { id: 'refused-before-binding', rootSessionId: refusedQA.parent, status: 'running',
      startedAt: 1, abortController: new AbortController() };
    sdkRecord.promise = Promise.resolve().then(() => {
      writeFileSync(dirty, 'Appeared after preflight');
      try { beforeSessionStart({}, signal); }
      catch (error) { sdkRecord.status = 'error'; sdkRecord.error = error.message; }
      finally { rmSync(dirty); }
    });
    return sdkRecord.id;
  };
  const shape = { ...options, dispatched: identity => append({ ...identity, executionSettled: false }) };
  const stopped = await runStage({ events: { on: () => () => {}, emit() {} } }, ctx, request, shape);
  append(stopped);
  assert.deepEqual([stopped.reason, stopped.state, stopped.upstreamStatus, stopped.executionSettled, stopped.admitted,
    stopped.session, stopped.effective, stopped.head, stopped.repairsUsed],
  ['stage-hosted-prerequisite-needs-clean-checkout', 'error', 'error', true, false, null, null, request.head, 0]);
  const work = fresh('engineer', 'fresh-work'), retryQA = fresh('qa', 'qa-retry');
  const review = { ...fresh('reviewer', 'fresh-review'), reviewBase: request.head };
  assert.equal(prepareStage(ctx, work, options).sameHeadPrerequisite, true);
  assert.equal(prepareStage(ctx, review, options).refusal, undefined);
  await assert.rejects(runStage({}, ctx, retryQA, options), /backup.*occupied/);
  writeFileSync(dirty, 'Do not proceed while subject is dirty');
  try {
    for (const stage of [work, review, retryQA]) assert.throws(() => prepareStage(ctx, stage, options), /needs-clean-checkout/);
  } finally { rmSync(dirty); }
  assert.throws(() => prepareStage(ctx, { ...work, head: 'f'.repeat(40) }, options), /original Build candidate/);
  const saved = join(request.attempt, 'sdk-outcome.json'), bytes = readFileSync(saved);
  for (const patch of [{ executionSettled: false }, { upstreamStatus: 'aborted' }, { session: randomUUID() },
    { reason: 'stage-candidate-changed' }, { reportObservation: { changed: true } }, { requestDigest: '0'.repeat(64) }]) {
    const altered = { ...stopped, ...patch };
    entries.at(-1).data = altered;
    writeFileSync(saved, JSON.stringify(altered));
    assert.throws(() => prepareStage(ctx, work, options), /Reconcile the engineer SDK attempt/);
  }
  entries.at(-1).data = stopped;
  assert.throws(() => prepareStage(ctx, work, options), /Reconcile the engineer SDK attempt/);
  writeFileSync(saved, bytes);
  rmSync(backup);
  assert.equal(prepareStage(ctx, retryQA, options).refusal, refusedQA);
  assert.deepEqual(readFileSync(join(qa.attempt, 'sdk-outcome.json')), qaReceipt);
  assert.deepEqual(readFileSync(saved), bytes);
});

test('native first dispatch refuses a changed HEAD even when the proposed commit matches live Git', t => {
  const f = fixture(t, 'engineer', true);
  const { task, checkout, branch, head, repairsUsed, repairLimit, context } = f.request;
  const run = dirname(context);
  f.entries.push({ type: 'custom', customType: 'fight-build-intake-v1', data: { task, run } });
  writeFileSync(join(run, 'ledger.md'), `- Prepared start: ${JSON.stringify({ checkout, branch, head, repairsUsed, repairLimit })}\n`);
  execFileSync('git', ['-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
    'commit', '--allow-empty', '-m', 'Changed prepared HEAD']);
  const advanced = execFileSync('git', ['-C', checkout, 'rev-parse', 'HEAD'], { encoding: 'utf8' }).trim();
  assert.throws(() => prepareStage(f.ctx, { ...f.request, head: advanced }, f.options), /prepared target differs/);
});

test('the requested stage does not depend on a workflow selection, but SDK workers cannot dispatch', t => {
  const f = fixture(t), worker = { getSessionId: f.ctx.sessionManager.getSessionId, getEntries: () => [] };
  publishWorkflow(worker, sessionWorkflow(f.ctx.sessionManager)); rememberSdkSession(worker);
  assert.throws(() => prepareStage({ ...f.ctx, sessionManager: worker }, f.request, f.options), /stage-sdk-worker-cannot-dispatch/);
  closeWorkflow(f.ctx.sessionManager);
  for (const repair of [false, true]) {
    assert.throws(() => prepareStage(f.ctx, { ...f.request, repair, repairsUsed: 1 }, f.options), /accounting-invalid/);
  }
  rmSync(join(dirname(f.request.context), 'ledger.md'));
  assert.throws(() => prepareStage(f.ctx, f.request, f.options), /prepared ledger/);
  const { checkout, branch, head, repairsUsed, repairLimit, context } = f.request;
  writeFileSync(join(dirname(context), 'ledger.md'), `- Prepared start: ${JSON.stringify({ checkout, branch, head, repairsUsed, repairLimit })}\n`);
  assert.throws(() => prepareStage(f.ctx, { ...f.request, repairLimit: 7 }, f.options), /prepared repair accounting differs/);
  assert.equal(prepareStage(f.ctx, f.request, f.options).role, 'engineer');
});

test('an interactive Build can dispatch into its selected sibling worktree without another command', t => {
  const f = fixture(t), foreign = fixture(t), checkout = join(f.root, 'isolated');
  execFileSync('git', ['-C', f.root, 'worktree', 'add', '-b', 'feature/isolated', checkout], { stdio: 'ignore' });
  const workflow = new WorkflowAccess('local', { checkout: f.root });
  workflow.input('/skill:build TASK-00561', 'interactive', name => name === 'build');
  publishWorkflow(f.ctx.sessionManager, workflow);

  const request = { ...f.request, checkout, branch: 'feature/isolated', record: join(checkout, 'work-items/task.md') };
  assert.throws(() => prepareStage(f.ctx, { ...request, checkout: foreign.root }, f.options), /stage-checkout-unregistered/);
  preparedLedger(request);
  assert.equal(prepareStage(f.ctx, request, { registry: f.registry }).role, 'engineer');
});

for (const role of Object.keys(stageDefinitions)) {
  test(`${role} admission checks the request, not the displayed selection`, t => {
    const f = fixture(t, role);
    publishWorkflow(f.ctx.sessionManager, new WorkflowAccess('land', { taskId: 'TASK-99999', checkout: '/different' }));
    assert.throws(() => prepareStage(f.ctx, { ...f.request, sync: {} }, f.options),
      ['engineer', 'land'].includes(role) ? /sync-subject-required/ : /stage-workflow-scope-invalid/);
    assert.throws(() => prepareStage(f.ctx, { ...f.request, task: 'TASK-99999' }, f.options), /stage-attempt-outside-build/);
    for (const [patch, reason] of [[{ head: '0'.repeat(40) }, /candidate-changed/], [{ branch: 'other' }, /candidate-changed/],
      [{ base: join(f.root, 'work-items') }, /base-mismatch/], [{ context: f.request.record }, /target-context-mismatch/],
      [{ thinking: 'adaptive' }, /model-unavailable/],
      [{ timeout: 0 }, /timeout-invalid/], [{ role: 'build' }, /assignment-invalid/]])
      assert.throws(() => prepareStage(f.ctx, { ...f.request, ...patch }, f.options), reason);
    const ready = prepareStage(f.ctx, f.request, f.options);
    assert.equal(ready.role, role); assert.equal(ready.definition.skill, stageDefinitions[role].skill);
    assert.ok(ready.prompt.includes('approved-to-code')); assert.ok(!ready.prompt.includes('Parent transcript'));
    assert.equal(existsSync(join(f.request.attempt, 'dispatch.lock')), false);
  });

  test(`${role} binding and identity derive only from the initialized actual session`, t => {
    const f = fixture(t, role), child = f.child(), sibling = f.child(), before = { ...process.env };
    for (const patch of [{ messages: [{ role: 'user' }] }, { thinkingLevel: 'medium' }, { model: { provider: 'other', id: 'exact-model' } },
      { systemPrompt: 'Missing governing instructions' }]) assert.throws(() => bindStageSession({ ...f.child(), ...patch }, f.assignment), /stage-/);
    assert.throws(() => bindStageSession(f.child(), { ...f.assignment, effects: ['all'] }), /assignment-invalid/);
    const binding = bindStageSession(child, f.assignment);
    publishWorkflow(child.sessionManager, new WorkflowAccess('land', { taskId: 'TASK-99999', checkout: '/different' }));
    assert.deepEqual(stageIdentity(child, 'actual-parent'), { task: f.request.task, role, attempt: f.request.attempt });
    assert.equal(stageIdentity(child, 'foreign-parent'), null); assert.equal(stageBinding(sibling.sessionManager), undefined);
    assert.equal(isSdkSession(child.sessionManager), true); assert.equal(sessionWorkflow(f.ctx.sessionManager).skill, 'build');
    assert.throws(() => bindStageSession(child, f.assignment), /not-fresh/);
    closeWorkflow(child.sessionManager); assert.equal(binding.live, false); assert.equal(stageIdentity(child, 'actual-parent'), null);
    assert.deepEqual({ ...process.env }, before);
  });
}

test('unsupported hooks, concurrent work and unavailable models refuse before dispatch', t => {
  const f = fixture(t);
  for (const capabilities of [{}, { beforeSessionStart: true }, { boundRootSession: true }])
    assert.throws(() => prepareStage(f.ctx, f.request, { ...f.options, registry: { ...f.registry, capabilities } }), /capability-unavailable/);
  assert.throws(() => prepareStage(f.ctx, f.request, { ...f.options, registry: { ...f.registry, hasRunning: () => true } }), /already-running/);
  f.ctx.modelRegistry.find = () => undefined; assert.throws(() => prepareStage(f.ctx, f.request, f.options), /model-unavailable/);
});

test('simultaneous role contexts cannot overwrite each other or inherit the native launcher', t => {
  const f = fixture(t), bound = [], environment = { ...process.env };
  for (const [role, definition] of Object.entries(stageDefinitions)) {
    const session = f.child();
    bindStageSession(session, { ...f.assignment, role, skill: definition.skill, effects: definition.effects });
    publishWorkflow(session.sessionManager, new WorkflowAccess(definition.skill, { taskId: f.request.task, checkout: f.root }));
    bound.push([role, session]);
  }
  for (const [role, session] of bound) assert.equal(stageIdentity(session, 'actual-parent').role, role);
  closeWorkflow(bound[0][1].sessionManager);
  for (const [role, session] of bound.slice(1)) assert.equal(stageIdentity(session, 'actual-parent').role, role);
  assert.equal(sessionWorkflow(f.ctx.sessionManager).skill, 'build'); assert.deepEqual({ ...process.env }, environment);
});

test('actual repository/context and task-private session storage remain required without inventing an AGENTS file', t => {
  const f = fixture(t), foreign = fixture(t);
  assert.throws(() => prepareStage(f.ctx, { ...f.request, base: foreign.root }, f.options), /base-mismatch/);
  assert.throws(() => prepareStage(f.ctx, { ...f.request, record: foreign.request.record }, f.options), /target-context-mismatch/);
  f.ctx.getSystemPrompt = () => '';
  assert.throws(() => prepareStage(f.ctx, f.request, f.options), /governing-context-missing/);
  f.ctx.getSystemPrompt = () => 'Native base prompt with no discovered project context';
  assert.deepEqual(prepareStage(f.ctx, { ...f.request, role: 'work' }, f.options).instructions, []);
  const child = f.child(); child.sessionManager.getSessionFile = () => join(f.root, 'foreign.jsonl');
  assert.throws(() => bindStageSession(child, f.assignment), /storage-unqualified/);
  const inherited = f.child(); inherited.sessionManager.getEntries = () => [{ type: 'message' }];
  assert.throws(() => bindStageSession(inherited, f.assignment), /not-fresh/);
});

test('shared repairs and exact role pins survive assessor changes and reload entries without reset', () => {
  const request = { task: 'TASK-00561', role: 'engineer', checkout: '/target', base: '/base', provider: 'p', model: 'm', thinking: 'high',
    repair: false, repairsUsed: 2, repairLimit: 5 };
  const entry = data => ({ type: 'custom', customType: 'fight-build-sdk-attempt-v1', data });
  const entries = [entry({ ...request, executionSettled: true })];
  stageHistory(entries, { ...request, role: 'reviewer' });
  assert.throws(() => stageHistory(entries, { ...request, repairsUsed: 0 }), /accounting-changed/);
  assert.throws(() => stageHistory(entries, { ...request, repairLimit: 10 }), /accounting-changed/);
  assert.throws(() => stageHistory(entries, { ...request, repair: true }), /accounting-changed/);
  stageHistory(entries, { ...request, repair: true, repairsUsed: 3 });
  for (const key of ['provider', 'model', 'thinking']) assert.throws(() => stageHistory(entries, { ...request, [key]: 'changed' }), /pin-changed/);
  entries.push(entry({ ...request, role: 'qa', executionSettled: true }));
  stageHistory(entries, { ...request, repair: true, repairsUsed: 3 });
  assert.throws(() => stageHistory(entries, { ...request, role: 'qa', repair: true, repairsUsed: 3 }), /accounting-invalid/);
  const pending = entry({ ...request, attempt: '/attempt-a', executionSettled: false });
  const other = { ...request, task: 'TASK-00562', checkout: '/other', attempt: '/attempt-b', repairsUsed: 0 };
  stageHistory([pending], other);
  assert.throws(() => stageHistory([pending, entry({ ...other, executionSettled: true })], request), /unreconciled/);
  assert.throws(() => stageHistory([pending], { ...other, checkout: request.checkout }), /unreconciled/);
  assert.throws(() => stageHistory(entries, { ...request, checkout: '/other' }), /target-changed/);
});

test('first Sync stage carries the verified Build counts without a prior Sync record', () => {
  const request = { workflow: 'sync', task: 'TASK-00561', role: 'engineer', checkout: '/target',
    base: '/base', context: '/sync-run/context.md', repair: false, repairsUsed: 4, repairLimit: 5 };
  // Build publication accounting is checked separately from the Sync attempt history.
  for (const [repairsUsed, repairLimit] of [[0, 5], [4, 5], [5, 5], [11, 15]]) {
    stageHistory([], { ...request, repairsUsed, repairLimit }, 'sync-session');
  }
  assert.throws(() => stageHistory([], { ...request, repair: true }, 'sync-session'), /Sync never spends a repair/);
});

test('only a native allowance for the last settled Build attempt extends the shared budget', t => {
  const f = fixture(t), manager = f.ctx.sessionManager;
  const previous = { ...f.request, role: 'reviewer', workflow: 'build', executionSettled: true,
    parent: manager.getSessionId(), repairLimit: 10, repairsUsed: 10 };
  const request = { ...previous, role: 'engineer', repair: true, repairLimit: 15, repairsUsed: 11 };
  const validate = patch => stageHistory(f.entries, { ...request, ...patch }, manager.getSessionId());
  const entry = { type: 'custom', id: 'review-entry', customType: 'fight-build-sdk-attempt-v1', data: previous };
  f.entries.push(entry);
  assert.throws(() => validate(), /accounting-changed/);
  assert.throws(() => validate({ repairLimit: 10 }), /accounting-invalid/);
  assert.throws(() => validate({ repairLimit: Number.MAX_SAFE_INTEGER + 1 }), /accounting-invalid/);
  publishWorkflow(manager, new WorkflowAccess('land', { taskId: 'TASK-99999', checkout: '/different' }));
  assert.throws(() => repairAllowance(f.ctx, f.request.task, 10), /limit/);
  const approval = repairAllowance(f.ctx, f.request.task, 15);
  f.entries.push({ type: 'custom', customType: 'fight-build-repair-allowance-v1', data: approval });
  const qa = { repair: false, role: 'qa', repairsUsed: 10 };
  assert.throws(() => validate({ workflow: 'sync' }), /accounting-invalid/);
  for (const patch of [{ repairLimit: 16 }, { repairsUsed: 1 }, { head: 'other' },
    { context: '/other' }, { ...qa, repairLimit: 10 }, { ...qa, head: 'other' }]) {
    assert.throws(() => validate(patch), /accounting-changed/);
  }
  assert.throws(() => stageHistory(f.entries, request, 'another-host-session'), /accounting-changed/);
  validate(qa);
  validate();
  const later = { ...entry, id: 'eleventh', data: request };
  f.entries.push(later);
  validate({ role: 'reviewer', repair: false });
  assert.throws(() => validate({ role: 'reviewer', repair: false, context: '/other-run' }), /stage-build-run-changed/);
  assert.throws(() => validate({ repairsUsed: 12, repairLimit: 16 }), /accounting-changed/);
  assert.equal(entry.data.repairsUsed, 10);
  later.data = { ...request, executionSettled: false };
  assert.throws(() => repairAllowance(f.ctx, f.request.task, 16), /unreconciled/);
});

test('an approval already recorded against an unbound attempt cannot be used, but Review can retry without a debit', t => {
  const { ctx, request, entries } = fixture(t, 'reviewer');
  const parent = ctx.sessionManager.getSessionId();
  const previous = { ...request, workflow: 'build', parent, repairLimit: 10, repairsUsed: 10, executionSettled: true, admitted: false };
  entries.push({ type: 'custom', id: 'unbound-review', customType: 'fight-build-sdk-attempt-v1', data: previous },
    { type: 'custom', customType: 'fight-build-repair-allowance-v1', data: { task: request.task,
      afterEntry: 'unbound-review', previousLimit: 10, repairsUsed: 10, limit: 15 } });
  const retry = { ...previous, head: '1'.repeat(40) };
  stageHistory(entries, retry, parent);
  for (const patch of [{ repairLimit: 15, head: previous.head }, { role: 'qa' }, { context: '/other' }, { branch: 'other' }]) {
    assert.throws(() => stageHistory(entries, { ...retry, ...patch }, parent), /accounting-changed/);
  }
});

function engine(f, behavior = 'completed', deferPromise = false) {
  const records = new Map();
  let calls = 0, signal;
  const registry = { ...f.registry, getRecord: id => records.get(id), spawn(_pi, _ctx, type, prompt, options) {
    calls++; assert.equal(type, stageDefinitions[f.request.role].agent); assert.equal(options.inheritContext, false);
    assert.equal(options.cwd, f.request.checkout); assert.ok(!prompt.includes('Parent transcript'));
    const session = f.child(dirname(options.sessionDir)); signal = options.signal;
    session.resourceLoader.getExtensions = () => ({ errors: [], extensions: (f.failExtensions ? [] : ['workflow-extension.ts', 'build-stages-extension.ts'])
      .map(path => ({ path: fileURLToPath(new URL('../src/' + path, import.meta.url)) })) });
    let settle, reject;
    const promise = new Promise((resolve, fail) => { settle = resolve; reject = fail; });
    const record = { id: `record-${calls}`, rootSessionId: f.ctx.sessionManager.getSessionId(), startedAt: 1, status: 'running',
      abortController: new AbortController(), promise: deferPromise ? undefined : promise };
    records.set(record.id, record);
    if (deferPromise) record.status = 'queued';
    queueMicrotask(async () => {
      try {
        if (deferPromise) { record.status = 'running'; record.startedAt++; }
        await options.beforeSessionStart(session, options.signal);
        publishWorkflow(session.sessionManager, new WorkflowAccess(f.assignment.skill, { taskId: f.request.task, checkout: f.request.checkout }));
        const binding = stageBinding(session.sessionManager);
        binding.admitted = true; record.session = session;
        if (binding.reviewPass) writeFileSync(join(binding.attempt, 'assessment.md'),
          `pass: ${binding.reviewPass}\nhead_commit: ${binding.head}\nverdict: accept\n\nControlled assessment.\n`);
        if (typeof behavior === 'function') behavior({ record, session, settle, reject, signal, promise });
        else if (['completed', 'error', 'steered', 'aborted'].includes(behavior)) { record.status = behavior; settle(); }
        else if (behavior === 'record-loss') records.delete(record.id);
        else options.signal.addEventListener('abort', () => { record.status = 'stopped'; settle(); }, { once: true });
      } catch { record.status = 'error'; settle(); }
    });
    return record.id;
  } };
  return { registry, pi: { events: { on: () => () => {}, emit() {} } }, calls: () => calls, signal: () => signal };
}

test('a registered linked worktree cannot be the Build report base', async t => {
  const f = fixture(t, 'reviewer', true), e = engine(f);
  const base = f.request.checkout;
  const attempt = join(base, relative(f.root, f.request.attempt));
  const context = join(base, relative(f.root, f.request.context));
  mkdirSync(attempt, { recursive: true });
  writeFileSync(join(attempt, 'request.md'), 'Fixture request for the wrong evidence base.');
  writeFileSync(context, 'Fixture context for the wrong evidence base.');

  await assert.rejects(runStage(e.pi, f.ctx, { ...f.request, base, attempt, context }, { registry: e.registry }), /stage-base-mismatch/);
  assert.equal(e.calls(), 0);
  assert.equal(existsSync(join(attempt, 'dispatch.lock')), false);
});

test('QA in a linked worktree observes canonical report bytes without accepting them', async t => {
    const role = 'qa', reportDir = 'qa', name = 'qa.md';
    const f = fixture(t, role, true);
    const report = join(f.root, '.runs', reportDir, f.request.task, name);
    const linkedReport = join(f.request.checkout, relative(f.root, report));
    for (const path of [report, linkedReport]) {
      mkdirSync(dirname(path), { recursive: true });
      writeFileSync(path, 'Old controlled fixture report.');
    }
    const bytes = 'Refreshed controlled fixture report, not an acceptance record.';
    const e = engine(f, ({ record, settle }) => {
      writeFileSync(report, bytes);
      writeFileSync(linkedReport, 'Different refreshed bytes in the linked worktree.');
      record.status = 'completed'; settle();
    });

    const outcome = await runStage(e.pi, f.ctx, f.request, { registry: e.registry });
    assert.equal(outcome.state, 'completed');
    assert.equal(outcome.acceptance, false);
    assert.deepEqual(outcome.reportObservation, { path: report, digest: createHash('sha256').update(bytes).digest('hex'),
      snapshot: null, changed: true, ownerSession: outcome.session, candidate: f.request.head });
  });

for (const behavior of ['completed', 'error', 'steered', 'aborted', 'timeout', 'abort', 'shutdown', 'record-loss'])
  test(`SDK ${behavior} is execution evidence only, never acceptance or an executor retry`, async t => {
    const f = fixture(t, 'qa'), e = engine(f, behavior), caller = new AbortController(); let shutdown;
    if (behavior === 'timeout') f.request.timeout = 1;
    if (behavior === 'abort') setTimeout(() => caller.abort(), 100);
    if (behavior === 'shutdown') setTimeout(() => shutdown?.(), 100);
    const outcome = await runStage(e.pi, f.ctx, f.request, { ...f.options, registry: e.registry, signal: caller.signal,
      onShutdown(cancel) { shutdown = cancel; return () => {}; } });
    assert.equal(e.calls(), 1); assert.equal(outcome.acceptance, false); assert.equal(outcome.admitted, true);
    assert.equal(outcome.reportObservation.digest, null); assert.equal(outcome.reportObservation.changed, false);
    if (behavior === 'record-loss') { assert.equal(outcome.state, 'uncertain'); assert.equal(outcome.executionSettled, false); assert.equal(e.signal().aborted, true); }
    else if (['timeout', 'abort', 'shutdown'].includes(behavior)) { assert.equal(outcome.state, 'stopped'); assert.ok(outcome.reason); }
    else assert.equal(outcome.state, behavior);
    assert.equal(JSON.parse(readFileSync(join(f.request.attempt, 'sdk-outcome.json'))).acceptance, false);
    await assert.rejects(runStage(e.pi, f.ctx, f.request, { ...f.options, registry: e.registry }), /EEXIST|attempt-not-fresh/);
  });

for (const transition of ['settled-before-replacement', 'late-resolution', 'late-rejection', 'promise-only',
  'foreground-resume', 'same-clock-resume', 'queued-resume', 'replacement-already-settled'])
  test(`same-record ${transition} holds the admitted stage instead of proving quiescence`, async t => {
    const f = fixture(t, 'qa'), timers = []; let releaseReplacement;
    t.after(() => { timers.forEach(clearTimeout); releaseReplacement?.(); });
    let replaceRun;
    const e = engine(f, ({ record, session, settle, reject }) => {
      t.after(settle);
      record.status = 'completed';
      if (transition === 'settled-before-replacement') { session.isStreaming = true; settle(); }
      replaceRun = () => {
        if (!['late-resolution', 'late-rejection'].includes(transition)) settle();
        if (!['foreground-resume', 'same-clock-resume', 'queued-resume'].includes(transition)) {
          record.promise = new Promise(resolve => { releaseReplacement = resolve; });
          if (transition === 'replacement-already-settled') releaseReplacement();
        }
        if (transition !== 'promise-only' && transition !== 'same-clock-resume' && transition !== 'queued-resume') record.startedAt++;
        if (transition === 'same-clock-resume') record.abortController = new AbortController();
        record.status = transition === 'queued-resume' ? 'queued' : 'stopped';
        session.isStreaming = false;
        if (transition === 'late-resolution') timers.push(setTimeout(settle, 0));
        if (transition === 'late-rejection') timers.push(setTimeout(() => reject(new Error('prior-run-failed')), 0));
        // Keep the old implementation finite even for a queued transition.
        if (transition === 'queued-resume') timers.push(setTimeout(() => { record.status = 'stopped'; }, 300));
      };
    });
    const getRecord = e.registry.getRecord;
    e.registry.getRecord = id => {
      const record = getRecord(id);
      if (record?.status === 'completed' && replaceRun) {
        // Reuse the record after the dispatcher observes the terminal run.
        queueMicrotask(replaceRun);
        replaceRun = undefined;
      }
      return record;
    };
    const outcome = await runStage(e.pi, f.ctx, f.request, { ...f.options, registry: e.registry });
    assert.equal(outcome.executionSettled, false);
    assert.equal(outcome.state, 'uncertain'); assert.equal(outcome.reason, 'stage-run-changed');
    assert.equal(e.signal().aborted, true); assert.equal(e.calls(), 1); assert.equal(outcome.acceptance, false);
    const entry = { type: 'custom', customType: 'fight-build-sdk-attempt-v1', data: outcome };
    assert.throws(() => stageHistory([entry], { ...f.request, role: 'qa' }), /unreconciled/);
  });

test('initial promise installation and current streaming must both finish before settlement', async t => {
  const f = fixture(t), timers = []; let streamingFinished = false;
  t.after(() => timers.forEach(clearTimeout));
  const e = engine(f, ({ record, session, settle, promise }) => {
    session.isStreaming = true;
    timers.push(setTimeout(() => { record.promise = promise; record.status = 'completed'; settle(); }, 150));
    timers.push(setTimeout(() => { session.isStreaming = false; streamingFinished = true; }, 350));
  }, true);
  const outcome = await runStage(e.pi, f.ctx, f.request, { ...f.options, registry: e.registry });
  assert.equal(streamingFinished, true); assert.equal(outcome.executionSettled, true);
  assert.equal(outcome.state, 'completed'); assert.equal(outcome.reason, null); assert.equal(e.calls(), 1);
});

test('pre-abort is not-started; possibly-started synchronous exceptions stay uncertain', async t => {
  const f = fixture(t);
  const stopped = await runStage({}, f.ctx, f.request, { ...f.options, signal: AbortSignal.abort() });
  assert.equal(stopped.state, 'not-started'); assert.equal(stopped.executionSettled, true);
  const attempt = join(f.root, '.runs/build/TASK-00561/run/throwing'); mkdirSync(attempt);
  writeFileSync(join(attempt, 'request.md'), 'Controlled exception.');
  const uncertain = await runStage({}, f.ctx, { ...f.request, attempt }, f.options);
  assert.equal(uncertain.state, 'uncertain'); assert.equal(uncertain.executionSettled, false);
});

test('Land settles after retiring its own linked checkout', async t => {
  const f = fixture(t, 'land', true);
  const e = engine(f, ({ record, session, settle }) => {
    execFileSync('git', ['-C', f.root, 'worktree', 'remove', f.request.checkout]);
    assert.equal(stageIdentity(session, 'actual-parent'), null);
    record.status = 'completed';
    settle();
  });
  const outcome = await runStage(e.pi, f.ctx, f.request, { registry: e.registry });
  assert.equal(existsSync(f.request.checkout), false);
  assert.equal(outcome.executionSettled, true);
  assert.equal(outcome.state, 'completed');
  assert.equal(outcome.admitted, true);
  assert.equal(outcome.acceptance, false);
  assert.equal(outcome.reason, null);
});

for (const scenario of ['unpublished', 'draft', 'changed shared origin', 'changed worktree push URL',
  'missing ready ref', 'mismatched ready ref', 'unavailable ready refs', 'ready after retirement',
  'ready after retirement with caller stop', 'ready after retirement with timeout',
  'ready after retirement taking over draft with timeout', 'ready after retirement taking over draft with caller stop',
  'ready after retirement with lost read', 'ready after retirement with mismatched action',
  'ready after retirement with restored handoff', 'unexplained first readiness',
  'continued draft retired', 'continued draft retired with caller stop', 'continued draft retired with timeout',
  'continued draft retired with lost read', 'continued draft retired with restored handoff',
  'settled draft ready after completion', 'settled draft ready after stop', 'settled draft ready after stop with missing action',
  'settled draft ready after stop with conflicting action',
  'settled draft ready with cleanup stop', 'settled draft ready with cleanup timeout',
  'conflicting committed PR', 'interrupted PR checkpoint', 'first draft refusal', 'reserved repair refusal']) test(`Land settlement and admission: ${scenario}`, async t => {
  const retiredContinuation = scenario.startsWith('continued draft retired');
  const settledDraftReady = scenario.startsWith('settled draft ready');
  const firstDraft = scenario === 'draft' || retiredContinuation || settledDraftReady, sharedDrift = scenario === 'changed shared origin';
  const pushDrift = scenario === 'changed worktree push URL';
  const uncertainReady = scenario.endsWith('ready ref') || scenario === 'unavailable ready refs';
  const retiredReady = scenario.startsWith('ready after retirement');
  const interruption = scenario.endsWith('with timeout') ? 'timeout' : scenario.endsWith('with caller stop') ? 'abort' : undefined;
  const stoppedFirst = retiredReady && !!interruption;
  const takesOverDraft = stoppedFirst && scenario.includes('taking over draft');
  const stoppedContinuation = retiredContinuation && !!interruption;
  const mismatchedAction = scenario === 'ready after retirement with mismatched action';
  const lostRead = mismatchedAction || scenario === 'ready after retirement with lost read';
  const lostHandoff = scenario === 'ready after retirement with restored handoff';
  const unexplainedReady = scenario === 'unexplained first readiness';
  const conflictingPR = scenario === 'conflicting committed PR';
  const f = fixture(t, 'land', true, firstDraft || retiredReady), { root, request, entries, ctx } = f;
  if (firstDraft || retiredReady) entries.push({ type: 'custom', customType: 'fight-build-intake-v1', id: randomUUID(),
    data: { task: request.task, run: dirname(request.context), publicationRepo: 'fixture/target',
      project: { slug: 'fixture', installation: root, command: join(root, 'bin/fight-project'), supplier: null } } });
  const execute = execFileSync;
  const git = (cwd, ...args) => execute('git', ['-C', cwd, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
  const commit = (message) => git(request.checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
    'commit', '-am', message);
  git(root, 'branch', 'develop');
  git(root, 'init', '--bare', 'remote.git');
  const remote = join(root, 'remote.git');
  git(root, 'push', remote, 'develop');
  const original = 'git@github.com:fixture/target.git', replacement = 'git@github.com:fixture/other.git';
  git(root, 'remote', 'add', 'origin', original);
  writeFileSync(request.context, `- Target: \`fixture/target\`; origin \`${original}\`.\n`);
  if (pushDrift) entries.push({ type: 'custom', customType: 'fight-build-intake-v1',
    data: { task: request.task, run: dirname(request.context), publicationRepo: 'fixture/target' } });
  request.publicationBase = 'develop';
  request.record = join(request.checkout, 'planning/tasks/00561-TASK.md');
  mkdirSync(dirname(request.record), { recursive: true });
  const taskRecord = (status, pr = '') => `---\nid: ${request.task}\nstatus: ${status}\npr: ${pr}\n---\n# Fixture task\n`;
  writeFileSync(request.record, taskRecord('ready-for-agent'));
  git(request.checkout, 'add', 'planning');
  commit('Accepted input');
  request.head = git(request.checkout, 'rev-parse', 'HEAD');
  preparedLedger(request);
  if (retiredReady || retiredContinuation || settledDraftReady && !scenario.includes('after stop')) {
    mkdirSync(join(root, 'harness/pi'), { recursive: true });
    writeFileSync(join(root, 'harness/pi/package.json'), '{"name":"@fight/agent-os-pi"}');
    git(root, 'add', 'harness/pi/package.json');
    git(root, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Identify owning runtime supplier');
  }
  let prs = [], remoteUnavailable = false, forgeUnavailable = false;
  let forgeReads = 0, refReads = 0;
  const project = 'fight-wt-' + createHash('sha256').update(`${root}\0${request.checkout}`).digest('hex').slice(0, 12);
  const runtime = join(root, 'var/worktrees', project), cache = join(root, '.runs/compose', project);
  const mock = t.mock.method(childProcess, 'execFileSync', (command, args, ...options) => {
    assert.notEqual(command, join(root, 'bin/runtime'), 'Build uses the command result without an inventory probe');
    if (command === 'gh') {
      forgeReads++;
      if (forgeUnavailable) throw Error('Controlled forge lookup outage');
      if (retiredReady) assert.deepEqual(args.slice(0, 2), ['pr', 'list']);
      assert.equal(args[args.indexOf('--repo') + 1], 'github.com/fixture/target');
      return JSON.stringify(prs);
    }
    if (command === 'git' && args[2] === 'ls-remote') {
      refReads++;
      return execute(command, args.map(arg => arg === 'origin' ? remoteUnavailable ? `${remote}.unavailable` : remote : arg), ...options);
    }
    return execute(command, args, ...options);
  });
  syncBuiltinESMExports();
  t.after(() => { mock.mock.restore(); syncBuiltinESMExports(); });
  const append = data => entries.push({ type: 'custom', customType: 'fight-build-sdk-attempt-v1', id: randomUUID(), data });
  const run = async (behavior, signal) => {
    const e = engine(f, behavior);
    const outcome = await runStage(e.pi, ctx, request, { registry: e.registry, signal,
      dispatched: identity => append({ ...identity, executionSettled: false }) });
    append(outcome);
    return outcome;
  };
  const pr = 'https://github.com/fixture/target/pull/71';
  let pushes = 0, creates = 0;
  const push = () => { git(request.checkout, 'push', remote, `HEAD:refs/heads/${request.branch}`); pushes++; };
  const create = isDraft => {
    prs.push({ url: pr, title: `${request.task} Fixture task`, state: 'OPEN', isDraft, isCrossRepository: false,
      headRefName: request.branch, headRefOid: git(request.checkout, 'rev-parse', 'HEAD'), baseRefName: 'develop' });
    creates++;
  };
  const folder = taskEvidenceDir(root, request.task, dirname(request.context));
  const handoff = join(folder, 'land.md');
  const readinessLine = () => `Readiness: ${JSON.stringify({ attempt: request.attempt, pr,
    baseBranch: 'develop', head: prs[0].headRefOid, action: 'mark-ready-attempted',
    hosted: { status: 'not-required', policy: 'Fixture: no required hosted checks' } })}\n`;
  let readinessWrites = 0;
  const markReady = () => {
    mkdirSync(folder, { recursive: true });
    writeFileSync(handoff, readinessLine());
    prs[0].isDraft = false;
    readinessWrites++;
  };
  const readyPR = (recordAction = true) => {
    writeFileSync(request.record, taskRecord('done', pr));
    commit('Record the PR on the final closeout');
    push();
    prs[0].headRefOid = git(request.checkout, 'rev-parse', 'HEAD');
    if (recordAction) markReady();
    else prs[0].isDraft = false; // An external ready flag is not a Land action.
  };
  if (sharedDrift || pushDrift) {
    git(root, 'remote', 'set-url', 'origin', replacement);
    if (pushDrift) writeFileSync(request.context, `- Target: \`fixture/other\`; origin \`${replacement}\`.\n`);
    assert.throws(() => prepareStage(ctx, request, f.options), /original (?:Build|publication) repository.*(?:changed|disagrees)/i);
    git(root, 'remote', 'set-url', 'origin', original);
    writeFileSync(request.context, `- Target: \`fixture/target\`; origin \`${original}\`.\n`);
    assert.equal(prepareStage(ctx, { ...request, role: 'reviewer', reviewBase: request.head }, f.options).role, 'reviewer');
    const attempt = request.attempt;
    request.attempt = join(dirname(request.context), 'first-admission-drift');
    mkdirSync(request.attempt);
    writeFileSync(join(request.attempt, 'request.md'), 'Check the original publication destination.');
    if (pushDrift) git(root, 'config', 'extensions.worktreeConfig', 'true');
    const e = engine(f, () => assert.fail('destination drift reached the worker'));
    const refused = await runStage(e.pi, ctx, request, { registry: e.registry, dispatched() {
      if (pushDrift) git(request.checkout, 'config', '--worktree', 'remote.origin.pushurl', replacement);
      else git(root, 'remote', 'set-url', 'origin', replacement);
    } });
    assert.deepEqual([refused.reason, refused.admitted, refused.repairsUsed], ['stage-publication-changed', false, 0]);
    assert.match(refused.publicationAdmissionError, pushDrift ? /push destination/ : /publication repository.*changed/);
    if (pushDrift) git(request.checkout, 'config', '--worktree', '--unset', 'remote.origin.pushurl');
    else git(root, 'remote', 'set-url', 'origin', original);
    request.attempt = attempt;
  }
  if (scenario.endsWith('refusal')) {
    push(); create(true);
    const repair = scenario === 'reserved repair refusal';
    const fresh = (role, name, repairsUsed = request.repairsUsed, repair = false) => {
      const attempt = join(dirname(request.context), name);
      mkdirSync(attempt);
      writeFileSync(join(attempt, 'request.md'), repair ? '- Repair findings: qa:QA-01\nCorrect the pinned draft defect.' :
        '- Independent work: Continue only the original assignment.');
      return { ...request, role, attempt, repair, repairsUsed, ...(role === 'reviewer' && { reviewBase: request.head }) };
    };
    if (repair) {
      request.repairLimit = 1;
      preparedLedger(request);
      const land = await run(({ record, settle }) => { record.status = 'completed'; settle(); });
      assert.equal(land.publication?.pr, pr);
    }
    const tryBinding = async (spec, beforeBinding, complete, omitExtensions = false) => {
      const e = engine({ ...f, request: spec, ...(omitExtensions && { failExtensions: true }) }, complete);
      const outcome = await runStage(e.pi, ctx, spec, { registry: e.registry, dispatched(identity) {
        append({ ...identity, executionSettled: false }); beforeBinding();
      } });
      append(outcome);
      return outcome;
    };
    const confirmDefect = () => tryBinding(fresh('qa', 'confirm-draft-defect'), () => {}, ({ record, settle }) => {
      const path = join(root, '.runs/qa', request.task, 'qa.md');
      mkdirSync(dirname(path), { recursive: true });
      writeFileSync(path, `# QA report: ${request.task}\n- QA disposition: FAIL\n- Candidate: ${request.head}\n- Confirmed defects: ["QA-01"]\n\nQA-01: controlled defect.\n`);
      record.status = 'completed'; settle();
    });
    if (repair) {
      assert.equal((await confirmDefect()).admitted, true);
      Object.assign(request, fresh('engineer', 'reserve-repair', 1, true));
    }
    const refused = await tryBinding(request, () => { remoteUnavailable = true; }, () => assert.fail('Worker bound with unknown live ref'));
    assert.deepEqual([refused.reason, refused.executionSettled, refused.admitted, refused.session, refused.repairsUsed],
      ['stage-publication-changed', true, false, null, repair ? 1 : 0]);
    remoteUnavailable = false;
    const receipt = join(refused.attempt, 'sdk-outcome.json'), bytes = readFileSync(receipt);
    const next = fresh(request.role, 'retry-same-assignment', request.repairsUsed, repair);
    if (!repair) {
      assert.equal(refused.landAdmission?.pr, pr);
      prs[0].url = pr.replace('/71', '/72');
      assert.throws(() => prepareStage(ctx, next, f.options), /competing open PR.*\/72/);
      prs[0].url = pr;
      assert.equal(prepareStage(ctx, next, f.options).publication.landRefusal, undefined);
    }
    const completed = ({ record, settle }) => { record.status = 'completed'; settle(); };
    let otherRefusal;
    if (repair) {
      const prerequisite = fresh('engineer', 'same-head-prerequisite');
      otherRefusal = await tryBinding(prerequisite, () => {}, () => assert.fail('Work bound without extensions'), true);
      assert.deepEqual([otherRefusal.reason, otherRefusal.session, otherRefusal.repair, otherRefusal.repairsUsed],
        ['stage-fight-extensions-unavailable', null, false, 1]);
    }
    const review = fresh('reviewer', 'independent-review');
    const assessed = await tryBinding(review, () => {}, ({ record, settle }) => { record.status = 'completed'; settle(); });
    assert.equal(assessed.admitted, true);
    if (repair) {
      writeFileSync(receipt, JSON.stringify({ ...refused, session: randomUUID() }));
      assert.throws(() => prepareStage(ctx, next, f.options), /Reconcile the engineer SDK attempt/);
      writeFileSync(receipt, bytes);
      const prerequisiteReceipt = join(otherRefusal.attempt, 'sdk-outcome.json'), prerequisiteBytes = readFileSync(prerequisiteReceipt);
      writeFileSync(prerequisiteReceipt, JSON.stringify({ ...otherRefusal, repairsUsed: 0 }));
      assert.throws(() => prepareStage(ctx, next, f.options), /Reconcile the engineer SDK attempt/);
      writeFileSync(prerequisiteReceipt, prerequisiteBytes);
      assert.throws(() => prepareStage(ctx, { ...next, repairsUsed: 2 }, f.options), /accounting|unchanged repair/);
      const other = fresh('engineer', 'changed-assignment', 1, true);
      writeFileSync(join(other.attempt, 'request.md'), 'Replace the original assignment.');
      assert.throws(() => prepareStage(ctx, other, f.options), /original.*repair|repair.*assignment/i);
    } else {
      prs[0].url = pr.replace('/71', '/72');
      assert.throws(() => prepareStage(ctx, next, f.options), /competing open PR.*\/72/);
      prs[0].url = pr;
      const stopped = await tryBinding(next, () => { prs[0].url = pr.replace('/71', '/72'); },
        () => assert.fail('Land bound on a substitute PR'));
      assert.equal(stopped.reason, 'stage-publication-changed');
      prs[0].url = pr;
      assert.equal((await confirmDefect()).admitted, true);
      const change = await tryBinding(fresh('engineer', 'draft-repair', 1, true), () => {}, sdk => {
        git(request.checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
          'commit', '--allow-empty', '-m', 'Repair pinned draft');
        completed(sdk);
      });
      const head = change.settledCandidate.head;
      const atRepair = (role, name) => ({ ...fresh(role, name, 1), head });
      const reviewed = await tryBinding(atRepair('reviewer', 'review-draft-repair'), () => {}, completed);
      assert.equal(reviewed.admitted, true);
      const readyLand = atRepair('land', 'land-pinned-draft');
      const publish = atRepair('engineer', 'supply-draft-repair');
      const initialHead = request.head, ref = `refs/heads/${request.branch}`;
      git(remote, 'fetch', '--no-write-fetch-head', request.checkout, head);
      git(remote, 'update-ref', ref, head, initialHead);
      assert.throws(() => prepareStage(ctx, readyLand, f.options), /PR head disagrees with the exact origin branch/);
      prs[0].headRefOid = head;
      assert.throws(() => prepareStage(ctx, readyLand, f.options), /exact open PR head changed/);
      git(remote, 'update-ref', ref, initialHead, head);
      prs[0].headRefOid = initialHead;
      const supplied = await tryBinding(publish, () => {}, sdk => {
        push(); prs[0].headRefOid = head;
        completed(sdk);
      });
      assert.deepEqual([supplied.admitted, supplied.settledCandidate.head, supplied.repairsUsed], [true, head, 1]);
      const qa = await tryBinding(atRepair('qa', 'check-draft-repair'), () => {}, completed);
      assert.equal(qa.admitted, true);
      const advanced = prepareStage(ctx, readyLand, f.options);
      assert.equal(advanced.expectedPublication.pr, pr);
      assert.equal(advanced.expectedPublication.head, head);
      advanced.publication.check();
      prs[0].url = pr.replace('/71', '/72');
      assert.throws(() => advanced.publication.check(), /competing open PR.*\/72/);
      prs[0].url = pr;
      prs[0].isDraft = false;
      assert.throws(() => prepareStage(ctx, readyLand, f.options), /without a matching Land outcome/);
      assert.match(prepareStage(ctx, atRepair('qa', 'readiness-evidence-only'), f.options).prompt, /Evidence only/);
      prs[0].isDraft = true;
      assert.throws(() => prepareStage(ctx, { ...readyLand, publicationBase: request.branch }, f.options), /original publication base/);
      const workFile = join(supplied.attempt, 'sdk-outcome.json'), workBytes = readFileSync(workFile);
      writeFileSync(workFile, JSON.stringify({ ...supplied, head: initialHead }));
      assert.throws(() => advanced.publication.check(), /outcome disagrees/);
      writeFileSync(workFile, workBytes);
      assert.deepEqual(readFileSync(receipt), bytes);
      assert.deepEqual([pushes, creates], [2, 1]);
      return;
    }
    const admitted = await tryBinding(next, () => {}, sdk => {
      git(request.checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
        'commit', '--allow-empty', '-m', 'Complete the reserved repair');
      completed(sdk);
    });
    assert.equal(admitted.admitted, true);
    assert.equal(admitted.repairsUsed, refused.repairsUsed);
    assert.equal(admitted.deliveryPublication?.pr, pr);
    const revised = { ...fresh('reviewer', 'review-repair'), head: admitted.settledCandidate.head };
    assert.notEqual(revised.head, next.head);
    assert.equal(prepareStage(ctx, revised, f.options).refusal, undefined);
    assert.deepEqual(JSON.parse(readFileSync(join(otherRefusal.attempt, 'sdk-outcome.json'))), otherRefusal);
    assert.deepEqual(readFileSync(receipt), bytes);
    assert.deepEqual([pushes, creates], [1, 1]);
    return;
  }
  let originalHandoff, expire;
  const callerStop = new AbortController();
  if (interruption === 'timeout') {
    request.timeout = 2345;
    const nativeSetTimeout = globalThis.setTimeout;
    t.mock.method(globalThis, 'setTimeout', (callback, delay, ...args) => {
      if (delay === request.timeout * 1000) expire = callback;
      return nativeSetTimeout(callback, delay, ...args);
    });
  }
  const interrupt = ({ record, settle, signal }) => {
    signal.addEventListener('abort', () => { record.status = 'stopped'; settle(); }, { once: true });
    // Fire the worker's actual deadline at the same fixture postcondition as caller cancellation.
    if (interruption === 'timeout') expire();
    else callerStop.abort();
  };
  if (takesOverDraft) { push(); create(true); }
  const first = await run(({ record, settle, signal }) => {
    writeFileSync(request.record, taskRecord('done', conflictingPR ? pr.replace('/71', '/72') : ''));
    commit('Close the accepted TASK locally');
    if (!takesOverDraft) {
      if (firstDraft || pushDrift || retiredReady || unexplainedReady || conflictingPR || scenario === 'unavailable ready refs') push();
      if (firstDraft || pushDrift || retiredReady || unexplainedReady || uncertainReady || conflictingPR) create(firstDraft || retiredReady || unexplainedReady);
    }
    if (retiredReady || unexplainedReady) readyPR(!unexplainedReady);
    if (settledDraftReady) {
      writeFileSync(request.record, taskRecord('done', pr));
      commit('Record original draft PR');
      push();
      prs[0].headRefOid = git(request.checkout, 'rev-parse', 'HEAD');
    }
    if (scenario === 'mismatched ready ref') git(request.checkout, 'push', remote, `${request.head}:refs/heads/${request.branch}`);
    remoteUnavailable = lostRead || scenario === 'unavailable ready refs';
    if (retiredReady) {
      const action = mismatchedAction ? readinessLine().replace(pr, pr.replace('/71', '/72')) : readinessLine();
      writeFileSync(handoff, `${action}- Accepted input: ${request.head}\n- Final local head: ${prs[0].headRefOid}\n- Exact ready PR: ${pr}\n`);
      if (!stoppedFirst || interruption !== 'abort') git(root, 'worktree', 'remove', request.checkout);
      originalHandoff = readFileSync(handoff);
      if (lostHandoff) rmSync(handoff);
    }
    if (sharedDrift) git(root, 'remote', 'set-url', 'origin', 'git@github.com:fixture/other.git');
    if (pushDrift) {
      git(root, 'config', 'extensions.worktreeConfig', 'true');
      git(request.checkout, 'config', '--worktree', 'remote.origin.pushurl', 'git@github.com:fixture/other.git');
    }
    if (stoppedFirst) interrupt({ record, settle, signal });
    else { record.status = retiredContinuation ? 'aborted' : 'completed'; settle(); }
  }, callerStop.signal);
  const expectSourceHolds = async (resume, expected) => {
    const { head, branch } = expected, ref = `refs/heads/${branch}`;
    const before = [pushes, creates, readinessWrites, first.repairsUsed, first.repairLimit];
    const file = join(request.checkout, 'private-work.txt');
    writeFileSync(file, 'Preserve this local work');
    for (const issue of [/uncommitted changes/i, /local HEAD differs from the published head/i]) {
      const local = git(request.checkout, 'rev-parse', 'HEAD');
      for (let repeat = 0; repeat < 2; repeat++) {
        const result = await resume();
        assert.deepEqual(result.closeout?.publication, expected, result.closeout?.issue);
        assert.match(result.closeout.localIssue, issue);
        assert.ok(!result.closeout.removed && !result.revisionReady);
        assert.equal(result.checkout, request.checkout);
        assert.equal(git(root, 'rev-parse', ref), local);
        assert.equal(git(root, 'ls-remote', remote, ref).split('\t')[0], head);
        assert.equal(readFileSync(file, 'utf8'), 'Preserve this local work');
        assert.deepEqual([pushes, creates, readinessWrites, result.repairsUsed, result.limit], before);
      }
      if (local === head) {
        git(request.checkout, 'add', file);
        commit('Keep unique local work');
      }
    }
    git(request.checkout, 'reset', '--hard', head); // Restore the disposable fixture, never the Build checkout.
  };
  const expectRetirement = async (head, { savedState = [], retained = false, registered = false } = {}) => {
    const owner = await adapter(root, entries, ctx.sessionManager.getSessionId());
    try {
      owner.save();
      owner.ui.confirm = () => assert.fail('Unexpected authorization prompt');
      const input = `/skill:build ${request.task}`, ref = `refs/heads/${request.branch}`;
      const attempts = () => entries.filter(entry => entry.customType === 'fight-build-sdk-attempt-v1');
      const before = [...attempts()];
      const expectContinuation = async () => {
        const next = await owner.input(input);
        assert.equal(next.action, 'transform', owner.notices.at(-1));
        assert.match(next.text, /call fight_project with action down once/);
        assert.match(next.text, /do not replay publication/);
      };
      const expectComplete = async () => {
        const completed = [...entries];
        for (let i = 0; i < 2; i++) {
          assert.deepEqual(await owner.input(input), { action: 'handled' });
          assert.match(owner.notices.at(-1), /Retirement verified.*No checkout was selected/);
        }
        assert.deepEqual(entries, completed);
      };
      assert.equal(git(root, 'rev-parse', ref), head);
      if (registered) {
        const beforeStatus = [...entries];
        assert.deepEqual(await owner.input(`${input} --checkout ${request.checkout}`), { action: 'handled' });
        assert.match(owner.notices.at(-1), /verified open/);
        assert.deepEqual(entries, beforeStatus);
        await expectContinuation();
        assert.equal(existsSync(request.checkout), true);
        git(root, 'worktree', 'remove', request.checkout);
      }
      await expectContinuation(); // A surviving ref alone is neither a completed removal nor authority to remove it.
      if (retained) {
        const saved = readFileSync(handoff);
        const result = { project, eligible_closeout: true, branch_outcome: 'retained_unmerged',
          source_absent: true, registration_absent: true, runtime_absent: true, config_absent: true, ref, retained_oid: head };
        writeFileSync(handoff, `${saved}\n${JSON.stringify({ ...result, retained_oid: request.head })}\n`);
        await expectContinuation();
        writeFileSync(handoff, `${saved}\n${JSON.stringify(result)}\n`);
        await expectContinuation(); // Handwritten legacy JSON cannot establish retirement in an adopted run.
        assert.equal(git(root, 'rev-parse', ref), head);
        writeFileSync(handoff, saved);
      }
      // Model the guarded owner's Git effect without claiming runtime or source-removal qualification.
      git(root, 'update-ref', '-d', ref, head);
      for (const path of savedState) {
        mkdirSync(path, { recursive: true });
        await expectContinuation();
        rmSync(path, { recursive: true });
      }
      await expectContinuation(); // Git absence is not a successful project command result.
      const previous = attempts().at(-1).data;
      entries.push({ type: 'message', message: { role: 'toolResult', toolName: 'fight_project', details: {
        continuation: { attempt: previous.attempt, checkout: request.checkout, publication: { pr, head, branch: request.branch, baseBranch: 'develop' } },
        result: { slug: 'fixture', task: request.task, action: 'down', ok: true, checkout: request.checkout, completed: ['source_retired'] },
      } } });
      owner.save();
      await expectComplete();
      assert.deepEqual(attempts(), before);
      assert.equal(existsSync(request.checkout), false);
    } finally { await owner.close(); }
  };
  if (settledDraftReady) {
    const head = prs[0].headRefOid, ref = `refs/heads/${request.branch}`;
    const expected = { pr, head, branch: request.branch, baseBranch: 'develop' };
    assert.deepEqual(first.publication, { ...expected, draft: true }, first.publicationError);
    request.head = head;
    request.attempt = join(dirname(request.context), 'make-exact-draft-ready');
    mkdirSync(request.attempt);
    writeFileSync(join(request.attempt, 'request.md'), 'Make only the exact existing draft ready.');
    assert.deepEqual(prepareStage(ctx, request, f.options).expectedPublication, first.publication);
    const stopped = scenario.includes('after stop');
    const missing = scenario.endsWith('missing action'), conflicting = scenario.endsWith('conflicting action');
    const caller = new AbortController();
    const ready = await run(({ record, settle, signal }) => {
      markReady();
      if (missing) rmSync(handoff);
      if (conflicting) writeFileSync(handoff, readinessLine().replace(pr, pr.replace('/71', '/72')));
      if (stopped) {
        signal.addEventListener('abort', () => { record.status = 'stopped'; settle(); }, { once: true });
        caller.abort();
      } else { record.status = 'completed'; settle(); }
    }, caller.signal);
    assert.deepEqual([ready.state, ready.upstreamStatus, ready.reason, ready.admitted, ready.executionSettled],
      stopped ? ['stopped', 'stopped', 'abort', true, true] : ['completed', 'completed', null, true, true]);
    assert.equal(ready.landReadiness?.attempt, missing ? undefined : ready.attempt);
    assert.equal(ready.landReadiness?.head, missing ? undefined : head);
    const path = join(root, '.runs/settled-draft-build.jsonl');
    const saveHistory = () => writeFileSync(path, [{ type: 'session', id: ctx.sessionManager.getSessionId(), cwd: request.checkout }, ...entries]
      .map(row => JSON.stringify(row)).join('\n') + '\n');
    saveHistory();
    const resume = () => resolveBuild({ cwd: root, task: request.task, find: cwd => cwd === request.checkout ? path : undefined });
    const receipt = join(ready.attempt, 'sdk-outcome.json'), saved = readFileSync(receipt);
    const expectReady = async (removed = false) => {
      const result = await resume();
      assert.equal(result.readinessHold, undefined);
      assert.deepEqual(result.publication, { ...expected, removed });
      if (!removed) assert.ok(result.delivery || result.revisionReady);
      assert.equal(result.repairsUsed, first.repairsUsed);
    };
    const cleanup = { ...request, attempt: join(dirname(request.context), 'remaining-cleanup') };
    mkdirSync(cleanup.attempt);
    writeFileSync(join(cleanup.attempt, 'request.md'), 'Finish only remaining cleanup.');
    if (missing || conflicting) {
      const held = await resume();
      assert.match(held.readinessHold, /reconcile the original readiness action/);
      assert.equal(held.repairsUsed, first.repairsUsed);
      assert.throws(() => prepareStage(ctx, cleanup, f.options), /reconcile the original readiness action/);
      writeFileSync(handoff, readinessLine());
      if (conflicting) assert.equal((await resume()).readinessHold, held.readinessHold);
      else await expectReady();
    } else {
      await expectReady();
      await expectReady();
      assert.equal(prepareStage(ctx, cleanup, f.options).publication.cleanupOnly, true);
      if (!scenario.includes('with cleanup')) {
        git(remote, 'update-ref', ref, first.head, head);
        await assert.rejects(resume(), /origin|exact draft/i);
        git(remote, 'update-ref', ref, head, first.head);
        const review = { ...request, role: 'reviewer', reviewBase: head, attempt: join(dirname(request.context), 'local-review-offline') };
        mkdirSync(review.attempt);
        writeFileSync(join(review.attempt, 'request.md'), 'Review the exact clean local candidate only.');
        forgeUnavailable = true;
        const [beforeForge, beforeRefs] = [forgeReads, refReads];
        const offline = await resume();
        assert.match(offline.publicationIssue, /could not be read from GitHub/i);
        assert.equal(offline.retirement, undefined);
        assert.ok(!offline.revisionReady);
        assert.deepEqual([forgeReads - beforeForge, refReads - beforeRefs], [1, 1]);
        const reviewStage = prepareStage(ctx, review, f.options);
        assert.match(reviewStage.prompt, /Local evidence only.*Do not treat saved publication details as current/);
        reviewStage.publication.check();
        assert.throws(() => prepareStage(ctx, cleanup, f.options), /could not be read from GitHub/i);
        git(remote, 'update-ref', ref, first.head, head);
        assert.throws(() => prepareStage(ctx, review, f.options), /origin/i);
        git(remote, 'update-ref', ref, head, first.head);
        const untracked = join(request.checkout, 'local-only.txt');
        writeFileSync(untracked, 'Preserve this local work');
        assert.throws(() => prepareStage(ctx, review, f.options), /uncommitted changes|not clean/i);
        rmSync(untracked);
        forgeUnavailable = false;
        await expectReady();
        if (stopped) {
          await expectSourceHolds(resume, expected);
          git(root, 'worktree', 'remove', request.checkout);
        } else await expectRetirement(head, { registered: true });
        await expectReady(true);
      } else {
        const timed = scenario.endsWith('timeout');
        const stopCleanup = new AbortController();
        request.attempt = cleanup.attempt;
        if (timed) {
          request.timeout = 2347;
          const nativeSetTimeout = globalThis.setTimeout;
          t.mock.method(globalThis, 'setTimeout', (callback, delay, ...args) => {
            if (delay === request.timeout * 1000) expire = callback;
            return nativeSetTimeout(callback, delay, ...args);
          });
        }
        const finished = await run(({ record, settle, signal }) => {
          // The timeout models completed source removal; the caller stop leaves source registered.
          if (timed) git(root, 'worktree', 'remove', request.checkout);
          signal.addEventListener('abort', () => { record.status = 'stopped'; settle(); }, { once: true });
          if (timed) { assert.equal(typeof expire, 'function'); expire(); }
          else stopCleanup.abort();
        }, stopCleanup.signal);
        assert.deepEqual([finished.state, finished.upstreamStatus, finished.reason, finished.admitted,
          finished.executionSettled, finished.cleanupOnly], ['stopped', 'stopped', timed ? 'timeout' : 'abort', true, true, true]);
        assert.equal(finished.landReadiness, undefined);
        saveHistory();
        rmSync(handoff); // Cleanup must not require a new readiness action or the old handoff.
        if (!timed) {
          assert.deepEqual((await resume()).publication, { ...expected, removed: false });
          await expectSourceHolds(resume, expected);
          git(remote, 'update-ref', ref, first.head, head);
          await assert.rejects(resume(), /origin/i);
          git(remote, 'update-ref', ref, head, first.head);
          git(request.checkout, 'switch', '--detach', head);
          await assert.rejects(resume(), /original branch/i);
          git(request.checkout, 'switch', request.branch);
          git(root, 'worktree', 'remove', request.checkout);
        }
        assert.equal(existsSync(request.checkout), false);
        assert.equal(git(root, 'rev-parse', ref), head);
        await expectReady(true);
        prs[0].isDraft = true;
        await assert.rejects(resume(), /draft/i);
        prs[0].isDraft = false;
        await expectRetirement(head, { savedState: [cache] });
        assert.deepEqual([pushes, creates, readinessWrites, finished.repairsUsed], [2, 1, 1, 0]);
        await expectReady(true);
      }
    }
    assert.equal(git(root, 'ls-remote', remote, ref).split('\t')[0], head);
    assert.deepEqual(readFileSync(receipt), saved);
    assert.deepEqual([pushes, creates, readinessWrites, ready.repairsUsed], [2, 1, 1, 0]);
    return;
  }
  if (retiredReady) {
    const head = prs[0].headRefOid, ref = `refs/heads/${request.branch}`;
    const expected = { pr, head, branch: request.branch, baseBranch: 'develop' };
    const path = join(root, '.runs/retired-build.jsonl');
    const header = { type: 'session', id: ctx.sessionManager.getSessionId(), cwd: request.checkout };
    writeFileSync(path, [header, ...entries].map(row => JSON.stringify(row)).join('\n') + '\n');
    const resume = () => resolveBuild({ cwd: root, task: request.task,
      find: (cwd, id) => cwd === header.cwd && id === header.id ? path : undefined });
    const receipt = join(first.attempt, 'sdk-outcome.json');
    const evidence = [readFileSync(receipt), originalHandoff];
    if (stoppedFirst) {
      assert.deepEqual([first.state, first.upstreamStatus, first.reason, first.admitted, first.executionSettled],
        ['stopped', 'stopped', interruption, true, true]);
      assert.equal(first.publication, undefined);
      assert.equal(first.landReadiness?.attempt, first.attempt);
      if (takesOverDraft) {
        assert.deepEqual(first.landAdmission, { repo: 'fixture/target', ...expected, head: request.head, draft: true });
        assert.equal(first.closeoutFrom ?? first.deliveryPublication, undefined);
      }
      if (interruption === 'abort') {
        const retained = await resume();
        assert.deepEqual(retained.closeout?.publication, expected, retained.closeout?.issue);
        assert.equal(retained.closeout.localIssue, undefined);
        await expectSourceHolds(resume, expected);
        git(root, 'worktree', 'remove', request.checkout);
      }
      assert.equal(git(root, 'rev-parse', ref), head); // An exact, unregistered fixture ref remains to retire.
      const resumed = await resume();
      assert.deepEqual([resumed.file, resumed.parent, resumed.originalCwd], [path, header.id, header.cwd]);
      assert.deepEqual(resumed.closeout?.publication, expected, resumed.closeout?.issue);
      assert.equal(resumed.closeout.removed, true);
      assert.equal(resumed.checkout, request.checkout);
      assert.equal(resumed.repairsUsed, first.repairsUsed);
      if (takesOverDraft) await expectRetirement(head);
      else git(root, 'update-ref', '-d', ref, head);
      assert.equal(git(root, 'for-each-ref', '--format=%(objectname)', ref), '');
      assert.equal(git(root, 'ls-remote', remote, ref).split('\t')[0], head);
    } else if (lostRead || lostHandoff) {
      assert.equal(first.reason, 'stage-publication-unverified');
      assert.match(first.publicationError, lostRead ? /could not verify origin/i : /reconcile the original readiness action/);
      assert.equal(first.localLand, undefined);
      assert.equal(first.landReadiness?.head, lostRead ? head : undefined);
      assert.equal(first.publication, undefined);
      const expectHold = async issue => {
        const result = await resume();
        assert.equal(result.closeout.publication, undefined);
        assert.equal(result.closeout.localHead, undefined);
        assert.equal(result.repairsUsed, first.repairsUsed);
        if (issue) assert.match(result.closeout.issue, issue);
      };
      await expectHold(lostRead ? /could not verify origin/i : undefined);
      remoteUnavailable = false;
      if (lostHandoff) {
        const original = originalHandoff.toString();
        for (const invalid of [original.replace(request.attempt, `${request.attempt}-other`),
          original.replace(pr, pr.replace('/71', '/72')), `${original}${readinessLine()}`]) {
          writeFileSync(handoff, invalid);
          await expectHold();
        }
        writeFileSync(handoff, originalHandoff);
      }
      if (mismatchedAction) {
        writeFileSync(handoff, readinessLine()); // An edited handoff cannot replace saved proof.
        const invalid = await resume();
        assert.equal(invalid.closeout.publication, undefined);
        assert.match(invalid.closeout.issue, /reconcile the original readiness action/);
        writeFileSync(handoff, originalHandoff);
      } else {
        for (let i = 0; i < 2; i++) {
          const resumed = await resume();
          assert.deepEqual(resumed.closeout.publication, expected, resumed.closeout.issue);
          assert.equal(resumed.closeout.removed, true);
          assert.equal(resumed.repairsUsed, first.repairsUsed);
        }
        git(remote, 'update-ref', ref, request.head, head);
        prs[0].headRefOid = request.head;
        const changedHead = await resume();
        assert.equal(changedHead.closeout.publication, undefined);
        assert.match(changedHead.closeout.issue, /without a matching Land outcome/);
        git(remote, 'update-ref', ref, head, request.head);
        prs[0].headRefOid = head;
        mkdirSync(request.checkout);
        const replacedPath = await resume();
        assert.equal(replacedPath.closeout.publication, undefined);
        assert.ok(replacedPath.closeout.issue);
        rmSync(request.checkout, { recursive: true });
      }
    } else {
      assert.deepEqual(first.publication, expected);
      assert.deepEqual((await resume()).publication, { ...expected, removed: true });
      await expectRetirement(head, { savedState: [runtime], retained: true });
    }
    assert.equal(existsSync(request.checkout), false);
    assert.equal(git(root, 'worktree', 'list', '--porcelain').includes(`worktree ${request.checkout}`), false);
    if (lostRead || lostHandoff) assert.equal(git(root, 'rev-parse', ref), head);
    assert.deepEqual([readFileSync(receipt), readFileSync(handoff)], evidence);
    assert.deepEqual([pushes, creates, readinessWrites, first.repairsUsed], [2, 1, 1, 0]);
    return;
  }
  const head = git(request.checkout, 'rev-parse', 'HEAD');
  assert.deepEqual(first.localLand, { repo: 'fixture/target', head });
  if (retiredContinuation) assert.equal(first.state, 'aborted');
  else assert.equal(first.reason, 'stage-publication-unverified');
  assert.equal(first.publication, undefined);
  const freshLand = (name, input = head) => {
    request.attempt = join(dirname(request.context), name);
    mkdirSync(request.attempt);
    writeFileSync(join(request.attempt, 'request.md'), 'Continue only missing delivery.');
    request.head = input;
  };
  freshLand('continue-after-closeout');
  if (unexplainedReady) {
    assert.equal(first.landReadiness, undefined);
    assert.match(first.publicationError, /reconcile the original readiness action/);
    assert.throws(() => prepareStage(ctx, request, f.options), /reconcile the original readiness action/);
    assert.equal(prepareStage(ctx, { ...request, role: 'reviewer', reviewBase: head }, f.options).publication.closeout.state, 'local');
    assert.deepEqual([pushes, creates, first.repairsUsed], [2, 1, 0]);
    return;
  }
  if (scenario === 'interrupted PR checkpoint') {
    const interrupted = await run(({ record, settle }) => {
      push();
      create(true);
      writeFileSync(request.record, taskRecord('done', pr));
      commit('Record the original PR');
      push();
      prs[0].headRefOid = git(request.checkout, 'rev-parse', 'HEAD');
      record.status = 'aborted'; settle();
    });
    const pinned = prs[0].headRefOid;
    assert.equal(interrupted.publicationPR, undefined);
    assert.equal(interrupted.localLand.head, pinned);
    assert.equal(interrupted.state, 'aborted');
    const receipt = join(interrupted.attempt, 'sdk-outcome.json'), bytes = readFileSync(receipt);
    freshLand('interrupt-again', pinned);
    const later = await run(({ record, settle }) => {
      writeFileSync(request.record, taskRecord('done'));
      commit('Remove the TASK link after the pinned checkpoint');
      push();
      prs[0].headRefOid = git(request.checkout, 'rev-parse', 'HEAD');
      record.status = 'aborted'; settle();
    });
    // Model an older second interruption whose preflight did not preserve the PR pin.
    for (const { data } of entries.filter(({ data }) => data.attempt === later.attempt)) delete data.publicationPR;
    writeFileSync(join(later.attempt, 'sdk-outcome.json'), JSON.stringify(later));
    const descendant = later.localLand.head;
    freshLand('verify-pinned-pr', descendant);
    const originalPR = prepareStage(ctx, request, f.options);
    assert.equal(originalPR.publication.closeout.pr, pr);
    originalPR.publication.check();
    for (const isDraft of [true, false]) {
      Object.assign(prs[0], { url: pr.replace('/71', '/72'), isDraft });
      assert.throws(() => prepareStage(ctx, request, f.options), /recorded PR.*\/71/);
      assert.throws(() => originalPR.publication.check(), /recorded PR.*\/71/);
      const local = prepareStage(ctx, { ...request, role: 'reviewer', reviewBase: request.head }, f.options).publication.closeout;
      assert.deepEqual([local.state, local.localHead, local.head], ['local', head, descendant]);
    }
    Object.assign(prs[0], { url: pr, isDraft: true });
    const refused = await run(({ record, settle }) => {
      prs[0].url = pr.replace('/71', '/72');
      record.status = 'completed'; settle();
    });
    assert.match(refused.publicationError, /PR history reports.*\/72.*recorded PR.*\/71/);
    assert.equal(refused.publication, undefined);
    assert.equal(refused.publicationPR, pr);
    prs[0].url = pr;
    freshLand('deliver-pinned-pr', descendant);
    const delivered = await run(({ record, settle }) => { readyPR(); record.status = 'completed'; settle(); });
    assert.equal(delivered.publication?.pr, pr);
    assert.equal(delivered.publication?.head, prs[0].headRefOid);
    const finalHead = delivered.publication.head;
    freshLand('recheck-completed-history', finalHead);
    const cleanup = prepareStage(ctx, request, f.options);
    assert.equal(cleanup.publication.cleanupOnly, true);
    assert.match(cleanup.prompt, /Do not edit or close out the TASK, commit, push, change the PR/);
    // A completed receipt generated before checkpoint reconciliation also cannot bless a substitute.
    const deliveredReceipt = join(delivered.attempt, 'sdk-outcome.json'), deliveredBytes = readFileSync(deliveredReceipt);
    for (const { data } of entries.filter(({ data }) => data.attempt === delivered.attempt)) data.publicationPR = prs[0].url = pr.replace('/71', '/72');
    delivered.publication.pr = prs[0].url;
    writeFileSync(deliveredReceipt, JSON.stringify(delivered));
    assert.throws(() => prepareStage(ctx, { ...request, role: 'engineer' }, f.options), /conflicting original PR identities/);
    for (const { data } of entries.filter(({ data }) => data.attempt === delivered.attempt)) data.publicationPR = pr;
    delivered.publication.pr = prs[0].url = pr;
    writeFileSync(deliveredReceipt, deliveredBytes);
    // A redraft after completed delivery now anchors to that completed checkpoint.
    prs[0].isDraft = true;
    const redrafted = await run(({ record, settle }) => { record.status = 'aborted'; settle(); });
    assert.equal(redrafted.closeoutFrom, delivered.attempt);
    freshLand('finish-pinned-readiness', finalHead);
    const ready = await run(({ record, settle }) => { markReady(); record.status = 'completed'; settle(); });
    assert.deepEqual(ready.publication, delivered.publication);
    assert.deepEqual(readFileSync(receipt), bytes);
    assert.deepEqual([pushes, creates, ready.repairsUsed, ready.repairLimit], [4, 1, 0, 5]);
    return;
  }
  if (conflictingPR) {
    assert.match(first.publicationError, /competing open PR.*\/71/);
    assert.equal(first.publicationPR, undefined);
    assert.throws(() => prepareStage(ctx, request, f.options), /recorded PR.*\/72/);
    assert.equal(prepareStage(ctx, { ...request, role: 'reviewer', reviewBase: request.head }, f.options).publication.closeout.localHead, head);
    prs[0].url = pr.replace('/71', '/72');
    assert.throws(() => prepareStage(ctx, request, f.options), /reconcile the original readiness action/);
    assert.deepEqual([pushes, creates, first.repairsUsed], [1, 1, 0]);
    return;
  }
  if (uncertainReady) {
    const issue = scenario === 'unavailable ready refs' ? /could not verify origin/i : /PR head.*origin branch/i;
    assert.match(first.publicationError, issue);
    assert.equal(first.publicationPR, pr);
    assert.throws(() => prepareStage(ctx, request, f.options), issue);
    assert.equal(prepareStage(ctx, { ...request, role: 'reviewer', reviewBase: request.head }, f.options).publication.closeout.localHead, head);
    remoteUnavailable = false;
    if (!pushes) push();
  }
  if (sharedDrift || pushDrift) {
    const mismatch = sharedDrift ? /publication repository.*changed/i : /push destination.*does not match/i;
    assert.match(first.publicationError, mismatch);
    assert.throws(() => prepareStage(ctx, request, f.options), mismatch);
    const review = { ...request, role: 'reviewer', reviewBase: request.head };
    const local = prepareStage(ctx, review, f.options).publication.closeout;
    assert.deepEqual([local.state, local.repo, local.localHead, local.head], ['local', 'fixture/target', head, head]);
    assert.throws(() => prepareStage(ctx, { ...review, repairsUsed: 1 }, f.options), /repair-accounting-changed/);
    if (sharedDrift) git(root, 'remote', 'set-url', 'origin', 'git@github.com:fixture/target.git');
    else git(request.checkout, 'config', '--worktree', '--unset', 'remote.origin.pushurl');
  }
  if (sharedDrift) {
    // Simulate a trusted older settlement that pinned the wrong repo, then restore the fixture for the control.
    const bad = { ...first, localLand: { ...first.localLand, repo: 'fixture/other' } };
    const index = entries.findIndex(({ data }) => data === first);
    const receipt = join(first.attempt, 'sdk-outcome.json'), bytes = readFileSync(receipt);
    entries[index].data = bad;
    writeFileSync(receipt, JSON.stringify(bad));
    git(root, 'remote', 'set-url', 'origin', replacement);
    assert.throws(() => prepareStage(ctx, request, f.options), /original Build repository.*disagrees/i);
    const local = prepareStage(ctx, { ...request, role: 'reviewer', reviewBase: request.head }, f.options).publication.closeout;
    assert.equal(local.localHead, head);
    assert.match(local.issue, /original Build repository.*disagrees/i);
    entries[index].data = first;
    writeFileSync(receipt, bytes);
    git(root, 'remote', 'set-url', 'origin', original);
  }
  if (pushDrift || uncertainReady) {
    assert.throws(() => prepareStage(ctx, request, f.options), /reconcile the original readiness action/);
    assert.deepEqual([pushes, creates, first.repairsUsed], [1, 1, 0]);
    return;
  }
  if (!firstDraft) {
    const interrupted = await run(({ record, settle }) => {
      push();
      record.status = 'aborted'; settle();
    });
    assert.deepEqual(interrupted.closeoutLocal, first.localLand);
    assert.equal(interrupted.closeoutFrom, first.attempt);
    assert.equal(interrupted.state, 'aborted');
    assert.deepEqual([interrupted.repairsUsed, interrupted.repairLimit], [0, 5]);
    freshLand('continue-after-push');
  }
  const closeout = prepareStage(ctx, request, f.options).publication.closeout;
  assert.equal(closeout.state, firstDraft ? 'open' : 'branch-only');
  assert.equal(closeout.pr, firstDraft ? pr : undefined);
  const dropRead = retiredContinuation && scenario.endsWith('lost read');
  const dropHandoff = retiredContinuation && scenario.endsWith('restored handoff');
  let continuationHandoff;
  const delivered = await run(({ record, settle, signal }) => {
    if (!firstDraft) create(true);
    readyPR();
    if (retiredContinuation) {
      continuationHandoff = readFileSync(handoff);
      // Model Git retirement postconditions without touching Docker or a live forge.
      git(root, 'worktree', 'remove', request.checkout);
      remoteUnavailable = dropRead;
      if (dropHandoff) rmSync(handoff);
    }
    if (stoppedContinuation) interrupt({ record, settle, signal });
    else { record.status = 'completed'; settle(); }
  }, callerStop.signal);
  if (retiredContinuation) {
    const final = prs[0].headRefOid, ref = `refs/heads/${request.branch}`;
    const expected = { pr, head: final, branch: request.branch, baseBranch: 'develop' };
    assert.equal(delivered.closeoutFrom, first.attempt);
    assert.equal(delivered.landReadiness?.head, dropHandoff ? undefined : final);
    if (dropRead || dropHandoff) {
      assert.equal(delivered.reason, 'stage-publication-unverified');
      assert.match(delivered.publicationError, dropRead ? /could not verify origin/i : /reconcile the original readiness action/);
      assert.equal(delivered.localLand, undefined);
    } else if (stoppedContinuation) {
      assert.deepEqual([delivered.state, delivered.upstreamStatus, delivered.reason, delivered.admitted,
        delivered.executionSettled, delivered.publication, delivered.localLand],
      ['stopped', 'stopped', interruption, true, true, undefined, undefined]);
    } else assert.deepEqual(delivered.publication, expected);

    const file = join(root, '.runs/retired-continuation.jsonl');
    const sessionCwd = stoppedContinuation ? request.checkout : root;
    const header = { type: 'session', id: ctx.sessionManager.getSessionId(), cwd: sessionCwd };
    writeFileSync(file, [header, ...entries].map(row => JSON.stringify(row)).join('\n') + '\n');
    const resume = () => resolveBuild({ cwd: root, task: request.task, find: cwd => cwd === sessionCwd ? file : undefined });
    const receipts = [first, delivered].map(row => join(row.attempt, 'sdk-outcome.json'));
    const retained = receipts.map(path => readFileSync(path));
    const held = async issue => {
      const { closeout } = await resume();
      assert.equal(closeout.publication, undefined);
      assert.match(closeout.issue, issue);
    };
    if (dropRead) {
      await held(/could not verify origin/i);
      remoteUnavailable = false;
      rmSync(handoff); // The saved action does not depend on the handoff remaining readable.
    }
    if (dropHandoff) {
      await held(/no verified Land output/i);
      writeFileSync(handoff, continuationHandoff.toString().replace(delivered.attempt, first.attempt));
      await held(/no verified Land output/i);
      writeFileSync(handoff, continuationHandoff.toString().replace(pr, pr.replace('/71', '/72')));
      await held(/reconcile the original readiness action/i);
      writeFileSync(handoff, continuationHandoff);
    }
    assert.equal(git(root, 'rev-parse', ref), final);
    let retirements = 0;
    for (let i = 0; i < 2; i++) {
      const resumed = await resume();
      if (dropRead || dropHandoff || stoppedContinuation) {
        assert.deepEqual(resumed.closeout.publication, expected, resumed.closeout.issue);
        assert.equal(resumed.closeout.removed, true);
        assert.equal(resumed.checkout, request.checkout);
      } else assert.deepEqual(resumed.publication, { ...expected, removed: true });
      assert.equal(resumed.repairsUsed, 0);
      if (stoppedContinuation && git(root, 'for-each-ref', '--format=%(objectname)', ref)) {
        // Model the remaining Git effect, not the resource tool's ownership checks.
        git(root, 'update-ref', '-d', ref, final);
        retirements++;
      }
    }
    assert.equal(retirements, stoppedContinuation ? 1 : 0);
    if (scenario === 'continued draft retired') await expectRetirement(final);
    if (dropRead) {
      git(remote, 'update-ref', ref, first.localLand.head, final);
      prs[0].headRefOid = first.localLand.head;
      await held(/recorded PR|without a matching Land outcome/i);
      git(remote, 'update-ref', ref, final, first.localLand.head);
      prs[0].headRefOid = final;
      assert.equal(existsSync(handoff), false);
    } else assert.deepEqual(readFileSync(handoff), continuationHandoff);
    assert.deepEqual(receipts.map(path => readFileSync(path)), retained);
    assert.equal(existsSync(request.checkout), false);
    assert.ok(!git(root, 'worktree', 'list', '--porcelain').includes(request.checkout));
    assert.equal(git(root, 'for-each-ref', '--format=%(objectname)', ref), stoppedContinuation || scenario === 'continued draft retired' ? '' : final);
    assert.equal(git(root, 'ls-remote', remote, ref).split('\t')[0], final);
    assert.deepEqual([pushes, creates, readinessWrites, delivered.repairsUsed], [2, 1, 1, 0]);
    return;
  }
  assert.deepEqual([pushes, creates], [2, 1]);
  assert.equal(delivered.publication?.pr, pr, delivered.publicationError ?? delivered.reason);
  assert.equal(delivered.publication?.head, prs[0].headRefOid);
  const finalHead = delivered.publication.head;
  assert.equal(delivered.acceptance, false);
  assert.deepEqual([first, delivered].map(row => [row.repairsUsed, row.repairLimit]), [[0, 5], [0, 5]]);
  if (firstDraft) {
    prs[0].isDraft = true;
    freshLand('continue-redrafted-published-pr', finalHead);
    const readsBefore = [forgeReads, refReads];
    const retry = prepareStage(ctx, request, f.options);
    assert.equal(retry.publication.closeout.readinessOnly, true);
    assert.deepEqual([forgeReads, refReads], readsBefore.map(reads => reads + 1));
    assert.match(retry.prompt, /Do not commit, push or create a PR/);
    const stillDraft = await run(({ record, settle }) => { record.status = 'completed'; settle(); });
    assert.equal(stillDraft.reason, 'stage-publication-unverified');
    assert.match(stillDraft.publicationError, /exact draft PR/);
    assert.equal(stillDraft.publication, undefined);
    freshLand('finish-readiness', finalHead);
    const ready = await run(({ record, settle }) => {
      markReady();
      record.status = 'completed'; settle();
    });
    assert.deepEqual(ready.publication, delivered.publication);
    assert.equal(ready.landReadiness.attempt, ready.attempt);
    assert.deepEqual([pushes, creates, readinessWrites, ready.repairsUsed, ready.repairLimit], [2, 1, 2, 0, 5]);

    const file = join(root, '.runs/settled-build.jsonl');
    const header = { type: 'session', id: ctx.sessionManager.getSessionId(), cwd: root };
    writeFileSync(file, [header, ...entries].map(row => JSON.stringify(row)).join('\n') + '\n');
    const resume = () => resolveBuild({ cwd: root, task: request.task, find: () => file });
    const before = await resume();
    assert.deepEqual(before.publication, { ...ready.publication, removed: false });
    const action = readFileSync(handoff);
    const ref = `refs/heads/${request.branch}`;
    git(request.checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
      'commit', '--allow-empty', '-m', 'Keep local-only work after successful Land');
    const unique = git(request.checkout, 'rev-parse', 'HEAD');
    const heldSource = await resume();
    assert.deepEqual(heldSource.closeout.publication, ready.publication);
    assert.match(heldSource.closeout.localIssue, /local HEAD differs from the published head/i);
    assert.equal(heldSource.checkout, request.checkout);
    assert.ok(!heldSource.revisionReady && !heldSource.closeout.removed);

    freshLand('held-source-must-not-dispatch', unique);
    assert.throws(() => prepareStage(ctx, request, f.options), /checkout and published PR head disagree/i);
    assert.throws(() => prepareStage(ctx, { ...request, role: 'engineer' }, f.options), /checkout and published PR head disagree/i);
    const live = prs.pop();
    await assert.rejects(resume, /no longer the open PR/i);
    prs.push(live);
    remoteUnavailable = true;
    await assert.rejects(resume, /could not verify origin/i);
    remoteUnavailable = false;
    git(remote, 'fetch', '--no-write-fetch-head', request.checkout, unique);
    git(remote, 'update-ref', ref, unique, finalHead);
    live.headRefOid = unique;
    await assert.rejects(resume, /exact open PR head changed/i);
    git(remote, 'update-ref', ref, finalHead, unique);
    live.headRefOid = finalHead;

    git(request.checkout, 'switch', '--detach', unique);
    await assert.rejects(resume, /original checkout branch changed/i);
    git(request.checkout, 'switch', request.branch);
    git(request.checkout, 'reset', '--hard', delivered.head); // Same branch, but not descended from the publication.
    await assert.rejects(resume, /checkout does not contain the published head/i);
    git(request.checkout, 'reset', '--hard', unique);
    assert.deepEqual((await resume()).closeout, heldSource.closeout);
    assert.equal(git(request.checkout, 'rev-parse', 'HEAD'), unique);
    assert.equal(git(root, 'rev-parse', ref), unique);
    assert.equal(git(root, 'ls-remote', remote, ref).split('\t')[0], finalHead);
    assert.deepEqual(readFileSync(handoff), action);
    assert.deepEqual([pushes, creates, readinessWrites, heldSource.repairsUsed, heldSource.limit], [2, 1, 2, 0, 5]);
    git(request.checkout, 'reset', '--hard', finalHead); // Reset only the disposable fixture for the remaining cases.
  }
  freshLand('do-not-replay', finalHead);
  const cleanup = prepareStage(ctx, request, f.options);
  assert.equal(cleanup.publication.cleanupOnly, true);
  assert.match(cleanup.prompt, /Do not edit or close out the TASK, commit, push, change the PR/);
  if (firstDraft) {
    prs[0].isDraft = true;
    freshLand('redraft-with-unread-action', finalHead);
    let restoredLine;
    const previousHandoff = readFileSync(handoff);
    const unexplained = await run(({ record, settle }) => {
      markReady();
      restoredLine = readFileSync(handoff);
      writeFileSync(handoff, previousHandoff); // The action happened, but its handoff was lost.
      record.status = 'completed'; settle();
    });
    const hold = /reconcile the original readiness action/;
    freshLand('check-redraft-hold', finalHead);
    assert.throws(() => prepareStage(ctx, request, f.options), hold);
    assert.match(unexplained.publicationError, hold);
    assert.equal(unexplained.publication, undefined);
    assert.equal(unexplained.landReadiness, undefined);
    const local = prepareStage(ctx, { ...request, role: 'reviewer', reviewBase: finalHead }, f.options).publication;
    assert.equal(local.closeout.localHead, finalHead);
    local.check();
    assert.deepEqual(readFileSync(handoff), previousHandoff);
    // The exact attempt's evidence becomes readable; there is no new PR write or Land attempt.
    writeFileSync(handoff, restoredLine);
    assert.throws(() => prepareStage(ctx, request, f.options), /already verified.*only eligible cleanup/);
    const file = join(root, '.runs/build-session.jsonl');
    const header = { type: 'session', id: ctx.sessionManager.getSessionId(), cwd: root };
    writeFileSync(file, [header, ...entries].map(row => JSON.stringify(row)).join('\n') + '\n');
    const resume = () => resolveBuild({ cwd: root, task: request.task, find: () => file });
    const before = await resume();
    assert.deepEqual(before.closeout.publication, delivered.publication);
    assert.ok(!before.closeout.removed);

    const ref = `refs/heads/${request.branch}`;
    git(request.checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
      'commit', '--allow-empty', '-m', 'Keep local-only work in the registered checkout');
    const retainedHead = git(request.checkout, 'rev-parse', 'HEAD');
    const retained = await resume();
    assert.deepEqual(retained.closeout.publication, before.closeout.publication, retained.closeout.issue);
    const sourceHold = /local HEAD differs from the published head/i;
    assert.match(retained.closeout.localIssue, sourceHold);
    assert.ok(!retained.closeout.removed);
    const admitRetained = () => prepareStage(ctx, { ...request, head: retainedHead }, f.options);
    assert.throws(admitRetained, /already verified.*only eligible cleanup/);
    prs[0].isDraft = true;
    assert.throws(admitRetained, sourceHold);
    assert.equal((await resume()).closeout.publication, undefined);
    prs[0].isDraft = false;
    writeFileSync(handoff, previousHandoff);
    assert.throws(admitRetained, hold);
    assert.equal((await resume()).closeout.publication, undefined);
    writeFileSync(handoff, restoredLine);

    // Even if the branch and PR move together to the local commit, the saved action only verifies the old head.
    git(remote, 'fetch', '--no-write-fetch-head', request.checkout, retainedHead);
    git(remote, 'update-ref', ref, retainedHead, finalHead);
    prs[0].headRefOid = retainedHead;
    const drifted = await resume();
    assert.equal(drifted.closeout.publication, undefined);
    assert.match(drifted.closeout.issue, /head changed|not on the verified Land history/i);
    git(remote, 'update-ref', ref, finalHead, retainedHead);
    prs[0].headRefOid = finalHead;
    assert.deepEqual((await resume()).closeout.publication, before.closeout.publication);
    assert.equal(git(root, 'rev-parse', ref), retainedHead);
    assert.equal(git(request.checkout, 'rev-parse', 'HEAD'), retainedHead);
    assert.equal(git(root, 'ls-remote', remote, ref).split('\t')[0], finalHead);
    assert.deepEqual(readFileSync(handoff), restoredLine);
    assert.deepEqual([pushes, creates, readinessWrites, retained.repairsUsed, retained.limit], [2, 1, 3, 0, 5]);
    git(request.checkout, 'reset', '--hard', finalHead); // Reset only the disposable fixture for the remaining cases.

    // Reproduce the Git postconditions of guarded finish without touching Docker or a live forge.
    git(root, 'worktree', 'remove', request.checkout);
    git(root, 'update-ref', '-d', ref, finalHead);
    const after = await resume();
    assert.deepEqual(after.closeout?.publication, before.closeout.publication, after.closeout?.issue);
    assert.equal(after.closeout.removed, true);
    assert.equal(after.checkout, request.checkout);
    assert.equal(existsSync(request.checkout), false);
    assert.ok(!git(root, 'worktree', 'list', '--porcelain').includes(request.checkout));
    assert.equal(git(root, 'ls-remote', remote, ref).split('\t')[0], finalHead);

    const held = async issue => {
      const { closeout } = await resume();
      assert.match(closeout.issue, issue);
      assert.equal(closeout.publication, undefined);
    };
    writeFileSync(handoff, previousHandoff);
    await held(hold);
    writeFileSync(handoff, restoredLine);
    remoteUnavailable = true;
    await held(/could not verify origin/i);
    remoteUnavailable = false;
    prs[0].headRefOid = delivered.head;
    await held(/publication head is not on the verified Land history/i);
    prs[0].headRefOid = finalHead;
    prs[0].isDraft = true;
    await held(/retired.*draft/i);
    prs[0].isDraft = false;

    git(root, 'worktree', 'add', '--detach', request.checkout, finalHead);
    await held(/checkout does not own the original branch/i);
    assert.equal(git(request.checkout, 'rev-parse', 'HEAD'), finalHead);
    git(root, 'worktree', 'remove', request.checkout);
    const unique = git(root, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
      'commit-tree', `${finalHead}^{tree}`, '-p', finalHead, '-m', 'Keep local-only work');
    git(root, 'update-ref', ref, unique);
    await held(/retained local branch differs/i);
    assert.equal(git(root, 'rev-parse', ref), unique);
    git(root, 'update-ref', '-d', ref, unique);
    assert.deepEqual((await resume()).closeout.publication, before.closeout.publication);
    assert.equal(existsSync(request.checkout), false);
    assert.deepEqual([pushes, creates, readinessWrites, after.repairsUsed, after.limit], [2, 1, 3, 0, 5]);
    return;
  }
  assert.equal(git(request.checkout, 'rev-parse', 'HEAD'), finalHead);
});

test('an error reading final metadata preserves observed settlement without accepting the stage', async t => {
  const f = fixture(t, 'land');
  const e = engine(f, ({ record, session, settle }) => {
    session.sessionManager.getCwd = () => { throw new Error('unavailable final metadata'); };
    record.status = 'completed';
    settle();
  });
  const outcome = await runStage(e.pi, f.ctx, f.request, { registry: e.registry });
  assert.equal(outcome.executionSettled, true);
  assert.equal(outcome.state, 'error');
  assert.equal(outcome.reason, 'stage-finalization-failed');
  assert.equal(outcome.admitted, true);
  assert.equal(outcome.acceptance, false);
});
