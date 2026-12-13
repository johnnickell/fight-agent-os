import assert from 'node:assert/strict';
import { createHash, randomUUID } from 'node:crypto';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { test } from 'node:test';
import { isDeepStrictEqual } from 'node:util';
import { inventoryRuns } from '../../src/run-inventory.mjs';

// Hand count: seven outcome examples, eight attempts in the first run, two
// overlapping timed stages (10+10 minutes of stage time, 15 on the clock).
// The measured elapsed run is 20 minutes, wait union is 4, worker effort is 12.
const minute = 60_000, project = 'project-one', task = 'TASK-00737';
const revision = '1'.repeat(40), newer = '2'.repeat(40);
const run = randomUUID(), first = randomUUID(), resumed = randomUUID(), secret = randomUUID();
const at = n => `2026-05-14T12:${String(n).padStart(2, '0')}:00Z`;
const scope = { project, from: '2026-05-14T14:00:00+02:00', to: at(30) };
const identity = { project, task, run, revision };
const index = [], storage = new Map();
function add(locator, source, subject, data, extra = {}) {
  index.push({ ...identity, runStartedAt: at(0), ...subject, source, locator });
  storage.set(locator, { status: 'available', data: { ...identity, ...subject, receipt: locator, ...data }, ...extra });
}
const engine = { attempt: '01-engineer' };
const reviewer = { attempt: '02-reviewer', revision: newer };
const base = '/fixture/project-one', native = `${base}/.runs/build/${task}/${run}`;
add('run', 'index', {}, { outcome: 'successful', start: at(0), end: at(20) });
add('worker', 'handoff', engine, { stage: 'engineer', start: at(0), end: at(10), wait: [[at(2), at(4)]],
  metrics: { workerMs: 7 * minute, fresh: 1, unaffected: 1, repeated: 1, extraPrompts: 2, requiredDecisions: 1,
    avoidableInterventions: 1, blockedActions: 1 } });
add('sdk', 'sdk', engine, {}, { evidenceBase: base, data: { task, head: revision, base, attempt: `${native}/01-engineer`,
  context: `${native}/context.md`, route: 'upstream-sdk-stage', workflow: 'build', role: 'engineer', state: 'completed',
  executionSettled: true, session: first, admitted: true } });
const estimate = { kind: 'estimate', currency: 'USD', amount: 0.05, basis: 'provider-model:rate-card-202605' };
add('usage-a', 'usage', engine, { receipt: 'provider-call-1', sessions: [first], metrics: { tokens: 42 }, cost: estimate });
add('usage-a-copy', 'usage', engine, { receipt: 'provider-call-1', sessions: [resumed], metrics: { tokens: 42 }, cost: estimate });
add('usage-b', 'usage', engine, { sessions: [resumed], metrics: { tokens: 8 }, cost: { kind: 'measured', currency: 'USD', amount: 0.01 } });
add('review-time', 'handoff', reviewer, { stage: 'reviewer', start: at(5), end: at(15),
  wait: [[at(3), at(6)]], metrics: { workerMs: 5 * minute, reused: 1, skipped: 1, retries: 0 } });
const review = `---\nreview_handoff_version: 3\ntask: ${task}\nhead_commit: ${newer}\nverdict: accept\n---\nPrivate prose`;
add('review', 'review', reviewer, {}, { data: review, boundDigest: createHash('sha256').update(review).digest('hex') });
add('qa', 'qa', { attempt: '03-qa', revision: newer }, { start: at(9), stage: 'qa', disposition: 'INCOMPLETE' });
add('retry', 'sdk', { attempt: '04-engineer', revision: newer }, {}, { evidenceBase: base, data: {
  task, head: newer, base, attempt: `${native}/04-engineer`, context: `${native}/context.md`, route: 'upstream-sdk-stage',
  workflow: 'build', role: 'engineer', state: 'aborted', reason: 'timeout', executionSettled: true, repair: true } });
add('ci-first', 'ci', { attempt: '901:1', revision: newer }, {}, { data: { databaseId: 901, attempt: 1,
  headSha: newer, status: 'completed', conclusion: 'failure', runStartedAt: at(8), updatedAt: at(15) } });
