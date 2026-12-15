import test from 'node:test';
import assert from 'node:assert/strict';
import { WorkflowAccess } from '../src/workflow/access.mjs';
import { randomUUID } from 'node:crypto';

const hasWorkflowSkill = name => ['build', 'land', 'qa', 'release', 'research', 'review', 'sync', 'work'].includes(name);
const entry = data => ({ type: 'custom', customType: 'fight-workflow-role-v2', data });

test('restore uses session-wide append order and a trusted launcher overrides historical roles', () => {
  const sessionId = randomUUID();
  const entries = [entry({ sessionId, role: 'land', launcher: null }), entry({ sessionId, role: 'reviewer', launcher: null })];
  assert.equal(WorkflowAccess.restore({ sessionId, entries }).role, 'reviewer');
  assert.equal(WorkflowAccess.restore({ sessionId, entries: entries.slice(0, 1), phase: 'review' }).role, 'reviewer');
  assert.equal(WorkflowAccess.restore({ sessionId, entries, phase: 'qa' }).role, 'qa');
  assert.equal(WorkflowAccess.restore({ sessionId, entries, phase: 'work' }).role, 'engineer');
  assert.throws(() => WorkflowAccess.restore({ sessionId, entries, phase: 'unknown' }), { code: 'unknown-workflow-role' });
});

test('forks, legacy or conflicting provenance cannot recover privilege without operator selection', () => {
  const sessionId = randomUUID(), parentId = randomUUID();
  for (const entries of [
    [entry({ sessionId: parentId, role: 'land', launcher: null })],
    [{ type: 'custom', customType: 'fight-workflow-role-v1', data: { role: 'land' } }],
    [entry({ sessionId, role: 'land', launcher: 'land' })],
    [entry({ sessionId, role: 'land' })],
    [entry({ sessionId, role: 'unknown', launcher: null })],
  ]) assert.equal(WorkflowAccess.restore({ sessionId, entries }).role, 'reviewer');
  assert.equal(WorkflowAccess.restore({ sessionId, entries: [], parentSession: '/parent/session.jsonl' }).role, 'reviewer');
  assert.equal(WorkflowAccess.restore({ sessionId, entries: [{ type: 'message' }] }).role, 'reviewer');
  assert.equal(WorkflowAccess.restore({ sessionId, entries: [] }).role, 'engineer');
  const fork = WorkflowAccess.restore({ sessionId, entries: [], parentSession: '/parent/session.jsonl' });
  fork.input('/skill:land TASK-00488', 'rpc', hasWorkflowSkill); assert.equal(fork.role, 'reviewer');
  fork.input('/skill:land TASK-00488', 'interactive', hasWorkflowSkill);
  assert.equal(WorkflowAccess.restore({ sessionId, entries: [entry(fork.checkpoint(sessionId))], parentSession: '/parent/session.jsonl' }).role, 'land');
});

test('Only an empty native Build selection in the original project can be ignored after settlement', () => {
  const sessionId = randomUUID(), checkpoint = randomUUID(), task = 'TASK-00711', cwd = '/project';
  const target = '/project/linked', access = new WorkflowAccess('local', { checkout: cwd });
  access.input('/skill:build ' + task, 'interactive', hasWorkflowSkill);
  const original = access.checkpoint(sessionId);
  const role = data => ({ type: 'custom', customType: 'fight-workflow-role-v3', data });
  const empty = { sessionId, role: 'qa', launcher: null, skill: 'build', taskId: null, checkout: cwd, mode: 'default' };
  const resume = (patch, settled = true) => {
    const entries = [role(original), { id: checkpoint }, role({ ...empty, ...patch }), role(empty)];
    const current = WorkflowAccess.restore({ entries, sessionId, checkout: cwd });
    current.resumeBuild({ entries, sessionId, checkpoint, task, target, cwd, settled }, hasWorkflowSkill, () => {});
    return current.checkpoint(sessionId);
  };
  assert.deepEqual(resume({}), original);
  assert.throws(() => resume({}, false), /conflicts/);
  for (const patch of [{ taskId: 'TASK-00712' }, { checkout: target }, { sessionId: randomUUID() },
    { nativeCheckout: 'explicit' }, { boundBuild: checkpoint }, { mode: 'status' }, { launcher: 'qa' }]) {
    assert.throws(() => resume(patch), /conflicts/);
  }
});

