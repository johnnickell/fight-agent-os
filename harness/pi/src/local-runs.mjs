import { lstatSync } from 'node:fs';
import { homedir } from 'node:os';
import { basename, join } from 'node:path';
import { inventoryRuns, sdkObservation } from './run-inventory.mjs';
import { conversation, entries, level, readOwned, readSession, uuid } from './pi-transcript.mjs';

const label = value => typeof value === 'string' && /^[\w][\w.:-]{0,159}$/.test(value);
const taskName = name => /^TASK-\d{5}$/.test(name);
const instant = value => typeof value === 'string' && Number.isFinite(Date.parse(value)) ? new Date(value).toISOString() : null;

function directories(root, accept, gaps) {
  try {
    return entries(root).filter(entry => {
      if (!accept(entry.name)) return false;
      if (entry.isSymbolicLink()) gaps.invalid++;
      return entry.isDirectory();
    }).map(entry => entry.name);
  } catch { gaps.unreadable++; return []; }
}

function receipts(base, project, selection, gaps) {
  const root = join(base, '.runs/build'), records = [];
  for (const task of directories(root, taskName, gaps)) {
    if (selection.task && task !== selection.task) continue;
    for (const run of directories(join(root, task), label, gaps)) {
      if (selection.run && run !== selection.run) continue;
      const directory = join(root, task, run), before = records.length;
      for (const attempt of directories(directory, label, gaps)) {
        const path = join(directory, attempt, 'sdk-outcome.json');
        try {
          const raw = readOwned(path, 256 * 1024), data = JSON.parse(raw);
          const ref = { project, task, run, attempt, revision: data.head };
          const row = sdkObservation(ref, data, base, { legacy: true });
          if (!row || !/^[a-f0-9]{40}$/.test(data.head) || !uuid(data.parent) ||
              typeof data.checkout !== 'string' || !data.checkout.startsWith('/')) { gaps.invalid++; continue; }
          records.push({ ref, data, row, path, raw, clocks: [] });
        } catch (error) {
          if (error.code !== 'ENOENT') gaps.unreadable++;
          else if (/^\d+-/.test(attempt)) gaps.missingReceipts++;
        }
      }
      if (records.length === before) {
        try { if (lstatSync(join(directory, 'ledger.md'), { throwIfNoEntry: false })?.isFile()) gaps.ledgerOnly++; }
        catch { gaps.unreadable++; }
      }
    }
  }
  return records;
}

// A single Pi coordinator can switch projects, tasks and skills. Associate a segment only
// with the exact SDK dispatch it contains. No thread-wide prompt or usage attribution.
function coordinator(directory, parent, group, showText) {
  const attempts = new Map(group.map(record => [record.data.attempt, record]));
  const segments = [];
  let segment;
  readSession(directory, parent, group[0].data.base, event => {
    const { customType, data } = event;
    if (event.type === 'custom' && customType?.startsWith('fight-workflow-role-')) {
      segment = ['build', 'sync'].includes(data?.skill) && group.some(item => item.ref.task === data.taskId)
        ? { task: data.taskId, runs: new Set(), ...conversation(showText) } : null;
      if (segment) segments.push(segment);
    }
    if (event.type === 'custom' && customType === 'fight-build-sdk-attempt-v1') {
      const match = attempts.get(data?.attempt);
      if (!match || !['parent', 'base', 'task', 'checkout', 'head', 'role', 'requestDigest']
        .every(field => match.data[field] === data[field])) {
        if (segment) segment.runs.add(null);
        return;
      }
      const at = instant(event.timestamp);
      if (at) match.clocks.push({ at, settled: data.executionSettled === true });
      if (segment?.task === data.task) segment.runs.add(match.ref.run);
    }
    segment?.observe(event);
  });
  return segments.filter(part => part.runs.size === 1 && !part.runs.has(null));
}

function worker(record, showText) {
  const { data } = record;
  const result = conversation(showText);
  const at = readSession(join(data.attempt, 'sessions'), data.session, data.checkout, result.observe);
  return { ...result.facts, at: instant(at) };
}