add('ci-rerun', 'ci', { attempt: '901:2', revision: newer }, {}, { data: { databaseId: 901, attempt: 2,
  headSha: newer, status: 'completed', conclusion: 'success', runStartedAt: at(15), completedAt: at(19) } });
add('pending', 'ci', { attempt: '902:1', revision: newer }, {}, { data: { databaseId: 902, attempt: 1,
  headSha: newer, status: 'in_progress' } });
add('land', 'handoff', { attempt: '05-land', revision: newer }, { stage: 'land', outcome: 'cancelled' });
for (const outcome of ['failed', 'cancelled', 'interrupted', 'abandoned', 'active', 'unknown']) {
  const bounds = outcome === 'abandoned' ? { runStartedAt: '2026-05-13T12:00:00Z', runEndedAt: at(1) } : {};
  add(`run-${outcome}`, 'index', { run: `run-${outcome}`, ...bounds }, { outcome });
}
add('other', 'index', { project: 'project-two' }, { outcome: 'failed' });
add('until-boundary', 'index', { runStartedAt: at(30), run: 'outside' }, {});
add('older-ongoing', 'index', { run: 'older', runStartedAt: '2026-05-13T12:00:00Z' }, {});
for (const status of ['expired', 'absent', 'inaccessible', 'exception']) {
  add(`${secret}:${status}`, 'usage', { run: `${secret}:${status}`, attempt: secret }, {}, { status });
}
index.push({ ...index[1] });
const read = [], fetched = [];
const supplier = {
  discover: async () => ({ refs: index, complete: false, gaps: { inaccessible: 1 } }),
  read: async ({ locator }) => {
    read.push(locator);
    const entry = storage.get(locator);
    if (entry.status === 'exception') throw new Error(`Protected ${secret}`);
    // The locator was indexed, but the grant can be revoked before payload access.
    if (entry.status !== 'available') return { status: entry.status };
    fetched.push(locator);
    return entry;
  },
};
const report = await inventoryRuns(scope, supplier);
assert.equal(report.runCount, 7);
assert.equal(report.attemptCount, 8);
assert.ok(Object.values(report.runOutcomes).every(value => value === 1));
assert.deepEqual(report.attemptOutcomes, { successful: 2, failed: 1, cancelled: 1, interrupted: 1, abandoned: 0, active: 1, unknown: 2 });
assert.deepEqual(report.coverage, { absent: 1, inaccessible: 2, expired: 1, unavailable: 1, invalid: 0, unplaced: 1, conflicting: 0, incompleteIndex: 1 });
assert.equal(report.discoveryComplete, false);
assert.equal(report.selectedEvidence - report.availableEvidence, 4);
assert.ok(!JSON.stringify(report).includes(secret));
assert.ok(!JSON.stringify(report).includes('Private prose'));
assert.ok(!JSON.stringify(report).includes(base));
assert.ok(['other', 'until-boundary', 'older-ongoing'].every(locator => !read.includes(locator)));
assert.equal(read.filter(locator => locator === 'worker').length, 1);
assert.ok(read.includes(`${secret}:inaccessible`));
assert.ok(fetched.every(locator => !locator.includes(secret)));
const row = report.runs.find(item => item.run === run);
assert.equal(row.elapsedMs, 20 * minute);
assert.equal(row.attemptsWithElapsed, 3);
assert.equal(row.observedStageWallMs, 19 * minute); // 15-minute stage union plus the 4-minute CI rerun.
assert.equal(row.observedWaitMs, 4 * minute);
assert.equal(row.attemptsWithWait, 2);
assert.deepEqual(row.revisions, [revision, newer]);
assert.deepEqual(row.sessions, []);
assert.equal(row.attempts.find(item => item.stage === 'qa').elapsedMs, null);
assert.deepEqual(row.attempts.find(item => item.stage === 'qa').dispositions, ['INCOMPLETE']);
assert.deepEqual(row.attempts.find(item => item.stage === 'reviewer').dispositions, ['accept']);
const actual = row.attempts.find(item => item.revision === revision);
assert.deepEqual(actual.sessions, [first, resumed].sort());
assert.equal(actual.metrics.retries, null);
assert.equal(actual.metrics.extraPrompts, 2);
assert.equal(actual.metrics.blockedActions, 1);
assert.equal(actual.metrics.requiredDecisions, 1);
assert.equal(actual.metrics.avoidableInterventions, 1);
assert.deepEqual(report.stages.engineer.metrics.tokens, { observed: 50, attemptsWithData: 1 });
assert.deepEqual(report.stages.engineer.metrics.retries, { observed: 1, attemptsWithData: 1 });
assert.deepEqual(report.stages.reviewer.metrics.retries, { observed: 0, attemptsWithData: 1 });
assert.deepEqual(report.stages.engineer.costs, [{ ...estimate, receipts: 1 },
  { kind: 'measured', currency: 'USD', amount: 0.01, receipts: 1 }]);
