// Private installed Pi/engine exercise. Intercepts Codex transport; no live provider or operator input.
import assert from 'node:assert/strict';
import { mkdirSync, mkdtempSync, realpathSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { randomUUID } from 'node:crypto';
import { zstdDecompressSync } from 'node:zlib';

const [modules, evidence, harness] = process.argv.slice(2).map(path => resolve(path));
mkdirSync(evidence, { recursive: true });
const root = realpathSync(mkdtempSync(join(evidence, 'audit-'))), agentDir = join(root, 'agent');
mkdirSync(agentDir, { mode: 0o700 });
process.env.HOME = root;
process.env.PI_CODING_AGENT_DIR = agentDir;
process.env.PI_OFFLINE = '1';
process.chdir(root);
const load = path => import(pathToFileURL(path));
const sdk = await load(join(modules, '@earendil-works/pi-coding-agent/dist/index.js'));
const { auditPacket, runAuditTeam, auditModels } = await load(join(harness, 'src/audit-team.mjs'));
const fixturePath = join(root, 'packet.json');
writeFileSync(fixturePath, JSON.stringify({ scope: 'Invented mixed Build run comparison, revision fixture-A',
  budget: { seconds: 30, calls: 6, outputTokens: 16384 }, assignments: [
    { question: 'Why did the retry happen?', evidence: [{ ref: 'A:2', excerpt: 'Wrong revision; retried correct revision and passed. Repeated the same gate for three minutes.' }] },
    { question: 'What work was duplicated?', evidence: [{ ref: 'B:7', excerpt: 'The same gate repeated for three minutes in A. B then stopped before QA; no reason recorded.' }] },
  ] }));
const packet = auditPacket(fixturePath);
const accountId = randomUUID(), authPath = join(agentDir, 'auth.json');
const token = `x.${Buffer.from(JSON.stringify({ 'https://api.openai.com/auth': { chatgpt_account_id: accountId } })).toString('base64')}.x`;
writeFileSync(authPath, JSON.stringify({ 'openai-codex': { type: 'oauth', access: token, refresh: 'unused-fixture', accountId,
  expires: Date.now() + 86_400_000 } }), { mode: 0o600 });
writeFileSync(join(agentDir, 'settings.json'), JSON.stringify({ packages: [harness], retry: { enabled: false } }));
const runtime = await sdk.ModelRuntime.create({ authPath, modelsPath: null, refreshOnCreate: false });
const settings = sdk.SettingsManager.create(root, agentDir, { projectTrusted: true }), events = sdk.createEventBus();
const loader = new sdk.DefaultResourceLoader({ cwd: root, agentDir, settingsManager: settings, eventBus: events, noSkills: true });
await loader.reload();
assert.deepEqual(loader.getExtensions().errors, []);
const { session } = await sdk.createAgentSession({ cwd: root, agentDir, modelRuntime: runtime,
  model: runtime.getModel(auditModels.provider, auditModels.sol), settingsManager: settings, resourceLoader: loader,
  sessionManager: sdk.SessionManager.inMemory(root) });
const notices = [];
await session.bindExtensions({ mode: 'tui', uiContext: { ...session.extensionRunner.getUIContext(), notify: text => notices.push(text) } });
const registry = globalThis[Symbol.for('pi-subagents:manager')];
const ctx = { modelRegistry: session.extensionRunner.getModelRegistry() };
const available = await ctx.modelRegistry.getAvailableOfType('chat', auditModels.provider);
assert.ok(available.some(model => model.id === auditModels.sol));
const requests = [], failures = [];
events.on('subagents:failed', event => failures.push(event.error));
let cancel;
let enterSecond;
const secondStarted = new Promise(resolve => { enterSecond = resolve; });
const originalFetch = globalThis.fetch, originalSocket = globalThis.WebSocket;
globalThis.WebSocket = class { constructor() { throw new Error('Unexpected WebSocket transport'); } };
const findings = 'A:2 proves a wrong-revision retry followed by a pass and a three-minute repeated gate. B:7 corroborates the repeat; B stopped before QA with no reason recorded.';
const reconciled = 'Merge the two reports of a three-minute repeat (A:2 and B:7). B:7 contradicts the claim that B passed QA. Reject that claim.';
globalThis.fetch = async (_url, init) => {
  const body = JSON.parse(init.headers.get('content-encoding') === 'zstd' ? zstdDecompressSync(init.body) : init.body);
  const input = JSON.stringify(body.input);
  assert.equal(body.tools?.length ?? 0, 0);
  assert.ok(body.max_output_tokens <= 16384);
  assert.doesNotMatch(input, /PARENT HISTORY MARKER/);
  requests.push({ model: body.model, effort: body.reasoning?.effort, maxOutput: body.max_output_tokens });
  let text = findings;
  if (body.model === auditModels.terra) {
    const first = input.includes('Why did the retry happen?');
    assert.equal(input.includes(first ? 'What work was duplicated?' : 'Why did the retry happen?'), false);
    if (cancel) {
      if (first) await secondStarted;
      else return new Promise((_, reject) => {
        enterSecond();
        if (init.signal.aborted) reject(init.signal.reason);
        else init.signal.addEventListener('abort', () => reject(init.signal.reason), { once: true });
      });
    }
    text = JSON.stringify({ observations: first ? [{ ref: 'A:2', claim: 'The gate repeated for three minutes.' },
      { ref: 'B:7', claim: 'Not assigned to this worker.' }] : [{ ref: 'B:7', claim: 'The gate repeated for three minutes.' },
      { ref: 'B:7', claim: 'B passed QA.' }], gaps: [] });
  } else if (input.includes('Act as an advisory audit reviewer')) {
    assert.match(input, /B passed QA/);
    assert.doesNotMatch(input, /Not assigned to this worker/);
    text = reconciled;
  }
  const reply = [{ type: 'response.output_item.done', output_index: 0, item: { type: 'message', role: 'assistant',
    content: [{ type: 'output_text', text }] } }, { type: 'response.completed', response: { status: 'completed',
    usage: { input_tokens: 120, output_tokens: 60, total_tokens: 180 } } }];
  return new Response(reply.map(event => `data: ${JSON.stringify(event)}\n\n`).join(''),
    { headers: { 'Content-Type': 'text/event-stream' } });
};
try {
  await session.prompt(`/fight-audit-runs team ${fixturePath}`);
  assert.match(notices.at(-1), /Select Audit Runs/);
  session.sessionManager.appendMessage({ role: 'user', content: 'PARENT HISTORY MARKER', timestamp: Date.now() });
  const args = { packet, registry, agentFile: join(harness, 'agents/fight-explorer.md'), pi: { events }, ctx };
  const run = (mode, signal = new AbortController().signal) => runAuditTeam({ ...args, mode, signal });
  const single = await run('single');
  const team = await run('team');
  assert.deepEqual([single.report.text, team.report.text], [findings, findings], JSON.stringify({ single, team, requests, failures }));
  assert.equal(team.review.text, reconciled);
  assert.equal(team.coverage[0].invalidCitations, 1);
  assert.deepEqual([single.usage.requests, team.usage.requests], [1, 4]);
  assert.deepEqual([single.usage.observedTokens, team.usage.observedTokens], [180, 720]);
  assert.deepEqual(requests.map(call => [call.model, call.effort]), [[auditModels.sol, 'high'], [auditModels.terra, 'medium'],
    [auditModels.terra, 'medium'], [auditModels.sol, 'high'], [auditModels.sol, 'high']]);
  await assert.rejects(runAuditTeam({ ...args, ctx: { modelRegistry: { getAvailableOfType: async () =>
    available.filter(m => m.id !== auditModels.terra) } }, mode: 'team', signal: new AbortController().signal }), /Exact model unavailable.*terra/);
  await assert.rejects(runAuditTeam({ ...args, packet: { ...packet, budget: { ...packet.budget, calls: 3 } },
    mode: 'team', signal: new AbortController().signal }), /needs 4 calls/);
  assert.equal(requests.length, 5);
  cancel = new AbortController();
  const off = events.on('subagents:completed', event => {
    if (event.description === 'Audit Runs: explorer 1') cancel.abort();
  });
  const cancelled = await run('team', cancel.signal);
  off();
  assert.equal(cancelled.interrupted, true);
  assert.deepEqual(cancelled.coverage.map(item => item.status), ['reported', 'interrupted']);
  assert.deepEqual(cancelled.coverage[0].observations, [{ ref: 'A:2', claim: 'The gate repeated for three minutes.' }]);
  assert.equal(cancelled.review.status, 'not-started');
  assert.equal(cancelled.report.status, 'not-started');
  assert.equal(cancelled.usage.requests, 2);
  assert.equal(cancelled.usage.samples, 1);
  assert.equal(registry.hasRunning(), false);
  console.log(JSON.stringify({ pi: sdk.VERSION, fixture: root, single, team, cancelled,
    unavailableModel: 'refused, zero requests', insufficientBudget: 'refused, zero requests',
    noAuditSelection: 'command refused', transport: 'intercepted Codex SSE, zero live calls' }, null, 2));
} finally {
  globalThis.fetch = originalFetch;
  globalThis.WebSocket = originalSocket;
  await session.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' });
  session.dispose();
}
