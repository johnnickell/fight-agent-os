import { createHash } from 'node:crypto';
import { join } from 'node:path';
import { isDeepStrictEqual } from 'node:util';

const outcomes = ['successful', 'failed', 'cancelled', 'interrupted', 'abandoned', 'active', 'unknown'];
const stages = ['build', 'engineer', 'reviewer', 'qa', 'land', 'ci', 'unknown'];
const sources = ['index', 'sdk', 'handoff', 'review', 'qa', 'ci', 'usage'];
const metrics = ['fresh', 'reused', 'unaffected', 'skipped', 'repeated', 'extraPrompts', 'blockedActions', 'retries',
  'requiredDecisions', 'avoidableInterventions', 'tokens', 'workerMs'];
const gaps = ['absent', 'inaccessible', 'expired', 'unavailable', 'invalid', 'unplaced', 'conflicting', 'incompleteIndex'];
const id = value => typeof value === 'string' && /^[\w][\w.:-]{0,159}$/.test(value);
const oid = value => typeof value === 'string' && /^[0-9a-f]{40}$/.test(value);
const taskId = value => typeof value === 'string' && /^TASK-\d{5}$/.test(value);
const count = value => Number.isSafeInteger(value) && value >= 0;
const totals = keys => Object.fromEntries(keys.map(key => [key, 0]));
const key = (...values) => JSON.stringify(values);
const compare = (a, b) => a < b ? -1 : a > b ? 1 : 0;
const ordered = map => [...map.keys()].sort(compare).map(k => map.get(k));
const clean = (fields, object) => Object.fromEntries(fields.filter(field => object[field] !== undefined).map(field => [field, object[field]]));

function time(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,3})?(?:Z|[+-]\d\d:\d\d)$/.test(value)) return null;
  const day = Date.parse(`${value.slice(0, 10)}T00:00:00Z`);
  if (!Number.isFinite(day) || new Date(day).toISOString().slice(0, 10) !== value.slice(0, 10) || value.slice(11, 13) === '24') return null;
  const ms = Date.parse(value);
  return Number.isFinite(ms) ? ms : null;
}

function interval(start, end) {
  return start != null && end != null && start <= end ? [start, end] : null;
}

function selector(input) {
  const { project, refs, from, to } = input;
  if (!id(project)) throw new TypeError('Select one project');
  if (refs !== undefined && from === undefined && to === undefined && Array.isArray(refs) && refs.length > 0 &&
      refs.every(ref => taskId(ref?.task) && id(ref.run) && (ref.revision === undefined || oid(ref.revision)) &&
        (ref.attempt === undefined || id(ref.attempt) && oid(ref.revision)))) {
    return { project, refs: refs.map(ref => clean(['task', 'run', 'revision', 'attempt'], ref)) };
  }
  if (refs === undefined && time(from) !== null && time(to) !== null && time(from) < time(to)) return { project, from, to };
  throw new TypeError('Select exact run references or a nonempty interval with a timezone');
}

function matchesReference({ task, run, revision, attempt }, ref) {
  return task === ref.task && run === ref.run && (!revision || ref.revision === revision) && (!attempt || ref.attempt === attempt);
}

function matchesWindow(refs, from, to, coverage) {
  const inWindow = at => at !== null && at >= from && at < to;
  const observed = refs.some(ref => inWindow(time(ref.observedAt)));
  const conflicts = coverage.conflicting;
  const start = known(refs.map(ref => time(ref.runStartedAt)), coverage);
  const end = known(refs.map(ref => time(ref.runEndedAt)), coverage);
  if (coverage.conflicting !== conflicts) return observed ? true : null;
  if (start !== null && end !== null && start > end) {
    coverage.invalid++;
    return observed ? true : null;
  }
  if (observed || inWindow(start)) return true;
  if (interval(start, end)) return start < to && end > from;
  if (end !== null && end > from && end < to) return true;
  if (start !== null && start >= to || end !== null && end <= from) return false;
  return null;
}