assert.equal(report.stages.engineer.metrics.workerMs.observed + report.stages.reviewer.metrics.workerMs.observed, 12 * minute);
assert.deepEqual([actual.metrics.fresh, actual.metrics.repeated, actual.metrics.unaffected,
  report.stages.reviewer.metrics.reused.observed, report.stages.reviewer.metrics.skipped.observed], [1, 1, 1, 1, 1]);

const explicit = { project, refs: [{ task, run, revision, attempt: engine.attempt }] };
const exact = await inventoryRuns(explicit, { ...supplier, discover: async () => ({ complete: true, refs: [...index].reverse() }) });
assert.equal(exact.discoveryComplete, true);
assert.equal(exact.runCount, 1);
assert.equal(exact.attemptCount, 1);
assert.deepEqual(exact.runs[0].attempts[0], actual);
const both = await inventoryRuns(scope, { ...supplier, discover: async () => ({ refs: [...index].reverse(), complete: false, gaps: { inaccessible: 1 } }) });
assert.deepEqual(both, report);

// Equal accounting keys with conflicting values are not picked by list order.
storage.get('usage-a-copy').data.metrics.tokens = 7;
storage.get('usage-a-copy').data.privateNotes = secret;
const conflict = await inventoryRuns(explicit, supplier);
assert.equal(conflict.coverage.conflicting, 1);
assert.equal(conflict.stages.engineer.metrics.tokens.observed, 8);
// Independent report must match the attempt's authorized digest, even at the same TASK and revision.
storage.get('review').boundDigest = '0'.repeat(64);
const mismatch = await inventoryRuns(scope, supplier);
assert.equal(mismatch.coverage.invalid, 1);
assert.deepEqual(mismatch.runs.find(item => item.run === run).attempts.find(item => item.stage === 'reviewer').dispositions, []);
await assert.rejects(inventoryRuns({ project, from: '2026-05-14T12:00:00', to: at(30) }, supplier), /timezone/);
await assert.rejects(inventoryRuns({ project, from: '2026-02-30T12:00:00Z', to: at(30) }, supplier), /timezone/);
test('the window selects a run, not individual receipts', async () => {
  const start = '2026-05-14T11:00:00Z';
  const refs = [
    { ...identity, source: 'index', locator: 'open-run', runStartedAt: start, observedAt: at(5) },
    { ...identity, ...reviewer, source: 'usage', locator: 'late-usage', observedAt: at(30) },
    { ...identity, source: 'handoff', locator: 'late-unknown-time', attempt: 'other-engineer' },
    { ...identity, source: 'usage', locator: 'other-task', task: 'TASK-00738', runStartedAt: at(30) },
  ];
  const data = {
    'open-run': { outcome: 'active', start },
    'late-usage': { stage: 'reviewer', metrics: { tokens: 50 } },
    'late-unknown-time': { stage: 'engineer' },
  };
  const checked = [];
  const actual = await inventoryRuns({ project, from: at(0), to: at(15) }, {
    discover: async () => ({ refs: [...refs].reverse(), complete: true }),
    read: async ({ locator, ...subject }) => {
      checked.push(locator);
      if (locator === 'late-unknown-time') return { status: 'inaccessible' };
      return { status: 'available', data: { ...subject, receipt: locator, ...data[locator] } };
    },
  });
  assert.equal(actual.runCount, 1);
  assert.equal(actual.attemptCount, 1);
  assert.equal(actual.runs[0].elapsedMs, null);
  assert.deepEqual(actual.runs[0].revisions, [revision, newer]);
  assert.deepEqual(actual.stages.reviewer.metrics.tokens, { observed: 50, attemptsWithData: 1 });
  assert.equal(actual.coverage.unplaced, 0);
  assert.equal(actual.coverage.inaccessible, 1);
  assert.deepEqual(checked.sort(), ['late-unknown-time', 'late-usage', 'open-run']);
});