test('Build re-entry preserves the original checkout and refuses conflicting assignment history', () => {
  const sessionId = randomUUID(), checkpoint = randomUUID(), task = 'TASK-00711', cwd = '/project';
  const target = '/project/linked checkout';
  const original = new WorkflowAccess('local', { checkout: cwd });
  const hasSkill = name => name === 'ask' || hasWorkflowSkill(name);
  original.input(`/skill:build ${task} --checkout "${target}"`, 'interactive', hasSkill);
  const roleEntry = access => ({ type: 'custom', customType: 'fight-workflow-role-v3', data: access.checkpoint(sessionId) });
  const evidence = [roleEntry(original), { id: checkpoint }];
  const restore = (entries, phase) => WorkflowAccess.restore({ phase, checkout: cwd, entries, sessionId });
  const resume = (access, entries, persist) => access.resumeBuild({ entries, sessionId, checkpoint, task, target, cwd }, hasSkill, persist);
  // Emulate an old session that recorded the question's first word as its TASK.
  const inspect = new WorkflowAccess('local', { checkout: cwd, taskId: 'why' });
  inspect.select('ask');
  const readOnly = [...evidence, roleEntry(inspect)];
  const reopened = restore(readOnly);
  let saved;
  resume(reopened, readOnly, role => { saved = reopened.checkpoint(sessionId, role); });
  assert.deepEqual(saved, original.checkpoint(sessionId));
  assert.equal(reopened.checkout, target);
  const other = restore(evidence);
  other.input(`/skill:work ${task}`, 'interactive', hasSkill);
  const conflict = [...evidence, roleEntry(other), roleEntry(inspect)];
  const neverPersist = () => assert.fail('Conflicting selection was persisted');
  assert.throws(() => resume(restore(conflict), conflict, neverPersist), /conflicts with a later assignment/);
  assert.throws(() => resume(restore(readOnly, 'review'), readOnly, neverPersist), /selection is missing or conflicts/);

  const replacement = '/project/replacement';
  const resumeMerged = (options, persist = neverPersist) => restore(readOnly).resumeBuild({
    entries: readOnly, sessionId, checkpoint, task, target, cwd, ...options,
  }, hasSkill, persist);
  assert.equal(resumeMerged({ prepare: () => undefined }), false); // Reporting does not replace the explicit checkout.
  const prepare = authorize => { authorize(replacement); return replacement; };
  assert.throws(() => resumeMerged({ prepare }), /explicitly restricted.*--checkout.*replacement/);
  assert.throws(() => resumeMerged({ prepare, requestedCheckout: target }), /requested checkout does not match/);
  for (const selection of [{ requestedCheckout: replacement }, { recordedCheckout: replacement }]) {
    let bound;
    assert.equal(resumeMerged({ prepare, ...selection }, () => { bound = true; }), true);
    assert.equal(bound, true);
  }
});

test('selection is persisted before authority changes and failed persistence cannot promote writes', () => {
  const access = new WorkflowAccess('review');
  const revision = access.revision;
  assert.throws(() => access.select('land', () => { throw Error('Cannot persist'); }), /Cannot persist/);
  assert.equal(access.role, 'reviewer'); assert.equal(access.revision, revision);
  let persisted;
  access.input('/skill:land TASK-00488', 'interactive', hasWorkflowSkill, role => { persisted = role; assert.equal(access.role, 'reviewer'); });
  assert.equal(persisted, 'land'); assert.equal(access.role, 'land'); assert.equal(access.revision, revision + 1);
});

