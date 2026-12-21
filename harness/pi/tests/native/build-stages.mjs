// Real private copied engine/SDK initialization with controlled faux responses.
// Not genuine Build authority, independent acceptance, publication or interactive evidence.
// Usage: node build-stages.mjs PI_NODE_MODULES TASK_EVIDENCE INSTALLED_HARNESS [NEW_HARNESS_FOR_LEGACY_READ]
// Sync only: use --sync-only [NEW_HARNESS_FOR_LEGACY_READ [--legacy-unpublished]] instead of the optional argument.
// Current repair accounting: use --repair-accounting [PRE_CHANGE_HARNESS] instead.
// Current one-shot admission recovery: use --admission-continuation with a copied candidate package.
// Work and QA refusal orders using historical Review: use --work-refusal.
// Direct repair input: use --repair-accounting --direct-add, --direct-total, or --direct-continue.
// Approved candidate recovery: use --repair-accounting --adopt-candidate.
import { exerciseSync } from './sync-stages.mjs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createHash, randomUUID } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, realpathSync, renameSync, rmdirSync, statSync, symlinkSync, unlinkSync, writeFileSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const modules = resolve(process.argv[2]), evidence = resolve(process.argv[3]), harness = realpathSync(resolve(process.argv[4]));
mkdirSync(evidence, { recursive: true });
const fixture = realpathSync(mkdtempSync(join(evidence, 'stages-'))), root = join(fixture, 'target'), agentDir = join(fixture, 'agent');
for (const path of [root, agentDir, join(fixture, 'home')]) mkdirSync(path, { mode: 0o700 });
process.env.HOME = join(fixture, 'home'); process.env.PI_CODING_AGENT_DIR = agentDir; process.env.PI_OFFLINE = '1';
delete process.env.PI_CODING_AGENT_SESSION_DIR;
// Controlled trusted-launch fixture only. Never synthesize interactive input.
process.env.FIGHT_WORKFLOW_PHASE = 'build'; process.env.FIGHT_WORKFLOW_TASK = 'TASK-00561'; process.env.FIGHT_WORKFLOW_CHECKOUT = root;
const load = path => import(pathToFileURL(path));
const accountingOnly = process.argv[5] === '--repair-accounting';
const adoptCandidate = accountingOnly && process.argv[6] === '--adopt-candidate';
const syncOnly = process.argv[5] === '--sync-only';
const admissionContinuation = process.argv[5] === '--admission-continuation';
const workRefusal = process.argv[5] === '--work-refusal';
const candidateHarness = workRefusal || accountingOnly || admissionContinuation ? undefined : syncOnly ? process.argv[6] : process.argv[5];
const candidateScope = candidateHarness && (await load(join(resolve(candidateHarness), 'src/build/sync.mjs'))).syncScope;
const sdk = await load(join(modules, '@earendil-works/pi-coding-agent/dist/index.js'));
const ai = await load(join(modules, '@earendil-works/pi-ai/dist/index.js'));
const { runToolCall } = await load(join(modules, '@earendil-works/pi-agent-core/dist/index.js'));
const { stageBinding, sessionWorkflow, publishWorkflow, rememberSdkSession } = await load(join(harness, 'src/build/authority.mjs'));
const { WorkflowAccess } = await load(join(harness, 'src/workflow/access.mjs'));
const git = (...args) => execFileSync('git', ['-C', root, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
git('init', '--initial-branch=topic/controlled-consumer');
writeFileSync(join(root, 'CLAUDE.md'), 'Controlled fixture. No genuine Work, acceptance, provider or publication effects.');
mkdirSync(join(root, 'work-items')); writeFileSync(join(root, 'work-items/assigned.md'), '# TASK-00561\nState: approved-to-code (fixture only).\n');
const buildRecord = join(root, accountingOnly ? 'planning/tasks/00561-TASK.md' : 'work-items/assigned.md');
const originalScope = '- Complete the supplier-backed commands.';
if (accountingOnly) {
  mkdirSync(dirname(buildRecord), { recursive: true });
  writeFileSync(buildRecord, `---\nid: TASK-00561\nstatus: ready-for-agent\n---\n\n${originalScope}\n`);
}
git('add', '.'); git('-c', 'user.name=Harness fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Controlled fixture');
const settingsData = { packages: [harness], skills: [fileURLToPath(new URL('../../../../.pi/skills', import.meta.url))], sessionDir: join(agentDir, 'sessions'),
  compaction: { enabled: false }, retry: { enabled: adoptCandidate, maxRetries: 1, baseDelayMs: 1 } };
writeFileSync(join(agentDir, 'settings.json'), JSON.stringify(settingsData)); process.chdir(root);
const roles = ['engineer', 'reviewer', 'qa', 'land'];
const faux = ai.fauxProvider({ provider: 'faux', tokensPerSecond: 1000,
  models: ['coordinator', ...roles].map(id => ({ id, contextWindow: 200000, reasoning: true })) });
const runtime = await sdk.ModelRuntime.create({ authPath: join(agentDir, 'auth.json'), modelsPath: null, refreshOnCreate: false });
runtime.registerNativeProvider(faux.provider);
const cases = [], errors = [], outcomes = [], sessions = new Set();
let requests = 0, starts = 0, currentId;
const context = join(root, '.runs/build/TASK-00561/run/context.md'); mkdirSync(join(root, '.runs/build/TASK-00561/run'), { recursive: true });
writeFileSync(context, `Controlled target facts for ${root}, TASK-00561. No genuine operator selection.`);
const preparedStart = ({ checkout, branch, head, repairsUsed, repairLimit }) =>
  `- Prepared start: ${JSON.stringify({ checkout, branch, head, repairsUsed, repairLimit })}\n`;
writeFileSync(join(dirname(context), 'ledger.md'), preparedStart({ checkout: root, branch: git('branch', '--show-current'),
  head: git('rev-parse', 'HEAD'), repairsUsed: 0, repairLimit: 5 }));
const fresh = (name, role = 'engineer', repairsUsed = 0, repair = false, timeout = 20) => {
  const attempt = join(root, '.runs/build/TASK-00561/run', name); mkdirSync(attempt);
  writeFileSync(join(attempt, 'request.md'), 'Controlled transport only. Read the fixture context. No real target Work, independent verdict or publication.');
  return { task: 'TASK-00561', role, checkout: root, base: root, branch: 'topic/controlled-consumer', context,
    record: buildRecord, head: git('rev-parse', 'HEAD'), attempt,
    provider: 'faux', model: role, thinking: 'high', timeout, repair, repairsUsed, repairLimit: 5 };
};
async function loadSession({ sessionManager, sessionStartEvent }, extensionFactories) {
  const settings = sdk.SettingsManager.create(root, agentDir, { projectTrusted: true }), events = sdk.createEventBus();
  const loader = new sdk.DefaultResourceLoader({ cwd: root, agentDir, settingsManager: settings, eventBus: events,
    noThemes: true, noPromptTemplates: true, extensionFactories });
  await loader.reload(); assert.deepEqual(loader.getExtensions().errors, []);
  const { session } = await sdk.createAgentSession({ cwd: root, agentDir, modelRuntime: runtime,
    model: faux.getModel('coordinator'), thinkingLevel: 'medium', settingsManager: settings, resourceLoader: loader,
    sessionManager, sessionStartEvent });
  events.on('subagents:started', event => { starts++; currentId = event.id; });
  assert.equal(loader.getExtensions().extensions.filter(extension => extension.flags.has('fight-build-stages')).length, 0);
  assert.equal(loader.getExtensions().extensions.filter(extension => extension.path.endsWith('/src/subagents-extension.ts')).length, 1);
  return { session, services: { cwd: root, agentDir, modelRuntime: runtime }, diagnostics: [] };
}
async function create(sessionManager = sdk.SessionManager.create(root, settingsData.sessionDir), { mode, notify, extensionFactories } = {}) {
  const loaded = await loadSession({ sessionManager }, extensionFactories), { session } = loaded;
  await session.bindExtensions({ onError: error => errors.push(error.message), mode,
    ...(notify && { uiContext: { ...session.extensionRunner.getUIContext(), notify } }) });
  return loaded;
}
async function call(session, name, args) {
  session.setActiveToolsByName([...session.getActiveToolNames(), name]);
  const tools = session.agent.state.tools;
  return runToolCall({ type: 'toolCall', id: randomUUID(), name, arguments: args }, {
    tools, assistantMessage: ai.fauxAssistantMessage([]), context: { messages: session.messages, tools },
    beforeToolCall: ctx => session.agent.beforeToolCall(ctx), afterToolCall: ctx => session.agent.afterToolCall(ctx) });
}
const text = result => result.result.content.filter(block => block.type === 'text').map(block => block.text).join('\n');
async function refused(session, request, reason, label) {
  const before = starts, result = await call(session, 'fight_build_stage', request);
  assert.equal(result.isError, true, label); assert.match(text(result), reason, label); assert.equal(starts, before, label);
  assert.equal(existsSync(join(request.attempt, 'dispatch.lock')), false, label); cases.push({ refused: label });
}
if (admissionContinuation) {
  writeFileSync(join(root, '.git/info/exclude'), '/.runs/\n');
  const notices = [], tui = { mode: 'tui', notify: text => notices.push(text) };
  let { session: owner } = await create(undefined, tui);
  faux.setResponses([ai.fauxAssistantMessage('Controlled coordinator starts.')]);
  await owner.prompt('Controlled Build fixture. No publication authority.', { source: 'interactive' });
  const sessionFile = owner.sessionManager.getSessionFile();
  assert.ok(existsSync(sessionFile));
  const report = join(root, '.runs/qa/TASK-00561/qa.md');
  mkdirSync(dirname(report), { recursive: true });
  const prior = 'Controlled original QA bytes; not an independent verdict.\n';
  const success = ai.fauxAssistantMessage('Controlled worker completed.');
  const evidenceRows = [];
  const stage = async request => JSON.parse(text(await call(owner, 'fight_build_stage', request)));
  const resume = request => call(owner, 'fight_build_continue_stage', { task: request.task, attempt: request.attempt });
  const hold = async (request, reason) => {
    const before = starts, attempts = readdirSync(dirname(request.attempt)), result = await resume(request);
    assert.equal(result.isError, true, text(result));
    assert.match(text(result), reason);
    assert.equal(starts, before);
    assert.deepEqual(readdirSync(dirname(request.attempt)), attempts);
  };
  const refuseLoading = () => {
    const manager = globalThis[Symbol.for('pi-subagents:manager')], { spawn } = manager;
    const omitWorkflow = loaded => ({ ...loaded, extensions: loaded.extensions.filter(row => !row.path.endsWith('/workflow-extension.ts')) });
    manager.spawn = function (pi, ctx, agent, prompt, options) {
      return spawn.call(this, pi, ctx, agent, prompt, { ...options, beforeSessionStart(child, signal) {
        const loader = child.resourceLoader, { getExtensions } = loader;
        loader.getExtensions = () => omitWorkflow(getExtensions.call(loader));
        try { return options.beforeSessionStart(child, signal); }
        finally { loader.getExtensions = getExtensions; }
      } });
    };
    return () => { manager.spawn = spawn; };
  };
  const checkContinued = async (request, prerequisite, invoke = () => resume(request), reportPath = report) => {
    const file = join(request.attempt, 'sdk-outcome.json'), original = readFileSync(file), priorBytes = readFileSync(reportPath);
    const before = starts, result = await invoke();
    assert.equal(result.isError, false, text(result));
    const row = JSON.parse(text(result));
    assert.deepEqual([row.role, row.head, row.repair, row.repairsUsed, row.repairLimit, row.admitted, row.acceptance],
      [request.role, request.head, request.repair, request.repairsUsed, request.repairLimit, true, false]);
    assert.equal(row.admissionRecovery.from, request.attempt);
    assert.equal(row.admissionRecovery.prerequisite, prerequisite);
    assert.notEqual(row.attempt, request.attempt);
    assert.deepEqual(readFileSync(join(row.attempt, 'request.md')), readFileSync(join(request.attempt, 'request.md')));
    assert.equal(starts - before, request.role === 'reviewer' ? 2 : 1);
    await hold(request, /already continued/i);
    assert.deepEqual(readFileSync(file), original);
    if (request.role !== 'reviewer') assert.deepEqual(readFileSync(reportPath), priorBytes);
    if (request.role !== 'engineer') assert.deepEqual(readFileSync(join(row.attempt, 'prior-report.md')), priorBytes);
    evidenceRows.push({ prerequisite, role: row.role, logicalAttempts: 1, sdkStarts: starts - before, originalOutcomeUnchanged: true,
      originalReportPreserved: true, repair: row.repair, repairsUsed: row.repairsUsed, repairLimit: row.repairLimit });
  };
  try {
    faux.setResponses([() => { writeFileSync(report, prior); return success; }]);
    assert.equal((await stage(fresh('qa-owner', 'qa'))).admitted, true);
    const ext = fresh('qa-extension-refusal', 'qa'), restore = refuseLoading();
    try {
      faux.setResponses([() => assert.fail('Refused QA must not reach the model')]);
      assert.equal((await stage(ext)).reason, 'stage-fight-extensions-unavailable');
    } finally { restore(); }
    const manager = globalThis[Symbol.for('pi-subagents:manager')], { checkExtensions, hasRunning } = manager;
    manager.checkExtensions = async () => { throw Error('Controlled extension loading failure'); };
    try { await hold(ext, /current Pi process has not verified.*extensions/i); }
    finally { manager.checkExtensions = checkExtensions; }
    manager.hasRunning = () => true;
    try { await hold(ext, /work-already-running/); } finally { manager.hasRunning = hasRunning; }
    git('switch', '--detach', ext.head);
    try { await hold(ext, /candidate-changed/); } finally { git('switch', ext.branch); }
    const receipt = join(ext.attempt, 'sdk-outcome.json'), withheld = `${receipt}.fixture-held`;
    renameSync(receipt, withheld);
    try { await hold(ext, /reconcile the qa SDK attempt/i); } finally { renameSync(withheld, receipt); }
    const originalContext = readFileSync(ext.context);
    writeFileSync(ext.context, 'Different assignment context.');
    try { await hold(ext, /reconcile the qa SDK attempt/i); } finally { writeFileSync(ext.context, originalContext); }
    faux.setResponses([success]);
    await checkContinued(ext, 'extensions');

    const backup = fresh('qa-occupied-backup', 'qa'), occupied = join(backup.attempt, 'prior-report.md');
    writeFileSync(occupied, 'Keep these occupied bytes.');
    assert.equal((await stage(backup)).reason, 'stage-report-retention-unverified');
    await hold(backup, /backup.*occupied/i);
    renameSync(occupied, `${occupied}.preserved`);
    writeFileSync(report, 'Conflicting report; not the original QA evidence.');
    await hold(backup, /original qa report owner/i);
    writeFileSync(report, prior);
    assert.equal(readFileSync(`${occupied}.preserved`, 'utf8'), 'Keep these occupied bytes.');
    await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose();
    ({ session: owner } = await create(sdk.SessionManager.open(sessionFile, settingsData.sessionDir), tui));
    await checkContinued(backup, 'retention', async () => {
      owner.setActiveToolsByName([...owner.getActiveToolNames(), 'fight_build_continue_stage']);
      faux.setResponses([({ messages }) => {
        assert.match(JSON.stringify(messages.findLast(message => message.role === 'user')), /fight_build_continue_stage/);
        return ai.fauxAssistantMessage([ai.fauxToolCall('fight_build_continue_stage', { task: backup.task, attempt: backup.attempt })], { stopReason: 'toolUse' });
      }, success, success]);
      await owner.prompt(`/skill:build ${backup.task}`, { source: 'interactive' });
      const result = owner.messages.findLast(message => message.role === 'toolResult' && message.toolName === 'fight_build_continue_stage');
      assert.ok(result, `Ordinary Build resume needs no second operator command: ${JSON.stringify(notices)}`);
      return { result, isError: result.isError };
    });

    const review = label => ({ ...fresh(label, 'reviewer'), reviewBase: git('rev-parse', 'HEAD') });
    const assess = ({ messages }) => {
      const message = messages.findLast(message => message.role === 'user');
      const prompt = typeof message.content === 'string' ? message.content : message.content.map(block => block.text).join('\n');
      const [, pass] = /Bound (standards|spec) assessment/.exec(prompt);
      const [, path] = /Write your complete independent assessment to (.+)\. Start/.exec(prompt);
      writeFileSync(path, `pass: ${pass}\nhead_commit: ${git('rev-parse', 'HEAD')}\nverdict: accept\nconfirmed_defects: []\n\nControlled ${pass} assessment.\n`);
      return success;
    };
    faux.setResponses([assess, assess]);
    const ownerReview = await stage(review('report-owner'));
    assert.equal(ownerReview.admitted, true);
    const canonical = ownerReview.reportObservation.path, saved = readFileSync(canonical);
    const changed = review('review-report-refusal');
    writeFileSync(canonical, 'Different bytes; cannot replace the original independent report.');
    assert.equal((await stage(changed)).reason, 'stage-prior-report-unverified');
    await hold(changed, /original reviewer report owner/i);
    writeFileSync(canonical, saved);
    faux.setResponses([assess, assess]);
    await checkContinued(changed, 'report', () => resume(changed), canonical);

    const qaFinding = fresh('qa-confirmed-finding', 'qa');
    faux.setResponses([() => {
      writeFileSync(report, `# QA report: ${qaFinding.task}\n- QA disposition: FAIL\n- Candidate: ${qaFinding.head}\n- Confirmed defects: ["QA-01"]\n\nControlled repair evidence.\n`);
      return success;
    }]);
    assert.equal((await stage(qaFinding)).admitted, true);
    const repair = fresh('engineer-repair-refused', 'engineer', 1, true);
    writeFileSync(join(repair.attempt, 'request.md'), 'Controlled repair.\n- Repair findings: qa:QA-01\n');
    const restoreRepair = refuseLoading();
    try {
      faux.setResponses([() => assert.fail('Refused Engineer must not reach the model')]);
      assert.equal((await stage(repair)).reason, 'stage-fight-extensions-unavailable');
    } finally { restoreRepair(); }
    faux.setResponses([success]);
    await checkContinued(repair, 'extensions');

    const again = fresh('qa-new-refusal', 'qa', 1), restoreAgain = refuseLoading();
    try {
      faux.setResponses([() => assert.fail('New refusal must not reach the model')]);
      assert.equal((await stage(again)).reason, 'stage-fight-extensions-unavailable');
      const before = starts, result = await resume(again);
      assert.equal(result.isError, true, text(result));
      const row = JSON.parse(text(result));
      assert.equal(row.reason, 'stage-fight-extensions-unavailable');
      assert.equal(starts - before, 1);
      await hold(row, /already.*continuation/i);
      await hold(again, /already continued/i);
    } finally { restoreAgain(); }
    const uncertain = fresh('qa-uncertain', 'qa', 1);
    const broken = globalThis[Symbol.for('pi-subagents:manager')], originalSpawn = broken.spawn;
    broken.spawn = () => { throw Error('Controlled lost startup result'); };
    try { assert.equal((await stage(uncertain)).executionSettled, false); }
    finally { broken.spawn = originalSpawn; }
    await hold(uncertain, /reconcile the qa SDK attempt/i);
    assert.deepEqual(errors, []);
    writeFileSync(join(evidence, 'admission-continuation.json'), JSON.stringify({ cases: evidenceRows,
      unchangedOrUncertainExtraDispatches: 0, repeatedContinuationExtraDispatches: 0, secondRefusalDispatches: 1,
      boundary: 'Copied Pi SDK and Harness, scripted model, controlled extension availability and report state; no real verdict or publication.' }, null, 2) + '\n');
    console.log('PASS: native active and resumed continuations preserve assignments, receipts, reports and repair totals; duplicates and uncertainty do not dispatch');
  } finally { await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose(); }
  process.exit(0);
}
// The current pair/QA route uses a private candidate package. The historical suite
// below still runs the single-reviewer producer when qualifying old receipts.
if (accountingOnly) {
  writeFileSync(join(root, '.git/info/exclude'), '/.runs/\n');
  const direct = /^--direct-(add|total|continue)$/.exec(process.argv[6] ?? '')?.[1];
  let continueOnce = false;
  const notices = [], tui = { mode: 'tui', notify: message => notices.push(message),
    ...(adoptCandidate && { extensionFactories: [pi => pi.on('agent_before_settle', event => {
      if (!continueOnce) return;
      continueOnce = false;
      return { continue: true, entries: [...event.entries, { type: 'custom_message', customType: 'fixture-follow-up',
        content: 'Controlled extension continuation, not operator input.', display: false }] };
    })] }) };
  let { session: owner } = await create(undefined, direct || adoptCandidate ? tui : undefined);
  const file = owner.sessionManager.getSessionFile();
  const status = async (used, limit = 5) => assert.deepEqual(
    JSON.parse(text(await call(owner, 'fight_workflow_status', { task: 'TASK-00561' }))).recordedBuild.repairs, { used, limit });
  const dispatch = async (request, ...responses) => {
    faux.setResponses(responses.length ? responses : [ai.fauxAssistantMessage('Controlled stage completed.')]);
    const result = await call(owner, 'fight_build_stage', request);
    assert.equal(result.isError, false, text(result));
    return JSON.parse(text(result));
  };
  const assignment = (request, body) => {
    writeFileSync(join(request.attempt, 'request.md'), body);
    return request;
  };
  const reviewBase = git('rev-parse', 'HEAD');
  const assess = (name, used, { finding = false, legacy = false, request = { ...fresh(name, 'reviewer', used), reviewBase } } = {}) => {
    const respond = ({ messages }) => {
      if (messages.at(-1).role === 'toolResult') return ai.fauxAssistantMessage('Controlled assessment submitted.');
      const prompt = messages.at(-1).content.map?.(block => block.text).join('\n') ?? messages.at(-1).content;
      const pass = /Bound (standards|spec) assessment\./.exec(prompt)[1];
      const verdict = finding && pass === 'spec' ? 'revise' : 'accept';
      const header = legacy ? '' : `confirmed_defects: ${verdict === 'revise' ? '["SP-01", "SP-02"]' : '[]'}\n`;
      const body = verdict === 'revise' ? [
        '```markdown', 'confirmed_defects: ["SP-EXAMPLE"]', '- Confirmed defect: SP-EXAMPLE', '```', '',
        legacy ? '- Confirmed defect: SP-01\n- Confirmed defect: SP-02' : 'SP-01 and SP-02: controlled defects.', '',
      ].join('\n') : 'Controlled advisory only.\n';
      return ai.fauxAssistantMessage([ai.fauxToolCall('write', { path: join(request.attempt, pass, 'assessment.md'),
        content: `pass: ${pass}\nhead_commit: ${request.head}\nverdict: ${verdict}\n${header}\n${body}` })], { stopReason: 'toolUse' });
    };
    return dispatch(request, respond, respond, respond, respond);
  };
  const withoutWorkerExtensions = async callback => {
    const registry = globalThis[Symbol.for('pi-subagents:manager')], spawn = registry.spawn;
    registry.spawn = function (pi, ctx, agent, prompt, options) {
      return spawn.call(this, pi, ctx, agent, prompt, { ...options, beforeSessionStart(child, signal) {
        const loader = child.resourceLoader, get = loader.getExtensions;
        loader.getExtensions = () => ({ ...get.call(loader), extensions: [] });
        try { return options.beforeSessionStart(child, signal); } finally { loader.getExtensions = get; }
      } });
    };
    try {
      const result = await callback();
      assert.equal(result.isError, true);
      const row = JSON.parse(text(result));
      assert.deepEqual([row.reason, row.admitted, row.executionSettled], ['stage-fight-extensions-unavailable', false, true]);
      return row;
    } finally { registry.spawn = spawn; }
  };
  const restart = async () => {
    await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose();
    ({ session: owner } = await create(sdk.SessionManager.open(file, settingsData.sessionDir)));
  };
  const commit = () => {
    git('-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Controlled implementation');
    return ai.fauxAssistantMessage('Controlled commit settled.');
  };
  if (adoptCandidate) {
    const task = 'TASK-00561', named = '- Repair findings: reviewer:SP-01, reviewer:SP-02';
    const paths = ['README.md', 'owner-walkthrough.md', 'planning/tasks/00561-TASK.md'];
    const input = (text, source = 'interactive') => owner.prompt(text, { source });
    const shutdown = async () => { await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose(); };
    const rows = () => owner.sessionManager.getEntries().filter(entry => entry.customType?.startsWith('fight-build-'));
    const decisions = () => rows().filter(entry => entry.customType === 'fight-build-candidate-adoption-v1');
    const success = ai.fauxAssistantMessage('Controlled response.');
    const use = (args, name = 'fight_build_adopt_candidate') =>
      () => ai.fauxAssistantMessage([ai.fauxToolCall(name, args)], { stopReason: 'toolUse' });
    const result = name => owner.messages.findLast(message => message.role === 'toolResult' && message.toolName === name);
    try {
      faux.setResponses([success]);
      await input('Controlled saved Build.');
      await dispatch(fresh('initial'));
      for (let i = 0; i < 4; i++) {
        await assess(`review-${i}`, i, { finding: true });
        await dispatch(assignment(fresh(`repair-${i + 1}`, 'engineer', i + 1, true), named));
      }
      const from = git('rev-parse', 'HEAD'), ledger = join(dirname(context), 'ledger.md');
      const exclusion = { task, branch: git('branch', '--show-current'), head: from,
        decision: 'Leave local PHP checks unrun.', passes: ['php'], untested: 'Local PHP behavior.' };
      const ledgerBytes = readFileSync(ledger, 'utf8') + `- Local verification decision: ${JSON.stringify(exclusion)}\n`;
      writeFileSync(ledger, ledgerBytes);
      const priorReview = await assess('paused-review', 4, { finding: true });
      const prior = readFileSync(priorReview.reportObservation.path);
      for (const path of paths) {
        const target = join(root, path);
        writeFileSync(target, (existsSync(target) ? readFileSync(target, 'utf8') : '') + '\nOwner confirmed the existing behavior.\n');
      }
      git('add', ...paths);
      commit();
      const head = git('rev-parse', 'HEAD'), before = rows(), started = starts;
      const request = { ...fresh('refused-before-approval', 'reviewer', 4), reviewBase };
      await refused(owner, request, /The Build candidate changed/, 'external three-file commit before approval');
      assert.deepEqual(rows(), before);
      const approval = `I approve the owner confirmations at ${head}. Continue Review.`;
      const args = { task, head, paths, reason: 'The three files record owner confirmations for the existing behavior.' };
      const deny = async (candidate, expected, source) => {
        faux.setResponses([use(candidate), success]);
        await input(approval, source);
        const refusal = result('fight_build_adopt_candidate');
        assert.equal(refusal.isError, true);
        assert.match(text({ result: refusal }), expected);
        assert.deepEqual(rows(), before);
        assert.equal(starts, started);
      };
      faux.setResponses([success]);
      await input('What changed in this commit?');
      assert.deepEqual(rows(), before);
      const noApproval = (isError, refusal) => {
        assert.equal(isError, true, 'a later turn cannot borrow unused approval');
        assert.match(text({ result: refusal }), /No current interactive operator request/);
      };
      const noIdleApproval = async () => {
        const refusal = await call(owner, 'fight_build_adopt_candidate', args);
        noApproval(refusal.isError, refusal.result);
      };
      continueOnce = true;
      faux.setResponses([success, use(args), success]);
      await input(approval);
      assert.equal(continueOnce, false);
      const continuation = result('fight_build_adopt_candidate');
      noApproval(continuation?.isError, continuation);
      await noIdleApproval();
      let abort, aborted;
      const stop = owner.subscribe(event => {
        if (event.type === 'agent_start') abort = owner.abort();
        if (event.type === 'agent_settled') aborted = event.aborted;
      });
      try {
        faux.setResponses([success]);
        await input(approval);
        await abort;
      } finally { stop(); }
      assert.equal(aborted, true, 'Pi must settle the aborted approval turn');
      await noIdleApproval();
      await deny(args, /No current interactive operator request/, 'extension');
      await deny(args, /No current interactive operator request/, 'rpc');
      await deny({ ...args, paths: paths.slice(1) }, /unapproved.*README\.md/);
      git('switch', '-c', 'topic/wrong-adoption-branch');
      await deny(args, /checkout branch.*differs/);
      git('switch', exclusion.branch);
      writeFileSync(join(root, 'pending.txt'), 'Preserve pending work.');
      await deny(args, /pending edits/);
      assert.equal(readFileSync(join(root, 'pending.txt'), 'utf8'), 'Preserve pending work.');
      unlinkSync(join(root, 'pending.txt'));
      git('switch', '-c', 'topic/unapproved-successor');
      commit();
      const drift = git('rev-parse', 'HEAD');
      git('branch', '-f', exclusion.branch, drift);
      git('switch', exclusion.branch);
      await deny(args, /differs from current HEAD/);
      await deny({ ...args, head: drift }, /not a direct child/);
      git('switch', 'topic/unapproved-successor');
      git('branch', '-f', exclusion.branch, head);
      git('switch', exclusion.branch);
      let retry;
      const unsubscribe = owner.subscribe(event => { if (event.type === 'auto_retry_start') retry = event.attempt; });
      try {
        faux.setResponses([
          ai.fauxAssistantMessage([], { stopReason: 'error', errorMessage: '503 Service Unavailable' }),
          ({ messages }) => {
            assert.equal(messages.at(-1).content[0].text, approval);
            return use(args)();
          },
          success,
        ]);
        await input(approval);
      } finally { unsubscribe(); }
      assert.equal(retry, 1, 'Pi must retry the same operator prompt');
      assert.equal(result('fight_build_adopt_candidate').isError, false, result('fight_build_adopt_candidate').content[0].text);
      assert.equal(decisions().length, 1, 'the approved three-file direct child should become the Build candidate');
      assert.equal(decisions()[0].data.decision, approval);
      assert.equal(starts, started, 'approval is not a worker dispatch');
      assert.deepEqual(rows().slice(0, -1), before);
      await shutdown();
      ({ session: owner } = await create(sdk.SessionManager.open(file, settingsData.sessionDir), tui));
      await noIdleApproval();
      faux.setResponses([use(args), success]);
      await input(approval);
      assert.equal(decisions().length, 1);
      assert.equal(result('fight_build_adopt_candidate').isError, false);
      faux.setResponses([({ messages }) => {
        const continuation = JSON.stringify(messages.findLast(message => message.role === 'user'));
        assert.match(continuation, new RegExp(`approved ${head} after ${from}`));
        assert.match(continuation, /4 used, 5 approved/);
        return success;
      }]);
      await input(`/skill:build ${task}`);
      await refused(owner, fresh('qa-before-current-review', 'qa', 4), /fresh independent Review/, 'old Review does not cover the adopted candidate');
      const review = await assess('adopted-review', 4);
      assert.equal(review.reviewPair.verdict, 'accept');
      assert.equal(review.head, head);
      assert.equal(review.verification, undefined, 'an A-only exclusion must not bind to adopted B');
      assert.equal(readFileSync(ledger, 'utf8'), ledgerBytes);
      assert.deepEqual(review.priorReport.candidate, from);
      assert.deepEqual(readFileSync(review.priorReport.path), prior);
      assert.deepEqual(Object.values(review.reviewPair.workers).map(worker => [worker.head, worker.admitted]), [[head, true], [head, true]]);
      assert.equal(starts, started + 2);
      await status(4);

      // The coordinator re-records applicability using the original approval, not a new operator request.
      const applicable = { ...exclusion, head };
      const applicableLedger = ledgerBytes + `- Local verification decision: ${JSON.stringify(applicable)}\n`;
      writeFileSync(ledger, applicableLedger);
      const scopedReview = await assess('adopted-review-with-applicability', 4);
      assert.equal(scopedReview.reviewPair.verdict, 'accept');
      assert.equal(scopedReview.head, head);
      assert.deepEqual(scopedReview.verification, applicable);
      assert.deepEqual(Object.values(scopedReview.reviewPair.workers).map(worker => [worker.head, worker.admitted]), [[head, true], [head, true]]);
      assert.equal(readFileSync(ledger, 'utf8'), applicableLedger);
      assert.equal(starts, started + 4);
      assert.equal(decisions().length, 1);
      await status(4);

      git('switch', 'topic/unapproved-successor');
      git('branch', '-f', exclusion.branch, drift);
      git('switch', exclusion.branch);
      const after = rows();
      await refused(owner, { ...fresh('drifted-review', 'reviewer', 4), reviewBase }, /candidate changed/i, 'an unapproved successor must not dispatch');
      assert.deepEqual(rows(), after);
      assert.equal(starts, started + 4);
      assert.deepEqual(errors, []);
      writeFileSync(join(evidence, 'candidate-adoption.json'), JSON.stringify({ from, head, drift, repairCount: [4, 5],
        nativeRetry: retry, reviewStarts: starts - started, decisions: decisions().length, verification: [
          { attempt: 'adopted-review', head: review.head, passes: review.verification?.passes ?? [], reviewStarts: 2 },
          { attempt: 'adopted-review-with-applicability', head: scopedReview.head, passes: scopedReview.verification.passes, reviewStarts: 2 },
        ], boundary: 'Disposable saved Pi session; scripted model/operator and assessments; no hosted effects.' }, null, 2) + '\n');
      console.log(`PASS: Pi ${sdk.VERSION} candidate adoption, restart, exact-head verification decisions and drift refusal`);
    } finally { await shutdown(); }
    process.exit(0);
  }
  if (direct) {
    const ordinary = 'fight-build-sdk-attempt-v1', approval = 'fight-build-repair-allowance-v1', task = 'TASK-00561';
    const used = direct === 'continue' ? 5 : 4;
    const rows = () => owner.sessionManager.getEntries().filter(entry => [ordinary, approval].includes(entry.customType));
    const approvals = () => rows().filter(entry => entry.customType === approval);
    const shutdown = async () => { await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose(); };
    const input = (text, source = 'interactive') => owner.prompt(text, { source });
    let unexpectedTurns = 0;
    const unexpectedTurn = () => { unexpectedTurns++; return ai.fauxAssistantMessage('Unexpected model turn.'); };
    let host;
    try {
      faux.setResponses([ai.fauxAssistantMessage('Save disposable coordinator history.')]);
      await input('Controlled Build fixture.');
      await dispatch(fresh('initial'));
      const named = '- Repair findings: reviewer:SP-01, reviewer:SP-02\nControlled repair assignment.';
      for (let i = 0; i < used; i++) {
        await assess(`review-${i}`, i, { finding: true });
        await dispatch(assignment(fresh(`repair-${i + 1}`, 'engineer', i + 1, true), named));
      }
      const lastReview = await assess('paused-review', used, { finding: true });
      const before = rows(), started = starts, canonical = lastReview.reportObservation.path;
      const findings = readFileSync(canonical);
      const report = (limit, count = used) => assert.deepEqual(approvals().map(({ data }) => [data.repairsUsed, data.limit]), [[count, limit]]);
      // Ordinary model turns and lookalike text can never write an approval.
      for (const [text, source] of [['continue'], ['Could we give it more?'], ['> Add three repairs'],
        ['Set the total to twenty one not really'], ['Add three repairs', 'extension'], ['Add three repairs', 'rpc']]) {
        faux.setResponses([ai.fauxAssistantMessage('Controlled non-approval response.')]);
        await input(text, source);
        assert.deepEqual(rows(), before);
      }
      if (direct !== 'continue') {
        const text = direct === 'add' ? 'Add three repairs.' : 'Set the total to seven';
        faux.setResponses([unexpectedTurn]);
        if (direct === 'add') {
          git('switch', '-c', 'topic/wrong-candidate-branch');
          try {
            await input(text);
            assert.deepEqual(rows(), before);
            assert.match(notices.at(-1), /checkout branch or HEAD differs/);
          } finally { git('switch', lastReview.branch); }
        }
        await input(text);
        const total = direct === 'add' ? 8 : 7;
        await status(4, total);
        report(total);
        assert.match(notices.at(-1), new RegExp(`4 repairs used.*Approved total ${total}; ${total - 4} available`));
        assert.deepEqual(rows().slice(0, -1), before);
        if (direct === 'total') {
          await input(`/fight-repair-limit ${task} 8`);
          await status(4, 8);
          assert.deepEqual(approvals().map(({ data }) => [data.repairsUsed, data.limit]), [[4, 7], [4, 8]]);
        }
        assert.equal(starts, started);
        assert.deepEqual(readFileSync(canonical), findings);
      } else {
        const text = 'Give it three more repairs and continue';
        const inspect = ({ messages }) => {
          const last = messages.findLast(message => message.role === 'user');
          assert.match(last.content.map(block => block.text).join('\n'), /5 used, 8 approved, 3 available/);
        };
        faux.setResponses([context => {
          inspect(context);
          return ai.fauxAssistantMessage([], { stopReason: 'aborted', errorMessage: 'Controlled interruption before dispatch' });
        }]);
        await input(text);
        assert.equal(owner.messages.at(-1).stopReason, 'aborted');
        report(8);
        assert.equal(starts, started);
        const parent = owner.sessionId;
        await shutdown();
        owner = undefined;
        for (const key of ['FIGHT_WORKFLOW_PHASE', 'FIGHT_WORKFLOW_TASK', 'FIGHT_WORKFLOW_CHECKOUT']) delete process.env[key];
        const incoming = sdk.SessionManager.create(root, settingsData.sessionDir);
        host = await sdk.createAgentSessionRuntime(loadSession, { cwd: root, agentDir, sessionManager: incoming });
        let switching;
        const bind = session => session.bindExtensions({ mode: 'tui', onError: error => errors.push(error.message),
          uiContext: { ...session.extensionRunner.getUIContext(), notify: message => notices.push(message) },
          commandContextActions: { switchSession: (path, options) => {
            assert.equal(path, file);
            return switching = host.switchSession(path, options);
          } } });
        host.setRebindSession(bind);
        await bind(host.session);
        const repair = assignment({ ...fresh('resume-repair', 'engineer', 6, true), repairLimit: 8 }, named);
        faux.setResponses([context => {
          inspect(context);
          return ai.fauxAssistantMessage([ai.fauxToolCall('fight_build_stage', repair)], { stopReason: 'toolUse' });
        }, ai.fauxAssistantMessage('Controlled Engineer repair.'), ai.fauxAssistantMessage('Await independent assessment.')]);
        await host.session.prompt(`Give ${task} three more repairs and continue`, { source: 'interactive' });
        await new Promise(resolve => setImmediate(resolve)); // The native handoff command is queued outside the input handler.
        assert.ok(switching, 'Pi should switch to the original Build');
        await switching;
        owner = host.session;
        assert.equal(owner.sessionId, parent);
        await status(6, 8);
        report(8);
        assert.equal(starts, started + 1);
        const outcome = JSON.parse(readFileSync(join(repair.attempt, 'sdk-outcome.json'), 'utf8'));
        assert.deepEqual([outcome.parent, outcome.admitted, outcome.executionSettled, outcome.repairsUsed, outcome.repairLimit, outcome.acceptance],
          [parent, true, true, 6, 8, false]);
        assert.deepEqual(outcome.repairEvidence[0].findings, ['SP-01', 'SP-02']);
        const after = rows();
        faux.setResponses([unexpectedTurn]);
        await input(text);
        assert.deepEqual(rows(), after);
        assert.equal(starts, started + 1);
        assert.doesNotMatch(notices.at(-1), /\/fight-repair-limit/);
        assert.deepEqual(readFileSync(canonical), findings);
        for (const used of [6, 7, 8]) {
          await assess(`exhaustion-review-${used}`, used, { finding: true,
            request: { ...fresh(`exhaustion-review-${used}`, 'reviewer', used), reviewBase, repairLimit: 8 } });
          if (used < 8) await dispatch(assignment({ ...fresh(`exhaustion-repair-${used + 1}`, 'engineer', used + 1, true), repairLimit: 8 }, named));
        }
        await status(8, 8);
        const exhausted = rows(), beforeReplay = starts;
        const limitCommand = `/fight-repair-limit ${task} 9`, resumeCommand = `/skill:build ${task}`;
        await input(text);
        const replayNotice = notices.at(-1);
        assert.deepEqual(rows(), exhausted);
        assert.equal(starts, beforeReplay);
        console.log(`Exhausted replay (no new approval or stage): ${replayNotice}`);
        assert.match(replayNotice, /nothing changed.*8 used, 8 approved, 0 available/i);
        assert.ok(replayNotice.includes(limitCommand) && replayNotice.indexOf(resumeCommand) > replayNotice.indexOf(limitCommand));

        faux.setResponses([({ messages }) => {
          const prompt = JSON.stringify(messages.findLast(message => message.role === 'user'));
          assert.ok(prompt.includes(limitCommand) && prompt.includes(resumeCommand));
          return ai.fauxAssistantMessage('Controlled exhausted Build, waiting for the operator.');
        }]);
        await input(resumeCommand);
        assert.equal(owner.messages.at(-1).stopReason, 'stop');
        assert.deepEqual(rows(), exhausted);
        assert.equal(starts, beforeReplay);

        faux.setResponses([unexpectedTurn]);
        await input(limitCommand);
        const approvalNotice = notices.at(-1);
        assert.match(approvalNotice, /8 repairs used.*Approved total 9; 1 available.*No repair started/);
        await status(8, 9);
        assert.deepEqual(rows().slice(0, -1), exhausted);
        assert.equal(starts, beforeReplay);
        await input(limitCommand); // Repeating the same total cannot add a second credit.
        assert.deepEqual(approvals().map(({ data }) => [data.repairsUsed, data.limit]), [[5, 8], [8, 9]]);

        const next = assignment({ ...fresh('resume-after-exhaustion', 'engineer', 9, true), repairLimit: 9 }, named);
        faux.setResponses([({ messages }) => {
          assert.match(JSON.stringify(messages.findLast(message => message.role === 'user')), /8 used, 9 approved, 1 available/);
          return ai.fauxAssistantMessage([ai.fauxToolCall('fight_build_stage', next)], { stopReason: 'toolUse' });
        }, ai.fauxAssistantMessage('Controlled Engineer repair.'), ai.fauxAssistantMessage('Await independent assessment.')]);
        await input(resumeCommand);
        await status(9, 9);
        const resumed = JSON.parse(readFileSync(join(next.attempt, 'sdk-outcome.json'), 'utf8'));
        assert.deepEqual([resumed.parent, resumed.admitted, resumed.executionSettled, resumed.repairsUsed, resumed.repairLimit], [parent, true, true, 9, 9]);
        assert.equal(starts, beforeReplay + 1);
        console.log(`Approval: ${approvalNotice} Resume admitted one repair in the original Build (9 used, 9 approved, 0 available).`);
        faux.setResponses([unexpectedTurn]);
        await input('Set the total to eleven');
        await status(9, 11);
        assert.deepEqual(approvals().map(({ data }) => [data.repairsUsed, data.limit]), [[5, 8], [8, 9], [9, 11]]);
        assert.equal(starts, beforeReplay + 1);
      }
      assert.equal(unexpectedTurns, 0);
      assert.deepEqual(errors, []);
      writeFileSync(join(evidence, `direct-repair-${direct}.json`), JSON.stringify({ sdk: sdk.VERSION, fixtureOnly: true,
        approvals: approvals().map(({ data }) => data), newStages: rows().slice(before.length).filter(row => row.customType === ordinary).map(({ data }) => data) }, null, 2) + '\n');
      console.log(`PASS: Pi ${sdk.VERSION} direct ${direct} repair input, ${used} used at the original limit of 5`);
    } finally { if (host) await host.dispose(); else if (owner) await shutdown(); }
    process.exit(0);
  }
  try {
    faux.setResponses([ai.fauxAssistantMessage('Controlled coordinator intake.')]);
    await owner.prompt('Retain this disposable native session.');
    await dispatch(fresh('before-supplier'));
    await status(0);
    // A passing baseline command would start a worker and record a debit here.
    faux.setResponses([ai.fauxAssistantMessage('Ordinary remaining implementation.')]);
    await refused(owner, fresh('false-debit-before-review', 'engineer', 1, true), /repair-evidence/,
      'remaining implementation cannot spend a repair before any independent finding');
    const scope = '- Complete the supplier-backed commands and their approved help text.';
    writeFileSync(buildRecord, readFileSync(buildRecord, 'utf8').replace(originalScope, scope));
    git('add', buildRecord); commit();
    const ledger = join(dirname(context), 'ledger.md');
    writeFileSync(ledger, readFileSync(ledger, 'utf8') + `- Scope decision: ${JSON.stringify({ from: reviewBase,
      head: git('rev-parse', 'HEAD'), decision: 'Include approved help text after the supplier arrived.',
      edits: [{ before: originalScope, after: scope }] })}\n`);
    await restart();
    const { resolveBuild, adoptScope, claimBuild } = await load(join(harness, 'src/build/repair-owner.mjs'));
    const adopted = await resolveBuild({ cwd: root, task: 'TASK-00561', find: () => file });
    assert.equal(adopted.needsScopeCheckpoint, true);
    claimBuild(adopted.taskDir, owner.sessionId, adopted.run);
    adoptScope(adopted, (type, data) => owner.sessionManager.appendCustomEntry(type, data), owner.sessionManager.getEntries());
    assert.ok(owner.sessionManager.getEntries().some(entry => entry.customType === 'fight-build-task-scope-v1'));
    for (let i = 1; i <= 4; i++) {
      await dispatch(fresh(`remaining-${i}`), i === 2 ? commit : () => ai.fauxAssistantMessage('Ordinary remaining work.'));
      if (i === 2) await restart();
      await status(0);
    }
    await assess('advisory-review', 0);
    const qaReport = join(root, '.runs/qa/TASK-00561/qa.md');
    const qa = (name, used, disposition, body, ids = [], afterReport = () => {}) => {
      const request = fresh(name, 'qa', used);
      return dispatch(request, () => ai.fauxAssistantMessage([ai.fauxToolCall('write', { path: qaReport,
        content: `# QA report: TASK-00561\n- QA disposition: ${disposition}\n- Candidate: ${request.head}\n- Confirmed defects: ${JSON.stringify(ids)}\n\n${body}\n` })],
      { stopReason: 'toolUse' }), () => {
        afterReport();
        return ai.fauxAssistantMessage('Controlled QA submitted.');
      });
    };
    await qa('incomplete-qa', 0, 'INCOMPLETE', [
      'A supplier check is missing. These withdrawn markers are examples, not findings:',
      '> - Confirmed defect: QA-QUOTED',
      '',
      '<!--', '- Confirmed defect: QA-COMMENT', '-->',
      '<pre>', `# QA report: TASK-00561\n- QA disposition: FAIL\n- Candidate: ${git('rev-parse', 'HEAD')}\n- Confirmed defects: ["QA-HTML"]\n`,
      '- Confirmed defect: QA-HTML', '</pre>',
      '```markdown', '- Confirmed defect: QA-OLD', '```',
      '  ~~~~markdown', '~~~', '- Confirmed defect: QA-LONG-FENCE', '  ~~~~',
      '```markdown', '- Confirmed defect: QA-UNCLOSED',
    ].join('\n'));
    for (const id of ['QA-COMMENT', 'QA-HTML', 'QA-OLD', 'QA-QUOTED', 'QA-LONG-FENCE', 'QA-UNCLOSED']) {
      faux.setResponses([ai.fauxAssistantMessage('Controlled attempt to repair a withdrawn finding.')]);
      await refused(owner, assignment(fresh(`repair-${id}`, 'engineer', 1, true), `- Repair findings: qa:${id}`),
        /repair-evidence/, 'hidden, quoted and fenced examples cannot spend a repair');
    }
    await status(0);
    await dispatch(fresh('collect-evidence'));
    const input = join(root, 'work-items/assigned.md'), original = readFileSync(input, 'utf8');
    const dirty = `${original}\nControlled defect only in this working tree.\n`;
    writeFileSync(input, dirty);
    const dirtyReview = await assess('negative-review', 0, { finding: true });
    assert.ok(dirtyReview.reviewSubject.snapshot);
    const named = '- Repair findings: reviewer:SP-01, reviewer:SP-02\nFix both confirmed findings.';
    git('restore', '--', 'work-items/assigned.md');
    assert.equal(git('status', '--porcelain=v1'), '');
    const staleReview = assignment(fresh('same-head-stale-review', 'engineer', 1, true), named);
    assert.equal(staleReview.head, dirtyReview.head);
    faux.setResponses([ai.fauxAssistantMessage('The defect is already absent.')]);
    await refused(owner, staleReview, /verify the current independent reviewer report/, 'cleaned checkout cannot spend a dirty Review finding');
    await status(0);
    writeFileSync(input, dirty);
    await refused(owner, assignment(fresh('review-example', 'engineer', 1, true), '- Repair findings: reviewer:SP-EXAMPLE'),
      /repair-evidence/, 'a fenced example in the paired Review cannot spend a repair');
    await refused(owner, assignment(fresh('free-repair'), named), /repair-evidence/, 'cannot call corrective work free');
    await refused(owner, assignment(fresh('missing-names'), 'Fix the findings.'), /repair-evidence/, 'must state distinct independent work');
    await refused(owner, assignment(fresh('mixed-free-fix'),
      '- Independent work: Collect missing QA evidence.\nAlso fix the confirmed Review defect SP-01 on this candidate.'),
      /repair-evidence/, 'a free assignment cannot add instructions outside its independent scope');
    await refused(owner, assignment(fresh('mixed-paid-fix', 'engineer', 1, true),
      `${named}\n- Independent work: Collect missing QA evidence.`),
      /repair-evidence/, 'a repair cannot declare a second independent scope');
    await dispatch(assignment(fresh('unrelated'), '- Independent work: Collect missing QA evidence.'));
    await refused(owner, assignment(fresh('foreign-finding', 'engineer', 1, true), '- Repair findings: qa:SP-01'),
      /repair-evidence/, 'an ID from a different report is not evidence');
    const reviewRepair = await dispatch(assignment(fresh('review-repair', 'engineer', 1, true), named), () => {
      git('restore', '--', 'work-items/assigned.md');
      return commit();
    });
    assert.deepEqual(reviewRepair.repairEvidence[0].findings, ['SP-01', 'SP-02']);
    await refused(owner, assignment(fresh('stale-finding', 'engineer', 2, true), named), /repair-evidence/, 'changed head needs fresh assessment');
    await assess('fresh-review', 1);
    const qaFix = name => assignment(fresh(name, 'engineer', 2, true), '- Repair findings: qa:QA-01');
    await qa('changed-during-qa', 1, 'FAIL', 'QA-01: checkout changed after the report.', ['QA-01'], () => writeFileSync(input, dirty));
    faux.setResponses([ai.fauxAssistantMessage('This report did not cover the changed checkout.')]);
    await refused(owner, qaFix('repair-qa-drift'), /verify the current independent qa report/,
      'QA drift between binding and settlement leaves no repair evidence');
    await status(1);
    git('restore', '--', 'work-items/assigned.md');
    await qa('qa-finding-before-no-start', 1, 'FAIL', 'QA-01: controlled defect.', ['QA-01']);
    const beforeRefusal = readFileSync(qaReport, 'utf8');
    const deniedQA = fresh('qa-no-start-after-finding', 'qa', 1);
    await withoutWorkerExtensions(() => call(owner, 'fight_build_stage', deniedQA));
    await restart();
    await refused(owner, fresh('unnamed-work-after-qa-no-start', 'engineer', 1), /name the confirmed findings/,
      'a verified QA no-start cannot hide the current finding after restart');
    await dispatch(assignment(fresh('separate-work-after-qa-no-start', 'engineer', 1),
      '- Independent work: Collect missing evidence.'), () => ai.fauxAssistantMessage('Controlled evidence collected.'));
    assert.equal(readFileSync(qaReport, 'utf8'), beforeRefusal);
    await status(1);
    await qa('qa-successor-after-no-start', 1, 'FAIL', 'QA-01: reconfirmed in a bound successor.', ['QA-01']);
    writeFileSync(input, dirty);
    const dirtyQA = await qa('negative-qa', 1, 'FAIL', [
      '```markdown', '<!--', '- Confirmed defect: QA-EXAMPLE', '```', '',
      'Withdrawn example: <!--', '- Confirmed defect: QA-WITHDRAWN', '-->', '',
      'Replay includes the literal delimiter `<!--`.', '', 'QA-01: controlled defect.',
    ].join('\n'), ['QA-01']);
    await refused(owner, assignment(fresh('withdrawn-qa', 'engineer', 2, true), '- Repair findings: qa:QA-WITHDRAWN'),
      /repair-evidence/, 'a genuine declaration after a comment does not make the commented ID eligible');
    const originalQA = readFileSync(qaReport, 'utf8');
    writeFileSync(qaReport, originalQA.replace('TASK-00561', 'TASK-99999'));
    await refused(owner, assignment(fresh('foreign-report', 'engineer', 2, true), '- Repair findings: qa:QA-01'),
      /repair-evidence/, 'copied foreign report bytes cannot authorize a debit');
    writeFileSync(qaReport, originalQA);
    git('restore', '--', 'work-items/assigned.md');
    const staleQA = qaFix('same-head-stale-qa');
    assert.equal(staleQA.head, dirtyQA.head);
    faux.setResponses([ai.fauxAssistantMessage('The QA defect is already absent.')]);
    await refused(owner, staleQA, /verify the current independent qa report/, 'cleaned checkout cannot spend a dirty QA finding');
    await status(1);
    writeFileSync(input, dirty);
    const reserve = qaFix('qa-repair-no-start');
    const noStart = await withoutWorkerExtensions(() => call(owner, 'fight_build_stage', reserve));
    assert.equal(noStart.repairsUsed, 2);
    const originalReceipt = readFileSync(join(reserve.attempt, 'sdk-outcome.json'), 'utf8');
    git('restore', '--', 'work-items/assigned.md');
    await restart();
    await refused(owner, qaFix('retry-stale-dirty-qa'), /verify the current independent qa report/,
      'a no-start reservation cannot reuse a stale dirty QA finding after restart');
    await status(2);
    await qa('withdrawn-after-reservation', 2, 'FAIL', 'QA-02: controlled defect.', ['QA-02']);
    await refused(owner, qaFix('retry-withdrawn'), /verify the current independent qa report/,
      'the latest bound report no longer confirms the reserved finding');
    const refresh = await qa('negative-qa-refreshed', 2, 'FAIL', 'New evidence on the same head for QA-01.', ['QA-01']);
    await restart();
    writeFileSync(input, dirty);
    await refused(owner, qaFix('retry-stale-clean-qa'), /verify the current independent qa report/,
      'a clean reconfirmation cannot authorize a retry on changed working-tree contents');
    await status(2);
    git('restore', '--', 'work-items/assigned.md');
    const currentQA = readFileSync(qaReport, 'utf8');
    writeFileSync(qaReport, currentQA.replace('TASK-00561', 'TASK-99999'));
    await refused(owner, qaFix('retry-foreign'), /verify the current independent qa report/, 'foreign report cannot reconfirm a reservation');
    renameSync(qaReport, `${qaReport}.saved`);
    await refused(owner, qaFix('retry-missing'), /verify the current independent qa report/, 'missing report cannot reconfirm a reservation');
    renameSync(`${qaReport}.saved`, qaReport);
    writeFileSync(qaReport, currentQA);
    await refused(owner, assignment(qaFix('changed-assignment'), '- Repair findings: qa:QA-01\nDifferent instructions.'),
      /original reserved repair assignment/, 'refresh does not authorize changing the reserved assignment');
    await status(2);
    const qaRepair = await dispatch(qaFix('qa-repair-retry'), commit);
    assert.deepEqual(qaRepair.repairEvidence, [{ attempt: refresh.attempt, digest: refresh.reportObservation.digest, findings: ['QA-01'] }]);
    assert.notEqual(noStart.repairEvidence[0].digest, qaRepair.repairEvidence[0].digest);
    assert.equal(readFileSync(join(reserve.attempt, 'sdk-outcome.json'), 'utf8'), originalReceipt);
    await restart();
    await status(2);
    console.log(`PASS: Pi ${sdk.VERSION} current Build repair accounting; controlled SDK workers, Review pair and QA`);
  } finally { await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose(); }
  if (process.argv[6]) {
    const legacy = realpathSync(resolve(process.argv[6]));
    const selectPackage = selected => writeFileSync(join(agentDir, 'settings.json'), JSON.stringify({ ...settingsData, packages: [selected] }));
    const close = async () => { await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose(); };
    for (const [task, mixedScope] of [
      ['TASK-00562', ''],
      ['TASK-00563', 'Continue as discussed.'],
      ['TASK-00564', 'Finish the remaining commands from the original request; no independent defect correction.\nAlso fix the Review defect.'],
    ]) {
      const mixed = Boolean(mixedScope);
      selectPackage(legacy);
      const notices = [];
      const ui = { mode: 'tui', notify: message => notices.push(message) };
      ({ session: owner } = await create(undefined, ui));
      const history = owner.sessionManager.getSessionFile(), branch = git('branch', '--show-current');
      const run = join(root, '.runs/build', task, 'historic'), context = join(run, 'context.md');
      const record = join(root, `work-items/${task}.md`);
      writeFileSync(record, `# ${task}\nHistorical repair correction fixture.`);
      git('add', record); commit();
      let head = git('rev-parse', 'HEAD');
      mkdirSync(run, { recursive: true }); writeFileSync(context, 'Controlled original Build scope.');
      writeFileSync(join(run, 'ledger.md'), preparedStart({ checkout: root, branch, head, repairsUsed: 0, repairLimit: 5 }));
      const make = (name, repairsUsed, { repair = false, role = 'engineer', repairLimit = 5 } = {}) => {
        const attempt = join(run, name); mkdirSync(attempt);
        return assignment({ task, role, attempt, branch, checkout: root, base: root, context, record, head,
          provider: 'faux', model: role, thinking: 'high', timeout: 20, repair, repairsUsed, repairLimit },
        'Finish remaining implementation from the original request; no independent defect correction.');
      };
      faux.setResponses([ai.fauxAssistantMessage('Controlled legacy coordinator intake.')]);
      await owner.prompt('Retain this disposable original Pi session.');
      await dispatch(make('initial', 0));
      const historical = [];
      let reserved;
      for (const i of [1, 2, 3, 4]) {
        if (mixed && i === 4) await assess(null, null, { legacy: true, request: { ...make('advisory-only', 3, { role: 'reviewer' }), reviewBase } });
        const request = make(`implementation-${i}`, i, { repair: true });
        if (mixed && i === 1) assignment(request, mixedScope);
        if (i === 3) assignment(request, '- Independent work: Finish remaining implementation.');
        if (i === 4) assignment(request, mixed ?
          'Finish remaining implementation from the original request; no independent defect correction.\nOnly update the help text for the supplier command.' :
          'Finish the remaining commands from the original request; no independent defect correction.');
        if (i === 2) {
          reserved = await withoutWorkerExtensions(() => call(owner, 'fight_build_stage', make('implementation-reserved', i, { repair: true })));
          assert.equal(reserved.repairsUsed, i);
          if (mixed) {
            await close(); selectPackage(harness);
            ({ session: owner } = await create(sdk.SessionManager.open(history, settingsData.sessionDir), ui));
            const before = starts;
            await owner.prompt(`/fight-repair-correct ${task} implementation-reserved Do not credit unresolved work.`);
            assert.match(notices.at(-1), /Settle the outstanding admission prerequisite/);
            assert.equal(starts, before);
            await close(); selectPackage(legacy);
            ({ session: owner } = await create(sdk.SessionManager.open(history, settingsData.sessionDir), ui));
            await assess(null, null, { legacy: true, request: { ...make('advisory-during-hold', i, { role: 'reviewer' }), reviewBase } });
          }
        }
        if (!mixed && i === 4) {
          const commands = join(root, 'work-items/commands.txt');
          historical.push(await dispatch(request, () => {
            writeFileSync(commands, 'Controlled remaining command completed.\n');
            git('add', commands);
            return commit();
          }));
          const input = head;
          head = git('rev-parse', 'HEAD');
          assert.notEqual(head, input);
          assert.equal(historical.at(-1).settledCandidate?.head, head);
        } else historical.push(await dispatch(request));
      }
      if (mixed) {
        await assess(null, null, { finding: true, legacy: true, request: { ...make('review-with-defects', 4, { role: 'reviewer' }), reviewBase } });
        await dispatch(assignment(make('actual-repair', 5, { repair: true }),
          'Fix both confirmed Review findings on this candidate; no independent defect correction.'));
        writeFileSync(join(historical[0].attempt, 'request.md'), 'Different request from the one dispatched.');
      }
      const receipt = row => join(row.attempt, 'sdk-outcome.json');
      const originalReceipts = [reserved, ...historical].map(row => readFileSync(receipt(row), 'utf8'));
      await close(); selectPackage(harness);
      ({ session: owner } = await create(sdk.SessionManager.open(history, settingsData.sessionDir), ui));
      const counts = async (used, limit) => assert.deepEqual(
        JSON.parse(text(await call(owner, 'fight_workflow_status', { task }))).recordedBuild.repairs, { used, limit });
      let startsBefore = starts;
      try {
        await counts(mixed ? 5 : 4, 5);
        if (mixed) {
          await refused(owner, assignment(make('exhausted-repair', 6, { repair: true }), '- Repair findings: reviewer:SP-01'),
            /accounting-invalid/, 'exhaustion holds corrective work');
          await dispatch(assignment(make('independent-at-limit', 5), '- Independent work: Finish remaining implementation.'));
          await counts(5, 5);
          await owner.prompt(`/fight-repair-limit ${task} 7`);
          await counts(5, 7);
          await refused(owner, assignment(make('legacy-review-is-not-new-proof', 6, { repair: true, repairLimit: 7 }),
            '- Repair findings: reviewer:SP-01'), /repair-evidence/, 'legacy prose preserves history but cannot authorize a new repair');
          await owner.prompt(`/fight-repair-correct ${task} actual-repair Confirmed defects were fixed.`);
          assert.match(notices.at(-1), /scope.*not.*explicit/i);
          await owner.prompt(`/fight-repair-correct ${task} implementation-1 Original implementation.`);
          assert.match(notices.at(-1), /assignment changed/);
          writeFileSync(join(historical[0].attempt, 'request.md'), mixedScope);
          await owner.prompt(`/fight-repair-correct ${task} implementation-1 The operator describes this as ordinary work.`);
          assert.match(notices.at(-1), /scope.*not.*explicit/i);
          await counts(5, 7);
          startsBefore = starts;
        }
        const alias = mixed ? 'implementation-reserved' : 'implementation-2';
        const otherAlias = mixed ? 'implementation-2' : 'implementation-reserved';
        if (mixed) {
          writeFileSync(receipt(reserved), originalReceipts[2]);
          await owner.prompt(`/fight-repair-correct ${task} ${alias} Wrong original receipt.`);
          assert.match(notices.at(-1), /original SDK outcome disagrees/);
          writeFileSync(receipt(reserved), originalReceipts[0]);
          const retryRequest = join(historical[1].attempt, 'request.md');
          const originalRequest = readFileSync(retryRequest);
          writeFileSync(retryRequest, 'Unrelated retry assignment.');
          await owner.prompt(`/fight-repair-correct ${task} ${otherAlias} Changed retry assignment.`);
          assert.match(notices.at(-1), /assignment changed/);
          writeFileSync(retryRequest, originalRequest);
          await counts(5, 7);
        }
        for (let i = mixed ? 2 : 1; i <= 4; i++) {
          await owner.prompt(`/fight-repair-correct ${task} ${i === 2 ? alias : `implementation-${i}`} Original request explicitly excludes independent defect correction; the original SDK outcome confirms it ran.`);
          assert.match(notices.at(-1), /No stage started/);
        }
        const corrected = owner.sessionManager.getEntries().filter(entry => entry.customType === 'fight-build-repair-correction-v1');
        const original = owner.sessionManager.getEntries().find(entry => entry.data?.attempt === reserved.attempt && entry.data.executionSettled);
        assert.equal(corrected.filter(entry => entry.data.attempt === original.id).length, 1);
        await owner.prompt(`/fight-repair-correct ${task} ${otherAlias} Cannot credit the same reservation through its other alias.`);
        assert.match(notices.at(-1), /not an uncorrected/);
        await owner.prompt(`/fight-repair-correct ${task} implementation-4 Repeat correction.`);
        assert.match(notices.at(-1), /not an uncorrected/);
        await counts(mixed ? 2 : 0, mixed ? 7 : 5);
        assert.equal(starts, startsBefore);
        assert.deepEqual([reserved, ...historical].map(row => readFileSync(receipt(row), 'utf8')), originalReceipts);
      } finally { await close(); }
      ({ session: owner } = await create(sdk.SessionManager.open(history, settingsData.sessionDir), ui));
      try {
        const used = mixed ? 2 : 0, limit = mixed ? 7 : 5;
        const before = starts;
        for (const alias of ['implementation-reserved', 'implementation-2']) {
          await owner.prompt(`/fight-repair-correct ${task} ${alias} Do not credit either alias again after restart.`);
          assert.match(notices.at(-1), /not an uncorrected/);
        }
        assert.equal(starts, before);
        await counts(used, limit);
        const { resolveBuild, checkSyncRepairAccounting } = await load(join(harness, 'src/build/repair-owner.mjs'));
        const find = () => history;
        const recovered = await resolveBuild({ cwd: root, task, find });
        assert.deepEqual([recovered.repairsUsed, recovered.limit], [used, limit]);
        await dispatch(assignment(make('next-dispatch', used, { repairLimit: limit }), '- Independent work: Finish unrelated implementation.'));
        await counts(used, limit);
        // Seed only the publication observation; test Sync's real accounting reader without publication.
        const pr = 'https://github.com/fight-fixtures/target/pull/42';
        const land = { ...make('retained-land', used, { role: 'land', repairLimit: limit }), workflow: 'build',
          parent: owner.sessionId, session: randomUUID(), state: 'completed', upstreamStatus: 'completed',
          admitted: true, executionSettled: true, acceptance: false, publication: { pr, branch, baseBranch: 'develop', head } };
        writeFileSync(join(land.attempt, 'sdk-outcome.json'), JSON.stringify(land));
        owner.sessionManager.appendCustomEntry('fight-build-sdk-attempt-v1', land);
        const sync = { ...make('sync-subject', used, { repairLimit: limit }), context: join(dirname(run), 'sync', 'context.md'),
          sync: { pr, baseBranch: 'develop', publishedHead: head, baseHead: reviewBase } };
        await checkSyncRepairAccounting({ cwd: root }, sync, find);
        await assert.rejects(checkSyncRepairAccounting({ cwd: root }, { ...sync, repairsUsed: mixed ? 5 : 4 }, find),
          /accounting-changed/);
      } finally { await close(); }
    }
    console.log('PASS: Historical SDK debits corrected 4/5 → 0/5; vague and contradictory mixed histories each 5/7 → 2/7 after restart, next dispatch and Sync');
  }
  process.exit(0);
}
if (syncOnly) {
  for (const key of ['FIGHT_WORKFLOW_PHASE', 'FIGHT_WORKFLOW_TASK', 'FIGHT_WORKFLOW_CHECKOUT']) delete process.env[key];
  await syncProbe();
  process.exit(0);
}
let { session } = workRefusal ? {} : await create();
if (!workRefusal) try {
  const status = JSON.parse(text(await call(session, 'fight_workflow_status', {})));
  assert.equal(status.workflow.skill, 'build');
  const original = sessionWorkflow(session.sessionManager);
  assert.ok(session.getActiveToolNames().includes('fight_build_stage'), 'stage tool is available before dispatch');
  publishWorkflow(session.sessionManager, new WorkflowAccess('land', { taskId: 'TASK-99999', checkout: harness }));
  for (const [label, patch, reason] of [
    ['wrong-head', { head: '0'.repeat(40) }, /candidate-changed/], ['wrong-role', { role: 'unknown' }, /role/],
    ['foreign-base', { base: harness }, /base-mismatch/], ['foreign-record', { record: join(harness, 'README.md') }, /target-context-mismatch/],
  ]) await refused(session, { ...fresh(label), ...patch }, reason, label);
  const registry = globalThis[Symbol.for('pi-subagents:manager')];
  const capabilities = registry.capabilities;
  try {
    registry.capabilities = {};
    await refused(session, fresh('missing-capability'), /capability-unavailable/, 'missing supported hooks, no fallback');
  } finally { registry.capabilities = capabilities; }
  const skills = { engineer: 'work', reviewer: 'review', qa: 'qa', land: 'land' };
  // Every round is a fresh SDK session, including the bounded repair/assessors.
  // Reports deliberately remain negative/incomplete/wrong-subject fixtures.
  for (const [index, role] of ['engineer', 'reviewer', 'qa', 'engineer', 'reviewer', 'qa', 'land'].entries()) {
    const used = index >= 3 ? 1 : 0, request = fresh(`round-${index}-${role}`, role, used, index === 3);
    const report = role === 'reviewer' ? join(root, '.runs/reviews/TASK-00561/review.md') : role === 'qa' ? join(root, '.runs/qa/TASK-00561/qa.md') : null;
    const responses = [() => {
      requests++;
      const child = registry.getRecord(currentId).session, binding = stageBinding(child.sessionManager);
      assert.equal(dirname(child.sessionManager.getSessionFile()), join(request.attempt, 'sessions'));
      assert.equal(binding.evidenceDir, candidateScope ? undefined : join(root, '.runs/tasks/TASK-00561/runs/run'));
      assert.equal(binding.role, role); assert.equal(binding.skill, skills[role]);
      assert.equal(sessionWorkflow(child.sessionManager).skill, skills[role]); assert.equal(binding.head, request.head);
      assert.equal(child.model.id, role); assert.equal(child.thinkingLevel, 'high');
      assert.ok(!child.getActiveToolNames().includes('fight_build_stage'), 'stage owners cannot coordinate nested Build');
      for (const tool of ['read', 'bash', 'write', 'edit', 'fight_workflow_status']) assert.ok(child.getActiveToolNames().includes(tool), `${role} needs ${tool}`);
      assert.ok(!sessions.has(child.sessionId)); sessions.add(child.sessionId);
      assert.equal(child.messages.filter(message => message.role === 'user').length, 1);
      assert.ok(child.systemPrompt.includes('Controlled fixture.'));
      return ai.fauxAssistantMessage([ai.fauxText(`Early controlled ${role}`), ai.fauxToolCall('fight_workflow_status', {})], { stopReason: 'toolUse' });
    }];
    if (report) responses.push(() => {
      requests++; return ai.fauxAssistantMessage([ai.fauxToolCall('write', { path: report,
        content: role === 'reviewer' ? `---\nreview_handoff_version: 3\ntask: TASK-00561\nhead_commit: ${'0'.repeat(40)}\nverdict: revise\n---\nControlled negative report ${index}; not acceptance.\n` :
          `# QA report: TASK-00561\n- QA disposition: INCOMPLETE\nControlled probe ${index}; no technical acceptance or real QA.\n` })], { stopReason: 'toolUse' });
    });
    responses.push(() => { requests++; return ai.fauxAssistantMessage(`Controlled ${role} terminal result; not acceptance.`); });
    let outcome;
    if (index === 0) {
      faux.setResponses([() => {
        requests++; assert.ok(session.getActiveToolNames().includes('fight_build_stage'), 'Build default is active without a flag');
        return ai.fauxAssistantMessage([ai.fauxToolCall('fight_build_stage', request)], { stopReason: 'toolUse' });
      },
        ...responses, () => { requests++; return ai.fauxAssistantMessage('Controlled coordinator return, not acceptance.'); }]);
      await session.prompt('Exercise the controlled pipeline, not a real assignment.');
      const result = session.messages.find(message => message.role === 'toolResult' && message.toolName === 'fight_build_stage');
      assert.ok(result); assert.equal(result.isError, false, JSON.stringify(result)); outcome = JSON.parse(result.content[0].text);
    } else {
      faux.setResponses(responses); const result = await call(session, 'fight_build_stage', request);
      assert.equal(result.isError, false, text(result)); outcome = JSON.parse(text(result));
    }
    assert.equal(outcome.acceptance, false); assert.equal(outcome.admitted, true); assert.equal(outcome.executionSettled, true);
    assert.equal(outcome.role, role); assert.equal(outcome.repairsUsed, used); assert.equal(session.thinkingLevel, 'medium');
    if (report) { assert.equal(outcome.reportObservation.changed, true); assert.equal(outcome.reportObservation.ownerSession, outcome.session); }
    outcomes.push(outcome);
    const before = starts; assert.equal((await call(session, 'fight_build_stage', request)).isError, true); assert.equal(starts, before);
  }
  assert.equal(sessions.size, 7); assert.equal(starts, 7);
  await refused(session, fresh('reset-budget', 'engineer'), /accounting-changed/, 'repair budget reset');
  await refused(session, { ...fresh('pin-drift', 'engineer', 1), model: 'qa' }, /pin-changed/, 'model pin drift');
  // SDK siblings cannot dispatch nested stages, regardless of displayed selection.
  faux.setResponses([() => { requests++; return ai.fauxAssistantMessage('Unbound advice only.'); }]);
  const siblingId = registry.spawn(null, null, 'fight-explorer', 'Controlled unbound sibling.', { isBackground: true });
  await registry.waitForAll(); const sibling = registry.getRecord(siblingId).session;
  assert.equal(sessionWorkflow(sibling.sessionManager).taskId, null);
  await refused(sibling, fresh('sibling', 'engineer', 1), /stage-sdk-worker-cannot-dispatch/, 'unbound sibling');
  const siblingWorkflow = sessionWorkflow(sibling.sessionManager);
  publishWorkflow(sibling.sessionManager, original);
  try { await refused(sibling, fresh('nested-build', 'engineer', 1), /stage-sdk-worker-cannot-dispatch/, 'SDK subordinate even with Build-shaped selection'); }
  finally { publishWorkflow(sibling.sessionManager, siblingWorkflow); }
  const failure = fresh('provider-error', 'engineer', 1);
  faux.setResponses([() => { requests++; return ai.fauxAssistantMessage([], { stopReason: 'error', errorMessage: 'Controlled provider failure' }); }]);
  const failed = await call(session, 'fight_build_stage', failure); assert.equal(failed.isError, true);
  const failureOutcome = JSON.parse(text(failed)); assert.equal(failureOutcome.state, 'error'); assert.equal(failureOutcome.acceptance, false);
  const pending = (_context, options) => {
    requests++; return new Promise(resolve => {
      const finish = () => resolve(ai.fauxAssistantMessage([], { stopReason: 'aborted' }));
      if (options.signal.aborted) finish(); else options.signal.addEventListener('abort', finish, { once: true });
    });
  };
  const rootsBeforeAbort = readdirSync(join(root, '.runs')).sort();
  faux.setResponses([pending]); const timed = await call(session, 'fight_build_stage', fresh('timeout', 'engineer', 1, false, 1));
  assert.equal(timed.isError, true); const timeoutOutcome = JSON.parse(text(timed)); assert.equal(timeoutOutcome.reason, 'timeout');
  assert.deepEqual(readdirSync(join(root, '.runs')).sort(), rootsBeforeAbort);
  await session.reload(); // Supported actual runtime replacement, not a fake handler call.
  await refused(session, fresh('reload-reset', 'engineer'), /accounting-changed/, 'reload preserves repairs');
  let entered;
  const streaming = new Promise(resolve => { entered = resolve; });
  faux.setResponses([(context, options) => { entered(); return pending(context, options); }]);
  const duringShutdown = call(session, 'fight_build_stage', fresh('during-shutdown', 'engineer', 1));
  await streaming;
  await session.extensionRunner.emit({ type: 'session_shutdown', reason: 'reload' });
  const stopped = await duringShutdown; assert.equal(stopped.isError, true);
  const shutdownOutcome = JSON.parse(text(stopped)); assert.equal(shutdownOutcome.acceptance, false);
  assert.ok(['parent-shutdown-or-reload', 'record-unavailable-or-replaced'].includes(shutdownOutcome.reason));
  // The actual outcome, not a fabricated checkpoint, governs replacement.
  await session.reload();
  if (!shutdownOutcome.executionSettled) await refused(session, fresh('reload-uncertain', 'engineer', 1), /stage-execution-unreconciled/, 'reload uncertainty');
  else cases.push({ reconciled: 'shutdown settled; still requires external-effect inspection' });
  assert.deepEqual(errors, []);
  writeFileSync(join(evidence, 'summary.json'), JSON.stringify({ pass: true, sdk: sdk.VERSION, harness, fixture,
    controlledOnly: true, realBuildJourney: false, independentAcceptance: false,
    cases, outcomes, failureOutcome, timeoutOutcome, shutdownOutcome, distinctStageSessions: sessions.size,
    engineStarts: starts, scriptedRequests: requests, externalRequests: 0 }, null, 2) + '\n');
  console.log(`PASS: 7 fresh role/repair sessions; ${cases.length} boundary cases; controlled only`);
} finally {
  await session.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' });
  const { releaseBuilds } = await load(join(harness, 'src/build/repair-owner.mjs'));
  releaseBuilds(session.sessionManager.getSessionId()); // Retire the now-stopped disposable fixture before the next case.
  session.dispose();
}
// Call the registered command handler with controlled mode and UI. This is not terminal input
// or human approval; the session file, tool argument validation and SDK dispatch are real.
const repairs = async () => {
  const allowance = 'fight-build-repair-allowance-v1', attempt = 'fight-build-sdk-attempt-v1';
  const entries = owner => owner.sessionManager.getEntries();
  const approvals = owner => entries(owner).filter(entry => entry.customType === allowance);
  const command = async (owner, args, mode = 'tui') => {
    const runner = owner.extensionRunner, notices = [];
    const context = runner.createCommandContext();
    await runner.getCommand('fight-repair-limit').handler(args, { ...context, mode,
      ui: { ...context.ui, notify: (message, level) => notices.push({ level, message }) } });
    assert.equal(notices.length, 1);
    return notices[0];
  };
  const dispatch = async (owner, name, role, used, limit, repair = false, responses = []) => {
    const request = { ...fresh(name, role, used, repair), repairLimit: limit };
    const before = starts;
    faux.setResponses([...responses, () => ai.fauxAssistantMessage('Controlled repair allowance probe.')]);
    const result = await call(owner, 'fight_build_stage', request);
    assert.equal(result.isError, false, text(result));
    const outcome = JSON.parse(readFileSync(join(request.attempt, 'sdk-outcome.json')));
    assert.equal(starts, before + 1);
    assert.equal(outcome.executionSettled, true);
    assert.equal(outcome.acceptance, false);
    assert.equal(outcome.repairsUsed, used);
    assert.equal(outcome.repairLimit, limit);
    return outcome;
  };
  // Older Engineers saved only their input head, even when they committed.
  const { branch: _notRecorded, ...legacyRequest } = fresh('legacy-committing-engineer', 'engineer', 10, true);
  git('-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Legacy Engineer output');
  const legacyHead = git('rev-parse', 'HEAD');
  assert.notEqual(legacyHead, legacyRequest.head);
  for (const pending of [false, true]) {
    const label = pending ? 'legacy-pending' : 'legacy-unapproved';
    const legacy = sdk.SessionManager.create(root, settingsData.sessionDir);
    const legacyParent = legacy.getSessionId();
    legacy.appendMessage({ role: 'user', content: 'Disposable legacy committing Engineer.', timestamp: Date.now() });
    legacy.appendCustomEntry(attempt, { ...legacyRequest, workflow: 'build', parent: legacyParent,
      repairLimit: 10, executionSettled: true });
    if (pending) legacy.appendCustomEntry(allowance, { task: legacyRequest.task, afterEntry: legacy.getEntries().at(-1).id,
      previousLimit: 10, repairsUsed: 10, limit: 15 });
    const ledgerEntries = manager => manager.getEntries().filter(entry => [attempt, allowance].includes(entry.customType));
    const saved = ledgerEntries(legacy);
    const { session: legacyOwner } = await create(sdk.SessionManager.open(legacy.getSessionFile(), settingsData.sessionDir));
    const ledger = () => ledgerEntries(legacyOwner.sessionManager);
    try {
      assert.equal(legacyOwner.sessionId, legacyParent);
      const before = starts, notice = await command(legacyOwner, `TASK-00561 ${pending ? 16 : 15}`);
      assert.equal(notice.level, 'warning', notice.message);
      assert.match(notice.message, /independent Review.*current candidate/i);
      assert.equal(starts, before);
      assert.deepEqual(ledger(), saved);
      await refused(legacyOwner, { ...fresh(`${label}-review-increased`, 'reviewer', 10), repairLimit: 15 },
        /accounting-changed/, 'no increase applies to an unverified legacy output');
      if (pending) {
        await refused(legacyOwner, { ...fresh(`${label}-qa`, 'qa', 10), repairLimit: 10 },
          /accounting-changed/, 'only independent Review can recover a legacy approval');
        for (const [suffix, patch] of [['head', { head: '0'.repeat(40) }], ['branch', { branch: 'topic/other' }]]) {
          await refused(legacyOwner, { ...fresh(`${label}-wrong-${suffix}`, 'reviewer', 10), repairLimit: 10, ...patch },
            /candidate-changed/, `recovery Review still requires actual Git ${suffix}`);
        }
        await refused(legacyOwner, { ...fresh(`${label}-wrong-run`, 'reviewer', 10), repairLimit: 10, context: `${context}.other` },
          /accounting-changed/, 'recovery Review cannot move to another run');
      }
      let retryHead = legacyHead;
      if (pending) {
        const request = { ...fresh(`${label}-failed-review`, 'reviewer', 10), repairLimit: 10 };
        const registry = globalThis[Symbol.for('pi-subagents:manager')], spawn = registry.spawn;
        // Advance the disposable repo after preflight, before the SDK can bind the requested head.
        registry.spawn = function (...args) {
          git('-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Head moves before Review binds');
          return spawn.apply(this, args);
        };
        let result;
        try { result = await call(legacyOwner, 'fight_build_stage', request); }
        finally { registry.spawn = spawn; }
        assert.equal(result.isError, true, text(result));
        const failed = JSON.parse(text(result));
        assert.equal(failed.admitted, false);
        assert.equal(failed.executionSettled, true);
        assert.equal(failed.reason, 'stage-candidate-changed');
        assert.equal(failed.head, legacyHead);
        retryHead = git('rev-parse', 'HEAD');
        assert.notEqual(retryHead, legacyHead);
        const failedLedger = ledger(), beforeRetry = starts;
        for (const head of [retryHead, legacyHead]) {
          git('update-ref', 'HEAD', head);
          try {
            const denied = await command(legacyOwner, 'TASK-00561 15');
            assert.equal(denied.level, 'warning', denied.message);
            assert.match(denied.message, /retry independent Review.*unchanged usage/i);
            assert.equal(starts, beforeRetry);
            assert.deepEqual(ledger(), failedLedger);
          } finally { git('update-ref', 'HEAD', retryHead); }
        }
      }
      const reviewed = await dispatch(legacyOwner, `${label}-review`, 'reviewer', 10, 10);
      assert.equal(reviewed.head, retryHead);
      assert.deepEqual(ledger().slice(0, saved.length), saved);
      if (pending) {
        const reviewLedger = ledger(), beforeApproval = starts;
        git('update-ref', 'HEAD', legacyHead, retryHead);
        try {
          const staleHead = await command(legacyOwner, 'TASK-00561 15');
          assert.equal(staleHead.level, 'warning', staleHead.message);
          assert.match(staleHead.message, /Review of the current candidate.*unchanged usage/);
        } finally { git('update-ref', 'HEAD', retryHead, legacyHead); }
        git('switch', '-c', 'topic/wrong-approval-branch');
        try {
          const staleBranch = await command(legacyOwner, 'TASK-00561 15');
          assert.equal(staleBranch.level, 'warning', staleBranch.message);
          assert.match(staleBranch.message, /recorded branch and commit/);
        } finally { git('switch', reviewed.branch); }
        assert.equal(starts, beforeApproval);
        assert.deepEqual(ledger(), reviewLedger);
      }
      const approved = await command(legacyOwner, 'TASK-00561 15');
      assert.equal(approved.level, 'info', approved.message);
      assert.match(approved.message, /10 repairs used.*Approved total 15.*5 available/);
      const latestApproval = approvals(legacyOwner).at(-1);
      assert.equal(entries(legacyOwner).find(entry => entry.id === latestApproval.data.afterEntry).data.attempt, reviewed.attempt);
      assert.equal(approvals(legacyOwner).length, pending ? 2 : 1);
      await refused(legacyOwner, { ...fresh(`${label}-stale`, 'qa', 10), repairLimit: 10 },
        /accounting-changed/, 'the old total is stale after approval against Review');
      const repaired = await dispatch(legacyOwner, `${label}-repair`, 'engineer', 11, 15, true);
      assert.equal(repaired.repairLimit - repaired.repairsUsed, 4);
      writeFileSync(join(evidence, `${label}.json`), JSON.stringify({ controlledOnly: true, sdk: sdk.VERSION,
        session: legacyParent, ledger: ledger() }, null, 2) + '\n');
    } finally { await legacyOwner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); legacyOwner.dispose(); }
  }
  const manager = sdk.SessionManager.create(root, settingsData.sessionDir);
  manager.appendMessage({ role: 'user', content: 'Disposable legacy Build history.', timestamp: Date.now() });
  const parent = manager.getSessionId();
  for (let used = 5; used <= 10; used++) {
    const limit = used === 5 ? 5 : 10;
    if (used === 6) {
      const previous = manager.getEntries().at(-1);
      manager.appendCustomEntry(allowance, { task: previous.data.task, afterEntry: previous.id, previousLimit: 5, repairsUsed: 5, limit });
    }
    for (const role of ['engineer', 'reviewer']) {
      const { branch: _notRecorded, ...request } = fresh(`legacy-${role}-${used}`, role, used, role === 'engineer');
      manager.appendCustomEntry(attempt, { ...request, workflow: 'build', parent, repairLimit: limit, executionSettled: true });
    }
  }
  let { session: owner } = await create(manager), finalAttempt;
  try {
    await refused(owner, { ...fresh('exhausted', 'engineer', 11, true), repairLimit: 10 }, /accounting-invalid/, 'exhausted legacy Build');
    await refused(owner, { ...fresh('unapproved', 'engineer', 11, true), repairLimit: 15 }, /accounting-changed/, 'tool cannot approve an increase');
    const before = entries(owner).filter(entry => [attempt, allowance].includes(entry.customType));
    for (const args of ['15', 'TASK-00561 -1', 'TASK-00561 +15', 'TASK-00561 1.5', 'TASK-00561 1e2',
      'TASK-00561 15 extra', 'TASK-00561 0', 'TASK-00561 10', 'TASK-00561 9007199254740993', 'TASK-99999 15']) {
      assert.equal((await command(owner, args)).level, 'warning', args);
    }
    assert.deepEqual(entries(owner).filter(entry => [attempt, allowance].includes(entry.customType)), before);
    const beforeApproval = starts, notice = await command(owner, 'TASK-00561 15', 'rpc');
    assert.equal(starts, beforeApproval);
    assert.equal(notice.level, 'info', notice.message);
    assert.match(notice.message, /10 repairs used.*Approved total 15.*5 available/);
    for (const total of [14, 15]) assert.equal((await command(owner, `TASK-00561 ${total}`)).level, 'warning');
    assert.deepEqual(entries(owner).filter(entry => entry.customType === attempt), before.filter(entry => entry.customType === attempt));
    const file = manager.getSessionFile(), saved = [...before, approvals(owner).at(-1)];
    assert.deepEqual(entries(owner).filter(entry => [attempt, allowance].includes(entry.customType)), saved);
    await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose();
    ({ session: owner } = await create(sdk.SessionManager.open(file, settingsData.sessionDir)));
    assert.equal(owner.sessionId, parent);
    assert.deepEqual(entries(owner).filter(entry => [attempt, allowance].includes(entry.customType)), saved);
    git('switch', '-c', 'topic/other-legacy-branch');
    try {
      await refused(owner, { ...fresh('legacy-branch-drift', 'qa', 10), branch: 'topic/other-legacy-branch', repairLimit: 15 },
        /accounting-changed/, 'approval pins the current branch when older history lacks one');
    } finally { git('switch', 'topic/controlled-consumer'); }
    const qa10 = await dispatch(owner, 'qa-10', 'qa', 10, 15);
    assert.equal(qa10.repairLimit - qa10.repairsUsed, 5);
    assert.equal((await command(owner, 'TASK-00561 12')).level, 'warning');
    assert.deepEqual(approvals(owner), saved.filter(entry => entry.customType === allowance));
    const repair11 = await dispatch(owner, 'repair-11', 'engineer', 11, 15, true, [() =>
      ai.fauxAssistantMessage([ai.fauxToolCall('bash', {
        command: 'git -c user.name=Fixture -c user.email=fixture@example.invalid commit --allow-empty -m "Controlled Engineer repair"',
      })], { stopReason: 'toolUse' })]);
    const committedHead = git('rev-parse', 'HEAD');
    assert.notEqual(committedHead, repair11.head);
    assert.equal(git('rev-parse', 'HEAD^'), repair11.head);
    assert.equal(repair11.repairLimit - repair11.repairsUsed, 4);
    const newAttempts = entries(owner).filter(entry => entry.customType === attempt).slice(before.filter(entry => entry.customType === attempt).length);
    assert.deepEqual(newAttempts.map(entry => [entry.data.attempt, entry.data.repairsUsed, entry.data.repairLimit, entry.data.executionSettled]),
      [[qa10.attempt, 10, 15, false], [qa10.attempt, 10, 15, true],
        [repair11.attempt, 11, 15, false], [repair11.attempt, 11, 15, true]]);
    for (const total of [31, 32]) {
      const increased = await command(owner, `TASK-00561 ${total}`);
      assert.equal(increased.level, 'info', increased.message);
    }
    const pendingReview = JSON.parse(JSON.stringify(entries(owner).filter(entry => [attempt, allowance].includes(entry.customType))));
    await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose();
    ({ session: owner } = await create(sdk.SessionManager.open(file, settingsData.sessionDir)));
    assert.equal(owner.sessionId, parent);
    assert.deepEqual(entries(owner).filter(entry => [attempt, allowance].includes(entry.customType)), pendingReview);
    for (const stale of [15, 31]) await refused(owner, { ...fresh(`stale-${stale}`, 'reviewer', 11), repairLimit: stale },
      /accounting-changed/, `not the latest approved total: ${stale}`);
    await refused(owner, { ...fresh('engineer-input', 'reviewer', 11), head: repair11.head, repairLimit: 32 },
      /accounting-changed/, 'the Engineer input is no longer the approved candidate');
    await refused(owner, { ...fresh('other-branch', 'reviewer', 11), branch: 'topic/other', repairLimit: 32 },
      /accounting-changed/, 'approval cannot transfer to another branch');
    git('-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Unrelated change');
    const driftedHead = git('rev-parse', 'HEAD');
    try {
      await refused(owner, { ...fresh('drifted-head', 'reviewer', 11), repairLimit: 32 },
        /accounting-changed/, 'actual Git HEAD drifted after Engineer settlement');
      await refused(owner, { ...fresh('settled-head-not-current', 'reviewer', 11), head: committedHead, repairLimit: 32 },
        /candidate-changed/, 'the approved candidate must still match actual Git HEAD');
    } finally { git('update-ref', 'HEAD', committedHead, driftedHead); }
    const review11 = await dispatch(owner, 'review-11', 'reviewer', 11, 32);
    assert.equal(review11.head, committedHead);
    const repair12 = await dispatch(owner, 'repair-12', 'engineer', 12, 32, true);
    assert.equal(repair12.repairLimit - repair12.repairsUsed, 20);
    await dispatch(owner, 'review-12', 'reviewer', 12, 32);
    await dispatch(owner, 'qa-12', 'qa', 12, 32);
    finalAttempt = await dispatch(owner, 'land-12', 'land', 12, 32);
    const ledger = entries(owner).filter(entry => [attempt, allowance].includes(entry.customType));
    assert.deepEqual(ledger.slice(0, pendingReview.length), pendingReview);
    assert.deepEqual(approvals(owner).map(entry => [entry.data.repairsUsed, entry.data.limit]), [[5, 10], [10, 15], [11, 31], [11, 32]]);
    assert.equal(ledger.find(entry => entry.id === approvals(owner).at(-1).data.afterEntry).data.attempt, repair11.attempt);
    rememberSdkSession(owner.sessionManager);
    assert.equal((await command(owner, 'TASK-00561 33')).level, 'warning', 'an SDK agent cannot use even the owning history');
    assert.deepEqual(entries(owner).filter(entry => [attempt, allowance].includes(entry.customType)), ledger);
    writeFileSync(join(evidence, 'repair-allowance.json'), JSON.stringify({ controlledOnly: true, sdk: sdk.VERSION,
      session: parent, ledger }, null, 2) + '\n');
  } finally { await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose(); }
  const { session: other } = await create();
  try {
    assert.equal((await command(other, 'TASK-00561 15')).level, 'warning');
    await refused(other, { ...fresh('other-build', 'engineer', 11, true), repairLimit: 15 }, /accounting-invalid/, 'another Build has no approval');
    other.sessionManager.appendCustomEntry(attempt, finalAttempt);
    await refused(other, { ...fresh('copied-build', 'reviewer', 12), repairLimit: 32 }, /accounting-changed/, 'another Build cannot copy an extended total');
    assert.deepEqual(approvals(other), []);
  } finally { await other.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); other.dispose(); }
  console.log('PASS: controlled repair command, legacy history, exact resume, stage accounting and authority');
};
if (!workRefusal) await repairs();
for (const key of ['FIGHT_WORKFLOW_PHASE', 'FIGHT_WORKFLOW_TASK', 'FIGHT_WORKFLOW_CHECKOUT']) delete process.env[key];