test('window placement joins only compatible bounds for the same project, TASK and run', async () => {
  const start = '2026-05-14T11:00:00Z', end = '2026-05-14T13:00:00Z';
  const started = { ...identity, source: 'index', locator: 'split-start', runStartedAt: start };
  const ended = { ...identity, revision: newer, source: 'index', locator: 'split-end', runEndedAt: end };
  async function measure(refs, expectedReads, window = { project, from: at(0), to: at(30) }) {
    const reads = [];
    const result = await inventoryRuns(window, {
      discover: async () => ({ refs, complete: true }),
      read: async ({ locator, ...subject }) => {
        reads.push(locator);
        return { status: 'available', data: { ...subject, receipt: locator,
          ...(locator === 'split-start' ? { start } : { end, outcome: 'successful' }) } };
      },
    });
    assert.deepEqual(reads.sort(), expectedReads.toSorted());
    return result;
  }
  for (const refs of [[started, ended], [ended, started]]) {
    const selected = await measure(refs, ['split-start', 'split-end']);
    assert.equal(selected.discoveryComplete, true);
    assert.equal(selected.runCount, 1);
    assert.equal(selected.runs[0].outcome, 'successful');
    assert.equal(selected.runs[0].elapsedMs, 120 * minute);
    assert.deepEqual(selected.runs[0].revisions, [revision, newer]);
  }
  for (const subject of [{ project: 'project-two' }, { task: 'TASK-00738' }, { run: 'other-run' }]) {
    const separate = await measure([started, { ...ended, ...subject }], []);
    assert.equal(separate.runCount, 0);
    assert.ok(separate.coverage.unplaced > 0);
  }
  for (const boundary of [{ from: end, to: '2026-05-14T14:00:00Z' }, { from: '2026-05-14T10:00:00Z', to: start }]) {
    const outside = await measure([started, ended], [], { project, ...boundary });
    assert.equal(outside.runCount, 0);
    assert.equal(outside.discoveryComplete, true);
  }
  const otherEnd = { ...ended, locator: 'conflicting-end', runEndedAt: at(5) };
  for (const refs of [[started, ended, otherEnd], [otherEnd, { ...ended, runStartedAt: start }, started]]) {
    const contradictory = await measure(refs, []);
    assert.equal(contradictory.runCount, 0);
    assert.equal(contradictory.coverage.conflicting, 1);
    assert.equal(contradictory.discoveryComplete, false);
  }
  const inverted = await measure([{ ...started, runStartedAt: at(10) }, otherEnd], []);
  assert.equal(inverted.runCount, 0);
  assert.equal(inverted.coverage.invalid, 1);
});

