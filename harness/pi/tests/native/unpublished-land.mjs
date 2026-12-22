// Private SDK + scripted choices, real planning/Git/installed project command, simulated GitHub.
// Run on a host with the target's PHP, Docker and Worktrunk; no app services are started.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createHash, randomUUID } from 'node:crypto';
import { appendFileSync, existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, realpathSync, rmSync, symlinkSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const [modules, evidence, harness, source] = process.argv.slice(2, 6).map(path => realpathSync(resolve(path)));
const mode = process.argv[6] ?? 'uninterrupted';
assert.ok(['uninterrupted', 'after-push', 'after-draft'].includes(mode));
const started = performance.now();
const scratch = mkdtempSync(join(evidence, 'unpublished-')), base = join(scratch, 'target'), bin = join(scratch, 'bin');
const checkout = join(scratch, '.worktrees/target/source/task-00763'), remote = join(scratch, 'remote.git');
const home = join(scratch, 'home'), agentDir = join(scratch, 'agent');
for (const path of [bin, home, agentDir, dirname(checkout)]) mkdirSync(path, { recursive: true });
const execute = (cwd, command, ...args) => execFileSync(command, args, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trimEnd();
const realGit = execute(source, 'which', 'git');
const git = (cwd, ...args) => execute(cwd, realGit, ...args);
const commit = (cwd, message) => {
  git(cwd, 'add', '-A');
  git(cwd, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', message);
  return git(cwd, 'rev-parse', 'HEAD');
};
const task = 'TASK-00763', branch = 'feature/task-00763-fixture';
const origin = 'https://github.com/fixture/target.git', pr = 'https://github.com/fixture/target/pull/93';
const read = path => readFileSync(path, 'utf8');
const digest = value => createHash('sha256').update(value).digest('hex');
const json = path => JSON.parse(read(path));
const id = n => `TASK-${String(n).padStart(5, '0')}`;
const pathFor = taskId => `planning/tasks/${taskId.slice(5)}-TASK.md`;
const record = join(checkout, pathFor(task));
const decision = 'Keep the upstream task and renumber our unpublished follow-up to the next available ID, then continue';
const state = join(scratch, 'forge.json'), effects = join(scratch, 'effects');
const cleanups = [];
let owner, sourceHold;
try {
  git(source, 'clone', '--local', '--no-hardlinks', '--single-branch', source, base);
  git(base, 'switch', '-C', 'develop');
  git(base, 'remote', 'set-url', 'origin', origin);
  git(base, 'init', '--bare', remote);
  writeFileSync(state, 'null'); writeFileSync(effects, '');
  // Only the read against the simulated GitHub origin is redirected; writes use the bare path explicitly.
  writeFileSync(join(bin, 'git'), `#!${process.execPath}\nconst { spawnSync } = require('node:child_process');\nconst args = process.argv.slice(2);\nif (args.includes('ls-remote')) { const i = args.indexOf('origin'); if (i !== -1) args[i] = ${JSON.stringify(remote)}; }\nconst r = spawnSync(${JSON.stringify(realGit)}, args, { stdio: 'inherit' }); process.exit(r.status ?? 127);\n`, { mode: 0o700 });
  writeFileSync(join(bin, 'gh'), `#!${process.execPath}\nconst fs = require('node:fs');\nconst path = ${JSON.stringify(state)}, log = ${JSON.stringify(effects)};\nconst [command, action, target] = process.argv.slice(2);\nlet pr = JSON.parse(fs.readFileSync(path));\nif (command !== 'pr') process.exit(70);\nif (action === 'list') { console.log(JSON.stringify(pr ? [pr] : [])); process.exit(0); }\nif (action === 'view' && pr?.url === target) { console.log(JSON.stringify(pr)); process.exit(0); }\nif (action === 'create' && !pr && target === '--draft') {\n  const { execFileSync } = require('node:child_process');\n  const headRefOid = execFileSync(${JSON.stringify(realGit)}, ['--git-dir', ${JSON.stringify(remote)}, 'rev-parse', 'refs/heads/${branch}'], {encoding:'utf8'}).trim();\n  pr = {url:'${pr}',title:'${task} — Fixture',state:'OPEN',isDraft:true,isCrossRepository:false,baseRefName:'develop',headRefName:'${branch}',headRefOid};\n} else if (action === 'ready' && pr?.url === target && pr.isDraft) {\n  pr.isDraft = false;\n  pr.headRefOid = require('node:child_process').execFileSync(${JSON.stringify(realGit)}, ['--git-dir', ${JSON.stringify(remote)}, 'rev-parse', 'refs/heads/${branch}'], {encoding:'utf8'}).trim();\n} else process.exit(71);\nfs.writeFileSync(path, JSON.stringify(pr)); fs.appendFileSync(log, action + '\\n'); console.log(pr.url);\n`, { mode: 0o700 });
  const docker = process.env.DOCKER_HOST || execute(base, 'docker', 'context', 'inspect', '--format', '{{.Endpoints.docker.Host}}');
  assert.match(docker, /^unix:\/\//, 'The guarded cleanup fixture requires a local Docker socket');
  const dockerConfig = join(home, '.docker'); mkdirSync(dockerConfig);
  writeFileSync(join(dockerConfig, 'config.json'), JSON.stringify({ cliPluginsExtraDirs: [join(process.env.DOCKER_CONFIG ?? join(process.env.HOME, '.docker'), 'cli-plugins')] }));
  delete process.env.DOCKER_CONTEXT;
  Object.assign(process.env, { HOME: home, DOCKER_CONFIG: dockerConfig, DOCKER_HOST: docker, PI_CODING_AGENT_DIR: agentDir,
    PI_OFFLINE: '1', PATH: `${bin}:${process.env.PATH}` });
  const installation = join(scratch, 'installation');
  mkdirSync(join(installation, 'var'), { recursive: true });
  writeFileSync(join(installation, 'var/projects.json'), JSON.stringify({ fixture: base }));
  const command = join(bin, 'fight-project');
  symlinkSync(join(source, 'bin/project'), command);
  const project = { slug: 'fixture', command, installation, supplier: null };
  Object.assign(process.env, { FIGHT_PROJECT_INSTALLATION: installation, FIGHT_PROJECT_RETIRE_OID: 'inherited-invalid',
    FIGHT_PROJECT_RETIRE_PR: 'inherited-invalid', FIGHT_PROJECT_RETIRE_OUTCOME: 'inherited-invalid' });
  const load = path => import(pathToFileURL(path));
  const sdk = await load(join(modules, '@earendil-works/pi-coding-agent/dist/index.js'));
  const ai = await load(join(modules, '@earendil-works/pi-ai/dist/index.js'));
  const faux = ai.fauxProvider({ provider: 'faux', tokensPerSecond: 1000,
    models: ['coordinator', 'land'].map(id => ({ id, contextWindow: 200000, reasoning: true })) });
  const runtime = await sdk.ModelRuntime.create({ authPath: join(agentDir, 'auth.json'), modelsPath: null, refreshOnCreate: false });
  runtime.registerNativeProvider(faux.provider);
  git(base, 'worktree', 'add', '-b', branch, checkout);
  const planning = (...args) => execute(checkout, './bin/planning-check', ...args);
  const next = cwd => id(Math.max(...readdirSync(join(cwd, 'planning/tasks')).filter(name => /^\d{5}-TASK\.md$/.test(name)).map(name => Number(name.slice(0, 5)))) + 1);
  const collision = pathFor(next(base));
  const template = (taskId, title) => `---\nid: ${taskId}\nticket:\nkind: chore\ntitle: ${title}\nstatus: needs-triage\norder:\nblocked_by:\npr:\n---\n\n# ${title}\n`;
  const local = template(next(base), 'Fixture follow-up'), upstream = template(next(base), 'Fixture upstream task');
  writeFileSync(record, read(record).replace(/^status: .+$/m, 'status: ready-for-agent').replace(/^pr:.*$/m, 'pr:'));
  writeFileSync(join(checkout, collision), local);
  planning('--write');
  const accepted = commit(checkout, 'Fixture independently accepted input');
  writeFileSync(join(base, collision), upstream);
  const onto = commit(base, 'Upstream allocates the same ID');
  git(base, 'push', remote, 'develop');
  assert.throws(() => git(checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'merge', '--no-commit', onto));
  assert.equal(git(checkout, 'diff', '--name-only', '--diff-filter=U'), collision);
  git(checkout, 'checkout', '--theirs', '--', collision);
  commit(checkout, 'Integrate base with upstream task retained');
  writeFileSync(record, read(record).replace(/^status: ready-for-agent$/m, 'status: done').replace(/^order: .+$/m, 'order:'));
  planning('--write');
  const closed = commit(checkout, 'Original Land closeout');
  const settingsPath = join(agentDir, 'settings.json'), sessionDir = join(agentDir, 'sessions');
  writeFileSync(settingsPath, JSON.stringify({ packages: [harness], skills: [join(source, '.pi/skills')], sessionDir,
    compaction: { enabled: false }, retry: { enabled: false } }));
  const settings = sdk.SettingsManager.create(base, agentDir, { projectTrusted: true });
  const loader = new sdk.DefaultResourceLoader({ cwd: base, agentDir, settingsManager: settings, eventBus: sdk.createEventBus() });
  await loader.reload(); assert.deepEqual(loader.getExtensions().errors, []);
  const manager = sdk.SessionManager.create(base, sessionDir);
  ({ session: owner } = await sdk.createAgentSession({ cwd: base, agentDir, modelRuntime: runtime, model: faux.getModel('coordinator'),
    thinkingLevel: 'medium', settingsManager: settings, resourceLoader: loader, sessionManager: manager }));
  const notifications = [];
  let approvalPrompts = 0;
  await owner.bindExtensions({ mode: 'tui', onError: error => { throw Error(error.message); }, uiContext: {
    ...owner.extensionRunner.getUIContext(), notify: text => notifications.push(text), confirm: () => { approvalPrompts++; throw Error('Unexpected additional approval'); },
  } });
  const parent = manager.getSessionId(), runName = 'legacy-land', run = join(base, '.runs/build', task, runName);
  const context = join(run, 'context.md'), landAttempt = join(run, '03-land'), handoff = join(base, '.runs/tasks', task, 'runs', runName, 'land.md');
  const scope = { task, checkout, base, branch, record, head: accepted, context, repairsUsed: 3, repairLimit: 5,
    repair: false, publicationBase: 'develop', provider: 'faux', model: 'land', thinking: 'medium' };
  const settled = { ...scope, project, workflow: 'build', route: 'upstream-sdk-stage', parent, executionSettled: true, admitted: true, acceptance: false, upstreamStatus: 'completed' };
  manager.appendCustomEntry('fight-build-intake-v1', { task, run, project, publicationRepo: 'fixture/target' });
  const save = row => {
    mkdirSync(row.attempt, { recursive: true });
    writeFileSync(join(row.attempt, 'sdk-outcome.json'), JSON.stringify(row));
    manager.appendCustomEntry('fight-build-sdk-attempt-v1', row);
  };
  manager.appendMessage({ role: 'user', content: 'Controlled Build, ready PR and guarded cleanup for this fixture only.', timestamp: Date.now() });
  manager.appendMessage({ ...ai.fauxAssistantMessage('Controlled prior Build history.'), timestamp: Date.now() });
  const reports = ['reviewer', 'qa'].map(role => {
    const report = role === 'qa' ? join(base, '.runs/qa', task, 'qa.md') : join(base, '.runs/reviews', task, 'review.md');
    const session = randomUUID(), bytes = role === 'qa'
      ? `# QA report: ${task}\n- QA disposition: PASS\n- Candidate: ${accepted}\n` :
      `---\nreview_handoff_version: 3\ntask: ${task}\nhead_commit: ${accepted}\nverdict: accept\n---\n`;
    mkdirSync(dirname(report), { recursive: true }); writeFileSync(report, bytes);
    save({ ...settled, role, state: 'completed', attempt: join(run, role), session,
      reportObservation: { path: report, digest: digest(bytes), changed: true, ownerSession: session, candidate: accepted } });
    return { report, bytes };
  });
  save({ ...settled, role: 'land', attempt: landAttempt, session: randomUUID(), state: 'error',
    reason: 'stage-publication-unverified', publicationError: 'No open PR was found for the Land output',
    localLand: { repo: 'fixture/target', head: closed } });
  const originalReceipt = read(join(landAttempt, 'sdk-outcome.json'));
  writeFileSync(context, `Disposable origin: \`${origin}\`. PR base: develop.`);
  writeFileSync(join(run, 'ledger.md'), `Original fixture history: 3 of 5 used; no real authority or acceptance.\n`);
  mkdirSync(dirname(handoff), { recursive: true }); writeFileSync(handoff, `- Local closeout: \`${closed}\`\n`);
  const userText = messages => messages.filter(message => message.role === 'user').flatMap(message =>
    typeof message.content === 'string' ? [message.content] : message.content.map(block => block.text)).join('\n');
  const guidance = (name, phrase) => assert.ok(loader.getSkills().skills.some(skill => skill.name === name && read(skill.filePath).includes(phrase)));
  let reconciled, final, resumed;
  const push = () => {
    git(checkout, 'push', remote, `HEAD:refs/heads/${branch}`);
    appendFileSync(effects, 'push\n');
  };
  if (mode !== 'uninterrupted') push();
  if (mode === 'after-draft') assert.equal(execute(checkout, 'gh', 'pr', 'create', '--draft'), pr);
  const beforeWrites = read(effects).trim().split('\n').filter(Boolean);
  if (beforeWrites.length) await owner.reload();
  faux.setResponses([({ messages }) => {
    const input = userText(messages);
    for (const fact of [closed, checkout, '3 used, 5 approved', mode === 'after-draft' ? `${pr} (draft)` : 'PR: absent']) assert.ok(input.includes(fact), input);
    guidance('build', 'Continue a retained Land closeout');
    resumed = true;
    return ai.fauxAssistantMessage('Controlled recovery intake; await the explicit collision decision.');
  }]);
  await owner.prompt(`/skill:build ${task}`, { source: 'interactive' });
  assert.equal(resumed, true, [...notifications, owner.messages.at(-1)?.errorMessage].filter(Boolean).join('\n'));
  faux.setResponses([({ messages }) => {
    assert.ok(userText(messages).includes(decision));
    const replacement = next(checkout), replacementPath = pathFor(replacement);
    assert.equal(read(join(checkout, collision)), upstream);
    assert.equal(git(checkout, 'show', `${accepted}:${collision}`), local.trimEnd());
    writeFileSync(join(checkout, replacementPath), local.replace(/^id: .+$/m, `id: ${replacement}`));
    planning('--write'); planning();
    reconciled = commit(checkout, 'Renumber unpublished follow-up only; refresh generated views');
    git(checkout, 'merge-base', '--is-ancestor', accepted, reconciled);
    git(checkout, 'merge-base', '--is-ancestor', closed, reconciled);
    const views = ['README.md', 'planning/ROADMAP.md', 'planning/tasks/BOARD.md', 'planning/tasks/README.md'];
    const files = git(checkout, 'diff', '--name-only', closed, reconciled).split('\n');
    assert.ok(files.includes(replacementPath) && files.every(path => path === replacementPath || views.includes(path)), files.join('\n'));
    assert.equal(read(join(checkout, replacementPath)).replace(/^id: .+$/m, 'id: same'), local.replace(/^id: .+$/m, 'id: same'));
    assert.equal(git(checkout, 'diff', '--name-only', onto, reconciled).split('\n').filter(path => path && !views.includes(path)).sort().join('\n'),
      [pathFor(task), replacementPath].sort().join('\n'));
    for (const { report, bytes } of reports) { assert.equal(read(report), bytes); assert.ok(bytes.includes(accepted)); }
    // The acceptance bridge is a scripted application of Land's published guidance, not an independent verdict.
    guidance('land', 'Keep acceptance for administrative-only changes');
    const attempt = join(run, '04-land'); mkdirSync(attempt);
    writeFileSync(join(attempt, 'request.md'), `Continue only outstanding authorized effects. Decision: ${decision}. Verified planning-only bridge ${accepted} to ${reconciled}.`);
    return ai.fauxAssistantMessage([ai.fauxToolCall('fight_build_stage', { ...scope, attempt, head: reconciled, role: 'land', timeout: 90 })], { stopReason: 'toolUse' });
  }, ({ messages }) => {
    const observation = userText(messages);
    if (mode === 'uninterrupted') push();
    else assert.ok(observation.includes(closed));
    if (mode !== 'after-draft') assert.equal(execute(checkout, 'gh', 'pr', 'create', '--draft'), pr);
    else assert.ok(observation.includes(pr));
    writeFileSync(record, read(record).replace(/^pr:$/m, `pr: ${pr}`));
    planning('--write'); planning();
    final = commit(checkout, 'Record exact PR in the completed TASK and views');
    push();
    git(base, 'fetch', remote, `refs/heads/${branch}:refs/remotes/origin/${branch}`);
    execute(checkout, 'gh', 'pr', 'ready', pr);
    const attempt = join(run, '04-land');
    const readiness = { attempt, pr, baseBranch: 'develop', head: final, action: 'mark-ready-attempted',
      hosted: { status: 'passed', runs: [{ url: 'https://github.com/fixture/target/actions/runs/1', head: final }] } };
    writeFileSync(handoff, `${read(handoff)}Readiness: ${JSON.stringify(readiness)}\n- Accepted input: ${accepted}\n- Final head: ${final}\n- Exact ready PR: ${pr}\n- Cleanup remains for the coordinator from its safe checkout.\n`);
    if (mode === 'after-draft') git(base, 'worktree', 'lock', checkout);
    return ai.fauxAssistantMessage([ai.fauxToolCall('fight_project', { action: 'down' })], { stopReason: 'toolUse' });
  }, ({ messages }) => {
    const result = messages.findLast(message => message.role === 'toolResult' && message.toolName === 'fight_project');
    assert.ok(result && !result.isError, JSON.stringify(result));
    cleanups.push(JSON.parse(result.content[0].text));
    return ai.fauxAssistantMessage('Controlled Land returned the installed command result.');
  }, () => ai.fauxAssistantMessage('Controlled coordinator received the Land outcome.')]);
  await owner.prompt(decision, { source: 'interactive' });
  const result = owner.messages.findLast(message => message.role === 'toolResult' && message.toolName === 'fight_build_stage');
  assert.ok(result && !result.isError, JSON.stringify({ result, notifications }));
  const row = JSON.parse(result.content[0].text);
  assert.deepEqual([row.repairsUsed, row.repairLimit, row.closeoutFrom, row.publication?.pr, row.publication?.head], [3, 5, landAttempt, pr, final]);
  assert.ok(cleanups[0].completed.includes('runtime_absent'), JSON.stringify(cleanups));
  if (mode === 'after-draft') {
    assert.equal(cleanups[0].ok, false);
    assert.equal(existsSync(checkout), true);
    git(base, 'worktree', 'unlock', checkout);
    faux.setResponses([() => ai.fauxAssistantMessage([ai.fauxToolCall('fight_project', { action: 'down' })], { stopReason: 'toolUse' }),
      ({ messages }) => {
        const result = messages.findLast(message => message.role === 'toolResult' && message.toolName === 'fight_project');
        assert.ok(result && !result.isError, JSON.stringify(result));
        cleanups.push(JSON.parse(result.content[0].text));
        return ai.fauxAssistantMessage('Controlled resume returned the installed command result.');
      }]);
    await owner.prompt(`/skill:build ${task}`, { source: 'interactive' });
    assert.equal(cleanups.length, 2);
  }
  const retired = cleanups.at(-1);
  if (!retired.ok) sourceHold = { reason: retired.diagnostic, outcome: retired, checkout };
  assert.equal(existsSync(checkout), !!sourceHold);
  assert.equal(git(base, 'worktree', 'list', '--porcelain').includes(checkout), !!sourceHold);
  assert.equal(git(base, 'for-each-ref', '--format=%(objectname)', `refs/heads/${branch}`), sourceHold ? final : '');
  const ready = json(state);
  assert.deepEqual([ready.url, ready.headRefOid, ready.isDraft, ready.baseRefName], [pr, final, false, 'develop']);
  assert.equal(git(base, 'ls-remote', remote, `refs/heads/${branch}`), `${final}\trefs/heads/${branch}`);
  const checkpoints = manager.getEntries().filter(entry => entry.customType === 'fight-build-sdk-attempt-v1');
  faux.setResponses([]);
  await owner.prompt(`/skill:build ${task}`, { source: 'interactive' });
  if (!sourceHold) assert.ok(notifications.some(text => text.includes(pr) && text.includes('3 used, 5 approved') && text.includes('No checkout was selected')), notifications.join('\n'));
  else {
    const { resolveBuild } = await load(join(harness, 'src/build/repair-owner.mjs'));
    const recovered = await resolveBuild({ cwd: base, task, find: () => manager.getSessionFile() });
    assert.deepEqual([recovered.publication.pr, recovered.publication.head, recovered.publication.removed, recovered.repairsUsed],
      [pr, final, false, 3]);
  }
  assert.deepEqual(manager.getEntries().filter(entry => entry.customType === 'fight-build-sdk-attempt-v1'), checkpoints);
  assert.deepEqual(json(state), ready);
  assert.equal(read(effects), 'push\ncreate\npush\nready\n');
  assert.equal(approvalPrompts, 0, 'resume needs no second approval');
  assert.equal(read(join(landAttempt, 'sdk-outcome.json')), originalReceipt);
  for (const { report, bytes } of reports) assert.equal(read(report), bytes);
  writeFileSync(join(evidence, 'unpublished-land.json'), JSON.stringify({ accepted, closed, reconciled, final, pr, repairsUsed: 3, repairLimit: 5,
    mode, beforeWrites, afterWrites: read(effects).trim().split('\n'), approvalPrompts, elapsedMs: Math.round(performance.now() - started),
    oneCreate: true, oneReady: true, cleanups, sourceHold, independentAcceptance: false, provider: 'scripted', forge: 'local simulation' }, null, 2));
  console.log(`${mode}: verified scripted delivery and Docker absence; ${sourceHold ? sourceHold.reason : 'source retired'}; 3 of 5 repairs unchanged`);
} catch (error) {
  console.error(`Fixture retained for failure inspection: ${scratch}`);
  throw error;
} finally {
  if (owner) { await owner.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' }); owner.dispose(); }
}
if (!sourceHold) rmSync(scratch, { recursive: true });