test('loaded standalone skills never select or persist workflow authority', () => {
  const access = new WorkflowAccess('local', { checkout: '/project/linked' });
  const sessionId = randomUUID();
  const hasSkill = name => ['job-search', 'job-search2', 'review'].includes(name);
  let count = 0;
  const persist = () => count++;
  const invoke = text => access.input(text, 'interactive', hasSkill, persist);
  const unchanged = () => {
    const before = access.checkpoint(sessionId), previousCount = count;
    for (const command of ['/skill:job-search Demo', '/skill:job-search2']) {
      assert.equal(invoke(command), undefined);
      assert.deepEqual(access.checkpoint(sessionId), before);
      assert.equal(count, previousCount);
    }
  };
  unchanged();
  assert.equal(invoke('/skill:review TASK-00586 --checkout /project/selected'), true);
  assert.equal(count, 1);
  unchanged();
});

test('questions preserve the current role, TASK, mode and checkout across restart', () => {
  const sessionId = randomUUID(), checkout = '/project';
  for (const selection of ['work TASK-00586', 'review TASK-00586', 'qa TASK-00586', 'land TASK-00586',
    'sync TASK-00586', 'build TASK-00586', 'writing-for-agents', 'research EPIC-00006 query', 'release v0.4.0 status']) {
    const access = new WorkflowAccess('local', { checkout });
    access.input('/skill:' + selection, 'interactive', () => true);
    const data = access.checkpoint(sessionId), revision = access.revision;
    for (const question of ['ask TASK-10000 --checkout relative', 'what what pilot?']) {
      access.input('/skill:' + question, 'interactive', () => true, () => assert.fail('Unexpected question checkpoint'));
      assert.equal(access.revision, revision);
      assert.deepEqual(access.checkpoint(sessionId), data);
    }
    const entries = [{ type: 'custom', customType: 'fight-workflow-role-v3', data }];
    assert.deepEqual(WorkflowAccess.restore({ sessionId, checkout, entries }).checkpoint(sessionId), data);
  }
});

test('skill availability and reserved input are validated before persisting', () => {
  const access = new WorkflowAccess('review');
  const neverPersist = () => assert.fail('Unexpected checkpoint');
  for (const text of ['/skill:work TASK-00586', '/skill:not-loaded', '/skill:work\tTASK-00586']) {
    assert.throws(() => access.input(text, 'interactive', () => false, neverPersist), { code: 'workflow-skill-not-loaded' });
  }
  for (const hasSkill of [hasWorkflowSkill, () => false]) {
    assert.throws(() => access.input('/skill:sync', 'interactive', hasSkill, neverPersist), { code: 'workflow-subject-required' });
  }
  assert.equal(access.skill, 'review');
});

test('operator workflow selections bind responsibilities without model or RPC promotion', () => {
  const access = new WorkflowAccess('review');
  for (const source of ['extension', 'rpc']) access.input('/skill:work TASK-00001', source, hasWorkflowSkill);
  assert.equal(access.role, 'reviewer');
  access.input('/skill:work TASK-00001', 'interactive', hasWorkflowSkill);
  assert.equal(access.role, 'engineer');
  access.input('/skill:qa TASK-00001', 'interactive', hasWorkflowSkill);
  assert.equal(access.role, 'qa');
  access.select('land');
  assert.equal(access.role, 'land');
  for (const value of ['anything', 'constructor', '__proto__']) {
    assert.throws(() => access.select(value), { code: 'unknown-workflow-role' });
    assert.throws(() => new WorkflowAccess(value), { code: 'unknown-workflow-role' });
  }
  assert.equal(new WorkflowAccess('Senior Engineer').role, 'reviewer');
  assert.equal(new WorkflowAccess('QA-Engineer').role, 'qa');
  assert.equal(new WorkflowAccess('Release Manager').role, 'land');
});

