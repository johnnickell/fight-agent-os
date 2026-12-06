import assert from 'node:assert/strict';
import { appendFileSync, chmodSync, existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { createAssistantMessageEventStream } from '../vendor/pi-subagents/node_modules/@earendil-works/pi-ai/dist/index.js';
import { createAgentSession, DefaultResourceLoader, ModelRuntime, SessionManager, SettingsManager } from '../vendor/pi-subagents/node_modules/@earendil-works/pi-coding-agent/dist/index.js';

const entryType = 'fight-compaction-timing-v1';
const extension = fileURLToPath(new URL('../src/workflow-extension.ts', import.meta.url));
const cost = { input: 0, output: 0, cacheRead: 0, cacheWrite: 0, total: 0 };
function response(action) {
  return { role: 'assistant', api: 'openai-completions', provider: 'offline', model: 'fixture', timestamp: Date.now(),
    usage: { input: 215005, output: 0, cacheRead: 0, cacheWrite: 0, totalTokens: 215005, cost },
    stopReason: action ? 'toolUse' : 'stop', content: action ? [{ type: 'toolCall', id: action, name: 'fight_compaction_timing',
      arguments: { action } }] : [{ type: 'text', text: 'Fixture response' }] };
}

for (const scenario of ['partial history on reopen', 'non-private session', 'history changed after request', 'fresh private history']) {
  test(`timing storage: ${scenario}`, async t => {
    const cwd = mkdtempSync(join(tmpdir(), 'fight-timing-'));
    t.after(() => rmSync(cwd, { recursive: true, force: true }));
    const manager = SessionManager.create(cwd, cwd);
    const fresh = scenario === 'fresh private history';
    const file = manager.getSessionFile();
    if (!fresh) {
      for (let i = 0; i < 3; i++) {
        manager.appendMessage({ role: 'user', content: 'Synthetic history '.repeat(200), timestamp: Date.now() });
        manager.appendMessage(response());
      }
      chmodSync(file, scenario === 'non-private session' ? 0o644 : 0o600);
    }
    if (scenario === 'partial history on reopen') {
      const request = { id: 'fixture-request', authority: 'fixture', profile: 'fixture' };
      for (const event of ['requested', 'starting']) manager.appendCustomEntry(entryType, { session: manager.getSessionId(), request, event });
      const lines = readFileSync(file, 'utf8').trimEnd().split('\n');
      lines[lines.length - 1] = lines.at(-1).slice(0, -4);
      writeFileSync(file, lines.join('\n') + '\n');
    }
    const storage = fresh ? manager : SessionManager.open(file);
    const settingsManager = SettingsManager.inMemory({ compaction: { enabled: true, reserveTokens: 260000, keepRecentTokens: 200 }, retry: { enabled: false } });
    const modelRuntime = await ModelRuntime.create({ authPath: join(cwd, 'auth.json'), modelsPath: null, refreshOnCreate: false });
    let nextAction, summaries = 0, corrupted = false;
    const events = [];
    modelRuntime.registerProvider('offline', { baseUrl: 'http://127.0.0.1:1', api: 'openai-completions', apiKey: 'fixture-only',
      models: [{ id: 'fixture', name: 'Fixture', reasoning: false, input: ['text'], cost, contextWindow: 500000, maxTokens: 128000 }],
      streamSimple() {
        const stream = createAssistantMessageEventStream();
        const message = response(nextAction);
        nextAction = undefined;
        stream.push({ type: 'done', reason: message.stopReason, message });
        stream.end(message);
        return stream;
      } });
    const resourceLoader = new DefaultResourceLoader({ cwd, agentDir: cwd, settingsManager, noExtensions: true,
      noSkills: true, noPromptTemplates: true, noThemes: true, noContextFiles: true, additionalExtensionPaths: [extension],
      extensionFactories: [pi => {
        pi.events.on('fight:compaction', event => events.push(event.event));
        pi.on('session_before_compact', () => { summaries++; });
        pi.on('agent_settled', () => {
          if (scenario === 'history changed after request' && events.includes('requested') && !corrupted) {
            corrupted = true;
            appendFileSync(file, '{partial\n');
          }
        });
      }] });
    await resourceLoader.reload();
    assert.deepEqual(resourceLoader.getExtensions().errors, []);
    const { session } = await createAgentSession({ cwd, agentDir: cwd, modelRuntime, model: modelRuntime.getModel('offline', 'fixture'),
      settingsManager, resourceLoader, sessionManager: storage, tools: ['fight_compaction_timing'] });
    t.after(() => session.dispose());
    const errors = [];
    await session.bindExtensions({ mode: 'tui', uiContext: { setStatus() {}, setFooter() {}, notify() {} }, onError: error => errors.push(error) });
    const run = async action => {
      nextAction = action;
      await session.prompt('Synthetic timing action');
      return storage.getEntries().findLast(entry => entry.message?.role === 'toolResult').message.content[0].text;
    };
    if (fresh) {
      assert.equal(existsSync(file), false);
      await session.prompt('Initial private fixture conversation: ' + 'Synthetic history '.repeat(200));
      chmodSync(file, 0o600);
      await session.prompt('Next fixture turn: ' + 'Synthetic history '.repeat(200));
      assert.match(await run('request'), /Early native compaction requested/);
      assert.deepEqual(storage.getEntries().filter(entry => entry.customType === entryType).map(entry => entry.data.event),
        ['requested', 'starting', 'checkpoint-saved']);
      assert.equal(summaries, 1);
      assert.deepEqual(errors, []);
      return;
    }
    if (scenario === 'partial history on reopen') {
      assert.match(await run('cancel'), /storage|history/i);
      assert.match(await run('request'), /storage|history/i);
      assert.deepEqual(storage.getEntries().filter(entry => entry.customType === entryType).map(entry => entry.data.event), ['requested']);
    } else if (scenario === 'non-private session') {
      assert.match(await run('request'), /storage|history/i);
      assert.ok(!storage.getEntries().some(entry => entry.customType === entryType));
    } else {
      assert.match(await run('request'), /Early native compaction requested/);
      assert.deepEqual(storage.getEntries().filter(entry => entry.customType === entryType).map(entry => entry.data.event), ['requested']);
    }
    const inspected = JSON.parse(await run('inspect'));
    assert.match(inspected.storage, /held|unverified/);
    assert.equal(summaries, 0);
    assert.ok(!events.includes('early-request-settled'));
    assert.deepEqual(errors, []);
  });
}
