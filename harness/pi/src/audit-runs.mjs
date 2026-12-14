import { lstatSync, realpathSync } from 'node:fs';
import { basename, join, resolve } from 'node:path';
import { parseArgs } from 'node:util';
import { auditLocal } from './local-runs.mjs';
import { entries } from './pi-transcript.mjs';

const string = { type: 'string' };
const flag = { type: 'boolean' };
const usage = 'Usage: node harness/pi/src/audit-runs.mjs (--project ROOT | --workspace DIRECTORY) ' +
  '[--from ISO --to ISO] [--task TASK-NNNNN [--run ID [--turns]]] [--list]';

function projects(options) {
  if (!!options.workspace === !!options.project || options.workspace && (options.task || options.run || options.turns)) throw new Error();
  const root = realpathSync(resolve(options.project || options.workspace));
  const native = path => lstatSync(join(path, '.git'), { throwIfNoEntry: false })?.isDirectory();
  if (options.project && native(root)) return [root];
  if (!options.workspace || root === '/' || root === process.env.HOME) throw new Error();
  return entries(root).filter(item => item.isDirectory() && /^[a-z0-9][a-z0-9_.-]*$/i.test(item.name))
    .map(item => join(root, item.name)).filter(path => native(path) &&
      lstatSync(join(path, '.runs'), { throwIfNoEntry: false })?.isDirectory() &&
      lstatSync(join(path, '.runs/build'), { throwIfNoEntry: false })?.isDirectory()).sort();
}

const sum = values => values.filter(Number.isFinite).reduce((n, v) => (n ?? 0) + v, null);
function stats(items) {
  const known = items.filter(Boolean);
  return { observed: known.length, messages: sum(known.map(i => i.users)), tools: sum(known.map(i => i.tools)),
    errors: sum(known.map(i => i.toolErrors)), responses: sum(known.map(i => i.responses)),
    usageSamples: sum(known.map(i => i.usageSamples)), tokens: sum(known.map(i => i.tokens)),
    reasoningTokens: sum(known.map(i => i.reasoningTokens)), estimatedUsd: sum(known.map(i => i.estimatedUsd)) };
}

function summary(report) {
  const { project, window, coverage, localGaps, discoveryComplete, runCount, attemptCount, attemptOutcomes, runs } = report;
  const attempts = runs.flatMap(r => r.attempts);
  const spans = runs.map(r => r.observedStageWallMs).filter(Number.isFinite);
  return { project, window, coverage, localGaps, discoveryComplete, runCount, attemptCount, attemptOutcomes,
    runsWithStageTime: spans.length, sumOfRunStageMs: sum(spans), repairs: attempts.filter(a => a.local.repair).length,
    runsWithCoordinator: runs.filter(r => r.coordinators.length).length,
    coordinators: stats(runs.flatMap(r => r.coordinators)), workers: stats(attempts.map(a => a.local.worker)) };
}

try {
  const { values } = parseArgs({ options: { project: string, workspace: string, from: string, to: string,
    task: string, run: string, list: flag, turns: flag } });
  const { task, run, from, to, list, turns } = values;
  if (task !== undefined && !/^TASK-\d{5}$/.test(task) || run !== undefined && (!task || !/^[\w][\w.:-]{0,159}$/.test(run)) ||
      turns && (!run || list)) throw new Error();
  const scope = run && !from && !to ? { refs: [{ task, run }] } : { from, to };
  const roots = projects(values);
  if (!roots.length) throw new Error();
  for (const base of roots) {
    try {
      const report = await auditLocal(base, scope, values);
      if (run) console.log(JSON.stringify({ ...summary(report), runs: report.runs }));
      else {
        console.log(JSON.stringify(summary(report)));
        if (list) for (const item of report.runs) {
          console.log(JSON.stringify({ project: report.project, task: item.task, run: item.run, stageMs: item.observedStageWallMs,
            userMessages: sum(item.coordinators.map(c => c.users)), attempts: item.attempts.length,
            repairs: item.attempts.filter(a => a.local.repair).length, outcomes: [...new Set(item.attempts.map(a => a.outcome))] }));
        }
      }
    } catch (error) {
      if (error instanceof TypeError && /Select (exact|one)/.test(error.message)) throw error;
      console.error(JSON.stringify({ project: basename(base), unavailable: true }));
      process.exitCode = 1;
    }
  }
} catch {
  console.error(usage);
  process.exitCode = 1;
}