test('workflow checkpoints preserve subject, selected checkout and query/status effects', () => {
  const sessionId = randomUUID();
  const access = new WorkflowAccess('local', { checkout: '/project/linked' });
  access.input('/skill:build TASK-00586 --checkout /project/selected', 'interactive', hasWorkflowSkill);
  const restore = () => WorkflowAccess.restore({ sessionId, entries: [{ type: 'custom',
    customType: 'fight-workflow-role-v3', data: access.checkpoint(sessionId) }] });
  assert.equal(restore().skill, 'build'); assert.equal(restore().role, 'qa');
  assert.equal(restore().taskId, 'TASK-00586'); assert.equal(restore().checkout, '/project/selected');
  access.input('/skill:research EPIC-00006 query', 'interactive', hasWorkflowSkill);
  assert.equal(restore().mode, 'query'); assert.equal(restore().role, 'reviewer');
  access.input('/skill:release v0.4.0 status', 'interactive', hasWorkflowSkill);
  assert.equal(restore().taskId, '0.4.0'); assert.equal(restore().mode, 'status');
  assert.throws(() => access.input('/skill:release not-a-version', 'interactive', hasWorkflowSkill), { code: 'workflow-subject-required' });
  assert.throws(() => access.input('/skill:work TASK-00586 --checkout relative', 'interactive', hasWorkflowSkill), { code: 'workflow-checkout-required' });
  assert.equal(restore().skill, 'release');
});

test('Build reads the TASK and mode outside the checkout path', () => {
  const access = new WorkflowAccess('local', { checkout: '/project/linked' });
  const invoke = args => access.input(`/skill:build ${args}`, 'interactive', hasWorkflowSkill);
  for (const [args, taskId, checkout, mode] of [
    ['TASK-00586 --checkout /project/status', 'TASK-00586', '/project/status', 'default'],
    ['TASK-00586 --checkout "/project with spaces/query"', 'TASK-00586', '/project with spaces/query', 'default'],
    ['TASK-00586 status --checkout /project/trace', 'TASK-00586', '/project/trace', 'status'],
    ['--checkout /project/TASK-00586/status', null, '/project/TASK-00586/status', 'default'],
  ]) {
    assert.equal(invoke(args), true);
    assert.deepEqual({ taskId: access.taskId, checkout: access.checkout, mode: access.mode }, { taskId, checkout, mode });
  }
  assert.throws(() => invoke('TASK-00586 --checkout relative/status'), { code: 'workflow-checkout-required' });
  assert.throws(() => invoke('TASK-00586 --checkout'), { code: 'workflow-checkout-required' });
  assert.throws(() => invoke('TASK-00586 --checkout /project/main --checkout /project/other'), { code: 'workflow-checkout-required' });
});

test('writing-for-agents selects only an explicit TASK and plain approval does not change the selection', () => {
  const sessionId = randomUUID();
  const access = new WorkflowAccess('local', { checkout: '/project/main' });
  let checkpoint;
  const persist = role => { checkpoint = access.checkpoint(sessionId, role); };
  const invoke = text => access.input(text, 'interactive', name => name === 'writing-for-agents', persist);
  for (const [request, taskId, checkout = '/project/main'] of [
    ['I want to draft a TASK', null],
    ['I want to discuss TICKET-00077', null],
    ['I want to discuss TASK-00077', 'TASK-00077'],
    ['I want to draft a TASK --checkout /project/TASK-00042', null, '/project/TASK-00042'],
  ]) {
    assert.equal(invoke(`/skill:writing-for-agents ${request}`), true);
    assert.equal(access.taskId, taskId);
    const before = checkpoint;
    assert.equal(invoke('write it'), undefined);
    assert.equal(checkpoint, before);
    assert.deepEqual(access.checkpoint(sessionId), before);
    const restored = WorkflowAccess.restore({ sessionId, entries: [{ type: 'custom',
      customType: 'fight-workflow-role-v3', data: checkpoint }] });
    assert.equal(restored.skill, 'writing-for-agents');
    assert.equal(restored.role, 'reviewer');
    assert.equal(restored.taskId, taskId);
    assert.equal(restored.checkout, checkout);
  }
});

test('Land selects planning work by description or record without borrowing an ID from the checkout path', () => {
  const checkout = '/project/TASK-00042';
  const access = new WorkflowAccess('local', { checkout });
  for (const [request, expected] of [
    ['publish the updated roadmap', null],
    ['record cancellation of TICKET-00077', 'TICKET-00077'],
    ['TASK-00089', 'TASK-00089'],
  ]) {
    assert.equal(access.input(`/skill:land ${request} --checkout ${checkout}`, 'interactive', hasWorkflowSkill), true);
    assert.equal(access.skill, 'land');
    assert.equal(access.taskId, expected);
    assert.equal(access.checkout, checkout);
  }
});