test('a completion strictly inside the window places a run without a known start', async () => {
  const ended = { ...identity, source: 'index', locator: 'end-only', runEndedAt: at(15) };
  const denied = randomUUID();
  const reads = [];
  const actual = await inventoryRuns(scope, {
    discover: async () => ({ complete: true, refs: [ended,
      { ...ended, run: denied, locator: denied },
      { ...ended, run: 'at-open', locator: 'at-open', runEndedAt: at(0) },
      { ...ended, run: 'at-close', locator: 'at-close', runEndedAt: at(30) },
      { ...ended, run: 'after-close', locator: 'after-close', runEndedAt: at(31) },
      { ...ended, run: 'before-open', locator: 'before-open', runEndedAt: '2026-05-14T11:59:00Z' },
    ] }),
    read: async ({ locator, ...subject }) => {
      reads.push(locator);
      if (locator === denied) return { status: 'inaccessible' };
      return { status: 'available', data: { ...subject, receipt: locator, outcome: 'successful', end: at(15) } };
    },
  });
  assert.equal(actual.runCount, 1);
  assert.equal(actual.runOutcomes.successful, 1);
  assert.equal(actual.runs[0].run, run);
  assert.equal(actual.runs[0].end, Date.parse(at(15)));
  assert.equal(actual.runs[0].start, null);
  assert.equal(actual.runs[0].elapsedMs, null);
  assert.equal(actual.coverage.unplaced, 2); // At or after closing, overlap is still uncertain without a start.
  assert.equal(actual.coverage.inaccessible, 1);
  assert.ok(!JSON.stringify(actual).includes(denied));
  assert.deepEqual(reads.sort(), [ended.locator, denied].sort());
});

test('resumed sessions stay at run scope without creating attempts or work', async () => {
  const associations = [
    { ref: { ...identity, source: 'handoff', locator: 'before' }, sessions: [first] },
    { ref: { ...identity, revision: newer, source: 'handoff', locator: 'after' }, sessions: [first, resumed] },
  ];
  const actual = await inventoryRuns({ project, refs: [{ task, run }] }, {
    discover: async () => ({ complete: true, refs: associations.map(({ ref }) => ref) }),
    read: async ({ locator, ...subject }) => ({ status: 'available', data: { ...subject, receipt: locator,
      sessions: associations.find(({ ref }) => ref.locator === locator).sessions } }),
  });
  assert.equal(actual.discoveryComplete, true);
  assert.equal(actual.runCount, 1);
  assert.equal(actual.attemptCount, 0);
  const [item] = actual.runs;
  assert.deepEqual(item.revisions, [revision, newer]);
  assert.deepEqual(item.sessions, [first, resumed].sort());
  assert.deepEqual(item.attempts, []);
  assert.ok(Object.values(item.metrics).every(value => value === null));
});

test('complementary receipt views count once in either source order', async () => {
  const subject = { ...identity, ...engine };
  const refs = ['tokens', 'charge'].map(locator => ({ ...subject, source: 'usage', locator }));
  const charge = { kind: 'measured', currency: 'USD', amount: 1 };
  const views = {
    tokens: { sessions: [first], metrics: { tokens: 50, blockedActions: 0 }, outcome: 'unknown' },
    charge: { sessions: [resumed], metrics: { retries: 1 }, cost: charge, outcome: 'successful' },
  };
  const measure = refs => inventoryRuns(explicit, {
    discover: async () => ({ refs, complete: true }),
    read: async ({ locator }) => ({ status: 'available', data: { ...subject, receipt: 'usage-1', stage: 'engineer', ...views[locator] } }),
  });
  const actual = await measure(refs);
  assert.equal(actual.coverage.conflicting, 0);
  assert.deepEqual(actual, await measure([...refs].reverse()));
  const [attempt] = actual.runs[0].attempts;
  assert.deepEqual(attempt.receipts, ['usage-1']);
  assert.deepEqual(attempt.sessions, [first, resumed].sort());
  assert.equal(attempt.outcome, 'successful');
  assert.deepEqual(actual.stages.engineer.metrics.tokens, { observed: 50, attemptsWithData: 1 });
  assert.equal(attempt.metrics.blockedActions, 0);
  assert.equal(attempt.metrics.retries, 1);
  assert.deepEqual(actual.stages.engineer.costs, [{ ...charge, receipts: 1 }]);
});

