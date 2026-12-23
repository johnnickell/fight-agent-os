// Owning SDK qualification: package/direct loading, registration and surviving status commands.
// Run with installed Pi node_modules and a task-owned ignored evidence directory. No provider calls.
import assert from 'node:assert/strict';
import { mkdirSync, mkdtempSync, readFileSync, realpathSync, existsSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const modules = resolve(process.argv[2]), evidence = resolve(process.argv[3]);
mkdirSync(evidence, { recursive: true });
const fixture = realpathSync.native(mkdtempSync(join(evidence, 'loading-')));
const home = join(fixture, 'home'), root = join(fixture, 'project'), agentDir = join(home, '.pi/agent');
for (const path of [home, root, agentDir]) mkdirSync(path, { recursive: true, mode: 0o700 });
// Select the disposable HOME before importing any SDK or harness module with default operator paths.
process.env.HOME = home; process.env.PI_CODING_AGENT_DIR = agentDir; process.env.PI_OFFLINE = '1';
process.chdir(root);
for (const key of ['FIGHT_SCREENING_PHASE', 'FIGHT_SCREENING_TASK', 'FIGHT_SCREENING_CHECKOUT']) delete process.env[key];
process.env.TERM = 'xterm-256color';
const provider = resolve(dirname(fileURLToPath(import.meta.url)), '../../../..');
const harness = process.env.FIGHT_QUALIFICATION_HARNESS ? resolve(process.env.FIGHT_QUALIFICATION_HARNESS) : join(provider, 'harness/pi');
const manifest = JSON.parse(readFileSync(join(harness, 'package.json'), 'utf8'));
const entries = manifest.pi.extensions.map(path => resolve(harness, path));
const packagedDefaults = JSON.parse(readFileSync(join(harness, 'profiles/subagents.json'), 'utf8'));
const sdk = await import(pathToFileURL(join(modules, '@earendil-works/pi-coding-agent/dist/index.js')));
const runtime = await sdk.ModelRuntime.create({ authPath: join(agentDir, 'auth.json'), modelsPath: null,
  modelsStorePath: join(agentDir, 'models.json'), refreshOnCreate: false });
let credentialReads = 0;
runtime.getApiKeyForProvider = async () => { credentialReads++; throw new Error('Unexpected credential resolution'); };
const model = runtime.getModel('openai-codex', 'gpt-6.1-sol'); assert.ok(model);
const expectedCommands = ['fight-audit-runs', 'fight-build-resume-session', 'fight-compact-at-idle',
  'fight-policy', 'fight-repair-limit', 'fight-retry-repair', 'fight-workflow'];
const expectedFlags = ['fight-tool-policy'];
const expectedTools = ['fight_build_adopt_candidate', 'fight_build_continue_stage', 'fight_build_revise', 'fight_build_stage', 'fight_compaction_question',
  'fight_compaction_timing', 'fight_continue_simplify', 'fight_project', 'fight_resume_repair', 'fight_sync_checkout', 'fight_workflow_status'];
const scenarios = [];
let outcomes = 0;
async function load(paths) {
  const settings = sdk.SettingsManager.inMemory({ compaction: { enabled: false }, retry: { enabled: false } });
  const eventBus = sdk.createEventBus();
  const loader = new sdk.DefaultResourceLoader({ cwd: root, agentDir, settingsManager: settings, eventBus,
    noExtensions: true, noSkills: true, noPromptTemplates: true, noThemes: true, noContextFiles: true,
    additionalExtensionPaths: paths });
  const defaults = [];
  eventBus.on('subagents:settings_loaded', payload => defaults.push(payload.settings));
  await loader.reload();
  return { settings, loader, loaded: loader.getExtensions(), defaults };
}
for (const [name, paths, mode] of [
  ['package', [harness], 'tui'], ['explicit', entries, 'tui'],
  ['package-and-explicit-deduplicated', [harness, ...entries], 'tui'],
  ['package-json', [harness], 'json'],
  ['package-no-tools', [harness], 'json'],
]) {
  const { settings, loader, loaded, defaults } = await load(paths);
  assert.deepEqual(loaded.errors, []); assert.deepEqual(loaded.warnings ?? [], []);
  assert.equal(loaded.extensions.length, entries.length);
  assert.deepEqual(defaults, [packagedDefaults]);
  assert.equal(existsSync(join(agentDir, 'subagents.json')), false);
  assert.equal(existsSync(join(root, '.pi/subagents.json')), false);
  outcomes += 3;
  // Upstream owns its own registration inventory; qualify Fight's contract and
  // one bundled engine without pinning the supplier's unrelated commands.
  assert.equal(loaded.extensions.filter(extension => extension.path.endsWith('/src/subagents-extension.ts')).length, 1);
  const registrations = key => loaded.extensions.filter(extension => !extension.path.endsWith('/src/subagents-extension.ts'))
    .flatMap(extension => [...extension[key].keys()]).sort();
  assert.deepEqual(registrations('commands'), expectedCommands);
  assert.deepEqual(registrations('flags'), expectedFlags);
  assert.deepEqual(registrations('tools'), expectedTools);
  outcomes += 6;
  const notices = [], errors = [];
  const { session } = await sdk.createAgentSession({ cwd: root, agentDir, modelRuntime: runtime, model,
    settingsManager: settings, resourceLoader: loader, sessionManager: sdk.SessionManager.inMemory(root), noTools: name === 'package-no-tools' });
  // A command must not fall through to a model/provider request.
  session.agent.streamFunction = async () => { throw new Error('Unexpected model request'); };
  try {
    await session.bindExtensions({ mode, uiContext: mode === 'tui' ? {
      setStatus() {}, setWidget() {},
      onTerminalInput: () => () => {}, addAutocompleteProvider() {},
      notify(message) { notices.push(message); }, select: async () => undefined,
    } : undefined, onError: error => errors.push(error) });
    if (name === 'package-no-tools') { assert.equal(session.getActiveToolNames().includes('bash'), false); outcomes++; }
    if (mode === 'tui') {
      await session.prompt('/fight-workflow'); assert.match(notices.at(-1), /workflow/); outcomes++;
      await session.prompt('/fight-policy'); assert.match(notices.at(-1), /not-selected/); outcomes++;
    }
    await session.extensionRunner.emit({ type: 'session_shutdown' });
    assert.deepEqual(errors, []); assert.equal(session.model.id, model.id); outcomes += 2;
    scenarios.push({ name, mode, commands: registrations('commands'), flags: registrations('flags'), tools: registrations('tools') });
  } finally { session.dispose(); }
}
assert.equal(credentialReads, 0);
assert.equal(existsSync(join(home, 'Library/Application Support/Fight Agent OS/jev')), false); outcomes += 2;
console.log(JSON.stringify({ result: 'passed', runtime: sdk.VERSION, fixture, scenarios, outcomes,
  liveProviderRequests: 0, realCredentialReads: credentialReads, operatorStateCreated: false }));