function validRef(ref) {
  return ref && taskId(ref.task) && id(ref.run) && oid(ref.revision) && id(ref.locator) && sources.includes(ref.source) &&
    (ref.attempt === undefined || id(ref.attempt));
}

export function sdkObservation(ref, data, base, { legacy = false } = {}) {
  // Embedded paths bind a native receipt to its original owner, not to today's checkout.
  const root = typeof base === 'string' && base.startsWith('/') && join(base) === base && base !== '/' ? base : null;
  const run = root && join(root, '.runs', 'build', ref.task, ref.run);
  const historical = legacy && data.workflow === undefined && data.context === undefined;
  if (!run || ref.attempt === undefined || data.task !== ref.task || data.head !== ref.revision || data.base !== root ||
      data.attempt !== join(run, ref.attempt) || data.route !== 'upstream-sdk-stage' ||
      (!historical && !['build', 'sync'].includes(data.workflow)) || data.workflow === 'build' && data.context !== join(run, 'context.md') ||
      !['engineer', 'reviewer', 'qa', 'land'].includes(data.role) || typeof data.executionSettled !== 'boolean' && data.state !== 'dispatched') return null;
  let outcome = 'unknown';
  if (data.executionSettled === true) {
    if (data.reason === 'parent-shutdown-or-reload' || data.reason === 'timeout' || data.state === 'steered') outcome = 'interrupted';
    else if (data.reason === 'abort' || ['aborted', 'stopped'].includes(data.state)) outcome = 'cancelled';
    else if (data.state === 'completed' && data.admitted === true) outcome = 'successful';
    else if (['error', 'not-started'].includes(data.state)) outcome = 'failed';
  }
  return { receipt: 'sdk-outcome', stage: data.role, outcome, sessions: id(data.session) ? [data.session] : [],
    ...(data.repair === true && { metrics: { retries: 1 } }) };
}

function ci(ref, data) {
  if (!count(data.databaseId) || data.databaseId === 0 || !count(data.attempt) || data.attempt < 1 ||
      data.headSha !== ref.revision || ref.attempt !== `${data.databaseId}:${data.attempt}`) return null;
  const outcomesByConclusion = new Map([['success', 'successful'], ['failure', 'failed'], ['cancelled', 'cancelled'],
    ['timed_out', 'interrupted'], ['startup_failure', 'failed']]);
  const completed = data.status === 'completed';
  const ciConclusion = completed && id(data.conclusion) ? data.conclusion : undefined;
  return { receipt: `ci:${data.databaseId}:${data.attempt}`, stage: 'ci', outcome: outcomesByConclusion.get(ciConclusion),
    ciConclusion, ciCompleted: completed || undefined,
    ciActive: ['queued', 'in_progress', 'waiting', 'requested', 'pending'].includes(data.status) || undefined,
    // createdAt is queue entry, and updatedAt does not prove completion time.
    start: data.runStartedAt, end: data.completedAt };
}

function review(ref, data, digest) {
  if (typeof data !== 'string' || data.length > 128 * 1024 ||
      createHash('sha256').update(data).digest('hex') !== digest) return null;
  const header = /^---\r?\n([\s\S]*?)\r?\n---(?:\r?\n|$)/.exec(data)?.[1];
  const field = name => {
    const matches = [...(header ?? '').matchAll(new RegExp(`^${name}: ([^\\r\\n]+)$`, 'gm'))];
    return matches.length === 1 ? matches[0][1] : null;
  };
  if (!['2', '3'].includes(field('review_handoff_version')) || field('task') !== ref.task ||
      field('head_commit') !== ref.revision || !['accept', 'revise'].includes(field('verdict'))) return null;
  return { receipt: `review:${digest}`, stage: 'reviewer', disposition: field('verdict') };
}