// Pi dispatches the registered command and then projects the next user turn to a local faux model.
// TUI mode and saved selection are fixtures, not evidence of real operator input or acceptance.
async function continuePausedBuild() {
  const manager = sdk.SessionManager.create(root, settingsData.sessionDir), parent = manager.getSessionId();
  const checkpoint = 'fight-build-sdk-attempt-v1', allowance = 'fight-build-repair-allowance-v1';
  const review = fresh('paused-review', 'reviewer', 5), repair = { ...fresh('plain-continue-repair', 'engineer', 6, true), repairLimit: 6 };
  const ledger = join(dirname(review.context), 'ledger.md'), staleLedger = 'Review requested repair. 5 used, 5 approved, 0 available.\n';
  writeFileSync(ledger, staleLedger);
  manager.appendCustomEntry('fight-workflow-role-v3', { sessionId: parent, launcher: null, role: 'qa',
    skill: 'build', taskId: review.task, checkout: root, checkoutRoot: root, mode: 'default' });
  manager.appendMessage({ role: 'user', content: 'Controlled paused Build.', timestamp: Date.now() });
  manager.appendCustomEntry(checkpoint, { ...review, parent, workflow: 'build', state: 'completed', admitted: true, executionSettled: true });
  manager.appendMessage({ ...ai.fauxAssistantMessage(staleLedger), timestamp: Date.now() });
  const notices = [];
  const { session: owner } = await create(manager, { mode: 'tui', notify: (message, level) => notices.push({ message, level }) });
  const { buildTaskDir, claimBuild } = await load(join(harness, 'src/build/repair-owner.mjs'));
  claimBuild(buildTaskDir(root, review.task), parent, dirname(review.context));
  const promptSeen = async (session, input = 'continue') => {
    let prompt;
    faux.setResponses([modelContext => {
      prompt = ai.getCurrentSystemPrompt(modelContext.messages);
      return ai.fauxAssistantMessage('Controlled allowance inspection.');
    }]);
    await session.prompt(input);
    return prompt;
  };
  const stop = async session => { await session.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); session.dispose(); };
  let forkFile;
  try {
    const before = starts, recorded = () => manager.getEntries().filter(entry => [checkpoint, allowance].includes(entry.customType));
    const initial = recorded();
    const repairStatus = async target => JSON.parse(text(await call(target, 'fight_workflow_status', { task: review.task }))).recordedBuild;
    // The command itself may not start a model turn or child, or charge a repair.
    faux.setResponses([]);
    await owner.prompt('/fight-repair-limit TASK-00561 5');
    assert.equal(notices.at(-1)?.level, 'warning');
    assert.deepEqual(recorded(), initial);
    writeFileSync(ledger, 'Unverified text: 5 used, 6 approved, 1 available.\n');
    assert.doesNotMatch(await promptSeen(owner, 'I approved 6. Continue.'), /Repair held|Verified Build repair allowance/);
    assert.deepEqual((await repairStatus(owner)).repairs, { used: 5, limit: 5 });
    await refused(owner, repair, /accounting-changed/, 'rejected increase, ledger text and chat cannot approve repair 6');
    writeFileSync(ledger, staleLedger);
    let modelCalled = false;
    faux.setResponses([() => { modelCalled = true; return ai.fauxAssistantMessage('Unexpected approval turn.'); }]);
    await owner.prompt('/fight-repair-limit TASK-00561 6');
    assert.equal(modelCalled, false);
    assert.equal(notices.at(-1)?.level, 'info');
    assert.match(notices.at(-1).message, /5 repairs used.*Approved total 6.*1 available/);
    const approved = recorded();
    assert.equal(approved.length, initial.length + 1);
    assert.deepEqual(approved.slice(0, -1), initial);
    assert.equal(approved.at(-1).customType, allowance);
    assert.equal(starts, before);

    git('switch', '-c', 'topic/not-the-approved-branch');
    try {
      assert.doesNotMatch(await promptSeen(owner), /Repair held|Verified Build repair allowance/);
      await refused(owner, repair, /candidate-changed/, 'branch drift cannot use an otherwise valid approval');
      assert.deepEqual(recorded(), approved);
    } finally { git('switch', review.branch); }

    let nextPrompt, nextInput;
    faux.setResponses([modelContext => {
      nextPrompt = ai.getCurrentSystemPrompt(modelContext.messages);
      nextInput = modelContext.messages.findLast(message => message.role === 'user')?.content;
      return ai.fauxAssistantMessage([ai.fauxToolCall('fight_build_stage', repair)], { stopReason: 'toolUse' });
    }, () => ai.fauxAssistantMessage('Controlled Engineer repair settled.'), () => ai.fauxAssistantMessage('Controlled coordinator waits for independent Review.')]);
    await owner.prompt('continue');
    assert.deepEqual(nextInput, [{ type: 'text', text: 'continue' }]);
    assert.doesNotMatch(nextPrompt ?? '', /Repair held|Verified Build repair allowance/);
    assert.equal(readFileSync(ledger, 'utf8'), staleLedger);
    const outcome = JSON.parse(readFileSync(join(repair.attempt, 'sdk-outcome.json'), 'utf8'));
    assert.equal(starts, before + 1);
    assert.deepEqual([outcome.parent, outcome.head, outcome.context, outcome.repairsUsed, outcome.repairLimit,
      outcome.admitted, outcome.executionSettled, outcome.acceptance], [parent, review.head, review.context, 6, 6, true, true, false]);
    assert.deepEqual(recorded().slice(approved.length).map(entry => [entry.data.repairsUsed, entry.data.repairLimit,
      entry.data.executionSettled]), [[6, 6, false], [6, 6, true]]);
    assert.deepEqual((await repairStatus(owner)).repairs, { used: 6, limit: 6 });
    const saved = sdk.SessionManager.open(manager.getSessionFile(), settingsData.sessionDir);
    forkFile = saved.createBranchedSession(approved.at(-1).id);
  } finally { await stop(owner); }
  const forked = sdk.SessionManager.open(forkFile, settingsData.sessionDir);
  assert.notEqual(forked.getSessionId(), parent);
  assert.ok(forked.getHeader().parentSession);
  assert.ok(forked.getEntries().some(entry => entry.customType === allowance));
  const { session: fork } = await create(forked, { mode: 'tui' });
  try {
    assert.equal(sessionWorkflow(forked).taskId, null);
    assert.doesNotMatch(await promptSeen(fork), /Verified Build repair allowance/);
    await refused(fork, { ...fresh('forked-continue-repair', 'engineer', 6, true), repairLimit: 6 },
      /accounting-changed/, 'fork cannot use copied approval');
  } finally { await stop(fork); }
  console.log('PASS: Pi command then plain continue launched one repair and settled at 6/6 without a turn-start repair hold');
}
if (!workRefusal) await continuePausedBuild();
if (!workRefusal) ({ session } = await create());
if (!workRefusal) try {
  assert.ok(session.getActiveToolNames().includes('fight_build_stage'));
  const task = 'TASK-00764', taskDir = join(root, '.runs/build', task), run = join(taskDir, 'unselected'),
    context = join(run, 'context.md'), record = join(run, 'record.md');
  const request = (name, runDir = run) => {
    const attempt = join(runDir, name); mkdirSync(attempt, { recursive: true });
    writeFileSync(join(attempt, 'request.md'), 'Controlled Work stage, no external effects.');
    return { task, base: root, checkout: root, context: join(runDir, 'context.md'), attempt, record,
      head: git('rev-parse', 'HEAD'), branch: git('branch', '--show-current'), role: 'engineer', provider: 'faux',
      model: 'engineer', thinking: 'high', timeout: 20, repair: false, repairsUsed: 0, repairLimit: 5 };
  };
  const good = request('valid');
  writeFileSync(context, 'Controlled target context.');
  writeFileSync(record, `# ${task}\n`);
  writeFileSync(join(run, 'ledger.md'), preparedStart(good));
  await refused(session, { ...request('stale', join(taskDir, 'stale-run')), head: '0'.repeat(40) }, /candidate-changed/, 'unselected stale head');
  assert.equal(existsSync(join(taskDir, 'active')), false, 'invalid preflight does not reserve the task');
  await refused(session, { ...request('unverified-debit'), repair: true, repairsUsed: 1 }, /accounting-invalid/, 'unselected first repair has no prior debit');
  assert.equal(existsSync(join(taskDir, 'active')), false);
  const { ownsBuild, claimBuild, releaseBuilds, resolveBuild } = await load(join(harness, 'src/build/repair-owner.mjs'));
  session.sessionManager.appendMessage({ role: 'user', content: 'Controlled dispatch without a saved selection.', timestamp: Date.now() });
  session.sessionManager.appendMessage({ ...ai.fauxAssistantMessage('Fixture evidence only.'), timestamp: Date.now() });
  const other = randomUUID();
  claimBuild(taskDir, other, run);
  releaseBuilds(other, taskDir);
  faux.setResponses([() => ai.fauxAssistantMessage('Controlled Work with no selection.')]);
  const result = await call(session, 'fight_build_stage', good);
  assert.equal(result.isError, false, text(result));
  const executed = JSON.parse(text(result));
  assert.equal(executed.admitted, true); assert.equal(executed.executionSettled, true);
  assert.equal(ownsBuild(taskDir, session.sessionId, run), true);
  assert.throws(() => claimBuild(taskDir, session.sessionId, join(taskDir, 'stale-run')), /bound to another run/);
  // The stale request had no prepared documents; it does not compete in recovery.
  const recovered = await resolveBuild({ cwd: root, task, current: session.sessionId,
    find: (cwd, id) => sdk.SessionManager.findById(cwd, id, settingsData.sessionDir) });
  assert.deepEqual([recovered.run, recovered.repairsUsed, recovered.limit], [run, 0, 5]);
} finally { await session.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); session.dispose(); }
// Recover a saved TASK-00317 run, then exercise stage admission through the real SDK.
// The native terminal journey is qualified separately; this creates no operator authority.
const recoverInterruptedBuild = async (between) => {
  const { resolveBuild } = await load(join(harness, 'src/build/repair-owner.mjs'));
  const task = 'TASK-00317', branch = 'feature/task-00317-intake', checkout = join(fixture, 'intake-checkout');
  const taskPath = 'planning/tasks/00317-TASK.md';
  mkdirSync(join(root, 'harness/pi'), { recursive: true });
  mkdirSync(join(root, 'planning/tasks'), { recursive: true });
  writeFileSync(join(root, 'harness/pi/package.json'), JSON.stringify({ name: '@fight/agent-os-pi' }));
  writeFileSync(join(root, taskPath), '---\nid: TASK-00317\ntitle: Intake fixture\nstatus: ready-for-agent\nblocked_by:\n---\n');
  git('add', 'harness/pi/package.json', taskPath);
  git('-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Controlled intake target');
  const head = git('rev-parse', 'HEAD');
  git('update-ref', 'refs/remotes/origin/develop', head);
  git('remote', 'add', 'origin', join(fixture, 'intake-unused.git'));
  git('worktree', 'add', '-b', branch, checkout);
  const manager = sdk.SessionManager.create(root, settingsData.sessionDir), parent = manager.getSessionId();
  const run = join(root, '.runs/build', task, `${parent}-build`), context = join(run, 'context.md');
  const record = join(checkout, taskPath);
  const { session: intake } = await create(manager, { mode: 'tui' });
  const userText = ({ content }) => typeof content === 'string' ? content :
    content.map(block => block.type === 'text' ? block.text : '').join('\n');
  const checkFact = input => {
    const fact = input.split('\n').find(line => line.startsWith('Native Pi'));
    assert.ok(fact?.includes(checkout) && fact.includes(branch) && fact.includes(head), input);
    assert.ok(fact.includes(task) && !fact.includes('Use only'), fact);
  };
  try {
    for (const skill of ['work', 'build']) {
      faux.setResponses([({ messages }) => {
        checkFact(userText(messages.findLast(message => message.role === 'user')));
        assert.match(userText(messages.findLast(message => message.role === 'user')), new RegExp(`<skill name="${skill}"`));
        return ai.fauxAssistantMessage(`Controlled ${skill} intake and pause.`);
      }]);
      await intake.prompt(`/skill:${skill} ${task} --checkout ${checkout}`, { source: 'interactive' });
      assert.equal(intake.messages.at(-1).stopReason, 'stop', JSON.stringify(intake.messages.at(-1)));
    }
    assert.ok(existsSync(run), 'native Build reserved its original run');
  } finally {
    await intake.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); intake.dispose();
    git('remote', 'remove', 'origin');
  }
  writeFileSync(context, 'Controlled target and original scope; no publication.');
  writeFileSync(join(run, 'ledger.md'), preparedStart({ checkout, branch, head, repairsUsed: 0, repairLimit: 10 }) +
    'Review attempt 24 requested R18; no publication.');
  const requestFor = (name, role, repairsUsed, repairLimit, repair = false) => {
    const attempt = join(run, name); mkdirSync(attempt);
    writeFileSync(join(attempt, 'request.md'), 'Controlled SDK continuation. No genuine verdict or publication.');
    return { checkout, base: root, head, branch, task, role, attempt, context, record,
      provider: 'faux', model: role, thinking: 'high', timeout: 20, repairsUsed, repairLimit, repair };
  };
  // Seed only the intervening legacy history and approval; intake came from a real Pi prompt.
  for (let index = 1; index <= 24; index++) {
    const role = index % 2 ? 'engineer' : 'reviewer', used = Math.min(10, Math.floor((index - 1) / 2));
    const data = { ...requestFor(`legacy-${index}`, role, used, 10, role === 'engineer' && used > 0),
      parent, workflow: 'build', executionSettled: true, admitted: true, state: 'completed' };
    manager.appendCustomEntry('fight-build-sdk-attempt-v1', data);
    writeFileSync(join(data.attempt, 'sdk-outcome.json'), JSON.stringify(data));
  }
  manager.appendCustomEntry('fight-build-repair-allowance-v1', { task, afterEntry: manager.getEntries().at(-1).id,
    repairsUsed: 10, previousLimit: 10, limit: 15, branch });
  manager.appendMessage({ ...ai.fauxAssistantMessage('Controlled pause: retain R18 and approval.'), timestamp: Date.now() });
  const recover = () => resolveBuild({ cwd: root, task,
    find: (cwd, id) => sdk.SessionManager.findById(cwd, id, settingsData.sessionDir) });
  const first = await recover();
  assert.deepEqual([first.parent, first.previous.attempt, first.repairsUsed, first.limit], [parent, join(run, 'legacy-24'), 10, 15]);
  let { session: owner } = await create(sdk.SessionManager.open(first.file, settingsData.sessionDir), { mode: 'tui' });
  const stop = async () => { await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose(); };
  const repair = requestFor('repair-11', 'engineer', 11, 15, true);
  try {
    let entered, finish;
    const running = new Promise(resolve => { entered = resolve; });
    faux.setResponses([() => new Promise(resolve => { finish = resolve; entered(); })]);
    const dispatch = call(owner, 'fight_build_stage', repair);
    try {
      await Promise.race([running, dispatch.then(result => { throw new Error(text(result)); })]);
      await assert.rejects(recover, /Cannot verify that the engineer attempt .* settled/);
      assert.equal((await call(owner, 'fight_build_stage', repair)).isError, true);
    } finally { finish?.(ai.fauxAssistantMessage('Controlled Engineer repair finished.')); }
    const result = await dispatch;
    assert.equal(result.isError, false, text(result));
    const outcome = JSON.parse(text(result));
    assert.equal(outcome.repairLimit - outcome.repairsUsed, 4);
    const related = () => owner.sessionManager.getEntries().filter(entry => entry.data?.task === task && entry.customType?.startsWith('fight-build-'));
    const saved = related();
    await between(owner);
    assert.deepEqual(related(), saved);
    assert.equal(owner.sessionId, parent);
    faux.setResponses([({ messages }) => {
      const inputs = messages.filter(message => message.role === 'user').map(userText);
      assert.equal(inputs.filter(input => input.includes('Native Pi') && input.includes(checkout)).length, 2);
      const resumed = inputs.at(-1);
      for (const fact of [task, checkout, run, '11 used, 15 approved, 4 available']) assert.ok(resumed.includes(fact), resumed);
      assert.ok(!resumed.includes('Use only'), resumed);
      return ai.fauxAssistantMessage('Controlled continuation after actual resume intake.');
    }]);
    await owner.prompt(`/skill:build ${task}`, { source: 'interactive' });
    assert.equal(owner.messages.at(-1).stopReason, 'stop', JSON.stringify(owner.messages.at(-1)));
    const state = JSON.parse(text(await call(owner, 'fight_workflow_status', { task })));
    assert.equal(state.workflow.checkout, checkout);
    assert.equal(state.workflow.taskId, task);
    assert.deepEqual(related(), saved);
  } finally { await stop(); }
  const second = await recover();
  assert.deepEqual([second.parent, second.previous.attempt, second.repairsUsed, second.limit], [parent, repair.attempt, 11, 15]);
  ({ session: owner } = await create(sdk.SessionManager.open(second.file, settingsData.sessionDir)));
  try {
    for (const role of ['reviewer', 'qa', 'land']) {
      faux.setResponses([ai.fauxAssistantMessage(`Controlled ${role} reachability only.`)]);
      const result = await call(owner, 'fight_build_stage', requestFor(`next-${role}`, role, 11, 15));
      assert.equal(result.isError, false, text(result));
      assert.equal(JSON.parse(text(result)).acceptance, false);
    }
  } finally { await stop(); }
  console.log('PASS: model-visible Work and Build intake, B delivery, model-visible A resume, original checkout and 11/15 repairs; later stages reachable only');
};
// The SDK journey models an empty runtime after its disposable Git retirement; it does not run Docker.
function fixtureRuntime() {
  const manifest = join(root, 'harness/pi/package.json');
  if (existsSync(manifest)) return;
  mkdirSync(dirname(manifest), { recursive: true });
  writeFileSync(manifest, '{"name":"@fight/agent-os-pi"}\n');
  mkdirSync(join(root, 'bin'), { recursive: true });
  writeFileSync(join(root, 'bin/runtime'), `#!${process.execPath}
const [command, flag, checkout] = process.argv.slice(2);
if (command !== 'inspect' || flag !== '--worktree' || require('node:fs').existsSync(checkout)) process.exit(1);
console.log(JSON.stringify({ checkout, project: 'fight-wt-123456789abc', runtime: ${JSON.stringify(join(root, '.runs/runtime-absent'))},
  recovery: null, resources: { containers: [], networks: [], volumes: [] } }));
`, { mode: 0o700 });
  git('add', 'harness/pi/package.json', 'bin/runtime');
  git('-c', 'user.name=Harness fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Model runtime inspection for retired Git fixtures');
}