test('Build-wide measurements stay separate from attempt components', async () => {
  const runReceipt = { ...identity, source: 'index', locator: 'build-total' };
  const component = { ...identity, ...engine, source: 'usage', locator: 'build-component' };
  const metrics = { extraPrompts: 2, requiredDecisions: 1, avoidableInterventions: 1, blockedActions: 1,
    retries: 1, repeated: 1, tokens: 50, workerMs: 120_000 };
  const charge = { kind: 'measured', currency: 'USD', amount: 1 };
  const measure = refs => inventoryRuns({ project, refs: [{ task, run }] }, {
    discover: async () => ({ refs, complete: true }),
    read: async ({ locator, ...subject }) => ({ status: 'available', data: {
      ...subject, receipt: subject.attempt ? locator : 'build-total', stage: 'build',
      ...(subject.attempt ? { metrics: { tokens: 20 }, cost: { ...charge, amount: 0.5 } } :
        { outcome: 'successful', start: at(0), end: at(2), metrics, cost: charge }),
    } }),
  });
  const alone = await measure([runReceipt]);
  const [build] = alone.runs;
  assert.equal(alone.discoveryComplete, true);
  assert.equal(alone.availableEvidence, 1);
  assert.equal(alone.runCount, 1);
  assert.equal(alone.attemptCount, 0);
  assert.deepEqual(build.attempts, []);
  assert.equal(build.outcome, 'successful');
  assert.equal(build.elapsedMs, 120_000);
  assert.deepEqual(build.costs, [{ ...charge, receipts: 1 }]);
  assert.equal(build.metrics.fresh, null);
  const runScope = alone.stages.build.runScope;
  assert.equal(runScope.runs, 1);
  assert.equal(runScope.runsWithCost, 1);
  assert.deepEqual(runScope.costs, build.costs);
  for (const [metric, observed] of Object.entries(metrics)) {
    assert.equal(build.metrics[metric], observed);
    assert.deepEqual(runScope.metrics[metric], { observed, runsWithData: 1 });
  }
  assert.deepEqual(runScope.metrics.fresh, { observed: null, runsWithData: 0 });
  assert.equal(alone.stages.build.attempts, 0);
  assert.deepEqual(alone.stages.build.costs, []);

  const mixed = await measure([component, { ...runReceipt, locator: 'build-total-copy' }, runReceipt]);
  assert.equal(mixed.attemptCount, 1);
  assert.deepEqual(mixed.stages.build.metrics.tokens, { observed: 20, attemptsWithData: 1 });
  assert.deepEqual(mixed.stages.build.costs, [{ ...charge, amount: 0.5, receipts: 1 }]);
  assert.deepEqual(mixed.stages.build.runScope, runScope);
  assert.deepEqual(mixed.runs[0].metrics, build.metrics);
  assert.deepEqual(mixed.runs[0].costs, build.costs);
});

test('CI completion supersedes a running observation, but incompatible terminal facts conflict', async () => {
  const subject = { ...identity, attempt: '901:1' };
  const views = {
    running: { status: 'in_progress', updatedAt: at(5) },
    completed: { status: 'completed', conclusion: 'success', completedAt: at(10) },
    untimed: { status: 'completed', conclusion: 'success', updatedAt: at(10) },
    failed: { status: 'completed', conclusion: 'failure', completedAt: at(10) },
    otherEnd: { status: 'completed', conclusion: 'success', completedAt: at(11) },
    neutral: { status: 'completed', conclusion: 'neutral', completedAt: at(10) },
  };
  const measure = locators => inventoryRuns({ project, refs: [subject] }, {
    discover: async () => ({ complete: true, refs: locators.map(locator => ({ ...subject, source: 'ci', locator })) }),
    read: async ({ locator }) => ({ status: 'available', data: {
      databaseId: 901, attempt: 1, headSha: revision, runStartedAt: at(0), ...views[locator],
    } }),
  });
  for (const [view, outcome, elapsedMs, conflicts] of [
    ['completed', 'successful', 10 * minute, 0], ['untimed', 'successful', null, 0], ['neutral', 'unknown', 10 * minute, 0],
    ['failed', 'unknown', null, 1], ['otherEnd', 'unknown', null, 1],
  ]) {
    const locators = ['running', view, ...(conflicts ? ['completed'] : [])];
    const actual = await measure(locators);
    assert.equal(actual.attemptCount, 1);
    assert.equal(actual.coverage.conflicting, conflicts);
    assert.equal(actual.attemptOutcomes[outcome], 1);
    assert.equal(actual.runs[0].attempts[0].elapsedMs, elapsedMs);
    assert.deepEqual(actual, await measure([...locators].reverse()));
  }
});