function normalize(ref, result) {
  const data = result.data;
  if (ref.source === 'review' && typeof data === 'string') {
    const row = review(ref, data, result.boundDigest);
    return row && ref.attempt ? normalize(ref, { data: { ...ref, ...row } }) : null;
  }
  if (!data || typeof data !== 'object') return null;
  const row = ref.source === 'sdk' ? sdkObservation(ref, data, result.evidenceBase) : ref.source === 'ci' ? ci(ref, data) :
    ['project', 'task', 'run', 'revision', 'attempt'].every(field => ref[field] === data[field]) ? data : null;
  if (!row || !id(row.receipt) || row.stage !== undefined && !stages.includes(row.stage) ||
      ['review', 'qa'].includes(ref.source) && (!ref.attempt || row.stage !== (ref.source === 'review' ? 'reviewer' : 'qa'))) return null;
  const start = time(row.start), end = time(row.end);
  const wait = Array.isArray(row.wait) && row.wait.every(pair => Array.isArray(pair) && pair.length === 2 &&
    interval(time(pair[0]), time(pair[1]))) ? row.wait.map(pair => pair.map(time)) : null;
  const usage = {};
  for (const metric of metrics) if (count(row.metrics?.[metric])) usage[metric] = row.metrics[metric];
  const { cost } = row;
  return { receipt: row.receipt, stage: row.stage ?? null,
    ...(ref.source === 'ci' && clean(['ciActive', 'ciCompleted', 'ciConclusion'], row)),
    outcome: row.outcome !== 'unknown' && outcomes.includes(row.outcome) ? row.outcome : null, start, end, wait, usage,
    sessions: [...new Set(Array.isArray(row.sessions) ? row.sessions.filter(id) : [])].sort(compare),
    cost: cost && ['measured', 'estimate'].includes(cost.kind) && /^[A-Z]{3}$/.test(cost.currency) &&
      Number.isFinite(cost.amount) && cost.amount >= 0 && (cost.kind === 'measured' || id(cost.basis)) ?
      { ...clean(['kind', 'currency', 'amount'], cost), ...(cost.kind === 'estimate' && { basis: cost.basis }) } : null,
    disposition: ref.source === 'review' && ['accept', 'revise'].includes(row.disposition) ||
      ref.source === 'qa' && ['PASS', 'FAIL', 'INCOMPLETE', 'N/A'].includes(row.disposition) ? row.disposition : null };
}

function known(values, coverage) {
  const unique = [...new Set(values.filter(value => value !== null))];
  if (unique.length > 1) coverage.conflicting++;
  return unique.length === 1 ? unique[0] : null;
}

function duration(intervals) {
  if (!intervals.length) return 0;
  const sorted = [...intervals].sort((a, b) => a[0] - b[0]);
  let total = 0, [start, end] = sorted[0];
  for (const [next, stop] of sorted.slice(1)) {
    if (next > end) { total += end - start; start = next; }
    end = Math.max(end, stop);
  }
  return total + end - start;
}

function mergeFacts(target, observed) {
  for (const [field, value] of Object.entries(observed)) {
    if (value == null) continue;
    if (target[field] != null && !isDeepStrictEqual(target[field], value)) return false;
    target[field] = value;
  }
  return true;
}

function observations(rows, coverage) {
  const receipts = new Map();
  for (const row of rows) {
    const { sessions, usage, ...facts } = row;
    const receipt = receipts.get(row.receipt) ?? { facts: { ...facts, usage: { ...usage } }, sessions: new Set(), conflict: false };
    receipt.conflict ||= !mergeFacts(receipt.facts, facts) || !mergeFacts(receipt.facts.usage, usage);
    for (const session of sessions) receipt.sessions.add(session);
    receipts.set(row.receipt, receipt);
  }
  return ordered(receipts).flatMap(({ facts, sessions, conflict }) => {
    if (!conflict) {
      // A running snapshot is not a competing terminal result for the same CI attempt.
      const outcome = facts.outcome ?? (facts.ciActive && !facts.ciCompleted ? 'active' : null);
      return [{ ...facts, outcome, sessions: [...sessions].sort(compare) }];
    }
    coverage.conflicting++;
    return [];
  });
}