export async function auditLocal(base, window, options = {}) {
  const project = basename(base);
  if (options.turns && !window.from && !window.refs?.some(ref => ref.task === options.task && ref.run === options.run)) {
    throw new Error('Mismatched run');
  }
  if (options.turns && (!taskName(options.task) || !label(options.run))) throw new Error('Select one task and run for excerpts');
  const sessions = options.sessions ?? join(process.env.PI_CODING_AGENT_DIR || join(homedir(), '.pi/agent'),
    'sessions', '--' + base.slice(1).replaceAll('/', '-') + '--');
  const gaps = { invalid: 0, unreadable: 0, missingReceipts: 0, ledgerOnly: 0, missingParents: 0, missingWorkers: 0 };
  const rows = new Map(), segments = [];
  const source = {
    discover() {
      const records = receipts(base, project, options, gaps);
      for (const [parent, group] of Map.groupBy(records, r => r.data.parent)) {
        try { segments.push(...coordinator(sessions, parent, group, options.turns)); }
        catch {
          for (const record of group) record.clocks = [];
          gaps.missingParents++;
        }
      }
      const refs = [];
      for (const group of Map.groupBy(records, r => r.ref.task + '/' + r.ref.run).values()) {
        for (const record of group) {
          const { data, clocks, row } = record;
          row.start = clocks.find(c => !c.settled)?.at;
          row.end = clocks.findLast(c => c.settled)?.at;
          if (!clocks.length && data.session) {
            try {
              record.fallback = instant(readSession(join(data.attempt, 'sessions'), data.session, data.checkout));
            } catch { /* The inventory reports unplaced references. */ }
          }
        }
        const times = group.flatMap(r => [...r.clocks.map(c => c.at), r.fallback]).filter(Boolean).sort();
        // A span between two observed events proves overlap, not full run duration.
        for (const record of group) {
          const locator = String(rows.size);
          rows.set(locator, record);
          refs.push({ ...record.ref, locator, source: 'index', observedAt: record.row.end ?? record.fallback,
            runStartedAt: times[0], runEndedAt: times.at(-1) });
        }
      }
      return { refs: refs.slice(0, 10000), complete: refs.length <= 10000 && !Object.values(gaps).some(Boolean) };
    },
    read(ref) {
      const rec = rows.get(ref.locator);
      if (readOwned(rec.path, 256 * 1024) !== rec.raw) return { status: 'inaccessible' };
      const { data, row } = rec;
      let facts;
      if (data.session) {
        try { facts = worker(rec, options.turns); } catch { gaps.missingWorkers++; }
      } else gaps.missingWorkers++;
      rec.details = { workflow: data.workflow ?? 'legacy', repair: data.repair === true,
        reason: typeof data.reason === 'string' && /^[a-z][-a-z]{1,99}$/.test(data.reason) ? data.reason : null,
        configuredEffort: level(data.thinking), worker: facts ?? null };
      const metrics = { ...row.metrics };
      if (facts?.tokens != null) metrics.tokens = facts.tokens;
      const cost = facts?.estimatedUsd ? { kind: 'estimate', currency: 'USD', basis: 'pi-usage', amount: facts.estimatedUsd } : null;
      return { status: 'available', data: { ...ref, ...row, metrics, cost } };
    }
  };
  const report = await inventoryRuns({ ...window, project }, source);
  const byAttempt = new Map([...rows.values()].map(r => [r.data.attempt, r.details]));
  for (const run of report.runs) {
    run.coordinators = segments.filter(s => s.task === run.task && s.runs.has(run.run)).map(s => s.facts);
    for (const item of run.attempts) {
      item.local = byAttempt.get(join(base, '.runs/build', run.task, run.run, item.attempt));
      delete item.sessions;
    }
  }
  return { ...report, localGaps: gaps, discoveryComplete: report.discoveryComplete && !Object.values(gaps).some(Boolean) };
}
