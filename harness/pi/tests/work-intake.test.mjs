import assert from 'node:assert/strict';
import childProcess, { execFileSync } from 'node:child_process';
import { syncBuiltinESMExports } from 'node:module';
import { createHash, randomUUID } from 'node:crypto';
import { chmodSync, existsSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, rmSync, symlinkSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { projectLifecycle } from '../src/workflow/project-command.mjs';
import { originRepo } from '../src/build/publication.mjs';
import { revisionSnapshot } from '../src/build/revision-edits.mjs';
import { selectTaskCheckout } from '../src/workflow/task-checkout.mjs';
import { adapter } from './helpers/workflow-adapter.mjs';
import { mockProjectExecutor } from './helpers/project-executor.mjs';
const git = (path, ...args) => execFileSync('git', ['-C', path, '-c', 'core.hooksPath=/dev/null',
  '-c', 'commit.gpgSign=false', ...args], { encoding: 'utf8' }).trim();
const task = 'TASK-79111', branch = 'feature/task-79111-test';
const work = `/skill:work ${task}`;
const registration = (root, { env }) => {
  const installation = env.FIGHT_PROJECT_INSTALLATION;
  const map = JSON.parse(readFileSync(join(installation, 'var/projects.json'), 'utf8'));
  const entry = Object.entries(map).find(([, path]) => path === root);
  return { status: entry ? 0 : 1, stderr: '', stdout: JSON.stringify({ root, installation, slug: entry?.[0] }) };
};
const gitFixture = (t, adopt = true) => {
  const root = realpathSync(mkdtempSync(join(tmpdir(), 'fight-work-intake-'))), cwd = join(root, 'target');
  t.after(() => rmSync(root, { recursive: true, force: true }));
  mkdirSync(join(cwd, 'harness/pi'), { recursive: true });
  mkdirSync(join(cwd, 'planning/tasks'), { recursive: true });
  writeFileSync(join(cwd, '.gitignore'), '/.runs/\n');
  if (adopt) {
    mkdirSync(join(cwd, 'etc'));
    writeFileSync(join(cwd, 'etc/local-tooling.json'), '{"project_lifecycle":"fight-project"}\n');
  }
  writeFileSync(join(cwd, 'planning/tasks/79111-TASK.md'), `---\nid: ${task}\ntitle: Test\nstatus: ready-for-agent\nblocked_by:\n---\n`);
  git(cwd, 'init', '-b', 'develop');
  git(cwd, 'remote', 'add', 'origin', 'https://example.invalid/disposable.git');
  git(cwd, 'add', '.');
  git(cwd, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Base');
  git(cwd, 'update-ref', 'refs/remotes/origin/develop', 'HEAD');
  if (adopt) {
    const bin = join(root, 'bin'), source = join(root, 'install/bin/project');
    mkdirSync(dirname(source), { recursive: true });
    mkdirSync(bin);
    writeFileSync(source, 'controlled command');
    const command = join(bin, 'fight-project');
    symlinkSync(source, command);
    mkdirSync(join(root, 'var'));
    writeFileSync(join(root, 'var/projects.json'), JSON.stringify({ target: cwd }));
    const previous = { PATH: process.env.PATH, FIGHT_PROJECT_INSTALLATION: process.env.FIGHT_PROJECT_INSTALLATION };
    process.env.PATH = `${bin}:${previous.PATH}`;
    process.env.FIGHT_PROJECT_INSTALLATION = root;
    const spawn = childProcess.spawnSync;
    const mock = t.mock.method(childProcess, 'spawnSync', (file, args, options) => {
      if (file.startsWith(`${root}/`) && args?.[0] === '--registration') return registration(args[1], options);
      if (file !== command) return spawn(file, args, options);
      assert.deepEqual(args, ['target', 'worktree', task]);
      const { FIGHT_PROJECT_CHECKOUT: selected, FIGHT_PROJECT_BASE_OID: onto } = options.env;
      const slot = join(cwd, '.runs/worktrees/task-79111');
      if (!selected && !existsSync(slot)) git(cwd, 'worktree', 'add', '-b', branch, slot, onto);
      return { status: 0, stderr: '', stdout: JSON.stringify({ slug: 'target', task, action: 'worktree',
        checkout: selected ?? slot, completed: ['checkout_ready'] }) };
    });
    syncBuiltinESMExports();
    t.after(() => {
      mock.mock.restore(); syncBuiltinESMExports();
      for (const [key, value] of Object.entries(previous)) {
        if (value === undefined) delete process.env[key]; else process.env[key] = value;
      }
    });
  }
  return cwd;
};

test('bound QA lifecycle uses only the registered reviewed fixture and its saved command', async t => {
  const { bindStageSession, stageDefinitions } = await import('../src/build/authority.mjs');
  const base = gitFixture(t), project = projectLifecycle(base);
  const checkout = selectTaskCheckout(base, task, null, false, project).checkout;
  const head = git(checkout, 'rev-parse', 'HEAD'), qaBranch = `qa/${task.toLowerCase()}/${head}`;
  const qaCheckout = join(dirname(checkout), `qa-${task.toLowerCase()}-${head}`);
  git(base, 'worktree', 'add', '-b', qaBranch, qaCheckout, head);
  const calls = [];
  mockProjectExecutor(t, new Map([[project.command, ([slug, action, task], { env }) => {
    calls.push({ action, env });
    return { report: { slug, action, task, checkout: env.FIGHT_PROJECT_CHECKOUT, completed: [] } };
  }]]));
  const bind = async role => {
    const pi = await adapter(checkout), manager = pi.ctx.sessionManager;
    manager.getCwd = () => checkout;
    const { skill, effects } = stageDefinitions[role];
    bindStageSession({ sessionManager: manager, messages: [], model: { provider: 'fixture', id: 'local' }, thinkingLevel: 'medium',
      subscribe() {}, resourceLoader: { getExtensions: () => ({ errors: [], extensions: [] }) },
      extensionRunner: { hasHandlers: () => true }, systemPrompt: 'Fixture instructions' },
    { task, role, skill, effects, base, checkout, branch, head, project, parent: randomUUID(),
      sessionDir: manager.getSessionDir(), provider: 'fixture', model: 'local', thinking: 'medium',
      requiredExtensions: [], instructions: ['Fixture instructions'] }).admitted = true;
    return pi;
  };
  const qa = await bind('qa'), engineer = await bind('engineer');
  for (const action of ['up', 'status', 'logs', 'stop', 'down']) {
    assert.equal((await qa.call('fight_project', { action, qaCheckout })).details.checkout, qaCheckout);
    const { env } = calls.at(-1);
    assert.equal(env.FIGHT_PROJECT_CHECKOUT, qaCheckout);
    assert.equal(env.FIGHT_PROJECT_ROOT, base);
    assert.equal(env.FIGHT_PROJECT_BRANCH, qaBranch);
    assert.equal(env.FIGHT_PROJECT_INSTALLATION, project.installation);
    assert.equal(env.FIGHT_PROJECT_RETIRE_OID, action === 'down' ? head : undefined);
  }
  const alias = join(dirname(checkout), 'alias');
  symlinkSync(qaCheckout, alias);
  const unrelated = join(dirname(checkout), 'other');
  git(base, 'worktree', 'add', '-b', 'other', unrelated, head);
  for (const path of [base, checkout, alias, unrelated, join(dirname(checkout), 'missing')]) {
    for (const action of ['up', 'down']) await assert.rejects(qa.call('fight_project', { action, qaCheckout: path }));
  }
  git(qaCheckout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Advance QA ref');
  await assert.rejects(qa.call('fight_project', { action: 'up', qaCheckout }), /reviewed ref and commit/);
  await assert.rejects(qa.call('fight_project', { action: 'down', qaCheckout }), /reviewed ref and commit/);
  await assert.rejects(engineer.call('fight_project', { action: 'up', qaCheckout }));
  await assert.rejects(qa.call('fight_project', { action: 'down' }));
  assert.equal(calls.length, 5, 'refused targets never call fight-project');
  assert.equal((await qa.call('fight_project', { action: 'status' })).details.checkout, checkout);
  git(qaCheckout, 'reset', '--hard', head);
  git(base, 'worktree', 'remove', qaCheckout);
  git(base, 'branch', '-d', qaBranch);
  assert.equal((await qa.call('fight_project', { action: 'down', qaCheckout })).details.ok, true,
    'Repeat still delegates native absence verification when non-force cleanup removed both source and ref');
});

function reserveBuild(pi, cwd) {
  const run = join(cwd, '.runs/build', task, `${pi.sessionId}-build`);
  mkdirSync(run, { recursive: true });
  pi.append('fight-build-intake-v1', { task, run, publicationRepo: originRepo(cwd) ?? null });
  return run;
}

test('Isolated intake reuses the command result without relocating source', t => {
  const cwd = gitFixture(t), project = projectLifecycle(cwd);
  const target = selectTaskCheckout(cwd, task, null, false, project);
  assert.equal(target.checkout, join(cwd, '.runs/worktrees/task-79111'));
  const registrations = git(cwd, 'worktree', 'list', '--porcelain');
  assert.deepEqual(selectTaskCheckout(cwd, task, target.checkout, true, project), target);
  assert.throws(() => selectTaskCheckout(cwd, task, cwd, false, project), /already registered/);
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
});

test('Registration is discovery; Work and Build pin the installed path before allocation', async t => {
  const cwd = gitFixture(t, false), installation = dirname(cwd), profile = join(cwd, 'etc/local-tooling.json');
  mkdirSync(join(installation, 'var'));
  writeFileSync(join(installation, 'var/projects.json'), JSON.stringify({ target: cwd }));
  const env = { ...process.env }, bin = join(installation, 'profile-bin');
  const launcher = join(installation, 'fixture-install/bin/project');
  mkdirSync(bin);
  mkdirSync(dirname(launcher), { recursive: true });
  writeFileSync(launcher, 'fixture');
  const command = join(bin, 'fight-project');
  symlinkSync(launcher, command);
  const spawn = childProcess.spawnSync;
  let calls = 0;
  const mock = t.mock.method(childProcess, 'spawnSync', (file, args, options) => {
    if (file !== command) return spawn(file, args, options);
    if (args[0] === '--registration') return registration(args[1], options);
    calls++;
    assert.deepEqual(args, ['target', 'worktree', task]);
    assert.equal(options.env.FIGHT_PROJECT_ROOT, cwd);
    const hold = calls <= 2;
    return { status: hold ? 1 : 0, stderr: hold ? 'Selected fixture command failed' : '',
      stdout: JSON.stringify({ slug: 'target', action: 'worktree', task, completed: hold ? [] : ['checkout_ready'], ...(!hold && { checkout: target }) }) };
  });
  syncBuiltinESMExports();
  t.after(() => { mock.mock.restore(); syncBuiltinESMExports(); });
  process.env.PATH = `${bin}:${env.PATH}`;
  process.env.FIGHT_PROJECT_INSTALLATION = installation;
  t.after(() => {
    process.env.PATH = env.PATH;
    if (env.FIGHT_PROJECT_INSTALLATION === undefined) delete process.env.FIGHT_PROJECT_INSTALLATION;
    else process.env.FIGHT_PROJECT_INSTALLATION = env.FIGHT_PROJECT_INSTALLATION;
  });
  const unadopted = await adapter(cwd);
  const registrations = git(cwd, 'worktree', 'list', '--porcelain');
  for (const input of [work, `/skill:build ${task}`]) {
    assert.equal((await unadopted.input(input)).action, 'handled');
    assert.match(unadopted.notices.at(-1), /committed.*project_lifecycle/);
  }
  assert.deepEqual(unadopted.entries, []);
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
  const target = join(cwd, '.runs/worktrees/task-79111');
  git(cwd, 'worktree', 'add', '-b', branch, target);
  await unadopted.close();
  mkdirSync(dirname(profile));
  writeFileSync(profile, '{"project":"target","project_lifecycle":"fight-project"}');
  assert.equal(projectLifecycle(cwd), undefined, 'Uncommitted config does not opt in');
  git(cwd, 'add', profile);
  git(cwd, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Adopt');
  assert.equal(projectLifecycle(cwd)?.slug, 'target');

  // The selected command fails after intake. Pi must not replay through Git.
  assert.equal(calls, 0);
  const adopted = await adapter(cwd);
  assert.equal((await adopted.input(work)).action, 'handled');
  assert.match(adopted.notices.at(-1), /Selected fixture command failed/);
  assert.equal(adopted.entries.at(-1).data.project.slug, 'target');
  assert.equal(adopted.entries.at(-1).data.checkout, null);
  await adopted.close();
  const build = `/skill:build ${task}`;
  const initialBuild = await adapter(cwd);
  assert.equal((await initialBuild.input(build)).action, 'handled');
  assert.match(initialBuild.notices.at(-1), /Selected fixture command failed/);
  const intake = initialBuild.entries.at(-1);
  assert.equal(intake.customType, 'fight-build-intake-v1');
  assert.equal(intake.data.project.slug, 'target');
  await initialBuild.close();

  git(cwd, 'rm', profile);
  git(cwd, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Roll back');
  assert.equal(projectLifecycle(cwd), undefined);
  const resume = await adapter(cwd, adopted.entries, adopted.sessionId);
  assert.equal((await resume.input(work)).action, 'transform', resume.notices.at(-1));
  assert.equal(resume.entries.at(-1).data.checkout, target);
  assert.equal(resume.entries.at(-1).data.project.slug, 'target');
  await resume.close();
  const resumedBuild = await adapter(cwd, initialBuild.entries, initialBuild.sessionId);
  assert.equal((await resumedBuild.input(build)).action, 'transform', resumedBuild.notices.at(-1));
  assert.equal(resumedBuild.entries.at(-1).data.boundBuild, intake.id);
  assert.equal(resumedBuild.entries.at(-1).data.checkout, target);
  assert.equal((await resumedBuild.input(build)).action, 'transform');
  assert.equal(calls, 4, 'A selected failure never falls back and a settled allocation is not replayed');
  assert.equal(resumedBuild.entries.filter(entry => entry.customType === 'fight-build-intake-v1').length, 1);
  await resumedBuild.close();
});

const state = path => [git(path, 'rev-parse', 'HEAD'), git(path, 'branch', '--show-current'), git(path, '--no-optional-locks', 'status', '--porcelain')];

for (const situation of ['dirty', 'diverged']) {
  test(`Work verifies a ${situation} checkout at intake`, async t => {
    const cwd = gitFixture(t), target = join(cwd, '.runs/worktrees/task-79111');
    git(cwd, 'worktree', 'add', '-b', branch, target);
    if (situation === 'dirty') writeFileSync(join(target, 'pending-edit'), 'preserve');
    else {
      git(cwd, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Advance develop');
      git(cwd, 'update-ref', 'refs/remotes/origin/develop', 'HEAD');
    }
    const pi = await adapter(cwd);
    const before = { main: state(cwd), target: state(target), entries: [...pi.entries] };
    assert.deepEqual(await pi.input(work), { action: 'handled' });
    assert.match(pi.notices.at(-1), situation === 'dirty' ? /pending changes/ : /does not contain the fetched origin\/develop/);
    assert.equal(pi.entries.at(-1).data.checkout, null);
    assert.deepEqual(state(cwd), before.main);
    assert.deepEqual(state(target), before.target);
    assert.equal(existsSync(join(cwd, '.runs/build', task, 'active')), false);
  });
}

for (const main of [false, true]) {
  test(`Explicit Work retries unadmitted ${main ? 'main' : 'isolated'} source on its original assignment`, async t => {
    const cwd = gitFixture(t), target = main ? cwd : join(cwd, '.runs/worktrees/task-79111');
    if (!main) git(cwd, 'worktree', 'add', '-b', branch, target);
    const input = `${work} --checkout ${target}`;
    const file = join(target, '.gitignore'), clean = readFileSync(file, 'utf8'), dirty = `${clean}/pending/\n`;
    writeFileSync(file, dirty);
    const pi = await adapter(cwd);
    const before = state(target);
    assert.equal((await pi.input(input)).action, 'handled');
    assert.match(pi.notices.at(-1), /pending changes/);
    const project = pi.entries.at(-1).data.project;
    await pi.close();

    // Roll back adoption on the fetched main base. The pending request must still use the pinned executor.
    const profile = 'etc/local-tooling.json';
    if (main) writeFileSync(file, clean);
    git(cwd, 'rm', profile);
    git(cwd, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Roll back');
    assert.equal(projectLifecycle(cwd), undefined);
    git(cwd, 'update-ref', 'refs/remotes/origin/develop', 'HEAD');
    if (!main) git(target, 'merge', '--ff-only', 'refs/remotes/origin/develop');
    const resumed = await adapter(cwd, pi.entries, pi.sessionId);
    assert.equal((await resumed.input(`${work} --checkout ${main ? `${cwd}/other` : cwd}`)).action, 'handled');
    assert.match(resumed.notices.at(-1), /recorded Work checkout/);
    if (!main) {
      assert.equal((await resumed.input(input)).action, 'handled');
      assert.match(resumed.notices.at(-1), /pending changes/);
      assert.equal(readFileSync(file, 'utf8'), dirty);
      assert.equal(state(target)[1], before[1]);
      writeFileSync(file, clean);
    }
    assert.equal((await resumed.input(input)).action, 'transform', resumed.notices.at(-1));
    assert.equal(resumed.entries.at(-1).data.checkout, target);
    assert.deepEqual(resumed.entries.at(-1).data.project, main ? { ...project, main: true } : project);
    await resumed.close();
  });
}

for (const kind of ['explicit', 'default']) {
  test(`Work resumes its ${kind} checkout after a different TASK was selected`, async t => {
    const cwd = gitFixture(t);
    const target = kind === 'explicit' ? cwd : join(cwd, '.runs/worktrees/task-79111');
    const owner = join(cwd, '.runs/build', task, 'active/owner.json');
    const pi = await adapter(cwd);
    assert.equal((await pi.input(kind === 'explicit' ? `${work} --checkout ${cwd}` : work)).action, 'transform');
    const admitted = pi.entries.at(-1).data;
    assert.equal(admitted.checkout, target);
    assert.equal(admitted.nativeCheckout, kind);
    const marker = readFileSync(owner, 'utf8');
    writeFileSync(join(target, 'pending-edit'), 'preserve admitted work');
    await pi.input('/skill:land TASK-79112');
    // Cover both in-terminal re-entry and restart with another subject as the latest checkpoint.
    const resumed = kind === 'explicit' ? pi : await adapter(cwd, pi.entries, pi.sessionId);
    const main = state(cwd), registrations = git(cwd, 'worktree', 'list', '--porcelain');
    assert.equal((await resumed.input(work)).action, 'transform', resumed.notices.at(-1));
    assert.deepEqual(resumed.entries.at(-1).data, admitted);
    await resumed.input('/skill:ask');
    const before = [...resumed.entries];
    assert.deepEqual(await resumed.input(`${work} --checkout ${join(cwd, 'not-registered')}`), { action: 'handled' });
    assert.ok(resumed.notices.at(-1).includes(target));
    assert.deepEqual(resumed.entries, before);
    assert.equal(readFileSync(join(target, 'pending-edit'), 'utf8'), 'preserve admitted work');
    assert.equal(readFileSync(owner, 'utf8'), marker);
    assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
    assert.deepEqual(state(cwd), main);
  });
}

test('Malformed Build subjects leave the selected TASK and saved history intact', async t => {
  const cwd = gitFixture(t), pi = await adapter(cwd);
  await pi.input('/skill:build ' + task);
  const before = [...pi.entries], selected = await pi.status();
  for (const input of ['', '--checkout /project', 'TASK=79111', 'TASK-7911', 'TASK-79111oops',
    'TASK=79111 --revise fix TASK-79111', `${task} --revise=fix`]) {
    assert.deepEqual(await pi.input('/skill:build ' + input), { action: 'handled' });
    assert.match(pi.notices.at(-1), /TASK-NNNNN/);
    assert.deepEqual(pi.entries, before);
    assert.deepEqual(await pi.status(), selected);
  }
  await pi.close();
});

test('Ask and What inspect one turn without replacing the selected workflow or its checkpoint', async t => {
  const cwd = gitFixture(t), pi = await adapter(cwd);
  await pi.input('/skill:build ' + task);
  const before = [...pi.entries], selected = await pi.status();
  for (const name of ['ask', 'what']) {
    await pi.input('/skill:' + name + ' what about TASK-99123 --checkout /other?');
    assert.deepEqual(pi.entries, before);
    await pi.invoke('message_start', { message: { role: 'user', content: [
      { type: 'text', text: '<skill name="' + name + '" location="/skills">question</skill>' },
    ] } });
    const during = await pi.status();
    assert.equal(during.workflow.effect, 'inspect');
    assert.equal(during.workflow.taskId, task);
    await pi.invoke('agent_settled', { aborted: name === 'what' });
    assert.deepEqual(await pi.status(), selected);
    assert.deepEqual(pi.entries, before);
  }
  await pi.close();
});

test('TASK-only recovery continues an untouched reservation after shell inspection and a legacy What', async t => {
  const cwd = gitFixture(t), command = '/skill:build ' + task;
  git(cwd, 'remote', 'set-url', 'origin', 'git@github.com:fixture/original.git');
  const initial = await adapter(cwd);
  assert.equal((await initial.input(command)).action, 'transform');
  const intake = initial.entries.find(e => e.customType === 'fight-build-intake-v1').data;
  const { run, publicationRepo } = intake;
  const { checkout } = initial.entries.at(-1).data;
  assert.equal(publicationRepo, 'fixture/original');
  git(cwd, 'remote', 'set-url', 'origin', 'git@github.com:fixture/replacement.git');
  initial.entries.push({ type: 'message', message: { role: 'assistant', content: [{ type: 'toolCall', name: 'bash' }] } });
  initial.append('fight-workflow-role-v3', { ...initial.entries[0].data, role: 'reviewer', skill: 'what', taskId: 'what' });
  await initial.close();
  const pi = await adapter(cwd, initial.entries, initial.sessionId);
  const result = await pi.input(command);
  assert.equal(result.action, 'transform', pi.notices.at(-1));
  assert.ok(result.text.includes(run));
  assert.match(result.text, /initial preparation/i);
  assert.deepEqual(pi.entries.filter(e => e.customType === 'fight-build-intake-v1').map(e => e.data),
    [intake]);
  assert.equal(pi.entries.at(-1).data.skill, 'build');
  assert.equal(pi.entries.at(-1).data.checkout, checkout);
  assert.equal(existsSync(join(run, 'ledger.md')), false);
  writeFileSync(join(run, 'context.md'), 'Partial preparation');
  assert.deepEqual(await pi.input(command), { action: 'handled' });
  assert.match(pi.notices.at(-1), /ledger or project context/);
  await pi.close();
});

test('fresh pilot intake qualifies B without upgrading the PATH launcher for non-pilot or standalone intake', t => {
  const cwd = gitFixture(t), installation = dirname(cwd), command = join(installation, 'bin/fight-project');
  const source = join(installation, 'pilot'), candidate = join(source, 'bin/project');
  const guide = join(source, 'docs/engineering/PROJECT_ENVIRONMENTS.md');
  mkdirSync(dirname(candidate), { recursive: true });
  mkdirSync(dirname(guide), { recursive: true });
  writeFileSync(candidate, 'Controlled project command', { mode: 0o700 });
  writeFileSync(guide, 'Pilot runbook');
  mockProjectExecutor(t, new Map([[candidate, () => assert.fail('Intake must not allocate a runtime')]]));
  const spawn = childProcess.spawnSync;
  const reads = [];
  let unsupported = true;
  const launcher = t.mock.method(childProcess, 'spawnSync', (file, args, options) => {
    if (args?.[0] === '--registration') {
      if (file === command) return { status: 1, stdout: '', stderr: unsupported
        ? 'Project operation incomplete: Use project SLUG {worktree|up|status|logs|stop|down|allocation} {TASK-NNNNN|--main}\n'
        : 'Project operation incomplete: Missing or aliased project map' };
      if (file === candidate) reads.push(options.env.FIGHT_PROJECT_INSTALLATION);
    }
    return spawn(file, args, options);
  });
  syncBuiltinESMExports();
  t.after(() => { launcher.mock.restore(); syncBuiltinESMExports(); });
  const config = join(installation, 'var/project-installations.json');
  writeFileSync(config, JSON.stringify({ pilots: { 'other-project': { source } } }));
  assert.equal(projectLifecycle(cwd, { isolatedBuild: true }).command, command);
  writeFileSync(config, JSON.stringify({ pilots: { target: { source } } }));
  const pilot = projectLifecycle(cwd, { isolatedBuild: true });
  assert.equal(pilot.command, candidate);
  assert.equal(pilot.slug, 'target');
  assert.equal(pilot.selectionReason, 'managed pilot for target');
  assert.equal(projectLifecycle(cwd).command, command);
  assert.deepEqual(reads, [installation]);
  unsupported = false;
  assert.throws(() => projectLifecycle(cwd, { isolatedBuild: true }), /Missing or aliased project map/);
  assert.deepEqual(reads, [installation], 'A native registration failure must not choose another launcher');
});

test('owning Build selects a managed pilot after settled dispatches and keeps pending adopted Work across restart', async t => {
  const cwd = gitFixture(t), build = `/skill:build ${task}`;
  const initial = await adapter(cwd);
  assert.equal((await initial.input(build)).action, 'transform');
  const { run, project: original } = initial.entries.find(entry => entry.customType === 'fight-build-intake-v1').data;
  const { checkout } = initial.entries.at(-1).data;
  const context = join(run, 'context.md'), ledger = join(run, 'ledger.md');
  const head = () => git(checkout, 'rev-parse', 'HEAD');
  const commit = (path, message) => {
    git(checkout, 'add', path);
    git(checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', message);
  };
  const start = { branch, checkout, head: head(), repairsUsed: 0, repairLimit: 5 };
  const prepared = `- Prepared start: ${JSON.stringify(start)}\n`;
  writeFileSync(ledger, prepared);
  writeFileSync(context, 'The original Task context');
  const inspected = action => JSON.stringify({ type: 'message', message: { role: 'assistant',
    content: [{ type: 'toolCall', name: 'fight_project', arguments: { action } }] } }) + '\n';
  const attemptType = 'fight-build-sdk-attempt-v1';
  const settle = (name, input, settledCandidate, role = 'engineer') => {
    const attempt = join(run, name), sessions = join(attempt, 'sessions'), session = randomUUID();
    const worker = { provider: 'fixture', model: 'model', thinking: 'medium' };
    const dispatch = { ...start, ...worker, head: input, role, repair: false,
      route: 'upstream-sdk-stage', workflow: 'build', task, base: cwd, context, attempt, parent: initial.sessionId,
      project: original, requestDigest: createHash('sha256').update(name).digest('hex'), executionSettled: false };
    const settled = { ...dispatch, id: randomUUID(), session, effective: worker, reason: null, acceptance: false,
      state: 'completed', upstreamStatus: 'completed', executionSettled: true, admitted: true, settledCandidate };
    mkdirSync(sessions, { recursive: true });
    const logged = join(sessions, `fixture_${session}.jsonl`);
    const header = JSON.stringify({ type: 'session', id: session, cwd: checkout }) + '\n';
    writeFileSync(logged, header + inspected('status'));
    writeFileSync(join(attempt, 'sdk-outcome.json'), JSON.stringify(settled));
    initial.append(attemptType, dispatch);
    initial.append(attemptType, settled);
    return { dispatch, settled, logged, header };
  };
  const staged = join(checkout, 'staged.txt'), pending = join(checkout, 'untracked.txt');
  const record = join(checkout, 'planning/tasks/79111-TASK.md');
  const originalTask = readFileSync(record, 'utf8') + '\nContinue unfinished Work.\n';
  writeFileSync(record, originalTask);
  git(checkout, 'add', record);
  writeFileSync(staged, 'index');
  commit(staged, 'Work candidate');
  const from = head();
  const { logged, header } = settle('engineer-01', start.head, { branch, head: from });
  const edits = [{ before: 'Continue unfinished Work.', after: 'Continue unfinished Work under the approved amendment.' }];
  writeFileSync(record, originalTask.replace(edits[0].before, edits[0].after));
  commit(record, 'Approve scope amendment');
  const adopted = head();
  writeFileSync(ledger, `${prepared}- Scope decision: ${JSON.stringify({ from, head: adopted, decision: 'Approve the amendment.', edits })}\n`);
  assert.equal((await initial.input(build)).action, 'transform', initial.notices.at(-1));
  const scope = initial.entries.find(entry => entry.customType === 'fight-build-task-scope-v1');
  assert.equal(scope.data.head, adopted);
  writeFileSync(staged, 'updated index'); git(checkout, 'add', 'staged.txt');
  writeFileSync(staged, 'working file after staging');
  writeFileSync(pending, 'pending');
  const qaWorker = settle('qa-01', adopted, { branch, head: adopted }, 'qa');
  const qaCheckout = join(dirname(checkout), `qa-${task.toLowerCase()}-${adopted}`);
  const qaUp = JSON.stringify({ type: 'message', message: { role: 'assistant', content: [
    { type: 'toolCall', name: 'fight_project', id: 'qa-up', arguments: { action: 'up', qaCheckout } }] } }) + '\n';
  const qaResult = path => JSON.stringify({ type: 'message', message: { role: 'toolResult', toolName: 'fight_project',
    toolCallId: 'qa-up', isError: false, details: { ok: true, checkout: path, action: 'up' } } }) + '\n';
  writeFileSync(qaWorker.logged, qaWorker.header + qaUp + qaResult(qaCheckout));
  const { dispatch, settled } = settle('engineer-02', adopted, { branch, head: adopted, edits: revisionSnapshot(checkout).digest });
  await initial.close();

  const corrected = join(dirname(cwd), 'corrected install'), latest = join(dirname(cwd), 'latest install');
  for (const source of [original.source, corrected, latest]) {
    mkdirSync(join(source, 'docs/engineering'), { recursive: true });
    mkdirSync(join(source, 'bin'), { recursive: true });
    writeFileSync(join(source, 'docs/engineering/PROJECT_ENVIRONMENTS.md'), source);
  }
  const executable = join(corrected, 'bin/project'), registry = join(corrected, 'var/projects.json');
  writeFileSync(join(original.source, 'bin/project'), '#!/bin/sh\nexit 3\n');
  chmodSync(join(original.source, 'bin/project'), 0o700);
  const latestCommand = join(latest, 'bin/project');
  writeFileSync(executable, 'Controlled corrected command', { mode: 0o700 });
  writeFileSync(latestCommand, 'Controlled latest command', { mode: 0o700 });
  mkdirSync(dirname(registry));
  writeFileSync(registry, JSON.stringify({ target: cwd }));
  let allocation = 'unallocated';
  const probes = [];
  const originalMustNotRun = () => assert.fail('The legacy command cannot handle the allocation probe');
  const inspectAllocation = (args, { env }) => {
    assert.deepEqual(args, ['target', 'allocation', task]);
    assert.equal(env.FIGHT_PROJECT_ROOT, cwd);
    assert.equal(env.FIGHT_PROJECT_CHECKOUT, checkout);
    assert.equal(env.FIGHT_PROJECT_BRANCH, branch);
    const installation = env.FIGHT_PROJECT_INSTALLATION;
    probes.push(installation);
    assert.ok([original.installation, corrected].includes(installation));
    assert.equal(env.FIGHT_INGRESS_SUPPLIER ?? installation, original.installation);
    const resolved = JSON.parse(registration(cwd, { env }).stdout);
    const diagnostic = resolved.slug !== 'target' ? 'Project registration differs from the original assignment' :
      allocation === 'uncertain' ? 'Cannot inspect the original Docker engine' : '';
    return { code: diagnostic ? 1 : 0, diagnostic,
      report: { slug: 'target', task, action: 'allocation', checkout, completed: diagnostic ? [] : [allocation] } };
  };
  mockProjectExecutor(t, new Map([[original.command, originalMustNotRun], [realpathSync(original.command), originalMustNotRun],
    [executable, inspectAllocation], [latestCommand, inspectAllocation]]));
  const config = join(original.installation, 'var/project-installations.json');
  writeFileSync(config, JSON.stringify({ pilots: { 'other-project': { source: corrected } } }));
  assert.equal(projectLifecycle(cwd, { isolatedBuild: true }).command, original.command, 'Only the named pilot uses B');
  writeFileSync(config, JSON.stringify({ pilots: { target: { source: corrected, registration: corrected } } }));
  assert.equal(projectLifecycle(cwd, { isolatedBuild: true }).command, executable);
  assert.equal(projectLifecycle(cwd).command, original.command, 'Standalone Work stays on A');
  const before = [...initial.entries], decisionType = 'fight-build-project-switch-v1';
  const reopen = async (entries = before) => {
    const pi = await adapter(cwd, entries, initial.sessionId);
    pi.ui.confirm = async () => assert.fail('Ordinary resume does not confirm installation selection');
    return pi;
  };
  const retained = async () => {
    const pi = await reopen();
    assert.equal((await pi.input(build)).action, 'transform', pi.notices.at(-1));
    assert.equal(pi.entries.at(-1).data.project.command, original.command);
    assert.equal(pi.entries.some(entry => entry.customType === decisionType), false);
    await pi.close();
  };
  writeFileSync(logged, header + inspected('up'));
  await retained();
  assert.deepEqual(probes, [], 'An interrupted runtime effect stays bound without a new probe');
  writeFileSync(logged, header + inspected('status'));
  writeFileSync(qaWorker.logged, qaWorker.header + qaUp + qaResult(checkout));
  await retained();
  assert.deepEqual(probes, [], 'A mismatched result does not settle a QA lifecycle call');
  writeFileSync(qaWorker.logged, qaWorker.header + qaUp + qaResult(qaCheckout));
  allocation = 'allocated';
  await retained();
  assert.deepEqual(probes.splice(0), [original.installation], 'Stopped or recovering native allocation pins A');

  const pi = await reopen();
  allocation = 'uncertain';
  assert.equal((await pi.input(build)).action, 'handled');
  assert.match(pi.notices.at(-1), /Cannot inspect the original Docker engine.*saved selection is unchanged/);
  allocation = 'unallocated';
  writeFileSync(registry, JSON.stringify({ different: cwd }));
  assert.equal((await pi.input(build)).action, 'handled');
  assert.match(pi.notices.at(-1), /registration differs/);
  writeFileSync(registry, JSON.stringify({ target: cwd }));

  pi.append(attemptType, { ...dispatch, attempt: join(run, 'engineer-03') });
  await pi.input(build);
  assert.match(pi.notices.at(-1), /Cannot verify that the engineer attempt .*engineer-03 settled/);
  pi.entries.pop();
  const receipt = join(settled.attempt, 'sdk-outcome.json');
  writeFileSync(receipt, JSON.stringify({ ...settled, id: randomUUID() }));
  pi.save();
  await pi.input(build);
  assert.match(pi.notices.at(-1), /saved stage outcomes disagree with Pi history/);
  writeFileSync(receipt, JSON.stringify(settled));
  const dispatched = pi.entries.find(entry => entry.data === dispatch);
  dispatched.data = { ...dispatch, requestDigest: '0'.repeat(64) };
  pi.save();
  await pi.input(build);
  assert.match(pi.notices.at(-1), /outcome does not match its dispatch/);
  dispatched.data = dispatch;
  pi.save();
  assert.deepEqual(pi.entries, before);

  const index = git(checkout, 'rev-parse', '--git-path', 'index');
  const indexBefore = readFileSync(index), snapshot = revisionSnapshot(checkout);
  probes.length = 0;
  const selected = await pi.input(build);
  assert.equal(selected.action, 'transform', pi.notices.at(-1));
  assert.deepEqual(probes, [original.installation, corrected]);
  const saved = pi.entries.find(entry => entry.customType === decisionType);
  assert.equal(saved.data.edits, snapshot.digest);
  assert.equal(saved.data.to.command, executable);
  assert.equal(saved.data.reason, 'managed pilot for target');
  assert.equal(pi.entries.at(-1).data.project.command, executable);
  assert.deepEqual(pi.entries.slice(0, before.length), before);
  assert.deepEqual(readFileSync(index), indexBefore);
  assert.deepEqual(revisionSnapshot(checkout), snapshot);
  await pi.close();

  rmSync(config);
  const resumed = await reopen(pi.entries);
  const recovery = await resumed.input(build);
  assert.equal(recovery.action, 'transform', resumed.notices.at(-1));
  assert.equal((await resumed.input(build)).action, 'transform');
  assert.match(recovery.text, /0 used, 5 approved/);
  assert.ok(recovery.text.includes(executable));
  assert.ok(recovery.text.includes(adopted));
  assert.deepEqual(resumed.entries.filter(entry => entry.customType === attemptType), before.filter(entry => entry.customType === attemptType));
  assert.deepEqual(resumed.entries.filter(entry => entry.customType === scope.customType), [scope]);
  assert.deepEqual(resumed.entries.filter(entry => entry.customType === saved.customType), [saved]);
  assert.deepEqual(readFileSync(index), indexBefore);
  assert.deepEqual(revisionSnapshot(checkout), snapshot);
  const spawn = childProcess.spawnSync;
  const native = t.mock.method(childProcess, 'spawnSync', (file, args, options) => file === executable && args?.[0] === '--registration'
    ? { status: 1, stderr: 'Duplicate or invalid project map entry', stdout: '' } : spawn(file, args, options));
  syncBuiltinESMExports();
  try {
    assert.equal((await resumed.input(build)).action, 'handled');
    assert.match(resumed.notices.at(-1), /Confirmed fight-project selection unavailable:.*Duplicate or invalid project map entry/);
    assert.deepEqual(resumed.entries.filter(entry => entry.customType === saved.customType), [saved]);
  } finally { native.mock.restore(); syncBuiltinESMExports(); }
  await resumed.close();

  writeFileSync(config, JSON.stringify({ pilots: { target: { source: latest, registration: corrected } } }));
  const neverAllocated = await reopen([...resumed.entries]);
  assert.equal((await neverAllocated.input(build)).action, 'transform', neverAllocated.notices.at(-1));
  assert.deepEqual(neverAllocated.entries.filter(entry => entry.customType === decisionType).map(entry => entry.data.to.command),
    [executable, latestCommand]);
  await neverAllocated.close();
  const continued = await reopen(resumed.entries);
  continued.save();
  const settledUp = JSON.stringify({ type: 'message', message: { role: 'toolResult', toolName: 'fight_project',
    toolCallId: 'up-1', isError: false, details: { ok: true, checkout, action: 'up' } } }) + '\n';
  const started = inspected('up').replace('"type":"toolCall"', '"type":"toolCall","id":"up-1"');
  writeFileSync(logged, header + started + settledUp);
  allocation = 'allocated';
  assert.equal((await continued.input(build)).action, 'transform', continued.notices.at(-1));
  assert.deepEqual(continued.entries.filter(entry => entry.customType === decisionType), [saved]);
  allocation = 'unallocated';
  writeFileSync(logged, header + started);
  assert.equal((await continued.input(build)).action, 'transform', continued.notices.at(-1));
  assert.deepEqual(continued.entries.filter(entry => entry.customType === decisionType), [saved], 'An unconfirmed effect keeps B');
  writeFileSync(logged, header + started + settledUp + inspected('stop'));
  assert.equal((await continued.input(build)).action, 'transform', continued.notices.at(-1));
  const choices = continued.entries.filter(entry => entry.customType === decisionType);
  assert.equal(choices.length, 2, 'Verified absence after settled runtime work does not pin B');
  assert.deepEqual(choices[0], saved);
  assert.deepEqual(choices[1].data.from, saved.data.to);
  assert.equal(choices[1].data.to.command, latestCommand);
  assert.deepEqual(readFileSync(index), indexBefore);
  assert.deepEqual(revisionSnapshot(checkout), snapshot);
  await continued.close();
  const repeated = await reopen(continued.entries);
  assert.equal((await repeated.input(build)).action, 'transform', repeated.notices.at(-1));
  assert.deepEqual(repeated.entries.filter(entry => entry.customType === decisionType), choices);
  await repeated.close();
});

test('Build binds main only when selected explicitly and preserves it on resume', async t => {
  const cwd = gitFixture(t), command = '/skill:build ' + task;
  const initial = await adapter(cwd);
  const bind = command + ' --checkout "' + cwd + '"';
  assert.equal((await initial.input(bind)).action, 'transform');
  const facts = initial.entries.find(e => e.customType === 'fight-build-intake-v1').data;
  assert.equal(facts.project.main, true);
  assert.equal(facts.requestedCheckout, cwd);
  assert.equal(initial.entries.at(-1).data.checkout, cwd);
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain').split('worktree ').length, 2);
  await initial.close();
  const pi = await adapter(cwd, initial.entries, initial.sessionId);
  const head = git(cwd, 'rev-parse', 'HEAD');
  writeFileSync(join(facts.run, 'ledger.md'), '- Prepared start: ' + JSON.stringify({ checkout: cwd, branch, head, repairLimit: 7, repairsUsed: 0 }));
  writeFileSync(join(facts.run, 'context.md'), 'Consumer project');
  const resumed = await pi.input(command);
  assert.equal(resumed.action, 'transform', pi.notices.at(-1));
  assert.match(resumed.text, /7 approved/);
  assert.equal(pi.entries.at(-1).data.checkout, cwd);
  await pi.close();
});

test('Past tool calls do not permit changing a reserved isolated Build to main', async t => {
  const cwd = gitFixture(t), pi = await adapter(cwd), command = '/skill:build ' + task;
  assert.equal((await pi.input(command)).action, 'transform');
  pi.entries.push({ type: 'message', message: { role: 'assistant', content: [{ type: 'toolCall', name: 'write' }] } });
  const before = [...pi.entries];
  assert.equal((await pi.input(command + ' --checkout ' + cwd)).action, 'handled');
  assert.deepEqual(pi.entries, before);
  assert.equal((await pi.input(command)).action, 'transform');
  await pi.close();
});

test('Published Build recovers across empty selections and confirms only unchanged pending Engineer edits', async t => {
  const cwd = gitFixture(t, false), command = '/skill:build ' + task;
  const pr = 'https://github.com/fixture/target/pull/1', head = git(cwd, 'rev-parse', 'HEAD');
  const publication = { pr, branch, baseBranch: 'develop', head };
  const remote = join(dirname(cwd), 'remote.git');
  git(cwd, 'init', '--bare', remote);
  git(cwd, 'push', remote, `${head}:refs/heads/${branch}`, `${head}:refs/heads/develop`);
  let isDraft = false;
  const execute = execFileSync;
  const mock = t.mock.method(childProcess, 'execFileSync', (name, args, ...rest) => {
    if (name === 'gh') return JSON.stringify([{ url: pr, title: task, state: 'OPEN', isCrossRepository: false,
      headRefName: branch, headRefOid: head, baseRefName: 'develop', isDraft }]);
    if (name === 'git' && args[2] === 'ls-remote') return execute(name, args.map(arg => arg === 'origin' ? remote : arg), ...rest);
    return execute(name, args, ...rest);
  });
  syncBuiltinESMExports();
  t.after(() => { mock.mock.restore(); syncBuiltinESMExports(); });
  git(cwd, 'remote', 'set-url', 'origin', 'git@github.com:fixture/target.git');
  const pi = await adapter(cwd);
  const run = reserveBuild(pi, cwd);
  const checkout = join(cwd, '.runs/worktrees/linked');
  git(cwd, 'worktree', 'add', '-b', branch, checkout);
  const facts = { checkout, branch, head, repairsUsed: 0, repairLimit: 5 };
  const context = join(run, 'context.md');
  mkdirSync(run, { recursive: true });
  writeFileSync(context, 'Original context');
  writeFileSync(join(run, 'ledger.md'), '- Prepared start: ' + JSON.stringify(facts));
  for (const role of ['land', 'engineer']) {
    const attempt = join(run, role);
    mkdirSync(attempt);
    const dispatch = { ...facts, role, workflow: 'build', task, parent: pi.sessionId, context, attempt, base: cwd,
      repair: false, ...(role === 'engineer' && { revisionPublication: publication }) };
    if (role === 'engineer') rmSync(join(checkout, '.gitignore'));
    const outcome = { ...dispatch, state: 'completed', executionSettled: true, admitted: true,
      session: randomUUID(), upstreamStatus: 'completed', acceptance: false, reason: null,
      ...(role === 'land' ? { publication } : { settledCandidate: { branch, head, edits: revisionSnapshot(checkout).digest } }) };
    writeFileSync(join(attempt, 'sdk-outcome.json'), JSON.stringify(outcome));
    pi.append('fight-build-sdk-attempt-v1', { ...dispatch, executionSettled: false });
    pi.append('fight-build-sdk-attempt-v1', outcome);
    if (role === 'land') {
      isDraft = true;
      const before = pi.entries.filter(entry => entry.customType === 'fight-build-sdk-attempt-v1');
      assert.deepEqual(await pi.input(command + ' --revise Fix the title on this PR'), { action: 'handled' });
      assert.match(pi.notices.at(-1), /needs verified ready delivery/);
      const resume = await pi.input(command);
      assert.equal(resume.action, 'transform', pi.notices.at(-1));
      assert.match(resume.text, /make the same PR .* ready/);
      assert.match(resume.text, /Do not commit, push, create a PR/);
      assert.deepEqual(pi.entries.filter(entry => entry.customType === 'fight-build-sdk-attempt-v1'), before);
      isDraft = false;
    }
  }
  const syncRun = join(dirname(run), 'different-sync-run');
  const syncAttempt = join(syncRun, 'land');
  mkdirSync(syncAttempt, { recursive: true });
  const sync = { ...facts, task, parent: pi.sessionId, base: cwd, workflow: 'sync', role: 'land',
    context: join(syncRun, 'context.md'), attempt: syncAttempt, state: 'completed', executionSettled: true };
  writeFileSync(join(syncAttempt, 'sdk-outcome.json'), JSON.stringify(sync));
  pi.append('fight-build-sdk-attempt-v1', sync);
  const empty = { sessionId: pi.sessionId, role: 'qa', launcher: null, skill: 'build', taskId: null, checkout: cwd, mode: 'default' };
  pi.append('fight-workflow-role-v3', empty);
  pi.append('fight-workflow-role-v3', empty);
  await pi.close();
  const resumed = await adapter(cwd, pi.entries, pi.sessionId);
  const deleted = join(checkout, '.gitignore'), pending = join(checkout, 'change.txt');
  const revise = command + ' --revise Continue the saved changes';
  const beforeStatus = { entries: [...resumed.entries], workflow: (await resumed.status()).workflow };
  assert.deepEqual(await resumed.input(command), { action: 'handled' });
  assert.ok([pr, head, '.gitignore'].every(fact => resumed.notices.at(-1).includes(fact)));
  assert.deepEqual({ entries: resumed.entries, workflow: (await resumed.status()).workflow }, beforeStatus);
  resumed.ui.confirm = async (_title, message) => {
    assert.match(message, /match the last settled Engineer revision/);
    assert.match(message, /\.gitignore/);
    return false;
  };
  assert.deepEqual(await resumed.input(revise), { action: 'handled' });
  assert.match(resumed.notices.at(-1), /Revision paused/);
  resumed.ui.confirm = async () => { writeFileSync(pending, 'new edit'); return true; };
  assert.deepEqual(await resumed.input(revise), { action: 'handled' });
  assert.match(resumed.notices.at(-1), /Pending local edits differ|changed during confirmation/);
  rmSync(pending);
  resumed.ui.confirm = async () => true;
  const result = await resumed.input(revise);
  assert.equal(result.action, 'transform', resumed.notices.at(-1));
  assert.match(result.text, /confirmed the pending edits/);
  assert.match(result.text, /0 used, 5 approved/);
  assert.equal(existsSync(deleted), false);
  assert.equal(existsSync(pending), false);
  const { checkPublicationStage } = await import('../src/build/repair-owner.mjs');
  const request = { ...facts, task, base: cwd, context, workflow: 'build', role: 'engineer', repair: false };
  assert.equal(checkPublicationStage(resumed.ctx, request, resumed.entries).continueEdits, true);
  writeFileSync(pending, 'changed after confirmation');
  assert.throws(() => checkPublicationStage(resumed.ctx, request, resumed.entries), /changed after confirmation|Pending local edits differ/);
  assert.equal(resumed.entries.filter(e => e.customType === 'fight-build-sdk-attempt-v1').length, 5);
  await resumed.close();
});

const unrelatedDecision = decision => '- Cleanup decision: ' + JSON.stringify({ decision, evidence: 'land.md', limits: [] }) + '\n';

function ordinaryBuildLedger(facts) {
  return `# Build ${task}\n\n` +
    `- Request: \`/skill:build ${task}\`. Implement the approved TASK and deliver one ready PR after independent Review and applicable QA. No merge, force push, release, deployment or unrelated work.\n` +
    `- Prepared start: ${JSON.stringify(facts)}\n` +
    '- Publication base: develop.\n- TASK is ready-for-agent, standalone and unblocked.\n' +
    '- Engineer, Reviewer, QA and Land pins: configured model, medium.\n' +
    '- Repairs: 0 used of 5. Engineer settled and Work handed off; no publication.\n' +
    '- Canonical Work/Land handoffs: work.md and land.md.\n';
}

test('Simplify resumes a completed local candidate without resetting the Build or its limits', async t => {
  const cwd = gitFixture(t, false), build = `/skill:build ${task}`;
  let pi = await adapter(cwd);
  const run = reserveBuild(pi, cwd);
  const checkout = join(cwd, '.runs/worktrees/local'), context = join(run, 'context.md');
  git(cwd, 'worktree', 'add', '-b', branch, checkout);
  const base = git(checkout, 'rev-parse', 'HEAD');
  const facts = { checkout, branch, head: base, repairLimit: 5, repairsUsed: 0 };
  const ledgerPath = join(run, 'ledger.md');
  const prepared = ordinaryBuildLedger(facts);
  const legacy = prepared + '- Operator request: Fix locally, no PR.\n';
  const ledger = prepared + '- Operator limit: no push\n';
  writeFileSync(ledgerPath, legacy);
  writeFileSync(context, 'Controlled local context');
  const commit = (contents, message) => {
    writeFileSync(join(checkout, 'change'), contents);
    git(checkout, 'add', 'change');
    git(checkout, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', message);
    return git(checkout, 'rev-parse', 'HEAD');
  };
  const head = commit('original scaffolding\n', 'Original implementation');
  const stage = { ...facts, task, role: 'engineer', workflow: 'build', parent: pi.sessionId, repair: false, base: cwd, context };
  const settle = (name, input, output, edits = null, extra = {}) => {
    const attempt = join(run, name);
    mkdirSync(attempt);
    const row = { ...stage, attempt, head: input, session: randomUUID(), admitted: true, executionSettled: true,
      state: 'completed', settledCandidate: { branch, head: output, edits }, ...extra };
    pi.append('fight-build-sdk-attempt-v1', row);
    writeFileSync(join(attempt, 'sdk-outcome.json'), JSON.stringify(row));
  };
  settle('work', base, head);
  pi.append('fight-workflow-role-v3', { sessionId: pi.sessionId, launcher: null, role: 'reviewer', taskId: task, checkout, skill: 'simplify' });
  await pi.close();
  pi = await adapter(cwd, pi.entries, pi.sessionId);
  assert.equal((await pi.status()).workflow.skill, 'audit-simplify');
  const prior = [...pi.entries];
  await pi.input('/skill:audit-simplify');
  assert.deepEqual(pi.entries, prior);
  assert.equal((await pi.status()).workflow.effect, 'inspect');
  const hold = await pi.input('/skill:simplify');
  assert.equal(hold.action, 'transform');
  assert.match(hold.text, /read-only resolution/);
  assert.deepEqual(pi.entries, prior);
  assert.equal(existsSync(join(run, '../active')), false);
  const prose = prepared.replace(/^- Request: .*$/m, '- Request: Implement the approved task and open one ready PR after independent Review and QA.');
  writeFileSync(ledgerPath, prose);
  const input = await pi.input('/skill:simplify');
  assert.match(input.text, /call fight_continue_simplify now/);
  assert.deepEqual(pi.entries, prior);
  assert.equal(existsSync(join(run, '../active')), false);
  await pi.input('/skill:ask'); // Another interactive turn cannot spend the earlier request.
  await assert.rejects(pi.call('fight_continue_simplify'), /No matching interactive Simplify request/);
  await pi.input('/skill:simplify');
  writeFileSync(ledgerPath, prose + '- Operator limit: no push\n');
  await assert.rejects(pi.call('fight_continue_simplify'), /changed during interpretation/);
  assert.deepEqual(pi.entries, prior);
  assert.equal(existsSync(join(run, '../active')), false);
  writeFileSync(ledgerPath, prose);
  await pi.input('/skill:simplify');
  const cleanup = (await pi.call('fight_continue_simplify')).content[0].text;
  assert.match(cleanup, /fresh Engineer.*repair: false/);
  assert.doesNotMatch(cleanup, /Publication is excluded/);
  assert.ok(cleanup.includes(head));
  assert.equal(readFileSync(ledgerPath, 'utf8'), prose);
  assert.deepEqual(pi.entries.slice(0, prior.length), prior);
  const { checkSimplifyStage } = await import('../src/build/simplify.mjs');
  assert.throws(() => checkSimplifyStage(pi.entries, { ...stage, role: 'reviewer', head }, () => {}), /fresh Engineer/);
  const { recordedSimplifyLimits } = await import('../src/build/repair-owner.mjs');
  const limits = () => recordedSimplifyLimits(ledgerPath, task, pi.entries);
  assert.equal(checkSimplifyStage(pi.entries, { ...stage, head }, () => {}, false, limits), true);
  writeFileSync(ledgerPath, legacy);
  assert.throws(() => checkSimplifyStage(pi.entries, { ...stage, head }, () => {}, false, limits), /recorded operator authority is unresolved/);
  writeFileSync(ledgerPath, ledger);
  settle('noop', head, head);
  await pi.close();
  pi = await adapter(cwd, pi.entries, pi.sessionId);
  const checkpoint = [...pi.entries];
  assert.deepEqual(await pi.input(build), { action: 'handled' });
  assert.match(pi.notices.at(-1), /No cleanup commit/);
  assert.deepEqual(pi.entries, checkpoint);
  assert.throws(() => checkSimplifyStage(pi.entries, { ...stage, head }, () => {}), /unchanged candidate/);
  writeFileSync(join(checkout, 'unrelated'), 'preserve');
  assert.deepEqual(await pi.input(`/skill:simplify ${task}`), { action: 'handled' });
  assert.match(pi.notices.at(-1), /pending edits|checkout changed|Reconcile/i);
  assert.equal(readFileSync(join(checkout, 'unrelated'), 'utf8'), 'preserve');
  rmSync(join(checkout, 'unrelated'));
  writeFileSync(ledgerPath, prepared);
  const next = await pi.input(`/skill:simplify ${task}`);
  assert.equal(next.action, 'transform', pi.notices.at(-1));
  assert.match(next.text, /fresh Engineer.*repair: false/);
  assert.equal(checkSimplifyStage(pi.entries, { ...stage, head }, () => {}), true);
  const revised = commit('original\n', 'Remove scaffolding');
  settle('cleanup', head, revised);
  writeFileSync(ledgerPath, prepared + '- Engineer settled with cleanup; checks are in work.md.\n');
  await pi.close();
  pi = await adapter(cwd, pi.entries, pi.sessionId);
  const resumed = await pi.input(build);
  assert.equal(resumed.action, 'transform', pi.notices.at(-1));
  assert.match(resumed.text, /Continue only unfinished effects/);
  assert.throws(() => checkSimplifyStage(pi.entries, { ...stage, role: 'qa', head: revised }, () => {}), /fresh independent Review/);
  assert.equal(checkSimplifyStage(pi.entries, { ...stage, role: 'reviewer', head: revised }, () => {}, false, limits), true);
  const session = randomUUID();
  settle('review', revised, revised, null, { role: 'reviewer', session,
    reportObservation: { changed: true, candidate: revised, ownerSession: session } });
  const land = () => checkSimplifyStage(pi.entries, { ...stage, role: 'land', head: revised }, () => {}, false, limits);
  assert.equal(land(), true);
  writeFileSync(ledgerPath, legacy);
  assert.throws(land, /recorded operator authority is unresolved/);
  const readingDecision = '- Operator request: Keep the language plain.';
  for (const limitation of [
    '- Operator limit: Keep this cleanup local; do not push.',
    '- Operator request: Engineer can prepare a local commit, but publication is prohibited.',
  ]) {
    writeFileSync(ledgerPath, `${prepared}${readingDecision}\n${unrelatedDecision(readingDecision)}${limitation}\n`);
    assert.throws(land, /recorded operator authority is unresolved/);
    writeFileSync(ledgerPath, `${prepared}${limitation}\n`);
    assert.throws(land, /recorded operator authority is unresolved/);
    assert.match((await pi.input(build)).text, /read-only resolution/);
  }
  writeFileSync(ledgerPath, ledger);
  assert.throws(land, /local only/);
  writeFileSync(ledgerPath, prepared);
  assert.equal(land(), true);
  const localOnly = await pi.input(`/skill:simplify ${task} --no-push`);
  assert.equal(localOnly.action, 'transform', pi.notices.at(-1));
  assert.match(localOnly.text, /Publication is excluded/);
  assert.equal(readFileSync(ledgerPath, 'utf8'), prepared);
  assert.throws(land, /local only/);
  writeFileSync(ledgerPath, ledger);
  assert.equal(pi.entries.filter(entry => entry.customType === 'fight-build-simplify-v1').length, 3);
  assert.deepEqual(pi.entries.slice(0, prior.length), prior);
  assert.equal(readFileSync(join(run, 'ledger.md'), 'utf8'), ledger);
  assert.equal(git(checkout, 'rev-parse', 'HEAD^'), head);
  await pi.close();
});

for (const simplifyProse of [false, true]) test(simplifyProse ?
  'Simplify interprets an ordinary request before restoring the exact open PR' :
  'A full explicit revision restores a retired open-PR checkout in the same Build', async t => {
  const cwd = gitFixture(t, false), command = '/skill:build ' + task;
  const remote = join(dirname(cwd), 'remote.git'), url = 'git@github.com:fixture/target.git';
  git(cwd, 'init', '--bare', '-b', 'develop', remote);
  git(cwd, 'remote', 'set-url', 'origin', url);
  git(cwd, 'config', `url.${remote}.insteadOf`, url);
  const checkout = join(cwd, '.runs/worktrees/retired');
  git(cwd, 'worktree', 'add', '-b', branch, checkout);
  const head = git(cwd, 'rev-parse', 'HEAD'), pr = 'https://github.com/fixture/target/pull/1';
  git(cwd, 'push', 'origin', branch);
  git(cwd, 'worktree', 'remove', checkout);
  git(cwd, 'branch', '-D', branch);
  const declaration = join(cwd, '.config/fight-worktree-layout');
  mkdirSync(dirname(declaration));
  writeFileSync(declaration, 'sibling-v1\n');
  const publication = { pr, branch, head, baseBranch: 'develop' };
  let advertised = head, prState = 'OPEN', loseAllocationResult = false, competingPR = false;
  const observations = [];
  const commandPath = join(cwd, 'bin/fight-project'), spawn = childProcess.spawnSync;
  const slot = join(dirname(cwd), '.worktrees/target/source/native-selected-restoration');
  const allocation = t.mock.method(childProcess, 'spawnSync', (file, args, options) => {
    if (file !== commandPath) return spawn(file, args, options);
    assert.deepEqual(args, ['fixture', 'worktree', task]);
    const env = options.env;
    assert.equal(options.cwd, cwd);
    assert.equal(env.FIGHT_PROJECT_ROOT, cwd);
    assert.equal(env.FIGHT_PROJECT_BRANCH, branch);
    assert.equal(env.FIGHT_PROJECT_BASE_OID, head);
    assert.equal(env.FIGHT_PROJECT_RETIRE_OID, undefined);
    assert.equal(env.FIGHT_PROJECT_CHECKOUT, undefined); // The installed command selects the restoration path.
    const rows = git(cwd, 'worktree', 'list', '--porcelain').split('\n\n');
    const holder = rows.find(row => row.includes(`branch refs/heads/${branch}`));
    const registered = holder?.startsWith(`worktree ${slot}\n`);
    const diagnostic = holder && !registered ? 'Selected slot has a different Git assignment' :
      existsSync(slot) && !registered ? 'Unregistered original source path retained' : '';
    if (!diagnostic && !registered) git(cwd, 'worktree', 'add', '-b', branch, slot, head);
    if (loseAllocationResult) throw Error('Lost installed allocation response');
    return { status: diagnostic ? 1 : 0, stderr: diagnostic, stdout: JSON.stringify({ slug: 'fixture', action: 'worktree', task,
      ...(diagnostic ? { completed: [] } : { checkout: slot, completed: ['checkout_ready'] }) }) };
  });
  const exec = execFileSync;
  const mock = t.mock.method(childProcess, 'execFileSync', (name, args, ...rest) => {
    assert.notEqual(name, join(cwd, 'bin/runtime'), 'Do not infer retirement from Docker inventory');
    if (name === 'gh') {
      if (advertised === undefined) throw Error('Controlled forge outage');
      const row = { url: pr, title: task, state: prState, isCrossRepository: false,
        headRefName: branch, headRefOid: advertised, baseRefName: 'develop', isDraft: false,
        mergeCommit: prState === 'MERGED' ? { oid: head } : null };
      observations.push(args[1]);
      return JSON.stringify(args[1] === 'view' ? row : competingPR ?
        [{ ...row, url: pr + '2', state: 'OPEN', mergeCommit: null }] : prState === 'OPEN' ? [row] : []);
    }
    // GitHub identity is controlled; the Git transport uses the disposable bare remote.
    if (name === 'git' && args[2] === 'remote' && args[3] === 'get-url' && args.at(-1) === 'origin') return url + '\n';
    return exec(name, args, ...rest);
  });
  syncBuiltinESMExports();
  t.after(() => { allocation.mock.restore(); mock.mock.restore(); syncBuiltinESMExports(); });
  let pi = await adapter(cwd);
  const run = reserveBuild(pi, cwd);
  const attempt = join(run, 'land'), context = join(run, 'context.md');
  mkdirSync(attempt);
  mkdirSync(join(cwd, 'harness/pi'), { recursive: true });
  writeFileSync(join(cwd, 'harness/pi/package.json'), '{"name":"@fight/agent-os-pi"}\n');
  git(cwd, 'add', 'harness/pi/package.json');
  git(cwd, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Identify fixture runtime owner');
  const facts = { checkout, branch, head, repairsUsed: 0, repairLimit: 5 };
  writeFileSync(context, 'Original context');
  writeFileSync(join(run, 'ledger.md'), ordinaryBuildLedger(facts) + '- Land handoff: land.md\n');
  const land = { ...facts, task, workflow: 'build', role: 'land', base: cwd, context, attempt, parent: pi.sessionId,
    state: 'completed', executionSettled: true, admitted: true, session: randomUUID(), upstreamStatus: 'completed',
    acceptance: false, reason: null, publication,
    project: { slug: 'fixture', installation: cwd, command: commandPath, supplier: null },
    projectRetirement: { slug: 'fixture', task, action: 'down', checkout, ok: true, completed: ['source_retired'] } };
  writeFileSync(join(attempt, 'sdk-outcome.json'), JSON.stringify(land));
  pi.append('fight-build-sdk-attempt-v1', land);
  await pi.input('/skill:land TASK-79112');
  await pi.close();
  pi = await adapter(cwd, pi.entries, pi.sessionId);
  const before = [...pi.entries], registrations = git(cwd, 'worktree', 'list', '--porcelain');
  const { prepareStage, runStage } = await import('../src/build/stages.mjs');
  const { stageBinding: boundStage } = await import('../src/build/authority.mjs');
  const model = { provider: 'fixture', id: 'fixture' };
  const ctx = { modelRegistry: { find: () => model }, getSystemPrompt: () => 'Controlled fixture instructions' };
  const refusedType = 'fight-build-sdk-attempt-v1';
  const dispatchFor = restored => ({ ...facts, checkout: restored, task, base: cwd, context, workflow: 'build', role: 'engineer', repair: false,
    record: join(restored, 'planning/tasks/79111-TASK.md'), provider: model.provider, model: model.id, thinking: 'off', timeout: 10 });
  const workers = new Map();
  const registry = { capabilities: { beforeSessionStart: true, boundRootSession: true }, hasRunning: () => false,
    backgroundCapacity: () => 4, getRecord: id => workers.get(id), spawn(_pi, _ctx, _agent, _prompt, options) {
      const sdk = { id: randomUUID(), rootSessionId: pi.sessionId, status: 'running' };
      workers.set(sdk.id, sdk);
      sdk.promise = Promise.resolve().then(() => {
        advertised = 'f'.repeat(40);
        assert.throws(() => options.beforeSessionStart(undefined, options.signal), /stage-publication-changed/);
        sdk.status = 'error';
      });
      return sdk.id;
    } };
  if (simplifyProse) {
    const ledger = join(run, 'ledger.md'), refs = git(remote, 'show-ref');
    const prose = readFileSync(ledger, 'utf8').replace(/^- Request: .*$/m, '- Request: Implement the approved task and open one ready PR after independent Review and QA.');
    writeFileSync(ledger, prose);
    pi.ui.confirm = async () => assert.fail('No repeat approval for a resolved decision');
    assert.match((await pi.input('Simplify the PR we just opened.')).text, /call fight_continue_simplify now/);
    assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
    assert.deepEqual(pi.entries, before);
    assert.match((await pi.call('fight_continue_simplify')).content[0].text, /fresh Engineer.*repair: false/);
    assert.deepEqual(state((await pi.status()).workflow.checkout), [head, branch, '']);
    assert.deepEqual(pi.entries.slice(0, before.length), before);
    assert.equal(git(remote, 'show-ref'), refs);
    assert.equal(readFileSync(ledger, 'utf8'), prose);
    const restored = (await pi.status()).workflow.checkout;
    const unchanged = await runEngineer(pi, { ...dispatchFor(restored), attempt: join(run, 'simplify-engineer') }, true);
    assert.deepEqual([unchanged.admitted, unchanged.state, unchanged.settledCandidate], [true, 'completed', { head, branch, edits: null }]);
    const { resolveBuild } = await import('../src/build/repair-owner.mjs');
    const decide = simplify => resolveBuild({ cwd, task, current: pi.sessionId, simplify, find: () => pi.ctx.sessionManager.getSessionFile() });
    const entries = [...pi.entries], restoredRegistrations = git(cwd, 'worktree', 'list', '--porcelain');
    for (const simplify of [false, true]) {
      observations.length = 0;
      const result = await decide(simplify);
      assert.deepEqual([result.cleanNoOp, result.publication.pr, result.retirementPending], [true, pr, true]);
      assert.equal(observations.length, 1, 'Read the exact open PR once per decision');
    }
    prState = 'MERGED';
    observations.length = 0;
    assert.equal((await decide(false)).merged.pr, pr);
    assert.deepEqual(observations.sort(), ['list', 'view']);
    competingPR = true;
    await assert.rejects(decide(false), /competing open PR/);
    assert.deepEqual(pi.entries, entries);
    assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), restoredRegistrations);
    assert.equal(git(remote, 'show-ref'), refs);
    await pi.close();
    return;
  }
  assert.deepEqual(await pi.input(command), { action: 'handled' });
  assert.match(pi.notices.at(-1), /Retirement verified/);
  assert.equal((await pi.status()).workflow.taskId, 'TASK-79112');
  assert.deepEqual(pi.entries, before);
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
  assert.equal(git(cwd, 'branch', '--list', branch), '');
  for (const state of ['CLOSED', 'MERGED']) {
    prState = state;
    const result = await pi.input(`/skill:simplify ${pr}`);
    if (state === 'CLOSED') {
      assert.deepEqual(result, { action: 'handled' });
      assert.match(pi.notices.at(-1), /closed without a verified merge/);
    } else {
      assert.equal(result.action, 'transform', pi.notices.at(-1));
      assert.match(result.text, /use a linked follow-up, not a reopening/);
      assert.ok(result.text.includes(pr));
      const ledger = join(run, 'ledger.md'), original = readFileSync(ledger, 'utf8');
      const history = original.replace(/^- Request: .*$/m,
        `- Original request: ${command}. Run Work, independent Review and QA, and Land a ready PR after acceptance. No merge, release or deployment.`) +
        `- Stage 01 Engineer settled; clean candidate \`${head}\`. Work records the checks.\n` +
        `- Stage 04 Land settled, published [the ready PR](${pr}). Land retired the checkout. No merge, release or deployment.\n` +
        '- Operator limit: no push\n';
      writeFileSync(ledger, history);
      assert.match((await pi.input(`/skill:simplify ${pr}`)).text, /call fight_continue_simplify now/);
      const continued = (await pi.call('fight_continue_simplify')).content[0].text;
      assert.match(continued, /use a linked follow-up, not a reopening/);
      assert.match(continued, /Publication is excluded/);
      assert.ok(continued.includes(pr));
      assert.equal(readFileSync(ledger, 'utf8'), history);
      writeFileSync(ledger, original);
    }
    assert.deepEqual(pi.entries, before);
    assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
    assert.equal(existsSync(join(run, '../active')), false);
  }
  prState = 'OPEN';
  const ledger = join(run, 'ledger.md'), originalLedger = readFileSync(ledger, 'utf8');
  const remoteBefore = git(remote, 'show-ref');
  pi.ui.confirm = async () => assert.fail('Must not ask for generic confirmation to override a retained limit');
  for (const decision of [
    '- Operator request: Keep the source retired; don’t bring back the old worktree.',
    '- Operator limit: Keep the source retired; do not restore the checkout.',
    '- Operator limit: Review only; do not push.',
    '- Operator request: Keep the source retired; do not restore the checkout.\n' +
      unrelatedDecision('- Operator request: Keep the source retired; do not restore the checkout.').trimEnd(),
  ]) {
    writeFileSync(ledger, `${originalLedger}\n${decision}\n`);
    const hold = await pi.input('Simplify the PR we just opened.');
    assert.equal(hold.action, 'transform');
    assert.match(hold.text, /read-only resolution/);
    await assert.rejects(pi.call('fight_continue_simplify'), /No matching interactive Simplify request/);
    assert.deepEqual(pi.entries, before);
    assert.equal(existsSync(join(run, '../active')), false);
    assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
    assert.equal(git(cwd, 'branch', '--list', branch), '');
    assert.equal(git(remote, 'show-ref'), remoteBefore);
  }
  writeFileSync(ledger, originalLedger + '- Operator limit: review only\n- Operator limit: no push\n');
  const audit = await pi.input('Simplify the PR we just opened.');
  assert.match(audit.text, /audit-simplify.*\n\nThe recorded review-only limit/);
  assert.deepEqual(pi.entries, before);
  assert.equal(existsSync(join(run, '../active')), false);
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
  writeFileSync(ledger, originalLedger + '- Operator limit: do not restore a checkout\n');
  assert.deepEqual(await pi.input('Simplify the PR we just opened.'), { action: 'handled' });
  assert.match(pi.notices.at(-1), /checkout.*limit|limit.*checkout/i);
  assert.deepEqual(pi.entries, before);
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
  assert.equal(git(cwd, 'branch', '--list', branch), '');
  assert.equal(git(remote, 'show-ref'), remoteBefore);
  writeFileSync(ledger, originalLedger);
  const copy = 'Revise the validation message on this PR';
  const change = 'Replace the public properties with accessors';
  const fullRevision = `${change} and update the callers. Keep the serialized fields unchanged.`;
  const checkoutBehavior = 'Update the warning so it appears only if a checkout already exists.';
  const explain = 'Explain what would change in the validation message on this PR. Do not make any changes.';
  const noCheckout = `${change}. Leave the checkout retired.`;
  const revise = text => `${command} --revise ${text}`;
  const operation = (revision, options = {}) => ({ task, pr, revision, ...options });
  pi.ui.confirm = async () => true;
  const occupied = slot;
  mkdirSync(occupied, { recursive: true });
  writeFileSync(join(occupied, 'foreign'), 'preserve');
  assert.deepEqual(await pi.input(revise(fullRevision)), { action: 'handled' });
  assert.match(pi.notices.at(-1), /Unregistered original source path retained/);
  assert.equal(readFileSync(join(occupied, 'foreign'), 'utf8'), 'preserve');
  assert.deepEqual(pi.entries, before);
  rmSync(occupied, { recursive: true });
  const competing = join(dirname(cwd), 'competing');
  git(cwd, 'worktree', 'add', '-b', branch, competing, head);
  assert.deepEqual(await pi.input(revise(fullRevision)), { action: 'handled' });
  assert.match(pi.notices.at(-1), /different Git assignment/);
  assert.deepEqual(state(competing), [head, branch, '']);
  assert.deepEqual(pi.entries, before);
  git(cwd, 'worktree', 'remove', competing);
  git(cwd, 'branch', '-D', branch);
  const ref = `refs/heads/${branch}`;
  git(remote, 'update-ref', '-d', ref);
  assert.deepEqual(await pi.input(revise(fullRevision)), { action: 'handled' });
  assert.match(pi.notices.at(-1), /open PR head disagrees with the exact origin branch/);
  assert.deepEqual(pi.entries, before);
  assert.equal(existsSync(occupied), false);
  git(remote, 'update-ref', ref, head);
  const active = join(run, '../active');
  const mainState = state(cwd), remoteRefs = git(remote, 'show-ref');
  const snapshot = async pi => ({ selection: (await pi.status()).workflow, entries: [...pi.entries],
    registrations: git(cwd, 'worktree', 'list', '--porcelain'), refs: git(cwd, 'show-ref'),
    remoteRefs: git(remote, 'show-ref'), claimed: existsSync(active), checkout: existsSync(occupied) ? state(occupied) : null });
  const assertNoOperation = async (pi, retired) => {
    const before = await snapshot(pi);
    pi.ui.confirm = () => assert.fail('Without a permitted operation, Pi must not ask for consent');
    // No coordinator revision call for an explanation, proposal, or checkout prohibition.
    for (const input of [explain, 'What is the status of this PR?', 'Propose new warning text.', noCheckout]) {
      assert.equal(await pi.input(input), undefined);
    }
    if (retired) await assert.rejects(pi.revise(operation(change, { retainedOnly: true })), /limited to a retained checkout/);
    await assert.rejects(pi.revise(operation(change, { pr: `${pr}0` })), /did not publish the requested PR/);
    assert.deepEqual(await snapshot(pi), before);
  };
  await assertNoOperation(pi, true);
  const checkConfirmation = (title, message, revision) => {
    assert.equal(title, 'Restore the local checkout and start work?');
    assert.ok(message.includes(`Request: ${revision}\n`));
    assert.ok(message.includes(pr));
    assert.ok(message.includes(`Restore the published head in an isolated checkout on ${branch}.`));
    assert.equal(existsSync(join(run, '../active')), false);
  };
  const beforeDeclines = await snapshot(pi);
  for (const revision of [fullRevision, change, checkoutBehavior, copy]) {
    let prompted = false;
    pi.ui.confirm = async (title, message) => {
      prompted = true;
      checkConfirmation(title, message, revision);
      return false;
    };
    if (revision === copy || revision === checkoutBehavior) {
      assert.equal(await pi.input(revision), undefined);
      assert.equal(prompted, false);
      assert.match(await pi.revise(operation(revision)), /Revision paused/);
    } else {
      assert.deepEqual(await pi.input(revise(revision)), { action: 'handled' });
      assert.match(pi.notices.at(-1), /Revision paused/);
    }
    assert.equal(prompted, true);
    assert.deepEqual(await snapshot(pi), beforeDeclines);
  }
  pi.ui.confirm = async (title, message) => {
    checkConfirmation(title, message, fullRevision);
    return true;
  };
  loseAllocationResult = true;
  assert.deepEqual(await pi.input(revise(fullRevision)), { action: 'handled' });
  assert.match(pi.notices.at(-1), /Lost installed allocation response/);
  assert.deepEqual(pi.entries, before);
  assert.deepEqual(state(occupied), [head, branch, '']);
  loseAllocationResult = false;
  const selected = await pi.input(revise(fullRevision));
  assert.equal(selected?.action, 'transform', pi.notices.at(-1));
  assert.match(selected.text, /fresh Engineer/);
  assert.match(selected.text, /0 used, 5 approved/);
  assert.ok(selected.text.includes(pr));
  assert.ok(selected.text.endsWith(`Operator's requested revision:\n${fullRevision}`));
  const restored = (await pi.status()).workflow.checkout;
  assert.equal(restored, occupied);
  assert.deepEqual(state(restored), [head, branch, '']);
  assert.equal(existsSync(checkout), false);
  assert.deepEqual(pi.entries.slice(0, before.length), before);
  assert.deepEqual(state(cwd), mainState);
  const dispatch = dispatchFor(restored);
  const firstEngineer = { ...dispatch, attempt: join(run, 'first-engineer-preflight') };
  mkdirSync(firstEngineer.attempt);
  writeFileSync(join(firstEngineer.attempt, 'request.md'), 'Controlled Engineer preflight after restoration.');
  const immediate = prepareStage({ ...ctx, ...pi.ctx }, firstEngineer, { registry });
  assert.deepEqual(immediate.publication.publication, publication);
  assert.equal(immediate.publication.restoration.checkout, restored);
  await pi.close();
  let resumed = await adapter(cwd, pi.entries, pi.sessionId);
  const after = git(cwd, 'worktree', 'list', '--porcelain');
  await assertNoOperation(resumed, true);
  const checkReuse = (title, message, revision) => {
    assert.equal(title, 'Reuse the restored checkout and start work?');
    assert.ok(message.includes(`Reuse the restored checkout at ${restored}.`));
    assert.ok(message.includes(pr));
    assert.ok(message.includes(`Request: ${revision}\n`));
    assert.ok(message.includes('this does not authorize publication'));
    assert.equal(existsSync(active), false);
  };
  const beforeReuse = await snapshot(resumed);
  // A conversational tool call from another session waits for the turn to settle.
  const incoming = await adapter(cwd);
  incoming.ui.confirm = async (title, message) => { checkReuse(title, message, checkoutBehavior); return true; };
  let switched = false;
  incoming.ctx.switchSession = async () => { switched = true; };
  assert.match(await incoming.revise(operation(checkoutBehavior)), /after this turn/);
  assert.equal(existsSync(active), true);
  await incoming.settleTurn(true);
  assert.equal(switched, false);
  assert.deepEqual(await snapshot(resumed), beforeReuse);
  await incoming.close();
  resumed.ui.confirm = async (title, message) => {
    checkReuse(title, message, checkoutBehavior);
    return false;
  };
  assert.match(await resumed.revise(operation(checkoutBehavior)), /Revision paused/);
  assert.deepEqual(await snapshot(resumed), beforeReuse);
  const localRevision = `${checkoutBehavior}\nKeep the text "Do not restore the checkout." unchanged.\n`;
  const limits = 'Make the change locally, but do not push.';
  let confirmed = false;
  const coordinator = await adapter(cwd);
  coordinator.ui.confirm = async (title, message) => {
    checkReuse(title, message, localRevision);
    assert.ok(message.includes(limits));
    confirmed = true;
    return true;
  };
  let continued;
  coordinator.ctx.switchSession = async (file, { withSession }) => {
    assert.equal(file, resumed.ctx.sessionManager.getSessionFile());
    await resumed.invoke('session_start', { reason: 'resume', previousSessionFile: coordinator.ctx.sessionManager.getSessionFile() });
    await withSession({ ...resumed.ctx, sendUserMessage: async text => { assert.equal(continued, undefined); continued = text; } });
  };
  assert.match(await coordinator.revise(operation(localRevision, { limits })), /after this turn/);
  assert.equal(continued, undefined);
  await coordinator.settleTurn();
  await coordinator.close();
  assert.match(continued, /fresh Engineer/);
  assert.match(continued, /0 used, 5 approved/);
  assert.ok(continued.includes(`Existing operator limits:\n${limits}`));
  assert.ok(continued.includes('Confirmation of local work does not authorize publication.'));
  assert.ok(continued.endsWith(`Operator's requested revision:\n${localRevision}`));
  assert.equal(confirmed, true);
  assert.equal((await resumed.status()).workflow.checkout, restored);
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), after);
  assert.equal(git(remote, 'show-ref'), remoteRefs);
  const { checkPublicationStage } = await import('../src/build/repair-owner.mjs');
  const { stageHistory } = await import('../src/build/history.mjs');
  assert.deepEqual(prepareStage({ ...ctx, ...resumed.ctx }, firstEngineer, { registry }).publication.publication, publication);
  assert.throws(() => checkPublicationStage(resumed.ctx, { ...dispatch, role: 'land' }, resumed.entries), /fresh Engineer/);
  assert.throws(() => checkPublicationStage(resumed.ctx, { ...dispatch, repair: true }, resumed.entries), /repair debit/);
  assert.doesNotThrow(() => stageHistory(resumed.entries, dispatch, pi.sessionId));
  const binding = checkPublicationStage(resumed.ctx, dispatch, resumed.entries);
  assert.deepEqual(binding.publication, publication);
  assert.throws(() => stageHistory(resumed.entries, { ...dispatch, checkout }, pi.sessionId), /target-changed/);
  advertised = 'f'.repeat(40);
  assert.throws(() => binding.check(), /exact open PR head changed/);
  assert.throws(() => checkPublicationStage(resumed.ctx, dispatch, resumed.entries), /exact open PR head changed/);
  assert.deepEqual(state(restored), [head, branch, '']);
  assert.equal(git(cwd, 'ls-remote', 'origin', `refs/heads/${branch}`), `${head}\trefs/heads/${branch}`);
  assert.deepEqual(resumed.entries.filter(row => row.customType === 'fight-build-sdk-attempt-v1').map(row => row.data), [land]);
  assert.equal(resumed.entries.filter(row => row.customType === 'fight-build-open-pr-restoration-v1').length, 1);
  advertised = head;
  const stopped = await runStage({ events: { on: () => () => {}, emit() {} } }, { ...ctx, ...resumed.ctx }, firstEngineer,
    { registry, dispatched: identity => resumed.append(refusedType, { ...identity, executionSettled: false }) });
  assert.deepEqual([stopped.reason, stopped.executionSettled, stopped.admitted, stopped.session, stopped.repairsUsed],
    ['stage-publication-changed', true, false, null, 0]);
  resumed.append(refusedType, stopped);
  const freshEngineer = { ...firstEngineer, attempt: join(run, 'fresh-engineer-after-refusal') };
  assert.throws(() => checkPublicationStage(resumed.ctx, freshEngineer, resumed.entries), /exact open PR head changed/);
  advertised = head;
  assert.deepEqual(checkPublicationStage(resumed.ctx, freshEngineer, resumed.entries).publication, publication);
  assert.throws(() => checkPublicationStage(resumed.ctx, { ...freshEngineer, role: 'land' }, resumed.entries), /fresh Engineer/);
  await resumed.close();
  resumed = await adapter(cwd, resumed.entries, pi.sessionId);
  const restoredRetry = await resumed.input(command);
  assert.equal(restoredRetry?.action, 'transform', resumed.notices.at(-1));
  assert.equal((await resumed.status()).workflow.checkout, restored);
  assert.match(restoredRetry.text, /0 used, 5 approved/);
  async function runEngineer(resumed, spec, unchanged) {
    mkdirSync(spec.attempt);
    writeFileSync(join(spec.attempt, 'request.md'), 'Controlled same-head Work.');
    const worker = { id: randomUUID(), rootSessionId: pi.sessionId, status: 'running' };
    const controlled = { ...registry, getRecord: () => worker, spawn(_pi, _ctx, _agent, _prompt, options) {
      worker.promise = Promise.resolve().then(() => {
        if (!unchanged) {
          advertised = 'f'.repeat(40);
          assert.throws(() => options.beforeSessionStart(undefined, options.signal), /stage-publication-changed/);
          worker.status = 'error';
          return;
        }
        const id = randomUUID(), dir = join(spec.attempt, 'sessions');
        const child = { messages: [], model, thinkingLevel: 'off', systemPrompt: 'Controlled governing instructions',
          subscribe: () => () => {}, extensionRunner: { hasHandlers: () => true },
          resourceLoader: { getExtensions: () => ({ errors: [], extensions: ['workflow-extension.ts', 'build-stages-extension.ts']
            .map(path => ({ path: fileURLToPath(new URL('../src/' + path, import.meta.url)) })) }) },
          sessionManager: { getSessionId: () => id, getCwd: () => spec.checkout, getSessionDir: () => dir,
            getSessionFile: () => join(dir, id + '.jsonl'), getEntries: () => [] } };
        options.beforeSessionStart(child, options.signal);
        boundStage(child.sessionManager).admitted = true;
        worker.session = child;
        worker.status = 'completed';
      }).catch(error => { worker.status = 'error'; throw error; });
      return worker.id;
    } };
    const outcome = await runStage({ events: { on: () => () => {}, emit() {} } }, { ...ctx, ...resumed.ctx }, spec,
      { registry: controlled, dispatched: identity => resumed.append(refusedType, { ...identity, executionSettled: false }) });
    resumed.append(refusedType, outcome);
    return outcome;
  }
  const unchanged = await runEngineer(resumed, freshEngineer, true);
  assert.deepEqual([unchanged.admitted, unchanged.state, unchanged.settledCandidate], [true, 'completed', { head, branch, edits: null }]);
  const secondStop = await runEngineer(resumed, { ...dispatch, attempt: join(run, 'revision-refused-after-unchanged') }, false);
  assert.deepEqual([secondStop.reason, secondStop.admitted, secondStop.session, secondStop.repairsUsed], ['stage-publication-changed', false, null, 0]);
  advertised = head;
  const revision = { ...dispatch, attempt: join(run, 'revision-after-unchanged-refusal') };
  assert.deepEqual(checkPublicationStage(resumed.ctx, revision, resumed.entries).publication, publication);
  assert.throws(() => checkPublicationStage(resumed.ctx, { ...revision, role: 'land' }, resumed.entries), /fresh Engineer/);
  const unchangedReceipt = join(unchanged.attempt, 'sdk-outcome.json'), unchangedBytes = readFileSync(unchangedReceipt);
  writeFileSync(unchangedReceipt, JSON.stringify({ ...unchanged, settledCandidate: { ...unchanged.settledCandidate, edits: 'unavailable' } }));
  assert.throws(() => checkPublicationStage(resumed.ctx, revision, resumed.entries), /outcome disagrees/);
  writeFileSync(unchangedReceipt, unchangedBytes);
  const pending = join(restored, 'pending-edit');
  writeFileSync(pending, 'unknown edit');
  assert.throws(() => checkPublicationStage(resumed.ctx, revision, resumed.entries), /checkout is not clean/);
  rmSync(pending);
  await resumed.close();
  resumed = await adapter(cwd, resumed.entries, pi.sessionId);
  advertised = undefined;
  const local = await resumed.input(command);
  assert.equal(local?.action, 'transform', resumed.notices.at(-1));
  assert.match(local.text, /Hosted evidence is pending/);
  const qa = { ...revision, role: 'qa', attempt: join(run, 'local-qa-during-outage') };
  const qaBinding = checkPublicationStage(resumed.ctx, qa, resumed.entries);
  assert.match(qaBinding.publicationIssue, /could not be read/);
  qaBinding.check();
  assert.throws(() => checkPublicationStage(resumed.ctx, revision, resumed.entries), /could not be read/);
  advertised = head;
  const afterUnchanged = await resumed.input(command);
  assert.equal(afterUnchanged?.action, 'transform', resumed.notices.at(-1));
  assert.match(afterUnchanged.text, /0 used, 5 approved/);
  git(restored, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Revision');
  const revised = git(restored, 'rev-parse', 'HEAD');
  assert.equal(readFileSync(declaration, 'utf8'), 'sibling-v1\n');
  assert.throws(() => binding.check(), /candidate changed/);
  const settle = (role, fields, name = role, owner = resumed) => {
    const attempt = join(run, name), row = { ...dispatch, ...fields, role, attempt, parent: pi.sessionId, executionSettled: true,
      state: 'completed', upstreamStatus: 'completed', admitted: true, acceptance: false,
      revisionPublication: fields.revisionPublication ?? publication, effective: { provider: dispatch.provider, model: dispatch.model, thinking: dispatch.thinking },
      route: 'upstream-sdk-stage', requestDigest: 'a'.repeat(64) };
    mkdirSync(attempt);
    writeFileSync(join(attempt, 'sdk-outcome.json'), JSON.stringify(row));
    owner.append('fight-build-sdk-attempt-v1', { ...row, executionSettled: false });
    owner.append('fight-build-sdk-attempt-v1', row);
    return row;
  };
  settle('engineer', { id: randomUUID(), session: randomUUID(), settledCandidate: { head: revised, branch } });
  const deliver = { ...dispatch, head: revised, role: 'land' };
  assert.throws(() => checkPublicationStage(resumed.ctx, deliver, resumed.entries), /fresh independent Review/);
  const review = { ...deliver, role: 'reviewer', reviewBase: head, attempt: join(run, 'review-refused') };
  const reviewBinding = checkPublicationStage(resumed.ctx, review, resumed.entries);
  advertised = 'f'.repeat(40);
  assert.throws(() => reviewBinding.check(), /exact open PR head changed/);
  advertised = head;
  mkdirSync(review.attempt);
  writeFileSync(join(review.attempt, 'request.md'), 'Controlled Review; no genuine verdict.');
  const attemptType = 'fight-build-sdk-attempt-v1';
  const stagePi = { events: { on: () => () => {}, emit() {} } };
  const refusal = await runStage(stagePi, { ...ctx, ...resumed.ctx }, review,
    { registry, dispatched: identity => resumed.append(attemptType, { ...identity, executionSettled: false }) });
  assert.deepEqual([refusal.reason, refusal.executionSettled, refusal.admitted, refusal.session],
    ['stage-publication-changed', true, false, null]);
  assert.deepEqual(JSON.parse(readFileSync(join(review.attempt, 'sdk-outcome.json'), 'utf8')), refusal);
  resumed.append(attemptType, refusal);
  const retry = { ...review, attempt: join(run, 'review-retry') };
  await resumed.close();
  const reopened = await adapter(cwd, resumed.entries, pi.sessionId);
  assert.deepEqual(await reopened.input(command), { action: 'handled' });
  assert.match(reopened.notices.at(-1), /exact open PR head changed/);
  advertised = head;
  const resumedReview = await reopened.input(command);
  assert.equal(resumedReview?.action, 'transform', reopened.notices.at(-1));
  assert.match(resumedReview.text, /Choose.*(?:authorized|unfinished)/i);
  assert.doesNotMatch(resumedReview.text, /reviewer attempt only/);
  assert.match(resumedReview.text, /0 used, 5 approved/);
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain').replace(revised, head), after);
  assert.equal(reopened.entries.filter(row => row.customType === 'fight-build-open-pr-restoration-v1').length, 1);
  checkPublicationStage(reopened.ctx, { ...retry, role: 'engineer' }, reopened.entries).check();
  assert.throws(() => prepareStage({ ...ctx, ...reopened.ctx }, review, { registry }), /attempt-not-fresh/);
  assert.throws(() => checkPublicationStage(reopened.ctx, { ...retry, head }, reopened.entries), /candidate changed/);
  assert.throws(() => stageHistory(reopened.entries, { ...retry, repairsUsed: 1 }, pi.sessionId), /accounting-changed/);
  assert.throws(() => checkPublicationStage(reopened.ctx, retry, reopened.entries.map(entry => entry.data === refusal
    ? { ...entry, data: { ...refusal, session: randomUUID() } } : entry)), /outcome disagrees/);
  assert.throws(() => checkPublicationStage(reopened.ctx, retry, reopened.entries.map(entry => entry.data.attempt === review.attempt &&
    entry.data.executionSettled === false ? { ...entry, data: { ...entry.data, requestDigest: '0'.repeat(64) } } : entry)), /Reconcile the reviewer SDK attempt/);
  mkdirSync(retry.attempt);
  writeFileSync(join(retry.attempt, 'request.md'), 'Controlled Review retry at the same head.');
  const preparedRetry = prepareStage({ ...ctx, ...reopened.ctx }, retry, { registry });
  assert.deepEqual(preparedRetry.publication.publication, publication);
  preparedRetry.publication.check();
  const reviewer = randomUUID();
  settle('reviewer', { head: revised, id: randomUUID(), session: reviewer,
    reportObservation: { changed: true, candidate: revised, ownerSession: reviewer } });
  const delivery = checkPublicationStage(reopened.ctx, deliver, reopened.entries);
  assert.deepEqual(delivery.publication, publication);
  delivery.check();
  advertised = undefined;
  const revisedQa = { ...deliver, role: 'qa', attempt: join(run, 'revised-local-qa') };
  const revisedBinding = checkPublicationStage(reopened.ctx, revisedQa, reopened.entries);
  assert.match(revisedBinding.publicationIssue, /could not be read/);
  revisedBinding.check();
  writeFileSync(pending, 'unsettled edit');
  assert.throws(() => revisedBinding.check(), /checkout is not clean/);
  rmSync(pending);
  const revisionWork = { ...revisedQa, role: 'engineer' };
  assert.throws(() => checkPublicationStage(reopened.ctx, revisionWork, reopened.entries), /could not be read/);
  advertised = head;
  checkPublicationStage(reopened.ctx, revisionWork, reopened.entries).check();
  settle('engineer', { head: revised, id: randomUUID(), session: randomUUID(), settledCandidate: { head: revised, branch } }, 'settled-revised-work');
  checkPublicationStage(reopened.ctx, revisedQa, reopened.entries).check();
  // A newer completed Land on the same branch ends the interrupted-restoration path.
  git(restored, 'push', 'origin', branch);
  advertised = revised;
  settle('land', { head: revised, id: randomUUID(), session: randomUUID(), acceptance: false, reason: null,
    publication: { ...publication, head: revised } }, 'revised-land');
  await reopened.close();
  const retained = await adapter(cwd, reopened.entries, pi.sessionId);
  const retainedRegistrations = git(cwd, 'worktree', 'list', '--porcelain');
  await assertNoOperation(retained, false);
  retained.ui.confirm = () => assert.fail('A clean retained checkout does not require restoration confirmation');
  const nextRevision = await retained.revise(operation('Change the help text on this PR', { retainedOnly: true }));
  assert.match(nextRevision, /fresh Engineer/);
  assert.ok(nextRevision.includes(revised));
  assert.equal((await retained.status()).workflow.checkout, restored);
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), retainedRegistrations);
  assert.equal(retained.entries.filter(row => row.customType === 'fight-build-open-pr-restoration-v1').length, 1);
  const nextEngineer = { ...dispatch, head: revised, attempt: join(run, 'next-engineer') };
  mkdirSync(nextEngineer.attempt);
  writeFileSync(join(nextEngineer.attempt, 'request.md'), 'Controlled retained revision at the latest published head.');
  assert.equal(checkPublicationStage(retained.ctx, nextEngineer, retained.entries).publication.head, revised);
  const nextCtx = { ...ctx, ...retained.ctx };
  for (const [patch, error] of [[{ checkout }, /target-changed/], [{ thinking: 'low' }, /pin-changed/],
    [{ repairsUsed: 1 }, /accounting-changed/], [{ repairLimit: 6 }, /accounting-changed/]]) {
    assert.throws(() => prepareStage(nextCtx, { ...nextEngineer, ...patch }, { registry }), error);
  }
  const { publication: nextBinding } = prepareStage(nextCtx, nextEngineer, { registry });
  assert.deepEqual(nextBinding.publication, { ...publication, head: revised });
  assert.equal(nextBinding.restoration, undefined);
  advertised = head;
  assert.throws(() => nextBinding.check(), /exact open PR head changed/);
  advertised = revised;
  const retiredReceipt = join(attempt, 'sdk-outcome.json');
  writeFileSync(retiredReceipt, '{}');
  assert.throws(() => nextBinding.check(), /original SDK outcome disagrees/);
  writeFileSync(retiredReceipt, JSON.stringify(land));

  const { stageBinding } = await import('../src/build/authority.mjs');
  const nextSdk = { id: randomUUID(), rootSessionId: retained.sessionId, status: 'running' };
  const admission = { ...registry, getRecord: () => nextSdk, spawn(_pi, _ctx, _agent, _prompt, options) {
    const id = randomUUID(), { cwd, sessionDir } = options;
    const child = { messages: [], model: options.model, thinkingLevel: options.thinkingLevel, subscribe() {},
      extensionRunner: { hasHandlers: () => true }, resourceLoader: { getExtensions: () => ({ errors: [],
        extensions: ['workflow-extension.ts', 'build-stages-extension.ts'].map(path => ({ path: fileURLToPath(new URL('../src/' + path, import.meta.url)) })) }) },
      sessionManager: { getSessionId: () => id, getCwd: () => cwd, getSessionDir: () => sessionDir,
        getSessionFile: () => join(sessionDir, id + '.jsonl'), getEntries: () => [] } };
    nextSdk.promise = Promise.resolve().then(() => {
      options.beforeSessionStart(child, options.signal);
      stageBinding(child.sessionManager).admitted = true; // Controlled stand-in for child startup.
      nextSdk.session = child;
      nextSdk.status = 'completed';
    }).catch(() => { nextSdk.status = 'error'; });
    return nextSdk.id;
  } };
  const nextOutcome = await runStage(stagePi, nextCtx, nextEngineer, { registry: admission });
  assert.deepEqual([nextOutcome.state, nextOutcome.admitted, nextOutcome.acceptance], ['completed', true, false]);
  assert.deepEqual(nextOutcome.settledCandidate, { head: revised, branch, edits: null });
  for (const key of ['checkout', 'context', 'head', 'branch', 'provider', 'model', 'thinking', 'repairsUsed', 'repairLimit']) {
    assert.equal(nextOutcome[key], nextEngineer[key], key);
  }
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), retainedRegistrations);
  assert.equal(git(cwd, 'ls-remote', 'origin', ref), `${revised}\t${ref}`);
  git(restored, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Retained revision');
  const retainedHead = git(restored, 'rev-parse', 'HEAD');
  const retainedRevision = { revisionPublication: nextBinding.publication, id: randomUUID(), session: randomUUID() };
  const work = settle('engineer', { ...retainedRevision, head: revised, settledCandidate: { head: retainedHead, branch } }, 'retained-work', retained);
  settle('reviewer', { ...retainedRevision, head: retainedHead, id: randomUUID(), session: randomUUID() }, 'retained-review', retained);
  const localQa = { ...nextEngineer, role: 'qa', head: retainedHead, attempt: join(run, 'retained-local-qa') };
  advertised = undefined;
  const localBinding = checkPublicationStage(retained.ctx, localQa, retained.entries);
  assert.match(localBinding.publicationIssue, /could not be read/);
  localBinding.check();
  const workReceipt = join(work.attempt, 'sdk-outcome.json');
  writeFileSync(workReceipt, '{}');
  assert.throws(localBinding.check, /outcome disagrees/);
  writeFileSync(workReceipt, JSON.stringify(work));
  git(restored, 'push', 'origin', `${retainedHead}:${ref}`);
  assert.throws(localBinding.check, /origin branch/);
  git(restored, 'push', 'origin', `+${revised}:${ref}`);
  advertised = revised;
  assert.equal(checkPublicationStage(retained.ctx, localQa, retained.entries).publicationIssue, undefined);
  await retained.close();
});

test('Return to Build uses its own checkout and accounting after other work in the same session', async t => {
  const cwd = gitFixture(t, false), command = '/skill:build ' + task;
  const pi = await adapter(cwd);
  const run = reserveBuild(pi, cwd);
  const checkout = join(cwd, '.runs/worktrees/linked');
  git(cwd, 'worktree', 'add', '-b', branch, checkout);
  const facts = { checkout, branch, head: git(checkout, 'rev-parse', 'HEAD'), repairsUsed: 0, repairLimit: 7 };
  const context = join(run, 'context.md'), attempt = join(run, 'first');
  mkdirSync(attempt);
  writeFileSync(context, 'Original context');
  writeFileSync(join(run, 'ledger.md'), '- Prepared start: ' + JSON.stringify(facts));
  const outcome = { ...facts, workflow: 'build', task, parent: pi.sessionId, context, attempt, base: cwd,
    role: 'engineer', state: 'completed', executionSettled: true, admitted: true, settledCandidate: { branch, head: facts.head } };
  writeFileSync(join(attempt, 'sdk-outcome.json'), JSON.stringify(outcome));
  pi.append('fight-build-sdk-attempt-v1', outcome);
  await pi.input('/skill:writing-for-agents TASK-79112');
  await pi.input('/skill:land TASK-79112');
  pi.append('fight-build-sdk-attempt-v1', { ...outcome, task: 'TASK-79112', checkout: '/other', attempt: '/other/attempt', executionSettled: false });
  const before = [...pi.entries];
  pi.ui.confirm = () => assert.fail('A change of subject does not require confirmation');
  const returned = await pi.input(command);
  assert.equal(returned.action, 'transform', pi.notices.at(-1));
  assert.equal(pi.entries.at(-1).data.checkout, checkout);
  assert.equal(pi.entries.at(-1).data.skill, 'build');
  assert.deepEqual(pi.entries.slice(0, before.length), before);
  assert.match(returned.text, /0 used, 7 approved/);
  assert.deepEqual(JSON.parse(readFileSync(join(attempt, 'sdk-outcome.json'), 'utf8')), outcome);
  await pi.close();
});
