import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { DefaultResourceLoader } from '../../vendor/pi-subagents/node_modules/@earendil-works/pi-coding-agent/dist/index.js';

const extensionPath = fileURLToPath(new URL('../../src/workflow-extension.ts', import.meta.url));

// Call the adapter in isolation; no native terminal, provider, or stage authority is created.
export async function adapter(cwd, entries = [], sessionId = randomUUID()) {
  const loader = new DefaultResourceLoader({ cwd, agentDir: cwd, noExtensions: true, noSkills: true,
    noPromptTemplates: true, noThemes: true, noContextFiles: true, additionalExtensionPaths: [extensionPath] });
  await loader.reload();
  const { extensions, runtime, errors } = loader.getExtensions();
  assert.deepEqual(errors, []);
  const [extension] = extensions;
  const notices = [];
  const directory = join(cwd, '.runs', 'sessions');
  mkdirSync(directory, { recursive: true });
  const file = join(directory, sessionId + '.jsonl');
  const manager = { getSessionId: () => sessionId, getEntries: () => entries, getBranch: () => entries, getLeafId: () => null, getHeader: () => ({}),
    getSessionDir: () => directory, getSessionFile: () => file };
  const ctx = { cwd, mode: 'tui', isIdle: () => true, hasPendingMessages: () => false, getContextUsage: () => undefined, sessionManager: manager,
    ui: { notify: message => notices.push(message), setStatus() {}, setFooter() {} } };
  runtime.getCommands = () => ['ask', 'what', 'work', 'build', 'writing-for-agents', 'land', 'audit-simplify', 'simplify'].map(skill => ({ source: 'skill', name: `skill:${skill}` }));
  const save = () => {
    const header = { type: 'session', version: 3, id: sessionId, cwd, timestamp: new Date().toISOString() };
    writeFileSync(file, [header, ...entries].map(row => JSON.stringify(row)).join('\n') + '\n');
  };
  runtime.appendEntry = (customType, data) => {
    entries.push({ type: 'custom', customType, data, id: randomUUID(), timestamp: new Date().toISOString() });
    save();
  };
  const invoke = async (name, event) => {
    for (const handler of extension.handlers.get(name)) {
      const result = await handler(event, ctx);
      if (result) return result;
    }
  };
  await invoke('session_start', { reason: 'startup' });
  const call = name => extension.tools.get(name).definition.execute('test', {}, undefined, undefined, ctx);
  const status = async () => (await call('fight_workflow_status')).details;
  let commandResult;
  runtime.sendUserMessage = (text, { expandPromptTemplates }) => {
    assert.equal(expandPromptTemplates, true);
    commandResult = extension.commands.get(text.slice(1)).handler('', ctx);
  };
  const settleTurn = async (aborted = false) => {
    await invoke('agent_settled', { aborted });
    await commandResult;
  };
  const revise = async request => {
    const tool = extension.tools.get('fight_build_revise');
    assert.ok(tool, 'Pi exposes a revision operation to the coordinator');
    return (await tool.definition.execute('test', request, undefined, undefined, ctx)).content[0].text;
  };
  return { invoke, call, status, revise, settleTurn, save, command: (name, args) => extension.commands.get(name).handler(args, ctx), input: text => invoke('input', { source: 'interactive', text }), entries, notices, sessionId, ctx, ui: ctx.ui, append: runtime.appendEntry, close: () => invoke('session_shutdown', { reason: 'quit' }) };
}