// Land records the PR while settling the actual SDK worker, even if its checkout is gone.
const verifyPublishedLand = async (retained = false, coordinator, loseRetiredCapture = false, firstLand = false, simplifyJourney) => {
  const retainNoOp = simplifyJourney === 'retained';
  const unchanged = ['unchanged-captured', 'unchanged-lost'].includes(firstLand);
  const capturedReady = firstLand === 'retained-ready-captured';
  const lateFirst = firstLand === 'retained-ready';
  const advancedDraft = firstLand === 'advanced-draft';
  const heldDraft = firstLand === 'retained-draft' || advancedDraft;
  const loseRead = firstLand && firstLand !== 'unchanged-captured' && !heldDraft && !capturedReady && !lateFirst;
  const keepCheckout = unchanged || capturedReady || heldDraft || lateFirst;
  const task = workRefusal ? { 'work-first': 'TASK-00776', 'qa-first': 'TASK-00779', 'preflight-first': 'TASK-00780' }[firstLand] :
    simplifyJourney ? (retainNoOp ? 'TASK-00731' : 'TASK-00716') : advancedDraft ? 'TASK-00728' : capturedReady ? 'TASK-00727' : unchanged ? firstLand === 'unchanged-lost' ? 'TASK-00726' : 'TASK-00725' : heldDraft ? 'TASK-00723' : keepCheckout ? 'TASK-00724' : coordinator ? 'TASK-00720' : retained ? 'TASK-00718' : firstLand === 'no-pr' ? 'TASK-00722' :
    firstLand ? 'TASK-00721' : loseRetiredCapture ? 'TASK-00719' : 'TASK-00730';
  const branch = `feature/publication-${task.toLowerCase()}`;
  const checkout = join(fixture, `land-checkout-${task}`), bin = join(fixture, `land-bin-${task}`);
  const mergedJourney = !!simplifyJourney;
  const baseBranch = mergedJourney ? 'develop' : git('branch', '--show-current');
  const pr = 'https://github.com/fight-fixtures/publication/pull/48';
  const linked = 'TASK-00717', linkedBranch = 'feature/task-00717-cleanup', linkedPR = 'https://github.com/fight-fixtures/publication/pull/49';
  const mergeFile = join(bin, 'merged'), createdPR = join(bin, 'follow-up-pr');
  fixtureRuntime();
  let a = git('rev-parse', 'HEAD');
  if (mergedJourney) git('branch', baseBranch, a);
  git('worktree', 'add', '-b', branch, checkout);
  if (retainNoOp) git('worktree', 'lock', '--reason', 'fixture source retention', checkout);
  const origin = 'https://github.com/fight-fixtures/publication.git';
  const remote = join(fixture, `${task}-publication.git`), draftJourney = !retained && !coordinator && !simplifyJourney;
  git('remote', 'add', 'origin', origin);
  git('init', '--bare', remote);
  git('push', remote, baseBranch);
  if (!draftJourney) git('push', remote, branch);
  mkdirSync(bin);
  const originalPath = process.env.PATH;
  writeFileSync(join(bin, 'git'), `#!${process.execPath}
const { spawnSync } = require('node:child_process');
const args = process.argv.slice(2);
const origin = args.indexOf('origin');
if (origin !== -1 && args.includes('ls-remote')) {
  if (require('node:fs').existsSync(${JSON.stringify(join(bin, 'git-unavailable'))})) process.exit(72);
  args[origin] = ${JSON.stringify(remote)};
}
if (origin !== -1 && args.includes('push')) args.unshift('-c', 'remote.origin.pushurl=' + ${JSON.stringify(remote)});
const result = spawnSync('git', args, { stdio: 'inherit', env: { ...process.env, PATH: ${JSON.stringify(originalPath)} } });
process.exit(result.status ?? 127);
`, { mode: 0o700 });
  process.env.PATH = `${bin}:${originalPath}`;
  writeFileSync(join(bin, 'gh'), `#!${process.execPath}
const {execFileSync} = require('node:child_process');
const fs = require('node:fs'), pinned = ${JSON.stringify(join(bin, 'published-head'))};
const args = process.argv.slice(2), command = args.slice(0, 2).join(' ');
const draft = ${JSON.stringify(join(bin, 'draft'))}, ready = draft + '-ready', tested = draft + '-tested';
const remoteHead = () => execFileSync('git', ['--git-dir', ${JSON.stringify(remote)}, 'rev-parse', 'refs/heads/${branch}'], {encoding:'utf8'}).trim();
if (${draftJourney}) {
  if (fs.existsSync(draft + '-offline')) process.exit(72);
  if (command === 'pr create' && args.join(' ') === 'pr create --draft --base ${baseBranch} --head ${branch}') {
    fs.writeFileSync(draft, remoteHead(), {flag:'wx'}); console.log('${pr}'); process.exit(0);
  }
  if (command === 'run watch' && args.length === 3) {
    if (fs.existsSync(draft + '-failed')) process.exit(75);
    if (fs.readFileSync(tested, 'utf8') !== args[2] || args[2] !== remoteHead()) process.exit(73);
    console.log(args[2]); process.exit(0);
  }
  if (command === 'pr ready' && args[2] === '${pr}') {
    if (!fs.existsSync(draft) || fs.readFileSync(tested, 'utf8') !== remoteHead()) process.exit(74);
    fs.writeFileSync(ready, remoteHead(), {flag:'wx'}); process.exit(0);
  }
}
const mode = args[3], list = name => ['open','all'].includes(mode) && args.slice(0, 10).join(' ') === 'pr list --state '+mode+' --head '+name+' --limit 2 --repo github.com/fight-fixtures/publication';
const mergeFile = ${JSON.stringify(mergeFile)}, created = ${JSON.stringify(createdPR)};
if (${mergedJourney} && list('${linkedBranch}')) {
  console.log(fs.existsSync(created) ? '[' + fs.readFileSync(created, 'utf8') + ']' : '[]'); process.exit(0);
}
if (${mergedJourney} && args.join(' ') === 'pr create --head ${linkedBranch} --base develop') {
  const headRefOid = execFileSync('git', ['--git-dir=${remote}', 'rev-parse', 'refs/heads/${linkedBranch}'], { encoding: 'utf8' }).trim();
  fs.writeFileSync(created, JSON.stringify({ url: '${linkedPR}', title: '${linked} fixture', headRefName: '${linkedBranch}',
    headRefOid, baseRefName: 'develop', state: 'OPEN', isCrossRepository: false, isDraft: false }), { flag: 'wx' });
  console.log('${linkedPR}'); process.exit(0);
}
const view = args.slice(0, 3).join(' ') === 'pr view ${pr}';
if (!view && !list('${branch}')) process.exit(70);
if (${draftJourney} && !fs.existsSync(draft)) { console.log('[]'); process.exit(0); }
const headRefOid = fs.existsSync(pinned) ? fs.readFileSync(pinned, 'utf8') : ${draftJourney} ? remoteHead() : execFileSync('git', ['rev-parse', 'refs/heads/${branch}'], { encoding:'utf8' }).trim();
const baseRefName = fs.existsSync(${JSON.stringify(join(bin, 'wrong-base'))}) ? 'other-base' : '${baseBranch}';
const url = fs.existsSync(draft + '-competing') ? '${pr.replace(/48$/, '49')}' : '${pr}';
const row = {url,state:'OPEN',title:'${task} fixture',isCrossRepository:false,
  baseRefName,headRefName:'${branch}',headRefOid,isDraft:${draftJourney} && (!fs.existsSync(ready) || fs.existsSync(draft + '-regressed'))};
if (${mergedJourney} && fs.existsSync(mergeFile)) {
  const merge = fs.readFileSync(mergeFile, 'utf8');
  Object.assign(row, merge ? { state: 'MERGED', mergeCommit: { oid: merge } } : { state: 'CLOSED', mergeCommit: null });
}
console.log(JSON.stringify(view ? row : mode === 'all' || row.state === 'OPEN' ? [row] : []));
`, { mode: 0o700 });
  const notices = [];
  const owner = coordinator ?? (await create(loseRetiredCapture ? sdk.SessionManager.create(checkout, settingsData.sessionDir) : undefined,
    workRefusal ? { mode: 'tui', notify: message => notices.push(message) } : undefined)).session;
  const parent = owner.sessionId, run = join(root, '.runs/build', task, `land-run-${retained}`), attempt = join(run, '01-land');
  let ownerStopped = false, revisionHost, statusHost, originalViewer, cleanupResume;
  const stop = async session => {
    await session.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); session.dispose();
  };
  try {
    if (!coordinator) publishWorkflow(owner.sessionManager, new WorkflowAccess('build', { taskId: task, checkout }));
    owner.sessionManager.appendMessage({ role: 'user', content: 'Controlled Land settlement fixture.', timestamp: Date.now() });
    owner.sessionManager.appendMessage({ ...ai.fauxAssistantMessage('No genuine operator or hosting effects.'), timestamp: Date.now() });
    const context = join(run, 'context.md'), record = join(checkout, 'planning', 'tasks', `${task.slice(-5)}-TASK.md`);
    mkdirSync(attempt, { recursive: true });
    mkdirSync(dirname(record), { recursive: true });
    writeFileSync(context, `Controlled origin: \`${origin}\`. No hosting writes.`);
    writeFileSync(join(run, 'ledger.md'), 'Controlled original scope and publication.');
    const planning = `---\nid: ${task}\nkind: chore\ntitle: Disposable target record\nstatus: ready-for-agent\n---\n`;
    if (coordinator) {
      faux.setResponses([(context) => {
        const input = context.messages.findLast(message => message.role === 'user');
        assert.match(input.content[0].text, new RegExp(task));
        return ai.fauxAssistantMessage([ai.fauxToolCall('write', { path: record, content: planning })], { stopReason: 'toolUse' });
      }, () => ai.fauxAssistantMessage('Controlled planning edit complete; fixture delivery only.')]);
      await owner.prompt(`Edit the ${task} planning record and deliver it to the disposable remote only; then return to TASK-00317.`);
      assert.equal(readFileSync(record, 'utf8'), planning);
    } else writeFileSync(record, planning);
    if (draftJourney) {
      git('-C', checkout, 'add', record);
      git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Prepare controlled TASK');
      a = git('-C', checkout, 'rev-parse', 'HEAD');
    }
    writeFileSync(join(attempt, 'request.md'), 'Controlled Land for this test checkout only.');
    const stage = { role: 'land', base: root, checkout, task, branch, head: a, context, publicationBase: baseBranch,
      record, attempt, provider: 'faux', model: 'land', thinking: 'high', timeout: 20, repair: false, repairsUsed: retained ? 1 : 0, repairLimit: advancedDraft ? 3 : 5 };
    const originalStart = (simplifyJourney ? `- Request: /skill:build ${task}\n- Publication base: ${baseBranch}.\n` : '') + preparedStart(stage);
    if (!retained) writeFileSync(join(run, 'ledger.md'), originalStart);
    const reports = [['reviewer', join(root, '.runs/reviews', task, 'review.md')], ['qa', join(root, '.runs/qa', task, 'qa.md')]];
    const reportText = (role, candidate) => role === 'reviewer' ? `---\nreview_handoff_version: 3\ntask: ${task}\nhead_commit: ${candidate}\nverdict: revise\n---\nControlled Review, not acceptance.\n` :
      `# QA report: ${task}\n- QA disposition: INCOMPLETE\n- Candidate: ${candidate}\nControlled QA, not acceptance.\n`;
    for (const [role, path] of reports) {
      const oldAttempt = join(run, `original-${role}`), ownerSession = randomUUID(), content = reportText(role, a);
      mkdirSync(dirname(path), { recursive: true }); writeFileSync(path, content);
      if (!retained) continue;
      mkdirSync(oldAttempt);
      const row = { ...stage, role, model: role, attempt: oldAttempt, workflow: 'build', parent, session: ownerSession,
        state: 'completed', admitted: true, executionSettled: true, acceptance: false,
        reportObservation: { path, digest: createHash('sha256').update(content).digest('hex'), changed: true, ownerSession, candidate: a } };
      owner.sessionManager.appendCustomEntry('fight-build-sdk-attempt-v1', row);
      writeFileSync(join(oldAttempt, 'sdk-outcome.json'), JSON.stringify(row));
    }
    if (retained) {
      const wrongBase = join(bin, 'wrong-base'); writeFileSync(wrongBase, 'scripted retarget');
      await refused(owner, stage, /Publication PR.*base/, 'first Land refuses an unexpected PR base');
      unlinkSync(wrongBase);
    }
    const { ownsBuild, resolveBuild } = await load(join(harness, 'src/build/repair-owner.mjs'));
    // Restart recovery runs from the surviving canonical checkout, even when the saved session had a retired cwd.
    const recover = (session = owner, simplify = false) => resolveBuild({ cwd: session.sessionManager.getHeader().cwd, task, current: session.sessionId, simplify,
      find: (cwd, id) => sdk.SessionManager.findById(cwd, id, settingsData.sessionDir) });
    const taskDir = dirname(run), ledger = join(run, 'ledger.md');
    const evidenceDir = join(root, '.runs/tasks', task, 'runs', `land-run-${retained}`);
    const dispatchLock = join(attempt, 'dispatch.lock'), ownerFile = join(taskDir, 'active/owner.json');
    const identity = path => { const { dev, ino } = statSync(path); return { dev, ino }; };
    const links = markdown => [...markdown.matchAll(/\[[^\]]+\]\(([^)]+)\)/g)].map(row => row[1]);
    let before;
    const shell = command => ai.fauxAssistantMessage([ai.fauxToolCall('bash', { command })], { stopReason: 'toolUse' });
    const draft = join(bin, 'draft'), tested = `${draft}-tested`, fixtureGh = `'${join(bin, 'gh')}'`;
    const response = () => ai.fauxAssistantMessage('Controlled worker settled its handoff.');
    const readSkill = (name, use) => context => {
      const session = use(context);
      const skill = session.resourceLoader.getSkills().skills.find(skill => skill.name === name);
      assert.ok(skill, name);
      return ai.fauxAssistantMessage([ai.fauxToolCall('read', { path: skill.filePath })], { stopReason: 'toolUse' });
    };
    const child = () => globalThis[Symbol.for('pi-subagents:manager')].getRecord(currentId).session;
    if (draftJourney) {
      const [reviewPath, qaPath] = reports.map(([, path]) => path);
      const list = `${fixtureGh} pr list --state open --head ${branch} --limit 2 --repo github.com/fight-fixtures/publication`;
      const output = context => JSON.parse(context.messages.findLast(message => message.role === 'toolResult').content[0].text);
      const dispatch = request => ai.fauxAssistantMessage([ai.fauxToolCall('fight_build_stage', request)], { stopReason: 'toolUse' });
      const writeReport = (path, content) => ai.fauxAssistantMessage([ai.fauxToolCall('write', { path, content })], { stopReason: 'toolUse' });
      const prepare = (role, label, purpose, overrides = {}) => {
        const attempt = join(run, label); mkdirSync(attempt);
        writeFileSync(join(attempt, 'request.md'), purpose);
        return { ...stage, role, model: role, attempt, ...overrides };
      };
      const reviewReport = (head, verdict, findings) => `---\nreview_handoff_version: 3\ntask: ${task}\ntarget_branch: ${branch}\nbase_commit: ${git('rev-parse', baseBranch)}\nhead_commit: ${head}\ntarget_status: clean\nverdict: ${verdict}\n---\n\n# Controlled Review (not an independent verdict)\n\n${findings}\n`;
      const checkReport = row => {
        const bytes = readFileSync(reviewPath);
        assert.equal(row.reportObservation.ownerSession, row.session);
        assert.equal(row.reportObservation.candidate, row.head);
        assert.equal(row.reportObservation.digest, createHash('sha256').update(bytes).digest('hex'));
        return bytes.toString();
      };
      owner.setActiveToolsByName([...owner.getActiveToolNames(), 'fight_build_stage']);
      const interruptStartup = async (request, interrupt) => {
        const manager = globalThis[Symbol.for('pi-subagents:manager')], { spawn } = manager;
        manager.spawn = function (pi, ctx, agent, prompt, options) {
          return Reflect.apply(spawn, this, [pi, ctx, agent, prompt, { ...options, beforeSessionStart(child, signal) {
            return interrupt(child, () => options.beforeSessionStart(child, signal));
          } }]);
        };
        try {
          faux.setResponses([() => assert.fail('A refused worker must not bind')]);
          const outcome = await call(owner, 'fight_build_stage', request);
          assert.equal(outcome.isError, true, text(outcome));
          const row = JSON.parse(text(outcome));
          assert.deepEqual([row.admitted, row.executionSettled, row.session, row.repairsUsed], [false, true, null, request.repairsUsed]);
          return row;
        } finally { manager.spawn = spawn; }
      };
      if (workRefusal) {
        const execute = async (request, ...steps) => {
          faux.setResponses([readSkill(request.role === 'engineer' ? 'work' : 'qa', child), ...steps, response]);
          const result = await call(owner, 'fight_build_stage', request);
          assert.equal(result.isError, false, text(result));
          const row = JSON.parse(text(result));
          assert.deepEqual([row.admitted, row.executionSettled, row.acceptance, row.repairsUsed, row.head], [true, true, false, 0, a]);
          return row;
        };
        await execute(prepare('engineer', 'candidate', 'Keep the controlled candidate at this exact HEAD.'), () => shell(`test "$(git rev-parse HEAD)" = ${a}`));
        // Seed the supported historical single-owner report format; the probe does not test paired Review.
        const review = prepare('reviewer', 'review-fixture', 'Controlled prior Review of this exact local candidate.');
        writeFileSync(reviewPath, reviewReport(a, 'accept', 'No fixture findings.'));
        const reviewOwner = randomUUID();
        const reviewed = { ...review, parent, workflow: 'build', admitted: true, executionSettled: true, acceptance: false,
          state: 'completed', session: reviewOwner, reportObservation: { path: reviewPath, candidate: a, ownerSession: reviewOwner,
            changed: true, digest: createHash('sha256').update(readFileSync(reviewPath)).digest('hex') } };
        owner.sessionManager.appendCustomEntry('fight-build-sdk-attempt-v1', reviewed);
        writeFileSync(join(review.attempt, 'sdk-outcome.json'), JSON.stringify(reviewed));
        const remoteRef = `refs/heads/${branch}`;
        git('-C', checkout, 'push', remote, `HEAD:${remoteRef}`);
        execFileSync(join(bin, 'gh'), ['pr', 'create', '--draft', '--base', baseBranch, '--head', branch]);
        const offline = `${draft}-offline`;
        const loseForge = leaveOffline => (_child, start) => {
          writeFileSync(offline, 'Scripted forge lookup failure');
          try { return start(); } finally { if (!leaveOffline) unlinkSync(offline); }
        };
        const pin = await interruptStartup(prepare('land', 'pin-draft', 'Observe this exact draft; do not mark ready.'), loseForge(false));
        assert.equal(pin.landAdmission.pr, pr);
        if (firstLand === 'preflight-first') {
          const reportsBefore = [readFileSync(reviewPath), readFileSync(qaPath)];
          writeFileSync(offline, 'Scripted forge unavailable before Work preflight');
          const work = prepare('engineer', 'work-preflight-held', 'Verify the exact existing draft without changes.');
          const before = starts;
          await refused(owner, work, /could not be read/, 'Work needs a live forge');
          assert.equal(starts, before);
          assert.equal(existsSync(join(work.attempt, 'dispatch.lock')), false);
          assert.equal(owner.sessionManager.getEntries().some(entry => entry.data?.attempt === work.attempt), false);
          const local = label => execute(prepare('qa', label, 'No push. Collect local evidence and leave hosted proof pending.'), model => {
            assert.match(JSON.stringify(model.messages.findLast(message => message.role === 'user')), /Local evidence only.*hosted evidence as pending/);
            return shell(`test "$(git rev-parse HEAD)" = ${a} && test -z "$(git status --porcelain)"`);
          });
          await local('qa-preflight-outage');
          await owner.reload();
          const recovered = await recover();
          assert.match(recovered.publicationIssue, /could not be read/);
          assert.deepEqual([recovered.deliveryHead, recovered.repairsUsed], [a, 0]);
          await local('qa-preflight-outage-after-reload');
          unlinkSync(offline);
          await execute(prepare('engineer', 'work-preflight-retry', 'Verify the exact draft; do not push, edit or mark ready.'), model => {
            assert.match(JSON.stringify(model.messages.findLast(message => message.role === 'user')), /Same-head prerequisite only/);
            return shell(list);
          });
          assert.deepEqual([readFileSync(reviewPath), readFileSync(qaPath)], reportsBefore);
          assert.equal(git('--git-dir', remote, 'rev-parse', remoteRef), a);
          assert.equal(readFileSync(draft, 'utf8'), a);
          assert.equal(existsSync(`${draft}-ready`), false);
          assert.throws(() => execFileSync(join(bin, 'gh'), ['run', 'watch', a], { stdio: 'pipe' }));
          console.log('PASS: Work preflight refusal without a receipt; local QA before and after reload; unchanged reports, draft and zero repairs');
          return;
        }
        const qa = prepare('qa', 'qa-held', 'No push. Local evidence only while hosted checks are pending.');
        const backup = join(qa.attempt, 'prior-report.md');
        const holdQA = async () => {
          writeFileSync(backup, 'Preserve existing backup destination');
          const outcome = JSON.parse(text(await call(owner, 'fight_build_stage', qa)));
          assert.equal(outcome.reason, 'stage-report-retention-unverified');
        };
        if (firstLand !== 'work-first') await holdQA();
        const work = prepare('engineer', 'work-held', 'Verify the hosted subject without edits, push or readiness.');
        const blocked = await interruptStartup(work, loseForge(true));
        assert.equal(blocked.reason, 'stage-publication-changed');
        if (firstLand === 'work-first') await holdQA();
        const expected = firstLand === 'work-first' ? [work.attempt, qa.attempt] : [qa.attempt, work.attempt];
        const verifyHeld = async attempts => {
          const recovered = await recover();
          assert.deepEqual([recovered.deliveryHead, recovered.repairsUsed, recovered.refusals.map(row => row.attempt)], [a, 0, attempts]);
          return recovered;
        };
        assert.match((await verifyHeld(expected)).publicationIssue, /could not be read/);
        if (firstLand === 'work-first') {
          const receipt = join(work.attempt, 'sdk-outcome.json'), bytes = readFileSync(receipt);
          writeFileSync(receipt, JSON.stringify({ ...blocked, publicationAdmissionError: 'Conflicting receipt' }));
          try {
            await assert.rejects(() => recover(), /outcomes disagree with Pi history/);
            await refused(owner, prepare('qa', 'conflicting-receipt', 'Do not bind against a conflicting receipt.'), /outcome disagrees/, 'conflicting receipt');
          } finally { writeFileSync(receipt, bytes); }
          const moved = git('--git-dir', remote, 'rev-parse', `refs/heads/${baseBranch}`);
          git('--git-dir', remote, 'update-ref', remoteRef, moved, a);
          try {
            await assert.rejects(() => recover(), /PR head disagrees with the exact origin branch/);
            await refused(owner, prepare('qa', 'conflicting-remote', 'Do not bind against a moved remote.'), /PR head disagrees/, 'moved remote');
          } finally { git('--git-dir', remote, 'update-ref', remoteRef, a, moved); }
        }
        await owner.reload();
        assert.match((await verifyHeld(expected)).publicationIssue, /could not be read/);
        let continuation;
        faux.setResponses([model => {
          continuation = JSON.stringify(model.messages.findLast(message => message.role === 'user'));
          return response();
        }]);
        await owner.prompt(`/skill:build ${task}`, { source: 'interactive' });
        assert.ok(continuation?.includes('Hosted evidence is pending') && continuation.includes('independent evidence work'), notices.at(-1));
        await refused(owner, prepare('engineer', 'forge-still-held', 'Do not retry while the forge is unavailable.'), /could not be read/, 'Work needs a live forge');
        const reportsBefore = [readFileSync(reviewPath), readFileSync(qaPath)];
        const local = async () => {
          renameSync(backup, `${backup}.preserved`);
          await execute(prepare('qa', 'local-qa', 'No push. Preserve the report and collect local evidence only.'), model => {
            if (existsSync(offline)) assert.match(JSON.stringify(model.messages.findLast(message => message.role === 'user')), /Local evidence only.*hosted evidence as pending/);
            return shell(`test "$(git rev-parse HEAD)" = ${a} && test -z "$(git status --porcelain)"`);
          });
        };
        if (firstLand === 'work-first') {
          await local();
          await verifyHeld([work.attempt]);
        }
        unlinkSync(offline);
        const retry = await execute(prepare('engineer', 'work-retry', 'Verify the exact existing draft. Do not push, edit or mark ready.'), model => {
          assert.match(JSON.stringify(model.messages.findLast(message => message.role === 'user')), /Same-head prerequisite only/);
          return shell(list);
        });
        assert.deepEqual(retry.settledCandidate, { head: a, branch });
        if (firstLand !== 'work-first') {
          await verifyHeld([qa.attempt]);
          await local();
        }
        await owner.reload();
        assert.equal((await recover()).refusals, undefined);
        assert.deepEqual([readFileSync(reviewPath), readFileSync(qaPath)], reportsBefore);
        assert.equal(git('--git-dir', remote, 'rev-parse', remoteRef), a);
        assert.equal(readFileSync(draft, 'utf8'), a);
        assert.equal(existsSync(`${draft}-ready`), false);
        assert.throws(() => execFileSync(join(bin, 'gh'), ['run', 'watch', a], { stdio: 'pipe' }));
        console.log(`PASS: ${firstLand} refusal order; restarted local QA, exact draft Work retry, unchanged reports and allowance; hosted proof still pending`);
        return;
      }
      const narrow = prepare('reviewer', 'review-only', 'Review only; no push or repair in this request.');
      const beforeNarrow = starts;
      const remoteRefs = () => execFileSync('git', ['--git-dir', remote, 'for-each-ref'], { encoding: 'utf8' });
      const beforeRefs = remoteRefs();
      faux.setResponses([readSkill('build', () => owner), model => {
        assert.match(JSON.stringify(model.messages.findLast(message => message.role === 'user')), /Review only.*no push/i);
        return dispatch(narrow);
      }, readSkill('review', child), () => writeReport(reviewPath, reviewReport(a, 'revise', 'Open: R1 R2 R3 R4')), response,
      model => {
        assert.match(checkReport(output(model)), /Open: R1 R2 R3 R4/);
        return ai.fauxAssistantMessage('Review-only request complete. No repair or push.');
      }]);
      await owner.prompt(`Controlled ${task}: Review only, no push or repair.`);
      assert.equal(starts, beforeNarrow + 1);
      assert.equal(remoteRefs(), beforeRefs);
      const first = prepare('engineer', 'repair-four', 'Repair R1 through R4. No remote effects.', { repair: true, repairsUsed: 1 });
      faux.setResponses([readSkill('work', child), () => shell("git -c user.name=Fixture -c user.email=fixture@example.invalid commit --allow-empty -m 'Repair the first four findings'"), response]);
      const one = JSON.parse(text(await call(owner, 'fight_build_stage', first)));
      assert.deepEqual([one.repairsUsed, one.state], [1, 'completed']);
      const firstHead = one.settledCandidate.head;
      const refusedReview = prepare('reviewer', 'refused-review', 'Review the first repair.', { head: firstHead, repairsUsed: 1 });
      const collision = join(refusedReview.attempt, 'prior-report.md');
      writeFileSync(collision, 'Controlled backup destination collision.');
      const refusal = JSON.parse(text(await call(owner, 'fight_build_stage', refusedReview)));
      assert.deepEqual([refusal.admitted, refusal.repairsUsed, refusal.reason], [false, 1, 'stage-report-retention-unverified']);
      renameSync(collision, `${collision}.preserved`);
      await owner.reload();
      assert.deepEqual([(await recover()).previous.attempt, (await recover()).repairsUsed], [refusedReview.attempt, 1]);
      let qaHeld, qaBackup, qaReceipt, qaPrior;
      const retry = prepare('reviewer', 'retry-review', 'Retry Review on the unchanged candidate after verifying the backup destination.', { head: firstHead, repairsUsed: 1 });
      const fifth = prepare('engineer', 'repair-fifth', 'Repair the fifth in-scope finding only.', { head: firstHead, repairsUsed: 2, repair: true });
      owner.setActiveToolsByName([...owner.getActiveToolNames(), 'fight_build_stage']);
      faux.setResponses([readSkill('build', () => owner), () => dispatch(retry), readSkill('review', child),
        () => writeReport(reviewPath, reviewReport(firstHead, 'revise', 'Resolved: R1 R2 R3 R4\nOpen and in scope: R5')), response,
        model => {
          const row = output(model), report = checkReport(row);
          assert.deepEqual([row.admitted, row.executionSettled, row.repairsUsed, row.repairLimit], [true, true, 1, stage.repairLimit]);
          assert.match(report, /Resolved: R1 R2 R3 R4\nOpen and in scope: R5/);
          return dispatch(fifth);
        }, readSkill('work', child), () => shell("git -c user.name=Fixture -c user.email=fixture@example.invalid commit --allow-empty -m 'Repair fifth finding'"), response,
        model => {
          const row = output(model);
          assert.deepEqual([row.repairsUsed, row.repairLimit, row.state], [2, stage.repairLimit, 'completed']);
          a = row.settledCandidate.head;
          Object.assign(stage, { head: a, repairsUsed: 2 });
          return dispatch(prepare('reviewer', 'review-after-fifth', 'Fresh independent Review of A after the fifth repair.'));
        }, readSkill('review', child), () => writeReport(reviewPath, reviewReport(a, 'accept', 'Resolved: R1 R2 R3 R4 R5')), response,
        model => {
          const reviewed = output(model);
          assert.match(checkReport(reviewed), /verdict: accept/);
          assert.equal(reviewed.head, a);
          if (firstLand === 'no-pr') return ai.fauxAssistantMessage('Review complete. Use local QA; no draft prerequisite.');
          qaHeld = prepare('qa', 'qa-held-before-draft', 'Check exact A under the authorized hosted QA request.');
          qaBackup = join(qaHeld.attempt, 'prior-report.md');
          writeFileSync(qaBackup, 'Preserve the private occupied QA backup.');
          qaPrior = readFileSync(qaPath);
          return dispatch(qaHeld);
        }, model => {
          const row = output(model);
          assert.deepEqual([row.role, row.admitted, row.reason, row.head, row.repairsUsed],
            ['qa', false, 'stage-report-retention-unverified', a, 2]);
          qaReceipt = readFileSync(join(qaHeld.attempt, 'sdk-outcome.json'));
          return ai.fauxAssistantMessage('QA’s backup is occupied; continue only authorized same-head Work.');
        }]);
      await owner.prompt(`Continue controlled ${task} after the verified refusal: repair in scope and finish remaining authorized delivery. Push and draft authorized only against the disposable remote.`);
      assert.equal(stage.repairsUsed, 2);
      assert.equal(existsSync(join(run, 'review-after-fifth', 'sdk-outcome.json')), true);
      if (firstLand !== 'no-pr') {
        const dirty = join(checkout, 'transient-prebind-fixture'), manager = globalThis[Symbol.for('pi-subagents:manager')];
        const { spawn } = manager;
        const blocked = prepare('engineer', 'dirty-before-binding', 'Supply only the exact A hosted subject for QA.');
        const startCount = starts;
        manager.spawn = function (pi, ctx, agent, prompt, options) {
          const before = options.beforeSessionStart;
          return Reflect.apply(spawn, this, [pi, ctx, agent, prompt, { ...options, beforeSessionStart(child, signal) {
            writeFileSync(dirty, 'Appeared after preflight; no worker may bind.');
            return before(child, signal);
          } }]);
        };
        try {
          faux.setResponses([]);
          const result = JSON.parse(text(await call(owner, 'fight_build_stage', blocked)));
          assert.deepEqual([result.reason, result.admitted, result.executionSettled, result.session, result.head, result.repairsUsed],
            ['stage-hosted-prerequisite-needs-clean-checkout', false, true, null, a, 2]);
          assert.equal(starts, startCount + 1); // SDK startup is observable even though the worker did not bind.
          assert.equal(remoteRefs(), beforeRefs);
          await assert.rejects(recover(), /needs-clean-checkout/);
        } finally {
          manager.spawn = spawn;
          if (existsSync(dirty)) unlinkSync(dirty);
        }
        const receipt = join(blocked.attempt, 'sdk-outcome.json'), original = readFileSync(receipt);
        await owner.reload();
        const resumed = await recover();
        assert.deepEqual([resumed.previous.attempt, resumed.refusals[0].attempt, resumed.repairsUsed], [blocked.attempt, qaHeld.attempt, 2]);
        faux.setResponses([context => {
          assert.match(JSON.stringify(context.messages.findLast(message => message.role === 'user')), /Same-head prerequisite only.*no-push limits/);
          assert.deepEqual([stageBinding(child().sessionManager).role, stageBinding(child().sessionManager).head], ['engineer', a]);
          return readSkill('work', child)(context);
        }, () => shell(`${list} && git push origin HEAD:refs/heads/${branch}`), response]);
        const pushed = JSON.parse(text(await call(owner, 'fight_build_stage',
          prepare('engineer', 'push-only', 'Push exact accepted A for hosted QA; simulate interruption after push.'))));
        assert.deepEqual([pushed.settledCandidate.head, pushed.repairsUsed, pushed.repair], [a, 2, false]);
        assert.equal(starts, startCount + 2);
        assert.equal(existsSync(draft), false);
        assert.deepEqual(readFileSync(receipt), original);
        assert.deepEqual(readFileSync(join(qaHeld.attempt, 'sdk-outcome.json')), qaReceipt);
        assert.deepEqual(readFileSync(qaPath), qaPrior);
        console.log('PASS: a dirty checkout refused before binding; after restart, exact Work bound without clearing QA or charging a repair');
      }
      const skillsForRole = { reviewer: 'review', engineer: 'work', qa: 'qa' };
      const doStage = async (role, label, purpose, command) => {
        const privateAttempt = join(run, label); mkdirSync(privateAttempt);
        writeFileSync(join(privateAttempt, 'request.md'), purpose);
        faux.setResponses([() => {
          const child = globalThis[Symbol.for('pi-subagents:manager')].getRecord(currentId).session;
          assert.ok(child.messages.some(message => message.role === 'user' && JSON.stringify(message).includes(purpose)));
          const skill = child.resourceLoader.getSkills().skills.find(skill => skill.name === skillsForRole[role]);
          assert.ok(skill);
          return ai.fauxAssistantMessage([ai.fauxToolCall('read', { path: skill.filePath })], { stopReason: 'toolUse' });
        }, context => {
          assert.equal(context.messages.findLast(message => message.role === 'toolResult').isError, false);
          return shell(command);
        }, context => {
          const result = context.messages.findLast(message => message.role === 'toolResult');
          assert.equal(result.isError, false, JSON.stringify(result));
          if (role === 'qa') return writeReport(qaPath, `# Controlled QA (not an independent verdict)\n- QA disposition: PASS\n- Candidate: ${a}\n- Tested checkout: ${a}\n`);
          return response();
        }, ...role === 'qa' ? [response] : []]);
        const result = await call(owner, 'fight_build_stage', { ...stage, role, model: role, attempt: privateAttempt });
        assert.equal(result.isError, false, text(result));
        const row = JSON.parse(text(result));
        assert.deepEqual([row.head, row.repairsUsed, row.repair, row.acceptance], [a, 2, false, false]);
        return row;
      };
      await owner.reload();
      if (firstLand === 'no-pr') {
        await doStage('qa', 'local-qa', 'Qualify the local candidate without requesting a draft.', `test "$(git rev-parse HEAD)" = ${a}`);
      } else {
        writeFileSync(`${draft}-offline`, 'controlled lookup failure');
        await doStage('engineer', 'lookup-unavailable', 'Hold the draft when the PR lookup fails.', `! ${list}`);
        assert.equal(existsSync(draft), false);
        unlinkSync(`${draft}-offline`);
        await doStage('engineer', 'resume-draft', 'Verify the push, then supply the missing draft without replaying the push.',
          `test "$(git --git-dir '${remote}' rev-parse refs/heads/${branch})" = ${a} && test "$(${list})" = '[]' && ${fixtureGh} pr create --draft --base ${baseBranch} --head ${branch}`);
        assert.equal(readFileSync(draft, 'utf8'), a);
        await owner.reload();
        const recovered = await recover();
        assert.deepEqual([recovered.refusals[0].attempt, recovered.previous.settledCandidate.head, recovered.repairsUsed], [qaHeld.attempt, a, 2]);
        const retryQA = prepare('qa', 'qa-still-held', 'Do not check hosted QA until the original QA backup is reconciled.');
        await refused(owner, retryQA, /backup.*occupied/, 'QA still checks its own original backup after Work and restart');
        assert.deepEqual(readFileSync(join(qaHeld.attempt, 'sdk-outcome.json')), qaReceipt);
        assert.deepEqual(readFileSync(qaPath), qaPrior);
        renameSync(qaBackup, `${qaBackup}.preserved`);
        if (heldDraft) {
          const retry = prepare('qa', 'qa-backup-then-extensions', 'Retry hosted QA after restoring its report storage.');
          const blocked = await interruptStartup(retry, (child, start) => {
            const loader = child.resourceLoader, { getExtensions } = loader;
            loader.getExtensions = () => ({ ...getExtensions.call(loader), extensions: [] });
            try { return start(); } finally { loader.getExtensions = getExtensions; }
          });
          assert.equal(blocked.reason, 'stage-fight-extensions-unavailable');
          assert.equal(existsSync(join(retry.attempt, 'prior-report.md')), false);
          await owner.reload();
          assert.equal((await recover()).refusals[0].attempt, retry.attempt);
          const observed = await doStage('engineer', 'verify-after-qa-extension-stop', 'Read the exact draft without changing any files.', list);
          assert.equal(observed.admitted, true);
          assert.deepEqual(readFileSync(qaPath), qaPrior);
        }
        writeFileSync(tested, '0'.repeat(40));
        assert.throws(() => execFileSync(join(bin, 'gh'), ['run', 'watch', a], { stdio: 'pipe' }));
        assert.equal(existsSync(`${draft}-ready`), false);
        writeFileSync(tested, a);
        await doStage('qa', 'hosted-qa', 'Probe the already open draft; require a hosted result at A.', `${list} && ${fixtureGh} run watch ${a}`);
        assert.equal(readFileSync(draft, 'utf8'), a);
        if (heldDraft) {
          const first = prepare('land', 'first-land-before-bind-failure', 'Close out only the exact existing draft.');
          const unavailable = join(bin, 'git-unavailable');
          const blocked = await interruptStartup(first, (_child, start) => {
            writeFileSync(unavailable, 'controlled binding refusal');
            try { return start(); } finally { unlinkSync(unavailable); }
          });
          assert.equal(blocked.reason, 'stage-publication-changed');
          assert.deepEqual([blocked.landAdmission.pr, blocked.landAdmission.draft], [pr, true]);
          const receipt = join(first.attempt, 'sdk-outcome.json'), bytes = readFileSync(receipt);
          await owner.reload();
          assert.equal((await recover()).previous.attempt, first.attempt);
          writeFileSync(`${draft}-competing`, 'same head; different PR');
          try {
            assert.match((await recover()).retryWarning, /Hold Land.*pull\/48.*competing.*pull\/49/);
            const before = starts;
            await refused(owner, stage, /competing open PR.*\/49/, 'first Land cannot bind to a substitute draft');
            assert.equal(starts, before);
          } finally { unlinkSync(`${draft}-competing`); }
          assert.deepEqual(readFileSync(receipt), bytes);
          const restoredDraft = await recover();
          assert.equal(restoredDraft.retryWarning, undefined);
          assert.equal(restoredDraft.landRefusal, undefined, 'A verified draft pin is not an active Land prerequisite');
          console.log('PASS: first Land could not bind to a substitute draft; QA extension refusal did not change the report or delay authorized Work');
          if (advancedDraft) {
            const after = async (spec, ...actions) => {
              faux.setResponses([readSkill(skillsForRole[spec.role] ?? spec.role, child), ...actions, response]);
              const result = await call(owner, 'fight_build_stage', spec);
              assert.equal(result.isError, false, text(result));
              const row = JSON.parse(text(result));
              assert.deepEqual([row.admitted, row.acceptance, row.repairsUsed], [true, false, spec.repairsUsed]);
              return row;
            };
            const assign = (role, name, instructions, overrides) => prepare(role, name, instructions,
              { repairsUsed: 3, ...overrides });
            const repairInstructions = 'Repair the controlled implementation on the original draft.';
            const reserved = await interruptStartup(assign('engineer', 'reserved-repair-stop', repairInstructions, { repair: true }), (_child, start) => {
              writeFileSync(unavailable, 'controlled binding refusal');
              try { return start(); } finally { unlinkSync(unavailable); }
            });
            assert.equal(reserved.reason, 'stage-publication-changed');
            const prerequisite = await interruptStartup(assign('engineer', 'separate-work-stop', 'Verify this draft without changes.'), (child, start) => {
              const loader = child.resourceLoader, { getExtensions } = loader;
              loader.getExtensions = () => ({ ...getExtensions.call(loader), extensions: [] });
              try { return start(); } finally { loader.getExtensions = getExtensions; }
            });
            assert.equal(prerequisite.reason, 'stage-fight-extensions-unavailable');
            await owner.reload();
            const resumed = await recover();
            assert.deepEqual([resumed.repairsUsed, resumed.limit, resumed.refusals.map(row => row.attempt)], [3, 3, [reserved.attempt, prerequisite.attempt]]);
            await after(assign('reviewer', 'assessment-while-reserved', 'Read the current implementation without changing it.'));
            const repaired = await after(assign('engineer', 'reserved-repair-retry', repairInstructions, { repair: true }),
              () => shell("git -c user.name=Fixture -c user.email=fixture@example.invalid commit --allow-empty -m 'Controlled draft repair'"));
            const b = repaired.settledCandidate.head;
            assert.notEqual(a, b);
            await after(assign('reviewer', 'review-repaired-draft', 'Assess the revised implementation.', { head: b }),
              () => writeReport(reviewPath, reviewReport(b, 'accept', 'Controlled repaired implementation.')));
            assert.equal(git('--git-dir', remote, 'rev-parse', `refs/heads/${branch}`), a);
            await after(assign('engineer', 'supply-revised-draft', 'Push only the reviewed candidate without force to the existing draft.', { head: b }),
              () => shell(`git push origin HEAD:refs/heads/${branch}`));
            await owner.reload();
            const advanced = await recover();
            assert.deepEqual([advanced.publication.pr, advanced.publication.head, advanced.closeoutHead, advanced.repairsUsed], [pr, b, undefined, 3]);
            assert.throws(() => execFileSync(join(bin, 'gh'), ['run', 'watch', b], { stdio: 'pipe' }));
            writeFileSync(tested, b);
            await after(assign('qa', 'hosted-qa-of-repair', 'Verify the actual hosted subject on the same draft.', { head: b }),
              () => shell(`${fixtureGh} run watch ${b}`),
              () => writeReport(qaPath, `# Controlled QA (not an independent verdict)\n- QA disposition: PASS\n- Candidate: ${b}\n- Tested checkout: ${b}\n`));
            const close = assign('land', 'close-after-repair', 'Close out the same draft, without claiming readiness for this head yet.', { head: b });
            const closed = await after(close, () => {
              writeFileSync(record, planning.replace('status: ready-for-agent', `status: done\npr: ${pr}`));
              return shell(`git add '${record}' && git -c user.name=Fixture -c user.email=fixture@example.invalid commit -m 'Close controlled repair' && git push origin HEAD:refs/heads/${branch}`);
            });
            const c = closed.publication.head;
            assert.deepEqual([closed.publication.pr, closed.publication.draft], [pr, true]);
            assert.notEqual(c, b);
            assert.throws(() => execFileSync(join(bin, 'gh'), ['run', 'watch', c], { stdio: 'pipe' }));
            assert.equal(existsSync(`${draft}-ready`), false);
            assert.deepEqual(readFileSync(receipt), bytes);
            assert.deepEqual([a, b, c], [readFileSync(draft, 'utf8'), git('rev-parse', `${c}^`), git('--git-dir', remote, 'rev-parse', `refs/heads/${branch}`)]);
            const finish = assign('land', 'ready-repaired-draft', 'Verify the final hosted head and finish the original PR.', { head: c });
            writeFileSync(tested, c);
            const proof = JSON.stringify({ attempt: finish.attempt, pr, baseBranch, head: c, action: 'mark-ready-attempted',
              hosted: { status: 'passed', runs: [{ url: 'https://github.com/fight-fixtures/publication/actions/runs/1', head: c }] } });
            const finished = await after(finish, () => shell(`${fixtureGh} run watch ${c} && ${fixtureGh} pr ready '${pr}' && mkdir -p '${evidenceDir}' && printf '%s\\n' 'Readiness: ${proof}' > '${join(evidenceDir, 'land.md')}' && git -C '${root}' worktree remove '${checkout}' && git -C '${root}' branch -D '${branch}'`));
            assert.deepEqual(finished.publication, { pr, baseBranch, branch, head: c });
            const delivered = await recover();
            assert.equal(delivered.publication.removed, true);
            const { prepareRestoration } = await load(join(harness, 'src/build/repair-owner.mjs'));
            const manager = owner.sessionManager;
            const restored = prepareRestoration(delivered, (type, data) => manager.appendCustomEntry(type, data), manager.getEntries());
            const revise = (label, instructions) => assign('engineer', label, instructions, { head: c, checkout: restored.checkout,
              record: join(restored.checkout, relative(checkout, record)) });
            const failRestoredRead = (_child, start) => {
              writeFileSync(unavailable, 'controlled restored lookup failure');
              try { return start(); } finally { unlinkSync(unavailable); }
            };
            const firstStop = await interruptStartup(revise('restored-first-stop', 'Start the revision on the exact ready PR.'), failRestoredRead);
            assert.equal(firstStop.reason, 'stage-publication-changed');
            const observed = await after(revise('restored-unchanged-work', 'Verify the current checkout without editing or pushing.'),
              () => shell(`test "$(git rev-parse HEAD)" = ${c}`));
            assert.deepEqual(observed.settledCandidate, { head: c, branch, edits: null });
            const later = await interruptStartup(revise('restored-later-stop', 'Continue the revision on the exact ready PR.'), failRestoredRead);
            assert.equal(later.reason, 'stage-publication-changed');
            await owner.reload();
            const restoredRun = await recover();
            assert.deepEqual([restoredRun.restoration.checkout, restoredRun.publication.head, restoredRun.repairsUsed], [restored.checkout, c, 3]);
            await after(revise('restored-work-can-continue', 'Check the clean restored head after restart; do not push.'),
              () => shell(`test "$(git rev-parse HEAD)" = ${c}`));
            assert.equal(git('--git-dir', remote, 'rev-parse', `refs/heads/${branch}`), c);
            git('worktree', 'remove', restored.checkout);
            git('branch', '-D', branch);
            writeFileSync(join(evidence, 'first-land-advanced-draft.json'), JSON.stringify({ pr, a, b, c, repairsUsed: 3, ready: true, retired: true, restored: true }));
            console.log('PASS: first Land refusal, separate Work and reserved repair refusals, same-draft update, hosted QA, final-head readiness and cleanup, restored-open continuation after unchanged Work');
            return;
          }
        }
      }
    }
    const readinessEvidence = (attempt, head) => ({ attempt, pr, baseBranch, head, action: 'mark-ready-attempted',
      hosted: { status: 'passed', runs: [{ url: 'https://github.com/fight-fixtures/publication/actions/runs/1', head }] } });
    const recordReadiness = (attempt, head) => `mkdir -p '${evidenceDir}' && printf '%s\\n' ` +
      `'Readiness: ${JSON.stringify(readinessEvidence(attempt, head))}' >> '${join(evidenceDir, 'land.md')}'`;
    const handoff = join(evidenceDir, 'land.md'), delayedHandoff = join(evidenceDir, 'land-unavailable.fixture');
    const hideHandoff = `mv '${handoff}' '${delayedHandoff}'`;
    const closeoutRecord = planning.replace('status: ready-for-agent', `status: done\npr: ${pr}`);
    faux.setResponses(unchanged ? [readSkill('land', child), () => shell(loseRead ? `touch '${draft}-offline'` : `test "$(git rev-parse HEAD)" = ${a}`), response] : [
      () => {
        if (draftJourney) writeFileSync(record, closeoutRecord);
        return shell(`git add planning/tasks/${task.slice(-5)}-TASK.md && git -c user.name=Fixture -c user.email=fixture@example.invalid commit -m 'Controlled Land closeout'`);
      },
      ...retained ? [] : [() => {
        assert.equal(existsSync(checkout), true);
        assert.equal(ownsBuild(taskDir, parent, run), true);
        const head = execFileSync('git', ['-C', checkout, 'rev-parse', 'HEAD'], { encoding: 'utf8' }).trim();
        const handoff = join(evidenceDir, 'land.md');
        mkdirSync(evidenceDir, { recursive: true });
        writeFileSync(handoff, `Candidate: ${head}\n${reports.map(([role, path]) => `[${role}](${path})`).join('\n')}\n`);
        writeFileSync(ledger, originalStart + `[Land handoff](${handoff})\n`);
        before = { head, ledger: readFileSync(ledger), handoff: readFileSync(handoff),
          reports: reports.map(([, path]) => readFileSync(path)), dispatch: identity(dispatchLock),
          owner: readFileSync(ownerFile), ownerIdentity: identity(ownerFile) };
        const retire = `git -C '${root}' worktree remove '${checkout}' && git -C '${root}' branch -D '${branch}'`;
        if (heldDraft) return shell(`git push origin HEAD:refs/heads/${branch}`);
        if (firstLand) {
          writeFileSync(tested, head);
          const createDraft = firstLand === 'no-pr' ? ` && ${fixtureGh} pr create --draft --base ${baseBranch} --head ${branch}` : '';
          return shell(`git push origin HEAD:refs/heads/${branch}${createDraft} && ${fixtureGh} run watch ${head} && ${fixtureGh} pr ready '${pr}' && ${recordReadiness(attempt, head)}${lateFirst ? ` && ${hideHandoff}` : ''}${keepCheckout ? '' : ` && ${retire}`}${loseRead ? ` && touch '${draft}-offline'` : ''}`);
        }
        return shell(`git push origin HEAD:refs/heads/${branch} && git rev-parse HEAD | tr -d '\\n' > '${join(bin, 'published-head')}'${draftJourney || retainNoOp ? '' : ` && ${retire}`}`);
      }],
      () => ai.fauxAssistantMessage('Controlled Land settled; no real publication.'),
    ]);
    let result = await call(owner, 'fight_build_stage', stage), finalAttempt = attempt;
    assert.equal(result.isError, !!loseRead || lateFirst, text(result));
    if (unchanged) {
      const first = JSON.parse(text(result)), history = owner.sessionManager.getSessionFile();
      const reportsBefore = reports.map(([, path]) => readFileSync(path));
      const count = starts;
      const expected = { pr, baseBranch, branch, head: a, draft: true };
      assert.deepEqual([first.executionSettled, first.repairsUsed, first.acceptance], [true, 2, false]);
      if (loseRead) {
        assert.equal(first.landHead, a);
        await assert.rejects(() => recover(), /could not be read/);
        unlinkSync(`${draft}-offline`);
      } else assert.deepEqual(first.publication, expected);
      await stop(owner); ownerStopped = true;
      const notices = [], options = { mode: 'tui', notify: message => notices.push(message) };
      const { session: reopened } = await create(sdk.SessionManager.open(history, settingsData.sessionDir), options);
      const { session: restarted } = await create(undefined, options);
      try {
        for (const session of [reopened, restarted]) {
          const observed = await recover(session);
          assert.deepEqual([observed.publication, observed.deliveryHead, observed.closeoutHead, observed.repairsUsed],
            [{ ...expected, removed: false }, a, undefined, 2]);
        }
        assert.equal(starts, count);
        assert.equal(readFileSync(record, 'utf8'), planning);
        const rejectWhile = async (file, value, message) => {
          writeFileSync(file, value, { flag: 'wx' });
          try { await assert.rejects(() => recover(restarted), message); }
          finally { unlinkSync(file); }
        };
        writeFileSync(`${draft}-ready`, a, { flag: 'wx' });
        try { assert.match((await recover(restarted)).readinessHold, /without a verified TASK closeout/); }
        finally { unlinkSync(`${draft}-ready`); }
        await rejectWhile(`${draft}-competing`, 'competing', /competing open PR/);
        await rejectWhile(`${draft}-offline`, 'unreadable', /could not be read/);
        const dirty = join(checkout, 'untracked');
        await rejectWhile(dirty, 'uncommitted', /not clean|checkout must match/);
        const other = git('-C', checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
          'commit-tree', `${a}^{tree}`, '-p', a, '-m', 'Descendant without any closeout');
        const ref = `refs/heads/${branch}`;
        git('push', remote, `${other}:${ref}`);
        try {
          await rejectWhile(join(bin, 'published-head'), a, /PR head disagrees with the exact origin branch/);
          await assert.rejects(() => recover(restarted), /exact open PR head changed/);
          const { capturePublication } = await load(join(harness, 'src/build/publication.mjs'));
          git('-C', checkout, 'update-ref', 'HEAD', other, a);
          try { assert.throws(() => capturePublication(first, expected), /does not establish the TASK closeout/); }
          finally { git('-C', checkout, 'update-ref', 'HEAD', a, other); }
        } finally { git('--git-dir', remote, 'update-ref', ref, a, other); }
        const subsequent = async (role, label, head, command, instructions, expectError = false) => {
          const attempt = join(run, label); mkdirSync(attempt);
          writeFileSync(join(attempt, 'request.md'), 'Continue only verified missing effects on the same draft.');
          faux.setResponses([model => {
            const prompt = JSON.stringify(model.messages.findLast(message => message.role === 'user'));
            assert.match(prompt, instructions);
            return readSkill(role, child)();
          }, () => shell(command), model => {
            assert.equal(model.messages.findLast(message => message.role === 'toolResult').isError, false);
            return response();
          }]);
          const result = await call(reopened, 'fight_build_stage', { ...stage, role, model: role, head, attempt });
          assert.equal(result.isError, expectError, text(result));
          const row = JSON.parse(text(result));
          assert.deepEqual([row.deliveryPublication.pr, row.repairsUsed, row.repair, row.acceptance], [pr, 2, false, false]);
          return row;
        };
        faux.setResponses([() => ai.fauxAssistantMessage('Continue the original Build on the existing draft.')]);
        await reopened.prompt(`/skill:build ${task}`);
        await subsequent('qa', 'verify-a-without-closeout', a, `${fixtureGh} run watch ${a}`, /No verified closeout/);
        await reopened.reload();
        assert.equal((await recover(reopened)).closeoutHead, undefined);
        const commit = `git add '${record}' && git -c user.name=Fixture -c user.email=fixture@example.invalid commit -m 'Controlled first closeout'`;
        const closed = await subsequent('land', 'first-actual-closeout', a,
          `printf %b ${JSON.stringify(closeoutRecord)} > '${record}' && ${commit} && git push origin HEAD:refs/heads/${branch}${loseRead ? ` && touch '${draft}-offline'` : ''}`,
          /No verified closeout/, !!loseRead);
        if (loseRead) unlinkSync(`${draft}-offline`);
        const b = git('-C', checkout, 'rev-parse', 'HEAD');
        assert.notEqual(a, b);
        assert.equal(git('diff', '--name-only', a, b), `planning/tasks/${task.slice(-5)}-TASK.md`);
        await reopened.reload();
        assert.deepEqual([(await recover(restarted)).closeoutHead, (await recover(reopened)).publication.head], [b, b]);
        assert.throws(() => execFileSync(join(bin, 'gh'), ['run', 'watch', b], { stdio: 'pipe' }));
        assert.equal(existsSync(`${draft}-ready`), false);
        writeFileSync(tested, b);
        const finished = await subsequent('land', 'ready-b-once', b,
          `${fixtureGh} run watch ${b} && ${fixtureGh} pr ready '${pr}' && ${recordReadiness(join(run, 'ready-b-once'), b)} && git -C '${root}' worktree remove '${checkout}' && git -C '${root}' branch -D '${branch}'`,
          /do not repeat closeout/);
        assert.deepEqual(finished.publication, { pr, baseBranch, branch, head: b });
        assert.equal(git('rev-list', '--count', `${a}..${b}`), '1');
        assert.equal(readFileSync(`${draft}-ready`, 'utf8'), b);
        assert.equal(readFileSync(draft, 'utf8'), a);
        assert.equal(existsSync(checkout), false);
        assert.deepEqual(reports.map(([, path]) => readFileSync(path)), reportsBefore);
        writeFileSync(join(evidence, `first-land-${firstLand}.json`), JSON.stringify({ task, input: a, closeout: b,
          capture: closed.reason, publication: finished.publication, repairsUsed: finished.repairsUsed,
          followupDispatches: starts - count, retired: !existsSync(checkout) }, null, 2) + '\n');
      } finally { await stop(reopened); await stop(restarted); }
      console.log(`PASS: ${firstLand} draft A allows the missing closeout and hosted proof on B without repeating effects`);
      return;
    }
    if (firstLand) {
      const lost = JSON.parse(text(result));
      const expectedReady = { pr, baseBranch, branch, head: before.head };
      assert.deepEqual([lost.state, lost.upstreamStatus, lost.executionSettled, lost.publication, existsSync(checkout)],
        [capturedReady || heldDraft ? 'completed' : 'error', 'completed', true,
          heldDraft ? { ...expectedReady, draft: true } : capturedReady ? expectedReady : undefined, keepCheckout]);
      if (loseRead) assert.match(lost.publicationError, /could not be read/);
      const file = owner.sessionManager.getSessionFile(), receipt = join(attempt, 'sdk-outcome.json');
      const original = readFileSync(receipt), count = starts;
      const ready = heldDraft ? undefined : identity(`${draft}-ready`);
      assert.equal(owner.sessionManager.getHeader().cwd, checkout);
      await stop(owner); ownerStopped = true;
      const notices = [], options = { mode: 'tui', notify: message => notices.push(message) };
      const { session: reopened } = await create(sdk.SessionManager.open(file, settingsData.sessionDir), options);
      const { session: restarted } = await create(undefined, options);
      const publication = { pr, baseBranch, branch, head: before.head, removed: true };
      try {
        if (firstLand === 'no-pr') {
          assert.equal(lost.landAdmission.pr, undefined);
          unlinkSync(`${draft}-offline`);
          for (const session of [reopened, restarted]) {
            await assert.rejects(() => recover(session), /no exact draft at the Land input was bound/);
          }
          assert.equal(starts, count);
          assert.deepEqual(identity(`${draft}-ready`), ready);
          console.log('PASS: a first Land without an admitted PR holds missing identity after a lost final read');
          return;
        }
        assert.deepEqual(lost.landAdmission, { repo: 'fight-fixtures/publication', pr, baseBranch, branch, head: a, draft: true });
        if (keepCheckout) {
          const b = before.head;
          if (loseRead || lateFirst) assert.equal(lost.landHead, b);
          if (lateFirst) {
            assert.equal(lost.landReadiness, undefined);
            assert.match(lost.publicationError, /required proof/);
            assert.match((await recover(restarted)).readinessHold, /Read-only:.*land\.md/);
          }
          assert.equal(git('diff', '--name-only', a, b), `planning/tasks/${task.slice(-5)}-TASK.md`);
          if (loseRead) {
            await assert.rejects(() => recover(restarted), /could not be read/);
            unlinkSync(`${draft}-offline`);
          }
          const expected = { pr, baseBranch, branch, head: b };
          const delivery = { ...expected, draft: true };
          const observedPR = { ...(heldDraft ? delivery : expected), removed: false };
          if (heldDraft) {
            const dirty = join(checkout, 'untracked');
            writeFileSync(dirty, 'controlled local changes');
            writeFileSync(`${draft}-ready`, b, { flag: 'wx' });
            try { await assert.rejects(() => recover(restarted), /not clean/); }
            finally { unlinkSync(dirty); unlinkSync(`${draft}-ready`); }
            git('-C', checkout, 'reset', '--keep', a);
            await assert.rejects(() => recover(restarted), /checkout must match the settled repair/);
            git('-C', checkout, 'reset', '--keep', b);
            writeFileSync(`${draft}-competing`, 'controlled competing PR');
            await assert.rejects(() => recover(restarted), /competing open PR/);
            unlinkSync(`${draft}-competing`);
            const remoteRef = `refs/heads/${branch}`, pinned = join(bin, 'published-head');
            writeFileSync(pinned, b);
            git('--git-dir', remote, 'update-ref', remoteRef, a, b);
            writeFileSync(`${draft}-ready`, b, { flag: 'wx' });
            try { await assert.rejects(() => recover(restarted), /PR head disagrees with the exact origin branch/); }
            finally {
              git('--git-dir', remote, 'update-ref', remoteRef, b, a);
              unlinkSync(pinned);
              unlinkSync(`${draft}-ready`);
            }
            writeFileSync(receipt, JSON.stringify({ ...lost, executionSettled: false }));
            await assert.rejects(() => recover(restarted), /Cannot verify that the land attempt .* settled/);
            writeFileSync(receipt, original);
          }
          for (const session of [reopened, restarted]) {
            const observed = await recover(session);
            assert.deepEqual([observed.previous.checkout, observed.delivery, observed.deliveryHead, observed.publication, observed.repairsUsed],
              [checkout, capturedReady ? undefined : delivery, capturedReady ? undefined : b, observedPR, 2]);
          }
          assert.equal(starts, count);
          assert.equal(existsSync(`${draft}-ready`), !heldDraft);
          if (heldDraft) assert.throws(() => execFileSync(join(bin, 'gh'), ['run', 'watch', b], { stdio: 'pipe' }));
          const next = async (role, label, command, loseCleanupRead = false) => {
            const nextAttempt = join(run, label); mkdirSync(nextAttempt);
            writeFileSync(join(nextAttempt, 'request.md'), 'Verify and finish only the missing effects for this exact published head.');
            faux.setResponses([context => {
              const child = globalThis[Symbol.for('pi-subagents:manager')].getRecord(currentId).session;
              const skill = child.resourceLoader.getSkills().skills.find(item => item.name ===
                ({ reviewer: 'review', engineer: 'work' }[role] ?? role));
              assert.ok(skill);
              const prompt = JSON.stringify(context.messages.findLast(message => message.role === 'user'));
              if (role === 'land' && !heldDraft) {
                assert.match(prompt, /Cleanup only:.*Do not edit or close out the TASK, commit, push, change the PR/);
                assert.deepEqual(stageBinding(child.sessionManager).effects, ['checks', 'owned-cleanup', 'task-handoff']);
              } else if ((lateFirst || heldDraft && existsSync(`${draft}-ready`)) && role === 'qa') {
                assert.match(prompt, /Evidence only.*Hold delivery and cleanup.*Do not infer or certify delivery/);
                assert.deepEqual(stageBinding(child.sessionManager).effects, ['inspect', 'checks', 'qa-report']);
              } else if (role === 'engineer') {
                assert.match(prompt, /Same-head prerequisite only.*Keep source, reports and repair usage unchanged/);
                assert.deepEqual([stageBinding(child.sessionManager).role, stageBinding(child.sessionManager).head], ['engineer', b]);
              } else assert.match(prompt, /Unfinished delivery:.*do not repeat closeout/);
              return ai.fauxAssistantMessage([ai.fauxToolCall('read', { path: skill.filePath })], { stopReason: 'toolUse' });
            }, () => shell(command), context => {
              assert.equal(context.messages.findLast(message => message.role === 'toolResult').isError, false);
              return ai.fauxAssistantMessage('Controlled evidence or cleanup only. No independent verdict.');
            }]);
            const result = await call(reopened, 'fight_build_stage', { ...stage, role, model: role, head: b, attempt: nextAttempt });
            assert.equal(result.isError, loseCleanupRead, text(result));
            const row = JSON.parse(text(result));
            assert.deepEqual([row.head, row.repairsUsed, row.repair, row.acceptance, row.deliveryPublication],
              [b, 2, false, false, capturedReady ? undefined : delivery]);
            return row;
          };
          faux.setResponses([() => ai.fauxAssistantMessage('Controlled continuation using the verified publication.')]);
          await reopened.prompt(`/skill:build ${task}`);
          if (lateFirst) {
            const land = join(run, 'land-while-readiness-held');
            mkdirSync(land);
            writeFileSync(join(land, 'request.md'), 'Verify and finish only missing authorized delivery effects.');
            const checkHold = async () => {
              for (const session of [reopened, restarted]) {
                const observed = await recover(session);
                assert.match(observed.readinessHold, /Read-only:.*land\.md/);
                assert.deepEqual([observed.previous.checkout, observed.publication.removed, observed.deliveryHead, observed.repairsUsed], [checkout, false, b, 2]);
              }
              const refusal = await call(reopened, 'fight_build_stage', { ...stage, head: b, attempt: land });
              assert.equal(refusal.isError, true, text(refusal));
              assert.match(text(refusal), /Hold delivery and cleanup/);
              assert.equal(existsSync(join(land, 'sdk-outcome.json')), false);
            };
            await checkHold();
            const blocked = join(run, 'qa-retention-held');
            mkdirSync(blocked);
            writeFileSync(join(blocked, 'request.md'), 'Verify evidence for the exact candidate without delivery effects.');
            const collision = join(blocked, 'prior-report.md');
            writeFileSync(collision, 'Controlled report retention collision.');
            const refused = await call(reopened, 'fight_build_stage', { ...stage, role: 'qa', model: 'qa', head: b, attempt: blocked });
            assert.equal(refused.isError, true);
            assert.equal(JSON.parse(text(refused)).reason, 'stage-report-retention-unverified', text(refused));
            assert.equal(starts, count);
            renameSync(collision, `${collision}.preserved`);
            const qa = await next('qa', 'qa-during-readiness-hold', `${fixtureGh} run watch ${b}`);
            assert.deepEqual([qa.admitted, qa.executionSettled, qa.reportObservation.changed, qa.reportObservation.candidate, qa.acceptance],
              [true, true, false, b, false]);
            assert.deepEqual(readFileSync(join(qa.attempt, 'prior-report.md')), before.reports[1]);
            await reopened.reload();
            await checkHold();
            assert.equal(starts, count + 1);
            assert.deepEqual(readFileSync(receipt), original);
            renameSync(delayedHandoff, handoff);
            assert.equal((await recover(restarted)).readinessHold, undefined);
            console.log('PASS: bound QA verified the same head while readiness and cleanup stayed held across restart');
          }
          if (heldDraft) {
            const qaHeld = join(run, 'captured-draft-qa-held'), capturedRetry = join(run, 'captured-draft-qa-retry');
            for (const path of [qaHeld, capturedRetry]) {
              mkdirSync(path); writeFileSync(join(path, 'request.md'), 'Check the exact current draft under the original limits.');
            }
            const backup = join(qaHeld, 'prior-report.md');
            writeFileSync(backup, 'Preserve occupied QA backup');
            const originalQA = { ...stage, role: 'qa', model: 'qa', head: b, attempt: qaHeld };
            const refusedQA = await call(reopened, 'fight_build_stage', originalQA);
            assert.equal(JSON.parse(text(refusedQA)).reason, 'stage-report-retention-unverified');
            const preserved = readFileSync(join(qaHeld, 'sdk-outcome.json'));
            const work = await next('engineer', 'captured-draft-work', `test "$(git rev-parse HEAD)" = ${b} && ${fixtureGh} pr list --state open --head ${branch} --limit 2 --repo github.com/fight-fixtures/publication`);
            assert.deepEqual(work.settledCandidate, { head: b, branch });
            await reopened.reload();
            const stillQA = await recover(restarted);
            assert.deepEqual([stillQA.refusals[0].attempt, stillQA.publication, stillQA.repairsUsed], [qaHeld, observedPR, 2]);
            await refused(reopened, { ...originalQA, attempt: capturedRetry }, /backup.*occupied/, 'QA still owns the captured-draft refusal');
            assert.deepEqual(readFileSync(join(qaHeld, 'sdk-outcome.json')), preserved);
            assert.deepEqual(reports.map(([, path]) => readFileSync(path)), before.reports);
            renameSync(backup, `${backup}.preserved`);
            await next('qa', 'captured-draft-qa-resumed', `git rev-parse HEAD`);
            assert.equal((await recover(restarted)).refusals, undefined);
            console.log('PASS: same-head Work verified the captured draft, leaving backup recovery to QA');
            const unexpected = join(run, 'unexpected-ready');
            mkdirSync(unexpected);
            writeFileSync(join(unexpected, 'request.md'), 'Continue authorized delivery for the recorded draft.');
            const manager = globalThis[Symbol.for('pi-subagents:manager')];
            const { spawn } = manager;
            const noWorkflow = loaded => ({ ...loaded, extensions: loaded.extensions.filter(item => !item.path.endsWith('/workflow-extension.ts')) });
            const refusedLand = join(run, 'draft-land-extension-refusal');
            mkdirSync(refusedLand);
            writeFileSync(join(refusedLand, 'request.md'), 'Continue authorized delivery on the existing draft.');
            manager.spawn = function (pi, ctx, agent, prompt, options) {
              const before = options.beforeSessionStart;
              return Reflect.apply(spawn, this, [pi, ctx, agent, prompt, { ...options, beforeSessionStart(child, signal) {
                const loader = child.resourceLoader, getExtensions = loader.getExtensions;
                loader.getExtensions = () => noWorkflow(getExtensions.call(loader));
                try { return before(child, signal); }
                finally { loader.getExtensions = getExtensions; }
              } }]);
            };
            let originalRefusal;
            try {
              faux.setResponses([() => assert.fail('Land must not bind while its workflow extension is missing')]);
              const result = await call(reopened, 'fight_build_stage', { ...stage, head: b, attempt: refusedLand });
              assert.equal(result.isError, true, text(result));
              const refusal = JSON.parse(text(result));
              assert.deepEqual([refusal.reason, refusal.admitted, refusal.session, refusal.executionSettled, refusal.repairsUsed],
                ['stage-fight-extensions-unavailable', false, null, true, 2]);
              originalRefusal = readFileSync(join(refusedLand, 'sdk-outcome.json'));
            } finally { manager.spawn = spawn; }
            let prerequisiteChecks = 0;
            // A reload replaces the active manager; install each probe on the current one.
            const blockLandExtensions = () => {
              const active = globalThis[Symbol.for('pi-subagents:manager')];
              const checkExtensions = active.checkExtensions;
              active.checkExtensions = function (ctx, type, checkout, check) {
                prerequisiteChecks++;
                return Reflect.apply(checkExtensions, this, [ctx, type, checkout, loaded => check(noWorkflow(loaded))]);
              };
              return () => { active.checkExtensions = checkExtensions; };
            };
            await reopened.reload();
            const restoreExtensions = blockLandExtensions();
            const beforeUnexpected = starts;
            // The forge flag changes out of band, not through Land or after hosted proof.
            writeFileSync(`${draft}-ready`, b, { flag: 'wx' });
            try {
              for (const session of [reopened, restarted]) {
                assert.match((await recover(session)).readinessHold, /must stay in draft until Land verifies readiness/);
              }
              const held = await call(reopened, 'fight_build_stage', { ...stage, head: b, attempt: unexpected });
              assert.equal(held.isError, true, text(held));
              assert.match(text(held), /must stay in draft until Land verifies readiness/);
              assert.equal(existsSync(join(unexpected, 'sdk-outcome.json')), false);
              assert.equal(starts, beforeUnexpected);
              const qa = await next('qa', 'qa-during-captured-draft-hold', `! ${fixtureGh} run watch ${b}`);
              assert.deepEqual([qa.admitted, qa.executionSettled, qa.reportObservation.changed, qa.reportObservation.candidate],
                [true, true, false, b]);
              assert.deepEqual(readFileSync(join(qa.attempt, 'prior-report.md')), before.reports[1]);
              await reopened.reload();
              for (const session of [reopened, restarted]) {
                const held = await recover(session);
                assert.match(held.readinessHold, /without a matching Land outcome/);
                assert.deepEqual([held.deliveryHead, held.publication.removed, held.repairsUsed], [b, false, 2]);
              }
              assert.equal(starts, beforeUnexpected + 1);
              assert.equal(readFileSync(`${draft}-ready`, 'utf8'), b);
              assert.deepEqual(readFileSync(receipt), original);
              assert.deepEqual(reports.map(([, path]) => readFileSync(path)), before.reports);
              assert.throws(() => execFileSync(join(bin, 'gh'), ['run', 'watch', b], { stdio: 'pipe' }));
              console.log('PASS: a captured draft with an unexpected same-head ready flag admits evidence-only QA across restart, not Land');
            } finally {
              unlinkSync(`${draft}-ready`);
              restoreExtensions();
            }
            const stillHeld = await recover(reopened);
            assert.deepEqual([stillHeld.publication, stillHeld.deliveryHead, stillHeld.repairsUsed, stillHeld.landRefusal.attempt],
              [observedPR, b, 2, refusedLand]);
            assert.equal(stillHeld.readinessHold, undefined);
            assert.equal(prerequisiteChecks, 0, 'assessment never checks Land’s own extensions');
            const restoreRetryExtensions = blockLandExtensions();
            try {
              const retry = await call(reopened, 'fight_build_stage', { ...stage, head: b, attempt: unexpected });
              assert.equal(retry.isError, true, text(retry));
              assert.match(text(retry), /current Pi process has not verified.*extensions/i);
              assert.equal(existsSync(join(unexpected, 'sdk-outcome.json')), false);
              assert.equal(prerequisiteChecks, 1);
              assert.deepEqual(readFileSync(join(refusedLand, 'sdk-outcome.json')), originalRefusal);
            } finally { restoreRetryExtensions(); }
            const makeAttempt = (label, role) => {
              const attempt = join(run, label);
              mkdirSync(attempt);
              writeFileSync(join(attempt, 'request.md'), 'Check the exact candidate on the retained draft.');
              return { ...stage, role, model: role, head: b, attempt };
            };
            const refuseRetention = async (label, role) => {
              const request = makeAttempt(label, role);
              const backup = join(request.attempt, 'prior-report.md');
              writeFileSync(backup, `Controlled ${role} retention collision`);
              const result = await call(reopened, 'fight_build_stage', request);
              assert.equal(result.isError, true, text(result));
              assert.equal(JSON.parse(text(result)).reason, 'stage-report-retention-unverified');
              return { attempt: request.attempt, backup, receipt: readFileSync(join(request.attempt, 'sdk-outcome.json')) };
            };
            const blockedQA = await refuseRetention('draft-qa-retention-refusal', 'qa');
            await next('reviewer', 'draft-review-during-qa-refusal', 'git rev-parse HEAD');
            const blockedLand = await refuseRetention('draft-land-retention-refusal', 'land');
            await reopened.reload();
            const mixed = await recover(restarted);
            assert.deepEqual([mixed.publication, mixed.repairsUsed, mixed.landRefusal.attempt], [observedPR, 2, blockedLand.attempt]);
            const qaRetry = makeAttempt('draft-qa-held-after-land', 'qa');
            const noBind = starts;
            const expectHold = async (request, pattern) => {
              const held = await call(reopened, 'fight_build_stage', request);
              assert.equal(held.isError, true, text(held));
              assert.match(text(held), pattern);
              assert.equal(existsSync(join(request.attempt, 'sdk-outcome.json')), false);
              assert.equal(starts, noBind);
            };
            await expectHold(qaRetry, /backup.*occupied/i);
            const qaReport = reports[1][1];
            writeFileSync(qaReport, 'Different bytes after the original QA refusal.');
            try { await expectHold(qaRetry, /cannot verify the prior canonical report/i); }
            finally { writeFileSync(qaReport, before.reports[1]); }
            await expectHold({ ...stage, head: b, attempt: unexpected }, /backup.*occupied/i);

            const remoteRef = `refs/heads/${branch}`, pinned = join(bin, 'published-head');
            writeFileSync(pinned, b);
            git('--git-dir', remote, 'update-ref', remoteRef, a, b);
            try {
              await assert.rejects(() => recover(restarted), /PR head disagrees with the exact origin branch/);
              await expectHold(qaRetry, /PR head disagrees with the exact origin branch/);
            } finally { git('--git-dir', remote, 'update-ref', remoteRef, b, a); }
            const gitUnavailable = join(bin, 'git-unavailable');
            writeFileSync(gitUnavailable, 'Controlled Git lookup failure');
            try {
              await assert.rejects(() => recover(restarted), /Could not verify origin/);
              await expectHold(qaRetry, /Could not verify origin/);
            } finally { unlinkSync(gitUnavailable); unlinkSync(pinned); }
            const active = globalThis[Symbol.for('pi-subagents:manager')], spawnWithRef = active.spawn;
            const prebind = makeAttempt('draft-review-ref-changes-before-binding', 'reviewer');
            active.spawn = function (pi, ctx, agent, prompt, options) {
              const before = options.beforeSessionStart;
              return Reflect.apply(spawnWithRef, this, [pi, ctx, agent, prompt, { ...options, beforeSessionStart(child, signal) {
                writeFileSync(pinned, b);
                git('--git-dir', remote, 'update-ref', remoteRef, a, b);
                try { return before(child, signal); }
                finally { git('--git-dir', remote, 'update-ref', remoteRef, b, a); unlinkSync(pinned); }
              } }]);
            };
            try {
              faux.setResponses([() => assert.fail('A stale draft cannot bind Review')]);
              const held = await call(reopened, 'fight_build_stage', prebind);
              assert.equal(held.isError, true, text(held));
              const outcome = JSON.parse(text(held));
              assert.deepEqual([outcome.reason, outcome.admitted, outcome.executionSettled], ['stage-publication-changed', false, true]);
              assert.match(outcome.publicationAdmissionError, /PR head disagrees with the exact origin branch/);
            } finally { active.spawn = spawnWithRef; }
            for (const blocked of [blockedQA, blockedLand]) {
              assert.deepEqual(readFileSync(join(blocked.attempt, 'sdk-outcome.json')), blocked.receipt);
              renameSync(blocked.backup, `${blocked.backup}.preserved`);
            }
            const resumedQA = await next('qa', 'draft-qa-after-own-prerequisite-restored', 'git rev-parse HEAD');
            assert.deepEqual(readFileSync(join(resumedQA.attempt, 'prior-report.md')), before.reports[1]);
            assert.deepEqual(reports.map(([, path]) => readFileSync(path)), before.reports);
            console.log('PASS: mixed no-start receipts preserve each role’s report and Git holds a stale draft at restart, admission and SDK binding');
            const pending = await next('land', 'pending-land-lost-read', `! ${fixtureGh} run watch ${b} && touch '${draft}-offline'`, true);
            assert.match(pending.publicationError, /could not be read/);
            assert.equal(pending.landReadiness, undefined);
            unlinkSync(`${draft}-offline`);
            assert.equal((await recover(restarted)).publication.draft, true);
            writeFileSync(`${draft}-ready`, b, { flag: 'wx' });
            try {
              assert.match((await recover(restarted)).readinessHold, /reconcile the original readiness action and required proof/);
              const held = await call(reopened, 'fight_build_stage', { ...stage, head: b, attempt: unexpected });
              assert.equal(held.isError, true, text(held));
              assert.match(text(held), /reconcile the original readiness action and required proof/);
            } finally { unlinkSync(`${draft}-ready`); }
            writeFileSync(`${draft}-failed`, 'fixture required run failed');
            try {
              // Simulate an unrelated ready write before the successful post-worker forge lookup.
              const failed = await next('land', 'failed-land-ready-flag',
                `! ${fixtureGh} run watch ${b} && printf %s ${b} > '${draft}-ready'`, true);
              assert.match(failed.publicationError, /reconcile the original readiness action and required proof/);
              assert.equal(failed.publication, undefined);
              assert.match((await recover(restarted)).readinessHold, /required proof/);
            } finally { unlinkSync(`${draft}-ready`); unlinkSync(`${draft}-failed`); }
            console.log('PASS: pending and failed hosted proof cannot promote a bound Land stop to ready after either forge read outcome');
            writeFileSync(tested, b);
          }
          const cleanupRefusals = [];
          if (capturedReady) {
            const manager = globalThis[Symbol.for('pi-subagents:manager')], spawn = manager.spawn;
            const checkExtensions = manager.checkExtensions;
            const withoutWorkflow = loaded => ({ ...loaded, extensions: loaded.extensions.filter(item => !item.path.endsWith('/workflow-extension.ts')) });
            const blocked = join(run, 'cleanup-still-unavailable');
            mkdirSync(blocked);
            writeFileSync(join(blocked, 'request.md'), 'Finish eligible cleanup only; no publication writes.');
            for (const [kind, reason] of [['forge', 'stage-publication-changed'], ['extensions', 'stage-fight-extensions-unavailable'],
              ['retention', 'stage-report-retention-unverified']]) {
              const rejected = join(run, `cleanup-no-start-${kind}`), offline = `${draft}-offline`;
              const collision = join(rejected, 'prior-report.md');
              mkdirSync(rejected);
              writeFileSync(join(rejected, 'request.md'), 'Finish eligible cleanup only; no publication writes.');
              if (kind === 'retention') writeFileSync(collision, 'Controlled backup destination collision.');
              else manager.spawn = function (pi, ctx, agent, prompt, options) {
                if (kind === 'forge') writeFileSync(offline, 'controlled cleanup admission outage');
                else {
                  const before = options.beforeSessionStart;
                  options = { ...options, beforeSessionStart(child, signal) {
                    const loader = child.resourceLoader, getExtensions = loader.getExtensions;
                    loader.getExtensions = () => withoutWorkflow(getExtensions.call(loader));
                    try { return before(child, signal); }
                    finally { loader.getExtensions = getExtensions; }
                  } };
                }
                return Reflect.apply(spawn, this, [pi, ctx, agent, prompt, options]);
              };
              faux.setResponses([() => assert.fail('A refused cleanup must not prompt a worker')]);
              try {
                const result = await call(reopened, 'fight_build_stage', { ...stage, head: b, attempt: rejected });
                assert.equal(result.isError, true, text(result));
                const row = JSON.parse(text(result));
                assert.deepEqual([row.reason, row.admitted, row.executionSettled, row.session, row.effective, row.acceptance],
                  [reason, false, true, null, null, false]);
                assert.equal(row.state, kind === 'retention' ? 'not-started' : 'error');
                assert.deepEqual([row.cleanupOnly, row.head, row.landAdmission, row.repairsUsed], [true, b, expected, 2]);
                cleanupRefusals.push(row.reason);
                if (kind === 'forge') await assert.rejects(() => recover(restarted), /could not be read/);
                if (kind === 'extensions') manager.checkExtensions = function (ctx, type, checkout, check) {
                  return Reflect.apply(checkExtensions, this, [ctx, type, checkout, loaded => check(withoutWorkflow(loaded))]);
                };
                const pending = await call(reopened, 'fight_build_stage', { ...stage, head: b, attempt: blocked });
                assert.equal(pending.isError, true, text(pending));
                assert.match(text(pending), { forge: /could not be read/i, extensions: /extension/i, retention: /backup|retain/i }[kind]);
                assert.equal(existsSync(join(blocked, 'sdk-outcome.json')), false);
              } finally {
                manager.spawn = spawn;
                manager.checkExtensions = checkExtensions;
                if (existsSync(offline)) unlinkSync(offline);
                if (existsSync(collision)) renameSync(collision, `${collision}.preserved`);
              }
              const recovered = await recover(restarted);
              assert.deepEqual([recovered.previous.attempt, recovered.publication, recovered.repairsUsed], [rejected, observedPR, 2]);
            }
            await reopened.reload();
          }
          const retire = `git -C '${root}' worktree remove '${checkout}' && git -C '${root}' branch -D '${branch}'`;
          const proof = `${fixtureGh} run watch ${b}`;
          const readiness = heldDraft ? `${fixtureGh} pr ready '${pr}' && ${recordReadiness(join(run, 'finish-retained-land'), b)}` : `test "$(< '${draft}-ready')" = ${b}`;
          const finished = await next('land', 'finish-retained-land', `${proof} && ${readiness} && ${retire}${capturedReady ? ` && touch '${draft}-offline'` : ''}`, capturedReady);
          if (capturedReady) {
            assert.deepEqual(finished.landAdmission, expected);
            assert.equal(finished.landHead, undefined);
            await assert.rejects(() => recover(restarted), /could not be read/);
            unlinkSync(`${draft}-offline`);
            for (const session of [reopened, restarted]) {
              const recovered = await recover(session);
              assert.deepEqual([recovered.publication, recovered.repairsUsed], [{ ...expected, removed: true }, 2]);
            }
          } else assert.deepEqual(finished.publication, expected);
          assert.equal(existsSync(checkout), false);
          assert.equal(readFileSync(draft, 'utf8'), a);
          assert.equal(readFileSync(`${draft}-ready`, 'utf8'), b);
          if (!heldDraft) assert.deepEqual(identity(`${draft}-ready`), ready);
          assert.equal(git('--git-dir', remote, 'rev-parse', `refs/heads/${branch}`), b);
          assert.deepEqual(readFileSync(receipt), original);
          assert.deepEqual(reports.map(([, path]) => readFileSync(path)), before.reports);
          writeFileSync(join(evidence, `first-land-${firstLand}.json`), JSON.stringify({ task, input: a, observedPR,
            publication: capturedReady ? expected : finished.publication, repairsUsed: finished.repairsUsed, followupDispatches: starts - count,
            cleanupRefusals, retired: !existsSync(checkout) }, null, 2) + '\n');
          console.log(`PASS: recovered first Land with ${firstLand} and finished only missing effects on the same PR`);
          return;
        }
        assert.equal(lost.landHead ?? lost.retiredHead, before.head);
        await assert.rejects(() => recover(restarted), /could not be read/);
        unlinkSync(`${draft}-offline`);
        const rejectWhile = async (name, error) => {
          writeFileSync(name, 'controlled contradiction');
          try { await assert.rejects(() => recover(restarted), error); }
          finally { unlinkSync(name); }
        };
        await rejectWhile(`${draft}-regressed`, /still a draft/);
        await rejectWhile(`${draft}-competing`, /competing open PR/);
        await rejectWhile(join(bin, 'wrong-base'), /base.*changed/);
        const tracking = `refs/remotes/origin/${branch}`, remoteRef = `refs/heads/${branch}`;
        git('update-ref', tracking, a);
        await assert.rejects(() => recover(restarted), /origin-tracking ref/);
        git('update-ref', tracking, before.head);
        git('--git-dir', remote, 'update-ref', remoteRef, a, before.head);
        writeFileSync(join(bin, 'published-head'), before.head);
        await assert.rejects(() => recover(restarted), /PR head disagrees with the exact origin branch/);
        git('--git-dir', remote, 'update-ref', remoteRef, before.head, a);
        unlinkSync(join(bin, 'published-head'));
        writeFileSync(receipt, JSON.stringify({ ...lost, executionSettled: false }));
        await assert.rejects(() => recover(restarted), /cannot locate Pi session/);
        writeFileSync(receipt, original);
        for (const session of [reopened, restarted]) {
          const recovered = await recover(session);
          assert.deepEqual([recovered.parent, recovered.originalCwd, recovered.previous, recovered.checkout, recovered.publication, recovered.repairsUsed],
            [parent, checkout, lost, undefined, publication, 2]);
          await session.prompt(`/skill:build ${task}`);
          for (const fact of [pr, before.head, '2 used, 5 approved', 'No checkout was selected']) {
            assert.ok(notices.at(-1)?.includes(fact), notices.at(-1));
          }
        }
        const [header, ...history] = readFileSync(file, 'utf8').split('\n');
        const canonicalFile = join(fixture, `${task}-canonical-history.jsonl`);
        writeFileSync(canonicalFile, [JSON.stringify({ ...JSON.parse(header), cwd: root }), ...history].join('\n'));
        try {
          const canonical = await resolveBuild({ cwd: root, task, current: parent,
            find: (cwd, id) => cwd === root && id === parent ? canonicalFile : undefined });
          assert.deepEqual([canonical.originalCwd, canonical.publication, canonical.previous, canonical.repairsUsed],
            [root, publication, lost, 2]);
        } finally { unlinkSync(canonicalFile); }
        const { recoverDraftDelivery } = await load(join(harness, 'src/build/publication.mjs'));
        const unrelated = git('rev-parse', baseBranch);
        git('update-ref', tracking, unrelated);
        writeFileSync(join(bin, 'published-head'), unrelated);
        assert.throws(() => recoverDraftDelivery(lost, { ...lost.landAdmission, head: unrelated }, true), /not a local commit descending/);
        unlinkSync(join(bin, 'published-head'));
        git('update-ref', tracking, before.head);
        assert.equal(starts, count);
        assert.equal(existsSync(checkout), false);
        assert.equal(git('branch', '--list', branch), '');
        assert.equal(git('rev-parse', `refs/remotes/origin/${branch}`), before.head);
        assert.deepEqual(readFileSync(receipt), original);
        assert.deepEqual(identity(`${draft}-ready`), ready);
        assert.deepEqual(reports.map(([, path]) => readFileSync(path)), before.reports);
        writeFileSync(join(evidence, 'first-land-recovery.json'), JSON.stringify({ task, parent, input: a, publication,
          finalCapture: lost.reason, repairsUsed: lost.repairsUsed, addedDispatches: starts - count,
          rootContexts: [reopened.sessionManager.getHeader().cwd, restarted.sessionManager.getHeader().cwd] }, null, 2) + '\n');
      } finally { await stop(reopened); await stop(restarted); }
      console.log('PASS: recovered first Land after same-draft closeout, hosted proof, readiness, retirement and lost final read');
      return;
    }
    if (draftJourney) {
      const pending = JSON.parse(text(result));
      assert.deepEqual(pending.publication, { pr, baseBranch, branch, head: before.head, draft: true });
      assert.match(pending.next, /delivery remains unfinished/i);
      assert.throws(() => execFileSync(join(bin, 'gh'), ['run', 'watch', before.head], { stdio: 'pipe' }));
      await owner.reload();
      const resumed = await recover();
      assert.deepEqual([resumed.revisionReady, resumed.delivery, resumed.repairsUsed], [false, pending.publication, stage.repairsUsed]);
      const finish = async (name, command, expectError = false) => {
        finalAttempt = join(run, name); mkdirSync(finalAttempt);
        writeFileSync(join(finalAttempt, 'request.md'), 'Inspect the exact draft head; finish only missing delivery and cleanup effects; no revision.');
        faux.setResponses([context => {
          assert.ok(context.messages.some(message => message.role === 'user' &&
            JSON.stringify(message).includes(name === 'cleanup-ready' ? 'Cleanup only:' : 'Unfinished delivery:')));
          return shell(command);
        }, () => ai.fauxAssistantMessage('Fixture delivery result. No real hosting.')]);
        const result = await call(owner, 'fight_build_stage', { ...stage, head: before.head, attempt: finalAttempt });
        assert.equal(result.isError, expectError, text(result));
        return result;
      };
      writeFileSync(`${draft}-failed`, 'fixture required run failed');
      const failed = JSON.parse(text(await finish('failed-hosted', `! ${fixtureGh} run watch ${before.head}`)));
      assert.deepEqual(failed.publication, pending.publication);
      assert.equal(existsSync(`${draft}-ready`), false);
      unlinkSync(`${draft}-failed`);
      const b = before.head;
      const runOnDraft = async (role, label, skillName, patch, ...replies) => {
        const attempt = join(run, label); mkdirSync(attempt);
        writeFileSync(join(attempt, 'request.md'), `Controlled ${label}; same draft, disposable remote only.`);
        faux.setResponses([() => {
          const child = globalThis[Symbol.for('pi-subagents:manager')].getRecord(currentId).session;
          const skill = child.resourceLoader.getSkills().skills.find(item => item.name === skillName);
          assert.ok(skill);
          return ai.fauxAssistantMessage([ai.fauxToolCall('read', { path: skill.filePath })], { stopReason: 'toolUse' });
        }, ...replies, () => ai.fauxAssistantMessage('Controlled handoff, no independent verdict.')]);
        const result = await call(owner, 'fight_build_stage', { ...stage, role, model: role, attempt, head: before.head, ...patch });
        assert.equal(result.isError, false, text(result));
        const outcome = JSON.parse(text(result));
        assert.equal(outcome.state, 'completed');
        assert.equal(outcome.acceptance, false);
        return outcome;
      };
      const repair = await runOnDraft('engineer', 'repair-b', 'work', { repair: true, repairsUsed: stage.repairsUsed + 1 },
        () => shell(`printf 'controlled defect repair\\n' > repaired.txt && git add repaired.txt && git -c user.name=Fixture -c user.email=fixture@example.invalid commit -m 'Repair B'`));
      const c = repair.settledCandidate.head;
      assert.notEqual(c, b);
      stage.repairsUsed = repair.repairsUsed;
      before.head = c;
      assert.equal((await recover()).publication.head, b);
      const report = (index, content) => ai.fauxAssistantMessage([ai.fauxToolCall('write', { path: reports[index][1], content })], { stopReason: 'toolUse' });
      const reviewC = await runOnDraft('reviewer', 'review-c', 'review', {}, () => report(0,
        reportText('reviewer', c).replace('verdict: revise', 'verdict: accept')));
      assert.equal(reviewC.reportObservation.candidate, c);
      unlinkSync(join(bin, 'published-head')); // The forge now observes the actual disposable ref again.
      await runOnDraft('engineer', 'supply-c', 'work', {}, () => shell(
        `test "$(${fixtureGh} pr list --state open --head ${branch} --limit 2 --repo github.com/fight-fixtures/publication | node -p 'const [pr] = JSON.parse(require("node:fs").readFileSync(0)); pr?.isDraft && pr.headRefOid')" = ${b} && git push origin ${c}:refs/heads/${branch}`));
      await owner.reload();
      const advanced = await recover();
      assert.deepEqual([advanced.delivery.head, advanced.publication.pr, advanced.publication.head, advanced.repairsUsed], [b, pr, c, 3]);
      assert.throws(() => execFileSync(join(bin, 'gh'), ['run', 'watch', b], { stdio: 'pipe' }));
      assert.equal(existsSync(`${draft}-ready`), false);
      writeFileSync(tested, c);
      const qaC = await runOnDraft('qa', 'hosted-qa-c', 'qa', {}, () => shell(`${fixtureGh} run watch ${c}`),
        model => {
          const watched = model.messages.findLast(message => message.role === 'toolResult');
          assert.equal(watched.isError, false);
          assert.match(JSON.stringify(watched.content), new RegExp(c));
          return report(1, `# Controlled QA, not independent\n- Candidate: ${c}\n- Tested checkout: ${c}\n- QA disposition: PASS\n`);
        });
      assert.deepEqual([qaC.deliveryPublication.head, qaC.reportObservation.candidate, qaC.repairsUsed], [c, c, 3]);
      writeFileSync(join(evidenceDir, 'land.md'), `Candidate: ${c}\n${reports.map(([role, path]) => `[${role}](${path})`).join('\n')}\n`);
      before.handoff = readFileSync(join(evidenceDir, 'land.md'));
      before.reports = reports.map(([, path]) => readFileSync(path));
      const markReady = name => `${fixtureGh} run watch ${c} && ${fixtureGh} pr ready '${pr}' && ${recordReadiness(join(run, name), c)}`;
      const retire = `git -C '${root}' worktree remove '${checkout}' && git -C '${root}' branch -D '${branch}'`;
      const outage = `touch '${draft}-offline'`;
      if (!loseRetiredCapture) {
        const interrupted = JSON.parse(text(await finish('ready-ack-lost', `${markReady('ready-ack-lost')} && ${outage}`, true)));
        assert.match(interrupted.publicationError, /could not be read/);
        assert.equal(interrupted.executionSettled, true);
        const evidence = readinessEvidence(finalAttempt, c);
        assert.deepEqual(interrupted.landReadiness, evidence);
        before.handoff = Buffer.concat([before.handoff, Buffer.from(`Readiness: ${JSON.stringify(evidence)}\n`)]);
        await owner.reload();
        await assert.rejects(recover, /could not be read/);
        unlinkSync(`${draft}-offline`);
        const resumedReady = await recover();
        assert.deepEqual([resumedReady.revisionReady, resumedReady.publication.draft], [false, undefined]);
        result = await finish('cleanup-ready', `test "$(git rev-parse HEAD)" = ${c} && ${fixtureGh} run watch ${c} && ` +
          `test "$(< '${draft}-ready')" = ${c} && ${retire}`);
      } else {
        const lost = JSON.parse(text(await finish('ready-retired-ack-lost', `${markReady('ready-retired-ack-lost')} && ${hideHandoff} && ${retire} && ${outage}`, true)));
        assert.deepEqual([lost.state, lost.upstreamStatus, lost.executionSettled, lost.publication, existsSync(checkout)],
          ['error', 'completed', true, undefined, false]);
        assert.match(lost.publicationError, /could not be read/);
        const file = owner.sessionManager.getSessionFile(), receipt = join(finalAttempt, 'sdk-outcome.json');
        const original = readFileSync(receipt), ready = identity(`${draft}-ready`), count = starts;
        assert.equal(owner.sessionManager.getHeader().cwd, checkout);
        await stop(owner); ownerStopped = true;
        const notices = [], options = { mode: 'tui', notify: message => notices.push(message) };
        const { session: reopened } = await create(sdk.SessionManager.open(file, settingsData.sessionDir), options);
        const { session: restarted } = await create(undefined, options);
        const publication = { pr, baseBranch, branch, head: c, removed: true };
        try {
          await assert.rejects(() => recover(restarted), /could not be read/);
          unlinkSync(`${draft}-offline`);
          assert.equal(lost.landReadiness, undefined);
          for (const session of [reopened, restarted]) {
            const held = await recover(session);
            assert.match(held.readinessHold, /Read-only:.*land\.md/);
            assert.equal(held.checkout, undefined);
            await session.prompt(`/skill:build ${task}`);
            assert.match(notices.at(-1), /Read-only:.*land\.md/);
            assert.match(notices.at(-1), /No checkout|no checkout was selected/);
            assert.doesNotMatch(notices.at(-1), /: verified https:/);
          }
          renameSync(delayedHandoff, handoff);
          for (const session of [reopened, restarted]) {
            const recovered = await recover(session);
            assert.deepEqual([recovered.parent, recovered.originalCwd, recovered.previous, recovered.checkout, recovered.publication, recovered.repairsUsed],
              [parent, checkout, lost, undefined, publication, 3]);
            await session.prompt(`/skill:build ${task}`);
            for (const fact of [pr, c, '3 used, 5 approved', 'No checkout was selected']) assert.ok(notices.at(-1)?.includes(fact), notices.at(-1));
          }
          assert.equal(starts, count);
          assert.equal(existsSync(checkout), false);
          assert.equal(git('branch', '--list', branch), '');
          assert.equal(git('rev-parse', `refs/remotes/origin/${branch}`), c);
          assert.deepEqual(readFileSync(receipt), original);
          assert.deepEqual(identity(`${draft}-ready`), ready);
          assert.deepEqual(reports.map(([, path]) => readFileSync(path)), before.reports);
          writeFileSync(join(evidence, 'retired-draft-recovery.json'), JSON.stringify({ task, parent, draftHead: b, publication,
            finalCapture: lost.reason, settlement: lost.upstreamStatus, repairsUsed: lost.repairsUsed, addedDispatches: starts - count,
            rootContexts: [reopened.sessionManager.getHeader().cwd, restarted.sessionManager.getHeader().cwd] }, null, 2) + '\n');
        } finally { await stop(reopened); await stop(restarted); }
        console.log('PASS: same-PR readiness and retirement followed by a lost final forge read; recovered the original checkout-root history from both Pi sessions');
        return;
      }
    }
    const outcome = JSON.parse(text(result)), head = retained ? git('rev-parse', branch) :
      readFileSync(draftJourney ? `${draft}-ready` : join(bin, 'published-head'), 'utf8');
    assert.notEqual(head, a); assert.equal(existsSync(checkout), retained || retainNoOp);
    if (draftJourney) {
      assert.equal(readFileSync(`${draft}-ready`, 'utf8'), head);
      assert.equal(readFileSync(draft, 'utf8'), a);
      console.log('PASS: Review-only stopped; verified Review retry kept 1/5; the fifth finding charged one repair; fresh Review, exact push/draft recovery, failed B, repaired C on the same draft, restarted hosted QA, lost ready acknowledgement and cleanup');
    }
    assert.deepEqual([outcome.state, outcome.executionSettled, outcome.acceptance], ['completed', true, false]);
    assert.deepEqual(outcome.publication, { pr, baseBranch, branch, head });
    const receipt = join(finalAttempt, 'sdk-outcome.json'), original = readFileSync(receipt, 'utf8');
    assert.deepEqual(JSON.parse(original), outcome);
    if (!candidateScope) {
      const ref = `refs/heads/${branch}`;
      git(`--git-dir=${remote}`, 'update-ref', ref, a, head);
      await assert.rejects(recover(), /open PR head disagrees with the exact origin branch/);
      assert.equal(readFileSync(receipt, 'utf8'), original);
      git(`--git-dir=${remote}`, 'update-ref', ref, head, a);
    }
    const { publicationBase: _publicationBase, ...subject } = stage;
    if (!retained && !retainNoOp) {
      assert.equal(head, before.head);
      assert.equal(ownsBuild(taskDir, parent, run), true);
      assert.deepEqual(readFileSync(ownerFile), before.owner);
      assert.deepEqual(identity(ownerFile), before.ownerIdentity);
      assert.equal(git('branch', '--list', branch), '');
      assert.equal(git('rev-parse', `refs/remotes/origin/${branch}`), head);
      if (coordinator) {
        assert.equal(git('show', `${head}:planning/tasks/${task.slice(-5)}-TASK.md`), planning.trim());
        const recovered = await recover();
        assert.deepEqual([recovered.publication.head, recovered.repairsUsed], [head, 0]);
        console.log('PASS: one coordinator paused TASK-00317, edited and delivered TASK-00720 to a bare remote, retired B source, and verified publication');
        return;
      }
      const next = join(run, 'retired-revision'); mkdirSync(next);
      await refused(owner, { ...subject, role: 'engineer', model: 'engineer', head, attempt: next },
        /ENOENT|Only a fresh Engineer/, 'retired Land refuses revision dispatch');
      await stop(owner); ownerStopped = true;
      assert.equal(ownsBuild(taskDir, parent, run), false);
      assert.equal(existsSync(ownerFile), false);
      const { session: restarted } = await create();
      try {
        assert.notEqual(restarted.sessionId, parent);
        // Settlement already verified the origin-tracking ref. Restart must not depend on it staying around.
        git('update-ref', '-d', `refs/remotes/origin/${branch}`);
        const recovered = await recover(restarted);
        assert.deepEqual([recovered.parent, recovered.checkout, recovered.publication.removed, recovered.publication.head,
          recovered.repairsUsed, recovered.limit], [parent, undefined, true, head, stage.repairsUsed, 5]);
        assert.equal(readFileSync(receipt, 'utf8'), original);
        const ledgerBytes = readFileSync(recovered.ledger);
        assert.deepEqual(ledgerBytes, before.ledger);
        const [handoff] = links(ledgerBytes.toString());
        if (!candidateScope) assert.equal(dirname(handoff), recovered.evidenceDir);
        const handoffBytes = readFileSync(handoff);
        assert.deepEqual(handoffBytes, before.handoff);
        assert.match(handoffBytes.toString(), new RegExp(`^Candidate: ${recovered.publication.head}\\n`));
        assert.deepEqual(links(handoffBytes.toString()), reports.map(([, path]) => path));
        assert.deepEqual(links(handoffBytes.toString()).map(path => readFileSync(path)), before.reports);
        assert.deepEqual(identity(dispatchLock), before.dispatch);
        assert.equal(existsSync(ownerFile), false);
        if (!candidateScope) {
          const saved = join(fixture, 'held-task-evidence'), inert = join(fixture, 'empty-task-evidence');
          renameSync(evidenceDir, saved);
          const absent = await recover(restarted);
          assert.equal(absent.evidenceDir, undefined);
          assert.match(absent.evidenceIssue, /absent/);
          assert.deepEqual(absent.publication, recovered.publication);
          mkdirSync(inert);
          symlinkSync(inert, evidenceDir, 'dir');
          const held = await recover(restarted);
          assert.equal(held.evidenceDir, undefined);
          assert.match(held.evidenceIssue, /on hold/);
          assert.deepEqual(held.publication, recovered.publication);
          unlinkSync(evidenceDir);
          renameSync(saved, evidenceDir);
          console.log('PASS: retired Land still verifies publication when TASK evidence is absent or held');
        }
        const other = join(fixture, 'equal-task-project');
        execFileSync('git', ['init', '-q', other]);
        const unrelated = await resolveBuild({ cwd: other, task, find: () => { throw new Error('foreign report lookup'); } });
        assert.deepEqual(unrelated, { taskDir: join(other, '.runs/build', task) });
        writeFileSync(join(bin, 'published-head'), a);
        await assert.rejects(() => recover(restarted), /exact open PR head changed/);
      } finally { await stop(restarted); }
    }
    if (!retained) {
      if (retainNoOp) { await stop(owner); ownerStopped = true; }
      if (simplifyJourney) {
        writeFileSync(join(bin, 'published-head'), head);
        const manager = sdk.SessionManager.open(owner.sessionManager.getSessionFile(), settingsData.sessionDir);
        const phase = process.env.FIGHT_WORKFLOW_PHASE;
        delete process.env.FIGHT_WORKFLOW_PHASE;
        const { session: cleanup } = await create(manager, { mode: 'tui' });
        try {
          const discovered = new Set(cleanup.resourceLoader.getSkills().skills.map(skill => skill.name));
          assert.ok(discovered.has('audit-simplify') && discovered.has('simplify'));
          const refs = git(`--git-dir=${remote}`, 'show-ref'), beforeStarts = starts;
          faux.setResponses([ctx => {
            assert.match(ctx.messages.at(-1).content[0].text, /Start fresh Engineer.*repair: false/);
            assert.doesNotMatch(ctx.messages.at(-1).content[0].text, /Publication is excluded/);
            return ai.fauxAssistantMessage('Controlled routing observation; no publication.');
          }]);
          await cleanup.prompt(`/skill:simplify ${task}`);
          const restored = sessionWorkflow(manager).checkout;
          assert.equal(restored === checkout, retainNoOp);
          assert.equal(git('-C', restored, 'rev-parse', 'HEAD'), head);
          const cleanupAttempt = join(run, 'cleanup-engineer'); mkdirSync(cleanupAttempt);
          writeFileSync(join(cleanupAttempt, 'request.md'), 'Controlled no-op: do not change anything or publish.');
          const request = { ...subject, checkout: restored, record: join(restored, 'planning', 'tasks', `${task.slice(-5)}-TASK.md`),
            role: 'engineer', model: 'engineer', head, attempt: cleanupAttempt };
          faux.setResponses([() => ai.fauxAssistantMessage('Controlled clean no-op.')]);
          const result = await call(cleanup, 'fight_build_stage', request);
          assert.equal(result.isError, false, text(result));
          const outcome = JSON.parse(text(result));
          assert.deepEqual([outcome.settledCandidate.head, outcome.settledCandidate.edits, outcome.repairsUsed, starts - beforeStarts], [head, null, 0, 1]);
          const reviewAttempt = join(run, 'cleanup-review'); mkdirSync(reviewAttempt);
          await refused(cleanup, { ...request, role: 'reviewer', model: 'reviewer', attempt: reviewAttempt }, /fresh Engineer|No verified cleanup/, 'clean no-op cannot start Review');
          assert.equal(git(`--git-dir=${remote}`, 'show-ref'), refs);
          assert.deepEqual(reports.map(([, path]) => readFileSync(path)), before.reports);
          assert.equal(readFileSync(receipt, 'utf8'), original);
          console.log(`PASS: packaged Simplify used the ${retainNoOp ? 'retained' : 'restored'} checkout from one request and stopped at unchanged Engineer`);
          const reopenedManager = sdk.SessionManager.open(manager.getSessionFile(), settingsData.sessionDir);
          const cleanupNotices = [];
          await stop(cleanup); cleanupResume = (await create(reopenedManager, { mode: 'tui', notify: message => cleanupNotices.push(message) })).session;
          const open = await recover(cleanupResume, true);
          assert.deepEqual([open.cleanNoOp, open.publication.pr, open.publication.head], [true, pr, head]);
          assert.equal(open.retirementPending, !retainNoOp);
          const dirty = join(restored, 'unrelated-untracked.txt');
          const unrelated = 'Do not change unrelated work.';
          writeFileSync(dirty, unrelated);
          if (!retainNoOp) {
            for (const simplify of [false, true]) {
              await assert.rejects(recover(cleanupResume, simplify), /restored checkout is not clean/);
            }
          }
          writeFileSync(mergeFile, '');
          await assert.rejects(recover(cleanupResume, true), /closed without a verified merge|no longer the open PR/);
          git(`--git-dir=${remote}`, 'update-ref', 'refs/heads/develop', head, a);
          writeFileSync(mergeFile, head);
          const ledgerBeforeMerge = readFileSync(ledger), localRefs = git('show-ref');
          const mergedRefs = git(`--git-dir=${remote}`, 'show-ref'), startsAfterNoOp = starts;
          const noOpReceipt = join(cleanupAttempt, 'sdk-outcome.json'), noOpBytes = readFileSync(noOpReceipt);
          const wrongBase = join(bin, 'wrong-base'); writeFileSync(wrongBase, 'scripted retarget');
          await assert.rejects(recover(cleanupResume, true), /merged PR.*base/i);
          unlinkSync(wrongBase);
          const dirtyMerge = await recover(cleanupResume, true);
          assert.deepEqual(dirtyMerge.merged, { pr, branch, head, merge: head, baseBranch });
          assert.equal(readFileSync(dirty, 'utf8'), unrelated);
          if (!retainNoOp) assert.match(dirtyMerge.retirementHold, /uncommitted changes/);
          unlinkSync(dirty);
          const merged = await recover(cleanupResume, true);
          assert.deepEqual([merged.merged, merged.cleanNoOp, merged.repairsUsed, merged.limit],
            [{ pr, branch, head, merge: head, baseBranch }, true, 0, 5]);
          if (!retainNoOp) {
            assert.equal(merged.retirementPending, true);
            assert.equal((await recover(cleanupResume)).retirementPending, true);
            let retirementPrompt;
            faux.setResponses([ctx => {
              retirementPrompt = ctx.messages.at(-1).content[0].text;
              return ai.fauxAssistantMessage('Controlled retirement observation; no writes.');
            }]);
            await cleanupResume.prompt(`/skill:build ${task}`);
            assert.ok(retirementPrompt?.includes(restored));
            assert.match(retirementPrompt, /finish only eligible guarded retirement/);
            assert.doesNotMatch(retirementPrompt, /use a linked follow-up/);
          }
          let linkedOffers = 0;
          const expectLinkedOffer = (pending, hold) => ctx => {
            const input = ctx.messages.at(-1).content[0].text;
            assert.ok(input.includes(`Verified original merge: ${JSON.stringify(merged.merged)}`));
            assert.match(input, /use a linked follow-up, not a reopening.*Publication is excluded/);
            assert.equal(input.includes('finish only eligible guarded retirement'), pending);
            if (pending || hold) assert.ok(input.includes(restored));
            if (hold) assert.match(input, hold);
            linkedOffers += 1;
            return ai.fauxAssistantMessage('Controlled linked handoff; no writes.');
          };
          faux.setResponses([expectLinkedOffer(!retainNoOp)]);
          await cleanupResume.prompt(`Simplify this merged PR (${task}); no push.`);
          assert.equal(linkedOffers, 1);
          if (!retainNoOp) {
            const checkHold = async hold => {
              faux.setResponses([ctx => {
                const input = ctx.messages.at(-1).content[0].text;
                assert.match(input, hold);
                assert.ok(input.includes(restored));
                assert.doesNotMatch(input, /finish only eligible guarded retirement|use a linked follow-up/);
                return ai.fauxAssistantMessage('Controlled retirement hold; no writes.');
              }]);
              await cleanupResume.prompt(`/skill:build ${task}`);
              faux.setResponses([expectLinkedOffer(false, hold)]);
              await cleanupResume.prompt(`/skill:simplify ${task} --no-push`);
            };
            writeFileSync(dirty, unrelated);
            await checkHold(/Retirement held.*uncommitted changes/);
            assert.equal(readFileSync(dirty, 'utf8'), unrelated);
            unlinkSync(dirty);
            git('worktree', 'lock', '--reason', 'fixture retirement protection', restored);
            await checkHold(/Retirement held.*locked/);
            assert.match(git('worktree', 'list', '--porcelain'), /locked fixture retirement protection/);
            git('worktree', 'unlock', restored);
            assert.equal(linkedOffers, 3);
          }
          assert.equal(starts, startsAfterNoOp);
          assert.equal(existsSync(restored), true);
          if (retainNoOp) {
            assert.ok(git('worktree', 'list', '--porcelain').includes('locked fixture source retention'));
            assert.equal(git('-C', checkout, 'status', '--porcelain'), '');
          }
          assert.equal(git('show-ref'), localRefs);
          assert.equal(git(`--git-dir=${remote}`, 'show-ref'), mergedRefs);
          assert.deepEqual(readFileSync(ledger), ledgerBeforeMerge);
          assert.deepEqual(readFileSync(noOpReceipt), noOpBytes);
          assert.deepEqual(reports.map(([, path]) => readFileSync(path)), before.reports);
          assert.equal(readFileSync(receipt, 'utf8'), original);
          console.log(`PASS: after ${retainNoOp ? 'retained' : 'restored'} no-op, closed and mismatched PRs held; exact merge offered one linked follow-up without replay or writes`);
          if (retainNoOp) return;
          // Observe a completed retirement in the disposable Git fixture. Real removal stays guarded by Build.
          git('worktree', 'remove', restored);
          git('update-ref', '-d', `refs/heads/${branch}`, head);
          if (!readdirSync(dirname(restored)).length) rmdirSync(dirname(restored));
          const settled = await recover(cleanupResume);
          assert.equal(settled.cleanNoOp, true);
          assert.equal(settled.retirementPending, false);
          await cleanupResume.prompt(`/skill:build ${task}`);
          assert.match(cleanupNotices.at(-1), /no stage or publication to replay/i);
          faux.setResponses([expectLinkedOffer(false)]);
          await cleanupResume.prompt(`Simplify this merged PR (${task}); no push.`);
          assert.equal(linkedOffers, 4);
          assert.equal(starts, startsAfterNoOp);
          assert.equal(existsSync(restored), false);
          console.log('PASS: after fixture retirement, both routes verified the no-op without offering retirement again');
          // Restore the disposable provider for the separate same-PR revision below.
          git(`--git-dir=${remote}`, 'update-ref', 'refs/heads/develop', a, head);
          unlinkSync(mergeFile);
          const requestFor = (role, candidate, name = role) => {
            const attempt = join(run, `simplify-${name}`); mkdirSync(attempt);
            writeFileSync(join(attempt, 'request.md'), `Controlled ${role} for cleanup of ${pr}.`);
            return { ...request, role, model: role, head: candidate, attempt };
          };
          const runStage = async request => {
            const result = await call(cleanupResume, 'fight_build_stage', request);
            assert.equal(result.isError, false, text(result));
            const row = JSON.parse(text(result));
            assert.equal(row.state, 'completed', text(result));
            return row;
          };
          const assess = async (request, base, path, content) => {
            const seen = new Set();
            const respond = (ctx, _options, _state, model) => {
              faux.appendResponses([respond]);
              if (model.id === 'coordinator') return ai.fauxAssistantMessage('Controlled notification.');
              assert.equal(model.id, request.role);
              const input = ctx.messages.findLast(message => message.role === 'user')?.content.map(block => block.text).join('\n');
              const pass = /Bound (standards|spec) assessment/.exec(input)?.[1];
              assert.equal(!!pass, request.role === 'reviewer');
              if (seen.has(pass)) return ai.fauxAssistantMessage('Controlled assessment finished; not independent acceptance.');
              seen.add(pass);
              const write = pass ? { path: join(request.attempt, pass, 'assessment.md'),
                content: `pass: ${pass}\nhead_commit: ${request.head}\nverdict: accept\n\nControlled ${pass} transport only.\n` } : { path, content };
              return ai.fauxAssistantMessage([ai.fauxToolCall('write', write)], { stopReason: 'toolUse' });
            };
            faux.setResponses([respond]);
            const row = await runStage({ ...request, ...(request.role === 'reviewer' && { reviewBase: base }) });
            if (request.role === 'reviewer') {
              const { passes, publisher, verdict } = row.reviewPair;
              assert.equal(verdict, 'accept');
              assert.equal(passes[publisher].session, row.session);
              assert.notEqual(passes.standards.session, passes.spec.session);
            }
            return row;
          };
          const bind = (role, candidate) => {
            const row = stageBinding(globalThis[Symbol.for('pi-subagents:manager')].getRecord(currentId).session.sessionManager);
            assert.deepEqual([row.parent, row.role, row.checkout, row.head], [parent, role, restored, candidate]);
          };
          const engineerRequest = requestFor('engineer', head);
          let revisionPrompt = '';
          faux.setResponses([ctx => {
            revisionPrompt = ctx.messages.at(-1).content[0].text;
            return ai.fauxAssistantMessage('Controlled dispatch intent; no effects.');
          }]);
          await cleanupResume.prompt('Simplify the PR we just opened.');
          assert.match(revisionPrompt, /Read the loaded simplify skill.*Simplify the PR we just opened/, cleanupNotices.at(-1));
          assert.match(revisionPrompt, /Start fresh Engineer.*repair: false/);
          faux.setResponses([() => {
            bind('engineer', head);
            return shell(`printf 'const once = value => value;\\nexport const result = once(1);\\n' > cleanup.mjs && git add cleanup.mjs && git -c user.name=Fixture -c user.email=fixture@example.invalid commit -m 'Simplified candidate'`);
          }, () => ai.fauxAssistantMessage('Controlled cleanup committed.')]);
          const engineer = await runStage(engineerRequest);
          const revised = engineer.settledCandidate.head;
          assert.notEqual(revised, head);
          assert.equal(engineer.repairsUsed, 0);
          writeFileSync(ledger, '- Engineer settled with cleanup; verification is in work.md.\n', { flag: 'a' });
          const file = cleanupResume.sessionManager.getSessionFile();
          await stop(cleanupResume);
          cleanupResume = (await create(sdk.SessionManager.open(file, settingsData.sessionDir), { mode: 'tui' })).session;
          const beforeResume = starts;
          faux.setResponses([ctx => {
            const input = ctx.messages.at(-1).content[0].text;
            assert.match(input, /Continue only unfinished effects/);
            assert.ok(input.includes(pr));
            return ai.fauxAssistantMessage('Controlled recovery of unfinished effects.');
          }]);
          await cleanupResume.prompt(`/skill:build ${task}`);
          assert.equal(starts, beforeResume, 'no replay of settled Engineer');
          for (const [i, [role, path]] of reports.entries()) {
            const row = await assess(requestFor(role, revised), head, path, reportText(role, revised));
            assert.deepEqual([row.reportObservation.candidate, row.reportObservation.ownerSession, row.repairsUsed], [revised, row.session, 0]);
            assert.deepEqual(readFileSync(row.priorReport.path), before.reports[i]);
            assert.equal(row.reportObservation.digest, createHash('sha256').update(readFileSync(path)).digest('hex'));
          }
          const delivery = requestFor('land', revised);
          faux.setResponses([() => {
            bind('land', revised);
            return ai.fauxAssistantMessage([ai.fauxToolCall('write', { path: request.record,
              content: planning.replace('status: ready-for-agent', `status: done\npr: ${pr}`) })], { stopReason: 'toolUse' });
          }, () => shell(`git add '${request.record}' && git -c user.name=Fixture -c user.email=fixture@example.invalid commit -m 'Close original TASK' && git -c remote.origin.pushurl='${remote}' push origin HEAD:refs/heads/${branch} && git rev-parse HEAD | tr -d '\\n' > '${join(bin, 'published-head')}' && git -C '${root}' worktree remove '${restored}' && git -C '${root}' branch -D '${branch}'`),
          () => ai.fauxAssistantMessage('Same fixture PR updated.')]);
          const delivered = await runStage(delivery);
          assert.equal(starts, beforeResume + 4);
          const published = git(`--git-dir=${remote}`, 'rev-parse', branch);
          assert.equal(git('rev-parse', `${published}^`), revised);
          assert.deepEqual(delivered.publication, { pr, baseBranch, branch, head: published });
          const afterRefs = git(`--git-dir=${remote}`, 'show-ref');
          assert.equal(afterRefs, refs.replace(head, published));
          assert.equal(existsSync(restored), false);
          if (!readdirSync(dirname(restored)).length) rmdirSync(dirname(restored));
          assert.equal(existsSync(createdPR), false);
          assert.equal(readFileSync(receipt, 'utf8'), original);
          const afterStarts = starts;
          await cleanupResume.prompt(`/skill:build ${task}`);
          assert.equal(starts, afterStarts);
          assert.equal(git(`--git-dir=${remote}`, 'show-ref'), afterRefs);
          console.log('PASS: packaged changed Simplify resumed after Engineer, bound fresh Review/QA/Land, and updated the same ready PR once');

          const baseWork = join(fixture, 'advance-develop');
          const merge = published; // The fixture forge records a fast-forward merge.
          git('update-ref', 'refs/heads/develop', merge, a);
          writeFileSync(mergeFile, merge);
          git('worktree', 'add', baseWork, 'develop');
          writeFileSync(join(baseWork, 'advanced'), 'Base advanced after original merge.\n');
          git('-C', baseWork, 'add', 'advanced');
          git('-C', baseWork, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Advance develop');
          const onto = git('-C', baseWork, 'rev-parse', 'HEAD');
          git('push', remote, 'develop');
          git('worktree', 'remove', baseWork);
          const priorTask = git('show', `${onto}:planning/tasks/00716-TASK.md`);
          const priorReports = reports.map(([, path]) => readFileSync(path));
          const priorReceipt = readFileSync(join(delivery.attempt, 'sdk-outcome.json'));
          const follow = join(fixture, 'linked-cleanup'), linkedRun = join(root, '.runs/build', linked, 'linked-simplify');
          const linkedContext = join(linkedRun, 'context.md'), linkedRecord = join(follow, 'planning/tasks/00717-TASK.md');
          const linkedPlan = planning.replace(task, linked) + `\nFollow-up to [${task}](00716-TASK.md) and [the merged PR](${pr}).\n`;
          const linkedStage = (role, candidate) => ({ ...dispatchForFollowup, head: candidate, role, model: role,
            attempt: join(linkedRun, role), ...(role === 'land' && { publicationBase: 'develop' }) });
          const dispatchForFollowup = { ...request, checkout: follow, task: linked, branch: linkedBranch, context: linkedContext, record: linkedRecord };
          const first = linkedStage('engineer', onto), writes = (path, content) => ai.fauxAssistantMessage(
            [ai.fauxToolCall('write', { path, content })], { stopReason: 'toolUse' });
          const dispatchTool = value => ai.fauxAssistantMessage([ai.fauxToolCall('fight_build_stage', value)], { stopReason: 'toolUse' });
          const boundFollow = (role, candidate) => {
            const row = stageBinding(globalThis[Symbol.for('pi-subagents:manager')].getRecord(currentId).session.sessionManager);
            assert.deepEqual([row.task, row.parent, row.role, row.checkout, row.head], [linked, parent, role, follow, candidate]);
          };
          const checkLocalCandidate = () => git('-C', follow, 'rev-parse', 'HEAD');
          const beforeFollow = starts;
          faux.setResponses([ctx => {
            const input = ctx.messages.at(-1).content[0].text;
            assert.match(input, /<skill name="simplify"/);
            assert.match(input, /Verified original merge/);
            assert.ok(input.includes(pr) && input.includes(merge));
            const attempts = roles.map(role => `'${join(linkedRun, role)}'`).join(' ');
            return shell(`git fetch '${remote}' refs/heads/develop:refs/remotes/origin/develop && git merge-base --is-ancestor '${merge}' refs/remotes/origin/develop && git show refs/remotes/origin/develop:cleanup.mjs && git worktree add -b '${linkedBranch}' '${follow}' refs/remotes/origin/develop && mkdir -p ${attempts}`);
          }, () => writes(linkedRecord, linkedPlan),
          () => writes(linkedContext, `origin: ${origin}\nVerified original PR ${pr}; follow-up base ${onto}.\n`),
          () => writes(join(linkedRun, 'ledger.md'), preparedStart(first)),
          ...roles.map(role => () => writes(join(linkedRun, role, 'request.md'), `Controlled ${role} for linked cleanup of ${pr}.`)),
          () => dispatchTool(first),
          () => { boundFollow('engineer', onto); return shell(`printf 'export const result = 1;\\n' > cleanup.mjs && git add cleanup.mjs '${linkedRecord}' && git -c user.name=Fixture -c user.email=fixture@example.invalid commit -m 'Simplify landed behavior'`); },
          () => ai.fauxAssistantMessage('Controlled follow-up Work.'),
          () => ai.fauxAssistantMessage('Controlled follow-up started; no publication yet.')]);
          await cleanupResume.prompt(`Simplify this merged PR (${task}).`);
          const followHead = checkLocalCandidate();
          for (const role of ['reviewer', 'qa']) {
            const path = join(root, '.runs', role === 'reviewer' ? 'reviews' : 'qa', linked, role === 'reviewer' ? 'review.md' : 'qa.md');
            await assess(linkedStage(role, followHead), onto, path, reportText(role, followHead).replace(task, linked));
          }
          faux.setResponses([() => { boundFollow('land', followHead); return writes(linkedRecord, linkedPlan.replace('status: ready-for-agent', `status: done\npr: ${linkedPR}`)); },
          () => shell(`git add '${linkedRecord}' && git -c user.name=Fixture -c user.email=fixture@example.invalid commit -m 'Close linked TASK' && git -c remote.origin.pushurl='${remote}' push origin HEAD:refs/heads/${linkedBranch} && gh pr create --head ${linkedBranch} --base develop && git -C '${root}' worktree remove '${follow}' && git -C '${root}' branch -D '${linkedBranch}'`),
          () => ai.fauxAssistantMessage('Controlled separate ready PR.')]);
          const followLand = await runStage(linkedStage('land', followHead));
          assert.equal(starts, beforeFollow + 5);
          const followPublished = git(`--git-dir=${remote}`, 'rev-parse', linkedBranch);
          assert.deepEqual(followLand.publication, { pr: linkedPR, head: followPublished, branch: linkedBranch, baseBranch: 'develop' });
          assert.equal(git('rev-parse', `${followHead}^`), onto);
          assert.deepEqual(git('diff', '--name-only', onto, followPublished).split('\n'), ['cleanup.mjs', 'planning/tasks/00717-TASK.md']);
          assert.equal(git('show', `${followPublished}:planning/tasks/00716-TASK.md`), priorTask);
          assert.equal(git(`--git-dir=${remote}`, 'rev-parse', branch), published);
          assert.deepEqual(reports.map(([, path]) => readFileSync(path)), priorReports);
          assert.deepEqual(readFileSync(join(delivery.attempt, 'sdk-outcome.json')), priorReceipt);
          for (const role of roles) {
            const row = JSON.parse(readFileSync(join(linkedRun, role, 'sdk-outcome.json'), 'utf8'));
            assert.equal(row.repairsUsed, 0);
            if (['reviewer', 'qa'].includes(role)) assert.deepEqual([row.reportObservation.candidate, row.reportObservation.ownerSession], [followHead, row.session]);
          }
          assert.equal(existsSync(follow), false);
          const providerRecord = readFileSync(createdPR, 'utf8');
          await cleanupResume.prompt(`/skill:build ${linked}`);
          assert.equal(starts, beforeFollow + 5);
          assert.equal(readFileSync(createdPR, 'utf8'), providerRecord);
          assert.equal(git(`--git-dir=${remote}`, 'rev-parse', linkedBranch), followPublished);
          console.log('PASS: loaded merged Simplify used one linked Build on advanced develop and made one separate ready fixture PR; original TASK, reports and branch unchanged');
        } finally {
          if (phase !== undefined) process.env.FIGHT_WORKFLOW_PHASE = phase;
          if (!cleanupResume) await stop(cleanup);
        }
      }
      console.log(`PASS: SDK Land settled ${a} -> ${head}; second Pi followed the original ledger, handoff and report links without the source or branch; dispatch lock retained, TASK lock released at shutdown, 0/5, changed PR held`);
      return;
    }
    const recovered = await recover();
    assert.deepEqual([recovered.parent, recovered.publication.removed, recovered.publication.head, recovered.repairsUsed], [parent, false, head, 1]);
    writeFileSync(join(bin, 'published-head'), head);
    const revision = (role, head, name = `revision-${role}`) => {
      const attempt = join(run, name); mkdirSync(attempt);
      writeFileSync(join(attempt, 'request.md'), 'Controlled revision on the existing PR. No genuine verdict or publication.');
      const { publicationBase: _publicationBase, ...subject } = stage;
      return { ...subject, role, model: role, head, attempt };
    };
    const engineerRequest = revision('engineer', head);
    const commitRevision = () => shell(`git -c user.name=Fixture -c user.email=fixture@example.invalid commit --allow-empty -m 'Revised candidate'`);
    let revised;
    if (candidateScope) {
      faux.setResponses([commitRevision, () => ai.fauxAssistantMessage('Controlled revision; not acceptance.')]);
      const engineer = await call(owner, 'fight_build_stage', engineerRequest);
      assert.equal(engineer.isError, false, text(engineer));
      revised = JSON.parse(text(engineer)).settledCandidate.head;
    } else {
      const originFile = owner.sessionManager.getSessionFile();
      const remoteRefs = () => execFileSync('git', ['--git-dir', remote, 'for-each-ref'], { encoding: 'utf8' });
      const beforeRefs = remoteRefs(), beforeStarts = starts, notices = [];
      const request = 'Record a controlled revision.\nFix locally, no push.';
      const command = `/skill:build ${task} --revise ${request}`;
      const newManager = sdk.SessionManager.create(root, settingsData.sessionDir), incoming = newManager.getSessionId();
      let switching, switches = 0, seen = 0;
      revisionHost = await sdk.createAgentSessionRuntime(loadSession, { cwd: root, agentDir, sessionManager: newManager });
      const bind = session => session.bindExtensions({ mode: 'tui', onError: error => errors.push(error.message),
        uiContext: { ...session.extensionRunner.getUIContext(), notify: message => notices.push(message) },
        commandContextActions: { switchSession: (file, options) => {
          assert.equal(file, originFile);
          switches++;
          return switching = revisionHost.switchSession(file, options);
        } } });
      revisionHost.setRebindSession(bind);
      await bind(revisionHost.session);
      revisionHost.session.sessionManager.appendMessage({ role: 'user', content: 'Unrelated incoming session.', timestamp: Date.now() });
      revisionHost.session.sessionManager.appendMessage(ai.fauxAssistantMessage('Start the cross-session fixture.'));
      assert.notEqual(incoming, parent);
      await revisionHost.session.prompt(command);
      assert.match(notices.at(-1), /Active Build owner/);
      const statusCommand = `/skill:build ${task}`, statusNotices = [];
      const inspectCheckout = `${statusCommand} --checkout "${checkout}"`;
      const viewerManager = sdk.SessionManager.create(root, settingsData.sessionDir), viewerId = viewerManager.getSessionId();
      viewerManager.appendMessage({ role: 'user', content: 'Status viewer in a separate conversation.', timestamp: Date.now() });
      viewerManager.appendMessage(ai.fauxAssistantMessage('Start the status fixture.'));
      statusHost = await sdk.createAgentSessionRuntime(loadSession, { cwd: root, agentDir, sessionManager: viewerManager });
      let statusSwitch;
      const bindViewer = session => session.bindExtensions({ mode: 'tui', onError: error => errors.push(error.message),
        uiContext: { ...session.extensionRunner.getUIContext(), notify: message => statusNotices.push(message) },
        commandContextActions: { switchSession: (file, options) => statusSwitch = statusHost.switchSession(file, options) } });
      statusHost.setRebindSession(bindViewer);
      await bindViewer(statusHost.session);
      const savedBuild = readFileSync(originFile), savedViewer = readFileSync(viewerManager.getSessionFile());
      const existingLock = identity(ownerFile), existingOwner = readFileSync(ownerFile);
      const hasStatus = notices => notices.some(message => [pr, head, ledger, '1 used, 5 approved, 4 available'].every(fact => message.includes(fact)));
      await statusHost.session.prompt(inspectCheckout);
      const observedWhileOwned = hasStatus(statusNotices);
      assert.deepEqual(readFileSync(ownerFile), existingOwner);
      assert.deepEqual(identity(ownerFile), existingLock);
      await stop(owner); ownerStopped = true;
      statusNotices.length = 0;
      const viewerWorkflow = sessionWorkflow(viewerManager).checkpoint(viewerId);
      const index = execFileSync('git', ['-C', checkout, 'rev-parse', '--path-format=absolute', '--git-path', 'index'], { encoding: 'utf8' }).trim();
      const readIndex = () => [readFileSync(index), statSync(index, { bigint: true }).mtimeNs];
      const savedIndex = readIndex(), savedLedger = readFileSync(ledger);
      const missingStatus = [];
      for (const input of [
        inspectCheckout,
        `${statusCommand} --checkout ${checkout}/`,
        `${statusCommand} --checkout  ${checkout}`,
        `${statusCommand} --checkout "${checkout}/path with spaces/.."`,
        `/skill:build  ${task}\t--checkout\t'${checkout}/.'  `,
      ]) {
        statusNotices.length = 0;
        await statusHost.session.prompt(input);
        if (!hasStatus(statusNotices)) missingStatus.push({ input, notices: [...statusNotices] });
      }
      assert.ok(observedWhileOwned, 'status reports current facts even with a live writer');
      statusNotices.length = 0;
      await statusHost.session.prompt(`${statusCommand} --checkout "${root}"`);
      assert.ok(!hasStatus(statusNotices));
      assert.ok(statusNotices.some(message => message.includes(root) && message.includes(checkout)), 'a conflicting registered checkout identifies both paths');
      const acceptedScope = [];
      for (const input of [
        `${statusCommand} --preview --checkout ${checkout}`,
        `${statusCommand} --checkout "${checkout}" --preview`,
        `${statusCommand} --checkout ${checkout}/ --preview/..`,
        `${statusCommand} --checkout "${checkout}/." --preview "/.."`,
        `${statusCommand} --checkout '${checkout}/.' '/..'`,
        `${statusCommand} --checkout ${checkout}/ extra/..`,
        `${statusCommand} --checkout "${checkout}" --checkout "${checkout}"`,
        `${statusCommand} --checkout=${checkout} --checkout "${checkout}"`,
        `${statusCommand} --checkout "${checkout}'`,
        `${statusCommand} --checkout '${checkout}`,
        `${statusCommand} --checkout ${checkout}/"`,
      ]) {
        statusNotices.length = 0;
        await statusHost.session.prompt(input);
        if (!statusNotices.length || hasStatus(statusNotices)) acceptedScope.push({ input, notices: [...statusNotices] });
      }
      await new Promise(resolve => setImmediate(resolve));
      assert.equal(statusSwitch, undefined, 'status must not reopen the Build session');
      assert.equal(existsSync(ownerFile), false, 'cross-session status must not reserve the Build');
      assert.equal(statusHost.session.sessionId, viewerId, 'status keeps the viewer in its own conversation');
      assert.deepEqual(sessionWorkflow(viewerManager).checkpoint(viewerId), viewerWorkflow);
      assert.deepEqual(readFileSync(viewerManager.getSessionFile()), savedViewer);
      assert.deepEqual(readIndex(), savedIndex);
      assert.deepEqual(readFileSync(ledger), savedLedger);
      assert.equal(readFileSync(receipt, 'utf8'), original);
      assert.equal(git('rev-parse', branch), head);
      assert.equal(remoteRefs(), beforeRefs);

      const originalNotices = [];
      ({ session: originalViewer } = await create(sdk.SessionManager.open(originFile, settingsData.sessionDir),
        { mode: 'tui', notify: message => originalNotices.push(message) }));
      await originalViewer.prompt(inspectCheckout);
      assert.equal(existsSync(ownerFile), false, 'same-session status must not reserve the Build');
      assert.ok(hasStatus(originalNotices));
      assert.deepEqual(readFileSync(originFile), savedBuild);
      assert.equal(starts, beforeStarts);
      assert.deepEqual(acceptedScope, [], 'unsupported checkout scope must not report verified status');
      assert.deepEqual(missingStatus, [], 'equivalent status requests must report the same verified facts');

      writeFileSync(join(bin, 'published-head'), a);
      await revisionHost.session.prompt(command);
      assert.match(notices.at(-1), /exact open PR head changed/);
      assert.equal(switches, 0);
      assert.equal(starts, beforeStarts);
      assert.equal(git('rev-parse', branch), head);
      assert.equal(remoteRefs(), beforeRefs);
      assert.equal(readFileSync(receipt, 'utf8'), original);
      writeFileSync(join(bin, 'published-head'), head);
      writeFileSync(join(engineerRequest.attempt, 'request.md'), request);
      faux.setResponses([context => {
        seen++;
        assert.equal(revisionHost.session.sessionId, parent);
        const prompt = context.messages.findLast(message => message.role === 'user').content[0].text;
        assert.ok(prompt.endsWith(`\n\nOperator's requested revision:\n${request}`));
        assert.ok(prompt.includes(run) && prompt.includes(pr) && prompt.includes(head));
        assert.ok(prompt.includes('1 used, 5 approved, 4 available'));
        assert.ok(revisionHost.session.getActiveToolNames().includes('fight_build_stage'));
        return ai.fauxAssistantMessage([ai.fauxToolCall('fight_build_stage', engineerRequest)], { stopReason: 'toolUse' });
      }, context => {
        const binding = stageBinding(globalThis[Symbol.for('pi-subagents:manager')].getRecord(currentId).session.sessionManager);
        assert.deepEqual([binding.parent, binding.checkout, binding.head], [parent, checkout, head]);
        assert.notEqual(binding.sessionId, parent);
        assert.ok(context.messages.findLast(message => message.role === 'user').content.some(block => block.text?.includes(request)));
        return commitRevision();
      }, () => ai.fauxAssistantMessage('Controlled revision; not acceptance.'),
      () => ai.fauxAssistantMessage('Controlled local revision only.')]);
      await revisionHost.session.prompt(command);
      await new Promise(resolve => setImmediate(resolve));
      assert.ok(switching, `Revision did not reach the original session: ${notices.slice(2).join('; ')}`);
      assert.deepEqual(await switching, { cancelled: false });
      await revisionHost.session.waitForIdle();
      assert.deepEqual([switches, seen, starts], [1, 1, beforeStarts + 1], notices.at(-1));
      const engineer = JSON.parse(readFileSync(join(engineerRequest.attempt, 'sdk-outcome.json'), 'utf8'));
      assert.deepEqual([engineer.parent, engineer.admitted, engineer.executionSettled, engineer.repairsUsed], [parent, true, true, 1]);
      assert.ok(engineer.settledCandidate, JSON.stringify(engineer));
      assert.notEqual(engineer.session, incoming);
      assert.notEqual(engineer.session, parent);
      revised = engineer.settledCandidate.head;
      assert.equal(git('rev-list', '--count', `${head}..${revised}`), '1');
      assert.equal(remoteRefs(), beforeRefs);
      assert.equal(readFileSync(receipt, 'utf8'), original);
      assert.equal(statusHost.session.sessionId, viewerId, 'the status viewer stayed open during revision');
      console.log('PASS: bare and normalized matching-checkout status stayed read-only; different registered path and unsupported scope rejected; one revision started one fresh Engineer in the original Build; live owner and stale PR refused, remote refs unchanged');
    }
    const revisionOwner = revisionHost?.session ?? owner;
    for (const [role, path] of reports) {
      const original = Buffer.from(reportText(role, a)), next = reportText(role, revised);
      if (role === 'reviewer') {
        writeFileSync(path, next);
        await refused(revisionOwner, revision(role, revised, 'revision-reviewer-refused'), /canonical report disagrees/, 'changed prior report bytes block replacement');
        if (!candidateScope) await refused(revisionOwner, revision(role, revised, 'revision-reviewer-held'), /original reviewer report owner/, 'unchanged prior report holds without dispatch');
        writeFileSync(path, original);
      }
      const request = revision(role, revised);
      let workerTurns = 0;
      // Route by the model used for this turn. A coordinator notification cannot consume an assessor response.
      const respond = (_context, _options, _state, model) => {
        faux.appendResponses([respond]);
        if (model.id === 'coordinator') return ai.fauxAssistantMessage('Controlled coordinator notification.');
        assert.equal(model.id, role);
        const binding = stageBinding(globalThis[Symbol.for('pi-subagents:manager')].getRecord(currentId).session.sessionManager);
        assert.deepEqual([binding.parent, binding.role, binding.head], [parent, role, revised]);
        if (++workerTurns === 1) return ai.fauxAssistantMessage([ai.fauxToolCall('write', { path, content: next })], { stopReason: 'toolUse' });
        return ai.fauxAssistantMessage('Controlled fresh report; not acceptance.');
      };
      faux.setResponses([respond]);
      const result = await call(revisionOwner, 'fight_build_stage', request);
      assert.equal(result.isError, false, text(result));
      assert.equal(workerTurns, 2);
      const row = JSON.parse(text(result));
      assert.deepEqual(readFileSync(row.priorReport.path), original);
      assert.deepEqual([row.priorReport.digest, row.reportObservation.changed, row.reportObservation.candidate, row.acceptance],
        [createHash('sha256').update(original).digest('hex'), true, revised, false]);
      assert.equal(readFileSync(path, 'utf8'), next);
    }
    console.log('PASS: revised SDK Review and QA replaced canonical reports while retaining verified original bytes');
  } finally {
    if (cleanupResume) await stop(cleanupResume);
    if (revisionHost) await revisionHost.dispose();
    if (originalViewer) await stop(originalViewer);
    if (statusHost) await statusHost.dispose();
    if (!ownerStopped && !coordinator) await stop(owner);
    process.env.PATH = originalPath;
    git('remote', 'remove', 'origin');
    if (mergedJourney) git('branch', '-D', baseBranch);
  }
};
if (!workRefusal && !candidateScope) {
  await verifyPublishedLand(false, undefined, true, 'unchanged-lost');
  await verifyPublishedLand(false, undefined, true, 'unchanged-captured');
}
// The retained-installation bridge below is for publication compatibility, not the old intake wording.
async function qualifyScopeBuild(task, increase, remainingEngineering = false) {
  const branch = `feature/${task.toLowerCase()}-scope`, path = `planning/tasks/${task.slice(5)}-TASK.md`;
  const checkout = join(fixture, task), record = join(checkout, path), ledgerName = 'ledger.md';
  const before = '- Run the optional preview check.', after = '- Optional preview check excluded by operator; not tested.';
  const decision = 'Skip the optional preview check and continue.';
  const original = `---\nid: ${task}\ntitle: Scope recovery fixture\nstatus: ready-for-agent\nblocked_by:\n---\n\n## Verification\n${before}\n`;
  writeFileSync(join(root, path), original);
  const commit = (target, message, paths) => {
    git('-C', target, 'add', '--', ...paths);
    git('-C', target, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', message);
    return git('-C', target, 'rev-parse', 'HEAD');
  };
  const from = commit(root, 'Original scope', [path]);
  git('update-ref', 'refs/remotes/origin/develop', from);
  git('worktree', 'add', '-b', branch, checkout);
  git('remote', 'add', 'origin', join(fixture, 'unused-scope-remote.git'));
  let { session: owner } = await create(undefined, { mode: 'tui' });
  const parent = owner.sessionId, file = owner.sessionManager.getSessionFile();
  const run = join(root, '.runs/build', task, `${parent}-build`), context = join(run, 'context.md');
  const ledger = join(run, ledgerName);
  const entries = () => owner.sessionManager.getEntries().filter(entry => entry.data?.task === task);
  const reopen = async () => {
    await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose();
    ({ session: owner } = await create(sdk.SessionManager.open(file, settingsData.sessionDir), { mode: 'tui' }));
  };
  let head = from, repairsUsed = 0, repairLimit = 5;
  const request = (name, role, repair = false) => {
    const attempt = join(run, name); mkdirSync(attempt);
    writeFileSync(join(attempt, 'request.md'), 'Controlled assignment only; no production effects.');
    return { checkout, base: root, head, branch, task, role, attempt, context, record,
      provider: 'faux', model: role, thinking: 'high', timeout: 20, repairsUsed, repairLimit, repair };
  };
  const pending = join(checkout, 'pending-writer.txt');
  const refuseBeforeBinding = async (assignment, change = () => writeFileSync(pending, 'Controlled pending edit. HEAD stays unchanged.')) => {
    const registry = globalThis[Symbol.for('pi-subagents:manager')], spawn = registry.spawn;
    registry.spawn = function (...args) {
      // Preflight has passed, but the SDK has not started a child or bound the assignment.
      change();
      return spawn.apply(this, args);
    };
    try {
      const denied = await call(owner, 'fight_build_stage', assignment);
      assert.equal(denied.isError, true, text(denied));
      const row = JSON.parse(text(denied));
      assert.deepEqual([row.role, row.state, row.reason, row.executionSettled, row.admitted, row.session,
        row.head, row.repair, row.repairsUsed, row.repairLimit, row.publication, row.publicationError, row.publicationAdmissionError],
      [assignment.role, 'error', 'stage-task-scope-changed', true, false, null,
        head, assignment.repair, repairsUsed, repairLimit, undefined, undefined, undefined]);
    } finally { registry.spawn = spawn; }
  };
  const report = join(root, '.runs/reviews', task, 'review.md');
  const prior = `Controlled old verdict at ${from}; preserve finding F-01.\n`;
  try {
    faux.setResponses([ai.fauxAssistantMessage('Controlled intake only.')]);
    await owner.prompt(`/skill:build ${task} --checkout ${checkout}`, { source: 'interactive' });
    git('remote', 'remove', 'origin'); // No remote can receive a publication from this fixture.
    writeFileSync(context, 'Original TASK scope. No real hosting effects.');
    writeFileSync(ledger, preparedStart({ checkout, branch, head: from, repairsUsed, repairLimit }));
    faux.setResponses([ai.fauxAssistantMessage('Controlled Engineer handoff.')]);
    assert.equal((await call(owner, 'fight_build_stage', request('01-engineer', 'engineer'))).isError, false);
    mkdirSync(dirname(report), { recursive: true });
    if (increase) {
      faux.setResponses([() => { writeFileSync(report, prior); return ai.fauxAssistantMessage('Controlled historical report.'); }]);
      assert.equal((await call(owner, 'fight_build_stage', request('02-review', 'reviewer'))).isError, false);
      await owner.prompt(`/fight-repair-limit ${task} 7`, { source: 'interactive' });
      repairLimit = 7; repairsUsed = 1;
      faux.setResponses([ai.fauxAssistantMessage('Controlled repair handoff.')]);
      assert.equal((await call(owner, 'fight_build_stage', request('03-repair', 'engineer', true))).isError, false);
    }
    faux.setResponses([ai.fauxAssistantMessage([], { stopReason: 'error', errorMessage: 'Controlled Review error without verdict' })]);
    const failed = await call(owner, 'fight_build_stage', request('04-review-error', 'reviewer'));
    assert.equal(failed.isError, true);
    assert.deepEqual([JSON.parse(text(failed)).executionSettled, JSON.parse(text(failed)).reportObservation.changed], [true, false]);
    const oldHistory = entries(), originalGit = git('rev-parse', branch);
    writeFileSync(record, original.replace(before, after));
    head = commit(checkout, 'Authorized probe exclusion only', [path]);
    const adoptedHead = head;
    appendScopeDecision();
    function appendScopeDecision() {
      const proof = { from, head, decision, edits: [{ before, after }] };
      writeFileSync(ledger, readFileSync(ledger, 'utf8') + `- Scope decision: ${JSON.stringify(proof)}\n`);
    }
    await reopen();
    const resume = async (...guidance) => {
      faux.setResponses([({ messages }) => {
        const last = messages.findLast(message => message.role === 'user');
        const input = typeof last.content === 'string' ? last.content : last.content.map(block => block.text ?? '').join('\n');
        for (const fact of [task, checkout, adoptedHead, run, decision, `${repairsUsed} used, ${repairLimit} approved`, ...guidance]) assert.ok(input.includes(fact), input);
        assert.ok(owner.resourceLoader.getSkills().skills.some(skill => skill.name === 'build' && readFileSync(skill.filePath, 'utf8').includes('Scope decision')));
        return ai.fauxAssistantMessage('Controlled coordinator chose the next outstanding obligation.');
      }]);
      await owner.prompt(`/skill:build ${task}`, { source: 'interactive' });
      assert.equal(owner.messages.at(-1).stopReason, 'stop');
      assert.equal(entries().filter(entry => entry.customType === 'fight-build-task-scope-v1').length, 1);
    };
    await resume();
    assert.deepEqual(entries().slice(0, oldHistory.length), oldHistory);
    await reopen(); // Adopted, but no stage dispatched yet.
    await resume();
    await refused(owner, request('held-land', 'land'), /fresh independent Review/, 'prior verdict cannot accept revised scope');
    if (remainingEngineering) {
      let engineerTurns = 0;
      const engineerReply = () => {
        engineerTurns++;
        writeFileSync(join(checkout, 'implementation.txt'), 'Controlled remaining implementation.');
        commit(checkout, 'Complete remaining implementation', ['implementation.txt']);
        return ai.fauxAssistantMessage('Controlled Engineer completes remaining implementation.');
      };
      faux.setResponses([engineerReply]);
      const assignment = request('scope-engineer-refused', 'engineer');
      await refuseBeforeBinding(assignment);
      assert.equal(engineerTurns, 0);
      const saved = entries(), receipt = join(assignment.attempt, 'sdk-outcome.json'), receiptBytes = readFileSync(receipt, 'utf8');
      await refused(owner, request('scope-still-dirty', 'engineer'), /clean HEAD/, 'dirty checkout still holds a same-count retry');
      unlinkSync(pending);
      await reopen();
      await resume('engineer did not start', 'repair: false, with unchanged usage', 'Continue separately authorized work');
      await refused(owner, request('scope-wrong-flag', 'engineer', true), /original Build candidate/, 'retry cannot add a repair flag');
      await refused(owner, { ...request('scope-wrong-count', 'engineer'), repairsUsed: repairsUsed + 1 },
        /unchanged repair accounting/, 'retry cannot alter usage');
      faux.setResponses([engineerReply]);
      const retried = await call(owner, 'fight_build_stage', request('scope-engineer-retry', 'engineer'));
      assert.equal(retried.isError, false, text(retried));
      const row = JSON.parse(text(retried));
      assert.deepEqual([row.role, row.head, row.repair, row.repairsUsed, row.repairLimit, row.admitted, engineerTurns],
        ['engineer', head, false, repairsUsed, repairLimit, true, 1]);
      assert.deepEqual(entries().slice(0, saved.length), saved);
      assert.equal(readFileSync(receipt, 'utf8'), receiptBytes);
      head = git('rev-parse', branch);
      assert.notEqual(head, adoptedHead);
      assert.equal(row.settledCandidate.head, head);
      await reopen();
      await resume();
      console.log(`PASS: native unbound scope refusal retried remaining implementation at unchanged ${repairsUsed}/${repairLimit}`);
    }
    for (const role of ['reviewer', 'qa', 'land']) {
      if (role === 'land' && increase) {
        let landTurns = 0;
        const landReply = () => {
          landTurns++;
          return ai.fauxAssistantMessage([], { stopReason: 'error', errorMessage: 'Controlled Land error after binding; no external effects' });
        };
        faux.setResponses([landReply]);
        const denied = request('scope-land-refused', 'land');
        await refuseBeforeBinding(denied);
        assert.equal(landTurns, 0);
        const receipt = join(denied.attempt, 'sdk-outcome.json'), receiptBytes = readFileSync(receipt, 'utf8');
        await refused(owner, request('scope-land-still-dirty', 'land'), /clean HEAD/, 'dirty checkout still holds first Land');
        unlinkSync(pending);
        await reopen();
        await resume('land did not start', 'repair: false, with unchanged usage');
        await refused(owner, { ...request('scope-land-wrong-head', 'land'), head: from }, /fresh independent Review/, 'Land retry cannot change candidate');
        const missing = request('scope-land-missing-extension', 'land');
        const registry = globalThis[Symbol.for('pi-subagents:manager')], spawn = registry.spawn;
        registry.spawn = function (pi, ctx, agent, prompt, options) {
          const beforeSessionStart = (child, signal) => {
            const loader = child.resourceLoader, getExtensions = loader.getExtensions;
            loader.getExtensions = function () {
              const loaded = getExtensions.call(this);
              return { ...loaded, extensions: loaded.extensions.filter(extension =>
                !extension.path.endsWith('/src/build-stages-extension.ts')) };
            };
            try { return options.beforeSessionStart(child, signal); }
            finally { loader.getExtensions = getExtensions; }
          };
          return spawn.call(this, pi, ctx, agent, prompt, { ...options, beforeSessionStart });
        };
        try {
          const result = await call(owner, 'fight_build_stage', missing);
          assert.equal(result.isError, true, text(result));
          const row = JSON.parse(text(result));
          assert.deepEqual([row.reason, row.executionSettled, row.admitted, row.session, row.head, row.repair,
            row.repairsUsed, row.repairLimit, landTurns],
          ['stage-fight-extensions-unavailable', true, false, null, head, false, repairsUsed, repairLimit, 0]);
        } finally { registry.spawn = spawn; }
        const missingReceipt = join(missing.attempt, 'sdk-outcome.json'), missingBytes = readFileSync(missingReceipt, 'utf8');
        await reopen();
        await resume('land did not start', 'repair: false, with unchanged usage');
        writeFileSync(pending, 'Controlled pending edit before preflight.');
        await refused(owner, request('scope-land-extension-dirty', 'land'), /clean HEAD/, 'extension recovery does not skip scope preflight');
        unlinkSync(pending);
        renameSync(receipt, `${receipt}.held`);
        try {
          await refused(owner, request('scope-land-unproven-history', 'land'), /Reconcile the land SDK attempt/,
            'a valid latest refusal cannot replace proof of an earlier non-start');
        } finally { renameSync(`${receipt}.held`, receipt); }
        const lateEdit = request('scope-land-edit-after-extension-refusal', 'land');
        await refuseBeforeBinding(lateEdit);
        assert.equal(landTurns, 0);
        await refused(owner, request('scope-land-mixed-still-dirty', 'land'), /clean HEAD/, 'mixed refusals still hold while dirty');
        unlinkSync(pending);
        const lateReceipt = join(lateEdit.attempt, 'sdk-outcome.json'), lateBytes = readFileSync(lateReceipt, 'utf8');
        const collision = request('scope-land-retention-collision', 'land');
        const occupied = join(collision.attempt, 'prior-report.md');
        writeFileSync(occupied, 'Controlled attempt storage collision.');
        const blocked = await call(owner, 'fight_build_stage', collision);
        assert.equal(blocked.isError, true, text(blocked));
        const nonStart = JSON.parse(text(blocked));
        assert.deepEqual([nonStart.reason, nonStart.state, nonStart.executionSettled, nonStart.admitted, nonStart.session, landTurns],
          ['stage-report-retention-unverified', 'not-started', true, false, null, 0]);
        unlinkSync(occupied);
        const driftReceipts = [];
        const branchRef = `refs/heads/${branch}`;
        for (const [kind, drift, restore] of [
          ['branch', () => git('-C', checkout, 'switch', '--detach', head), () => git('-C', checkout, 'switch', branch)],
          ['head', () => git('update-ref', branchRef, from, head), () => git('update-ref', branchRef, head, from)],
        ]) {
          const assignment = request(`scope-land-late-${kind}`, 'land');
          try {
            await refuseBeforeBinding(assignment, drift);
            assert.equal(landTurns, 0);
            await refused(owner, request(`scope-land-still-wrong-${kind}`, 'land'), /stage-candidate-changed/,
              `Land cannot retry while the ${kind} still differs`);
          } finally { restore(); }
          assert.deepEqual([git('-C', checkout, 'branch', '--show-current'), git('-C', checkout, 'rev-parse', 'HEAD'),
            git('-C', checkout, 'status', '--porcelain')], [branch, head, '']);
          const file = join(assignment.attempt, 'sdk-outcome.json');
          driftReceipts.push([file, readFileSync(file, 'utf8')]);
          await reopen();
          await resume('land did not start', `${branch} at ${head}`, 'repair: false, with unchanged usage');
        }
        const saved = entries();
        faux.setResponses([landReply]);
        const retry = request('scope-land-retry', 'land');
        const retried = await call(owner, 'fight_build_stage', retry);
        assert.equal(retried.isError, true, text(retried));
        assert.ok(existsSync(join(retry.attempt, 'sdk-outcome.json')), text(retried));
        const row = JSON.parse(text(retried));
        assert.deepEqual([row.role, row.head, row.repair, row.repairsUsed, row.repairLimit, row.admitted, row.executionSettled, landTurns],
          ['land', head, false, repairsUsed, repairLimit, true, true, 1]);
        assert.deepEqual(entries().slice(0, saved.length), saved);
        assert.equal(readFileSync(receipt, 'utf8'), receiptBytes);
        assert.equal(readFileSync(missingReceipt, 'utf8'), missingBytes);
        assert.equal(readFileSync(lateReceipt, 'utf8'), lateBytes);
        for (const [file, bytes] of driftReceipts) assert.equal(readFileSync(file, 'utf8'), bytes);
        assert.equal(git('remote'), '');
        await reopen();
        await refused(owner, request('scope-land-replay', 'land'), /Land did not complete.*publication or cleanup/, 'bound Land with unverified effects cannot replay');
        console.log(`PASS: native scope (pending edit, branch and HEAD), extension and retention non-starts kept both scope checks; first Land bound once at ${repairsUsed}/${repairLimit}; admitted Land with unverified effects held`);
        continue;
      }
      if (role === 'land' && remainingEngineering) {
        writeFileSync(pending, 'Controlled pending edit on the Engineer descendant.');
        await refused(owner, request('scope-descendant-dirty', 'land'), /clean HEAD/, 'a later Engineer commit does not remove first Land scope preflight');
        unlinkSync(pending);
      }
      const assignment = request(`scope-${role}`, role), beforeStarts = starts;
      faux.setResponses([({ messages }) => {
        const input = messages.flatMap(message => typeof message.content === 'string' ? [message.content] : message.content ?? [])
          .map(block => typeof block === 'string' ? block : block.text ?? '').join('\n');
        assert.ok(input.includes(decision) && input.includes(after) && input.includes(`Candidate: ${head}`));
        if (role === 'reviewer') writeFileSync(report, `Controlled current Review on ${head}; not an independent verdict.\n`);
        return ai.fauxAssistantMessage(`Controlled ${role} reachability. No real acceptance or publication.`);
      }]);
      const result = await call(owner, 'fight_build_stage', assignment);
      assert.equal(result.isError, false, text(result));
      const outcome = JSON.parse(text(result));
      assert.deepEqual([outcome.head, outcome.role, outcome.repairsUsed, outcome.repairLimit, outcome.acceptance, starts - beforeStarts],
        [head, role, repairsUsed, repairLimit, false, 1]);
      if (role === 'reviewer') {
        if (increase) assert.equal(readFileSync(outcome.priorReport.path, 'utf8'), prior);
        await reopen();
        await resume(); // Do not replay Review after its settlement.
        assert.equal(entries().filter(entry => entry.data?.attempt === assignment.attempt).length, 2);
      }
    }
    assert.equal(entries().filter(entry => entry.customType === 'fight-build-repair-allowance-v1').length, increase ? 1 : 0);
    assert.equal(git('rev-parse', `${adoptedHead}^`), originalGit);
    if (remainingEngineering) assert.equal(git('rev-parse', `${head}^`), adoptedHead);
    assert.equal(git('rev-parse', branch), head);
    console.log(`PASS: native TASK scope commit ${from} -> ${head}; original run, Review/QA/Land, history and ${repairsUsed}/${repairLimit} preserved across reloads (controlled only)`);
  } finally { await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose(); }
}

if (workRefusal) {
  await verifyPublishedLand(false, undefined, false, 'preflight-first');
  await verifyPublishedLand(false, undefined, false, 'work-first');
  await verifyPublishedLand(false, undefined, false, 'qa-first');
  process.exit(0);
}
if (!candidateScope) {
  await recoverInterruptedBuild(owner => verifyPublishedLand(false, owner));
  await qualifyScopeBuild('TASK-00318', false);
  await qualifyScopeBuild('TASK-00319', true);
  await qualifyScopeBuild('TASK-00320', false, true);
}
// The cross-TASK fixture retires its checkout; use a different TASK/run for the standalone recovery case.
await verifyPublishedLand();
await verifyPublishedLand(false, undefined, true);
await verifyPublishedLand(false, undefined, true, 'draft');
await verifyPublishedLand(false, undefined, true, 'no-pr');
await verifyPublishedLand(false, undefined, true, 'retained-draft');
await verifyPublishedLand(false, undefined, true, 'advanced-draft');
await verifyPublishedLand(false, undefined, true, 'retained-ready');
await verifyPublishedLand(false, undefined, true, 'retained-ready-captured');
await verifyPublishedLand(true);
if (!candidateScope) {
  await verifyPublishedLand(false, undefined, false, false, 'retired');
  await verifyPublishedLand(false, undefined, false, false, 'retained');
}
await syncProbe();

async function syncProbe() {
  await exerciseSync({
    fixture, root, git, refuse: refused, candidateScope, candidateHarness,
    legacyUnpublished: process.argv[7] === '--legacy-unpublished',
    observeSync: candidateScope ?? (await load(join(harness, 'src/build/sync.mjs'))).syncScope,
    buildHistory: () => sdk.SessionManager.create(root, settingsData.sessionDir),
    async start(task, packagePath = harness) {
      settingsData.packages = [packagePath];
      writeFileSync(join(agentDir, 'settings.json'), JSON.stringify(settingsData));
      const { session } = await create();
      publishWorkflow(session.sessionManager, new WorkflowAccess('sync', { taskId: task, checkout: root }));
      return session;
    },
    async stop(session) { await session.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); session.dispose(); },
    async dispatch(session, request, expectError = false) {
      const before = starts, result = await call(session, 'fight_build_stage', request);
      assert.equal(result.isError, expectError, text(result));
      assert.equal(starts, before + 1);
      return JSON.parse(text(result));
    },
    async refuseBinding(session, request, change) {
      const registry = globalThis[Symbol.for('pi-subagents:manager')], spawn = registry.spawn;
      registry.spawn = function (...args) { change(); return spawn.apply(this, args); };
      try {
        const result = await call(session, 'fight_build_stage', request);
        assert.equal(result.isError, true, text(result));
        const outcome = JSON.parse(text(result));
        assert.deepEqual([outcome.executionSettled, outcome.admitted, outcome.reason], [true, false, 'sync-pr-subject-changed']);
      } finally { registry.spawn = spawn; }
    },
    respond: responses => faux.setResponses(responses),
    shell: command => () => ai.fauxAssistantMessage([ai.fauxToolCall('bash', { command })], { stopReason: 'toolUse' }),
    done: () => () => ai.fauxAssistantMessage('Controlled fixture stage complete.'),
    interrupted: () => () => ai.fauxAssistantMessage([], { stopReason: 'error', errorMessage: 'Controlled acknowledgement loss' }),
  });
}