function costs(items) {
  const buckets = new Map();
  for (const { amount, ...price } of items) {
    const k = key(price.kind, price.currency, price.basis);
    const bucket = buckets.get(k) ?? { ...price, amount: 0, receipts: 0 };
    bucket.amount += amount;
    bucket.receipts++;
    buckets.set(k, bucket);
  }
  return ordered(buckets);
}

function describe(rows, coverage) {
  rows = observations(rows, coverage);
  const start = known(rows.map(row => row.start), coverage), end = known(rows.map(row => row.end), coverage);
  const waits = rows.filter(row => row.wait !== null).map(row => row.wait);
  const span = interval(start, end);
  if (start !== null && end !== null && !span) coverage.invalid++;
  return { outcome: known(rows.map(row => row.outcome), coverage) ?? 'unknown', start, end, elapsedMs: span ? duration([span]) : null,
    waits: waits.length ? waits.flat() : null, rows };
}

const sumObserved = values => values.length ? values.reduce((sum, value) => sum + value, 0) : null;
const sessionIds = rows => [...new Set(rows.flatMap(row => row.sessions))].sort(compare);

function measurements(rows) {
  return {
    metrics: Object.fromEntries(metrics.map(metric => [metric,
      sumObserved(rows.map(row => row.usage[metric]).filter(value => value !== undefined))])),
    prices: rows.flatMap(row => row.cost ? [row.cost] : []),
  };
}

function rollup(items, unit) {
  return { [unit]: items.length, metrics: Object.fromEntries(metrics.map(metric => {
    const known = items.map(item => item.metrics[metric]).filter(value => value !== null);
    return [metric, { observed: sumObserved(known), [`${unit}WithData`]: known.length }];
  })), costs: costs(items.flatMap(item => item.prices)), [`${unit}WithCost`]: items.filter(item => item.prices.length).length };
}