test('exact Build grants admit native SDK receipts and recheck before opening a file', async t => {
  const scratch = join('.runs', 'build', 'tmp');
  mkdirSync(scratch, { recursive: true });
  const fixture = mkdtempSync(join(scratch, 'inventory-'));
  t.after(() => rmSync(fixture, { recursive: true }));
  const evidenceBase = join(process.cwd(), fixture, 'project');
  const originalRun = join(evidenceBase, '.runs', 'build', task, run);
  const deniedAttempt = randomUUID();
  const grants = new Map();
  for (const [attempt, head, session, repair] of [[engine.attempt, revision, first, false], [deniedAttempt, newer, resumed, true]]) {
    const directory = join(originalRun, attempt), path = join(directory, 'sdk-outcome.json');
    mkdirSync(directory, { recursive: true, mode: 0o700 });
    writeFileSync(path, JSON.stringify({
      workflow: 'build', context: join(originalRun, 'context.md'), route: 'upstream-sdk-stage', parent: randomUUID(),
      task, attempt: directory, role: 'engineer', checkout: join(evidenceBase, '.runs', 'worktrees', 'task-00737'),
      base: evidenceBase, branch: 'feature/task-00737-example', head, provider: 'fixture-provider', model: 'fixture-model',
      thinking: 'medium', repair, repairsUsed: Number(repair), repairLimit: 5, requestDigest: 'a'.repeat(64),
      id: randomUUID(), session, effective: { provider: 'fixture-provider', model: 'fixture-model', thinking: 'medium' },
      admitted: true, upstreamStatus: 'completed', state: 'completed', reason: null, executionSettled: true,
      acceptance: false, reportObservation: null,
    }, null, 2) + '\n', { mode: 0o600 });
    // The owning Build supplies the path and input revision together, before receipt access.
    const locator = randomUUID();
    grants.set(locator, { path, ref: { project, task, run, revision: head, attempt, source: 'sdk', locator } });
  }
  const current = new Set(grants.keys()), opened = [];
  const allowedFields = ['workflow', 'context', 'route', 'task', 'attempt', 'role', 'base', 'head', 'repair',
    'session', 'admitted', 'state', 'reason', 'executionSettled'];
  const actual = await inventoryRuns({ project, refs: [{ task, run }] }, {
    discover: async () => {
      const refs = [...grants].filter(([locator]) => current.has(locator)).map(([, entry]) => entry.ref);
      current.delete(refs[1].locator); // Revoke the fixture grant after discovery, before the file opens.
      return { refs, complete: false }; // The exact grants do not enumerate the whole Build.
    },
    read: async ref => {
      const entry = grants.get(ref.locator);
      if (!current.has(ref.locator) || !isDeepStrictEqual(ref, entry?.ref)) return { status: 'inaccessible' };
      opened.push(entry.path);
      const native = JSON.parse(readFileSync(entry.path, 'utf8'));
      return { status: 'available', evidenceBase, data: Object.fromEntries(allowedFields.map(field => [field, native[field]])) };
    },
  });
  assert.deepEqual(opened, [join(originalRun, engine.attempt, 'sdk-outcome.json')]);
  assert.equal(actual.runCount, 1);
  assert.equal(actual.runs[0].outcome, 'unknown');
  assert.equal(actual.attemptCount, 1);
  assert.equal(actual.attemptOutcomes.successful, 1);
  assert.deepEqual(actual.runs[0].attempts[0].sessions, [first]);
  assert.equal(actual.coverage.inaccessible, 1);
  assert.equal(actual.coverage.incompleteIndex, 1);
  assert.ok([deniedAttempt, resumed, evidenceBase].every(value => !JSON.stringify(actual).includes(value)));
});

console.log('Scoped run inventory: hand-counted outcomes, overlap, resume, identity, cost and access checks passed.');