test('release assessors select and restore a version and explicit checkout', () => {
  const sessionId = randomUUID(), checkout = '/Users/john/Projects/Fight/fight-common';
  const access = new WorkflowAccess('local', { checkout: '/project/provider' });
  for (const [skill, role] of [['review', 'reviewer'], ['qa', 'qa']]) {
    for (const version of ['', '1.4', '../1.4.2', 'TASK-00139']) {
      assert.throws(() => access.input(`/skill:${skill} release ${version} --checkout ${checkout}`, 'interactive', hasWorkflowSkill),
        { code: 'workflow-subject-required' });
    }
    assert.equal(access.input(`/skill:${skill} release 1.4.2 --checkout ${checkout}`, 'interactive', hasWorkflowSkill), true);
    const restored = WorkflowAccess.restore({ sessionId, entries: [{ type: 'custom',
      customType: 'fight-workflow-role-v3', data: access.checkpoint(sessionId) }] });
    for (const workflow of [access, restored]) {
      assert.equal(workflow.role, role);
      assert.equal(workflow.skill, skill);
      assert.equal(workflow.taskId, 'release 1.4.2');
      assert.equal(workflow.checkout, checkout);
    }
    assert.equal(access.input(`/skill:${skill} TASK-00139`, 'interactive', hasWorkflowSkill), true);
    assert.equal(access.taskId, 'TASK-00139');
  }
  assert.throws(() => access.input('/skill:build release 1.4.2', 'interactive', hasWorkflowSkill), { code: 'workflow-subject-required' });
});

test('Sync defaults to isolated checkout resolution and preserves explicit checkout selection', () => {
  const sessionId = randomUUID();
  const checkout = '/project/main';
  const access = new WorkflowAccess('local', { checkout });
  const restore = (cwd = checkout) => WorkflowAccess.restore({ sessionId, checkout: cwd, entries: [{
    type: 'custom', customType: 'fight-workflow-role-v3', data: access.checkpoint(sessionId),
  }] });

  access.input('/skill:sync TASK-00139 --checkout /project/previous', 'interactive', hasWorkflowSkill);
  assert.equal(restore().checkout, '/project/previous');
  access.input('/skill:sync TASK-00139', 'interactive', hasWorkflowSkill);
  const resumed = restore();
  assert.equal(resumed.skill, 'sync');
  assert.equal(resumed.taskId, 'TASK-00139');
  assert.equal(resumed.checkout, null);
  assert.equal(restore('/other/project').skill, 'review');
  resumed.input('/skill:work TASK-00139', 'interactive', hasWorkflowSkill);
  assert.equal(resumed.checkout, null);
});

test('Confirmed Build return preserves the original checkout policy for merged reopening', () => {
  const sessionId = randomUUID(), checkpoint = randomUUID(), task = 'TASK-00711', cwd = '/project';
  const target = '/project/linked', replacement = '/project/new';
  for (const kind of [null, 'default', 'explicit']) {
    const access = new WorkflowAccess('local', { checkout: cwd });
    const entries = [];
    const remember = role => entries.push({ type: 'custom', customType: 'fight-workflow-role-v3', data: access.checkpoint(sessionId, role) });
    access.input('/skill:build ' + task, 'interactive', hasWorkflowSkill, remember, kind ? { checkout: target, kind } : undefined);
    entries.push({ id: checkpoint });
    access.input('/skill:land', 'interactive', hasWorkflowSkill, remember);
    const options = { entries, sessionId, checkpoint, task, target, cwd };
    access.resumeBuild({ ...options, returnToBuild: 'confirmed' }, hasWorkflowSkill, remember);
    const settled = randomUUID();
    entries.push({ id: settled });
    const reopen = () => access.resumeBuild({ ...options, checkpoint: settled,
      prepare: authorize => { authorize(replacement); return replacement; } }, hasWorkflowSkill, remember);
    if (kind === 'explicit') assert.throws(reopen, /explicitly restricted/);
    else { assert.equal(reopen(), true); assert.equal(access.checkout, replacement); }
  }
});
