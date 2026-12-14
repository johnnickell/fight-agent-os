import assert from 'node:assert/strict';
import { mkdtempSync, mkdirSync, realpathSync, rmSync, symlinkSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { test } from 'node:test';
import { auditLocal } from '../src/local-runs.mjs';

test('Audit selected Build and Sync receipts and only their linked private Pi turns', async t => {
  const root = realpathSync(mkdtempSync(join(tmpdir(), 'fight-audit-')));
  t.after(() => rmSync(root, { recursive: true, force: true }));
  const base = join(root, 'app'), sessions = join(root, 'sessions');
  const task = 'TASK-00001', run = 'prior', head = 'a'.repeat(40);
  const parent = '01234567-0123-4567-89ab-123456789abc', session = '22222222-0123-4567-89ab-123456789abc';
  const attempt = join(base, '.runs/build', task, run, '01-engineer');
  mkdirSync(join(attempt, 'sessions'), { recursive: true });
  mkdirSync(sessions);
  mkdirSync(join(base, '.git'));
  const at = m => new Date(Date.UTC(2026, 11, 2, 1, m)).toISOString();
  const receipt = { base, task, attempt, head, parent, session, checkout: base, route: 'upstream-sdk-stage',
    role: 'engineer', state: 'error', reason: 'worker-error', executionSettled: true, repair: true, thinking: 'high' };
  const save = () => writeFileSync(join(attempt, 'sdk-outcome.json'), JSON.stringify(receipt));
  save();
  const file = (dir, id) => join(dir, '2026-12-02T01-00-00-000Z_' + id + '.jsonl');
  const log = (path, id, rows) => writeFileSync(path, [{ type: 'session', cwd: base, id, timestamp: at(0) },
    ...rows].map(row => JSON.stringify(row)).join('\n') + '\n');
  const role = taskId => ({ type: 'custom', customType: 'fight-workflow-role-v3', data: { skill: 'build', taskId } });
  const message = (role, text) => ({ type: 'message', timestamp: at(2), message: { role, content: [{ type: 'text', text }] } });
  const event = end => ({ type: 'custom', customType: 'fight-build-sdk-attempt-v1', timestamp: at(end ? 4 : 1),
    data: { ...receipt, executionSettled: end } });
  log(file(sessions, parent), parent, [role(task), message('user', 'Check the failing gate'), event(false), event(true),
    message('user', 'Retry the check'), role('TASK-00002'), message('user', 'unrelated')]);
  const child = file(join(attempt, 'sessions'), session);
  const reply = message('assistant', 'Missing dependency');
  reply.message.content.push({ type: 'thinking', thinking: 'excluded' });
  reply.message.usage = { totalTokens: 120, reasoning: 43, cost: { total: 0.02 } };
  log(child, session, [reply, message('assistant', 'password=never-print-me'), { type: 'message', timestamp: at(3), message: { role: 'toolResult', isError: true, toolName: 'bash', content: 'raw-output' } }]);
  const scope = { from: at(0), to: at(5) };
  const read = (opts = {}) => auditLocal(base, scope, { sessions, ...opts });
  const summary = await read();
  assert.equal(summary.runCount, 1);
  assert.equal(summary.attemptOutcomes.failed, 1);
  assert.equal(summary.stages.engineer.metrics.tokens.observed, 120);
  assert.equal(summary.runs[0].observedStageWallMs, 180000);
  assert.equal(summary.runs[0].outcome, 'unknown');
  assert.doesNotMatch(JSON.stringify(summary), /Missing dependency|Retry the check/);
  const detail = () => read({ task, run, turns: true });
  const result = JSON.stringify(await detail());
  assert.match(result, /Missing dependency/);
  assert.match(result, /Retry the check/);
  assert.match(result, /"failedTools":\[\{"at":"[^"]+","name":"bash"\}/);
  assert.equal(summary.runs[0].attempts[0].local.worker.reasoningTokens, 43);
  assert.equal(summary.stages.engineer.costs[0].kind, 'estimate');
  assert.doesNotMatch(result, /unrelated|excluded|never-print-me|raw-output/);
  assert.equal((await auditLocal(base, { from: at(5), to: at(6) }, { sessions })).runCount, 0);
  const cli = (...args) => spawnSync(process.execPath, [fileURLToPath(new URL('../src/audit-runs.mjs', import.meta.url)),
    '--workspace', root, '--from', at(0), '--to', at(5), ...args], { encoding: 'utf8', env: { HOME: join(root, 'home') } });
  assert.equal(cli('--turns').status, 1);
  const batch = cli();
  assert.equal(batch.status, 0, batch.stderr);
  assert.equal(JSON.parse(batch.stdout).workers.tokens, 120);
  assert.doesNotMatch(batch.stdout, /Missing dependency|Retry the check/);
  receipt.workflow = 'sync';
  receipt.context = join(attempt, '../context.md');
  save();
  assert.equal((await detail()).runs[0].attempts[0].local.workflow, 'sync');
  log(child, parent, [message('assistant', 'wrong-session')]);
  assert.doesNotMatch(JSON.stringify(await detail()), /wrong-session/);
  rmSync(child);
  symlinkSync(file(sessions, parent), child);
  assert.equal((await detail()).stages.engineer.metrics.tokens.observed, null);
  receipt.base = root;
  save();
  assert.equal((await read()).runCount, 0);
});