/** Read only through the caller's authorized evidence source. No filesystem, provider or session discovery. */
export async function inventoryRuns(input, source) {
  const scope = selector(input), coverage = totals(gaps), runs = new Map();
  let discovery;
  try { discovery = await source.discover(structuredClone(scope)); }
  catch { discovery = { refs: [], complete: false }; coverage.unavailable++; }
  if (!Array.isArray(discovery?.refs) || discovery.refs.length > 10_000) throw new TypeError('Expected a bounded authorized evidence index');
  if (discovery.complete !== true) coverage.incompleteIndex++;
  for (const gap of ['absent', 'inaccessible', 'expired']) if (count(discovery.gaps?.[gap])) coverage[gap] += discovery.gaps[gap];
  const refs = new Set(), matched = new Set(), selectedRuns = new Set();
  const indexed = [], byRun = new Map();
  for (const ref of discovery.refs) {
    if (ref?.project !== scope.project) continue;
    if (!validRef(ref)) { coverage.invalid++; continue; }
    const runKey = key(ref.task, ref.run);
    indexed.push({ ref, runKey });
    if (scope.refs) continue;
    if (!byRun.has(runKey)) byRun.set(runKey, []);
    byRun.get(runKey).push(ref);
  }
  const from = time(scope.from), to = time(scope.to);
  for (const [runKey, runRefs] of byRun) {
    const match = matchesWindow(runRefs, from, to, coverage);
    if (match === true) selectedRuns.add(runKey);
    if (match === null) coverage.unplaced += runRefs.length;
  }
  let available = 0;
  for (const { ref, runKey } of indexed) {
    if (scope.refs) {
      let selected = false;
      scope.refs.forEach((wanted, index) => { if (matchesReference(wanted, ref)) { matched.add(index); selected = true; } });
      if (!selected) continue;
    } else if (!selectedRuns.has(runKey)) continue;
    const exact = clean(['project', 'task', 'run', 'revision', 'attempt', 'source', 'locator'], ref);
    const refKey = key(exact);
    if (refs.has(refKey)) continue;
    refs.add(refKey);
    let result;
    try { result = await source.read(structuredClone(exact)); }
    catch { coverage.unavailable++; continue; }
    if (['absent', 'inaccessible', 'expired'].includes(result?.status)) { coverage[result.status]++; continue; }
    const row = result?.status === 'available' ? normalize(exact, result) : null;
    if (!row) { coverage.invalid++; continue; }
    available++;
    const run = runs.get(runKey) ?? { task: ref.task, run: ref.run, revisions: new Set(), rows: [], attempts: new Map() };
    runs.set(runKey, run);
    run.revisions.add(ref.revision);
    if (ref.attempt === undefined) { run.rows.push(row); continue; }
    const attemptKey = key(ref.revision, ref.attempt);
    const attempt = run.attempts.get(attemptKey) ?? { revision: ref.revision, attempt: ref.attempt, rows: [] };
    run.attempts.set(attemptKey, attempt);
    attempt.rows.push(row);
  }
  if (scope.refs && discovery.complete === true && !coverage.inaccessible && !coverage.expired && !coverage.unavailable) {
    coverage.absent += scope.refs.length - matched.size;
  }
  const runOutcomes = totals(outcomes), attemptOutcomes = totals(outcomes), allAttempts = [];
  const runsByStage = new Map(stages.map(stage => [stage, []]));
  const inventory = ordered(runs).map(({ task, run, revisions, rows, attempts }) => {
    const summary = describe(rows, coverage);
    const runMeasures = measurements(summary.rows);
    for (const stage of stages) {
      const stageRows = summary.rows.filter(row => (row.stage ?? 'unknown') === stage);
      if (stageRows.length) runsByStage.get(stage).push(measurements(stageRows));
    }
    runOutcomes[summary.outcome]++;
    const stageSpans = [], waits = [], items = ordered(attempts).map(({ revision, attempt, rows }) => {
      const { start, end, elapsedMs, waits: observedWaits, outcome, rows: unique } = describe(rows, coverage);
      if (elapsedMs !== null) stageSpans.push([start, end]);
      if (observedWaits !== null) waits.push(...observedWaits);
      attemptOutcomes[outcome]++;
      const { metrics, prices } = measurements(unique);
      const item = { revision, attempt, outcome, start, end, elapsedMs, waitMs: observedWaits === null ? null : duration(observedWaits),
        stage: known(unique.map(row => row.stage), coverage) ?? 'unknown',
        sessions: sessionIds(unique),
        dispositions: [...new Set(unique.flatMap(row => row.disposition ? [row.disposition] : []))].sort(compare),
        receipts: unique.map(row => row.receipt), metrics, costs: costs(prices) };
      allAttempts.push({ ...item, prices });
      return item;
    });
    return { task, run, revisions: [...revisions].sort(compare), outcome: summary.outcome, start: summary.start, end: summary.end,
      elapsedMs: summary.elapsedMs, observedStageWallMs: stageSpans.length ? duration(stageSpans) : null,
      sessions: sessionIds(summary.rows), receipts: summary.rows.map(row => row.receipt),
      metrics: runMeasures.metrics, costs: costs(runMeasures.prices),
      attemptsWithElapsed: stageSpans.length,
      attemptsWithWait: items.filter(item => item.waitMs !== null).length,
      observedWaitMs: summary.waits === null && items.every(item => item.waitMs === null) ? null : duration([...waits, ...(summary.waits ?? [])]),
      attempts: items };
  });
  return { project: scope.project, window: scope.refs ? null : { from: scope.from, to: scope.to },
    requestedReferences: scope.refs?.length ?? null, selectedEvidence: refs.size, availableEvidence: available,
    coverage, discoveryComplete: Object.values(coverage).every(value => value === 0),
    runCount: runs.size, attemptCount: allAttempts.length, runOutcomes, attemptOutcomes,
    stages: Object.fromEntries(stages.map(stage => [stage, {
      ...rollup(allAttempts.filter(attempt => attempt.stage === stage), 'attempts'),
      runScope: rollup(runsByStage.get(stage), 'runs'),
    }])),
    runs: inventory };
}
