import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { DefaultResourceLoader } from '../vendor/pi-subagents/node_modules/@earendil-works/pi-coding-agent/dist/index.js';
import { agentOsBase, selectTaskCheckout } from '../src/workflow/task-checkout.mjs';

const extensionPath = fileURLToPath(new URL('../src/workflow-extension.ts', import.meta.url));
const git = (path, ...args) => execFileSync('git', ['-C', path, '-c', 'core.hooksPath=/dev/null',
  '-c', 'commit.gpgSign=false', ...args], { encoding: 'utf8' }).trim();
const task = 'TASK-79111', branch = 'feature/task-79111-test';
const work = `/skill:work ${task}`;
const gitFixture = t => {
  const root = realpathSync(mkdtempSync(join(tmpdir(), 'fight-work-intake-'))), cwd = join(root, 'target');
  t.after(() => rmSync(root, { recursive: true, force: true }));
  mkdirSync(join(cwd, 'harness/pi'), { recursive: true });
  mkdirSync(join(cwd, 'planning/tasks'), { recursive: true });
  writeFileSync(join(cwd, '.gitignore'), '/.runs/\n');
  writeFileSync(join(cwd, 'harness/pi/package.json'), '{"name":"@fight/agent-os-pi"}\n');
  writeFileSync(join(cwd, 'planning/tasks/79111-TASK.md'), `---\nid: ${task}\ntitle: Test\nstatus: ready-for-agent\nblocked_by:\n---\n`);
  git(cwd, 'init', '-b', 'develop');
  git(cwd, 'remote', 'add', 'origin', 'https://example.invalid/disposable.git');
  git(cwd, 'add', '.');
  git(cwd, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Base');
  git(cwd, 'update-ref', 'refs/remotes/origin/develop', 'HEAD');
  return cwd;
};

test('New isolated intake uses sibling placement without relocating a registered checkout', t => {
  const cwd = gitFixture(t), declaration = join(cwd, '.config', 'fight-worktree-layout');
  const linked = join(dirname(cwd), 'linked');
  git(cwd, 'worktree', 'add', '--detach', linked);
  mkdirSync(dirname(declaration));
  writeFileSync(declaration, 'sibling-v1\n');
  const base = agentOsBase(join(linked, 'planning'));
  const target = selectTaskCheckout(base, task);
  assert.equal(target.checkout, join(dirname(cwd), '.worktrees/target/source/task-79111'));
  const registrations = git(cwd, 'worktree', 'list', '--porcelain');
  writeFileSync(declaration, 'invalid\n');
  assert.deepEqual(selectTaskCheckout(base, task, target.checkout, true), target);
  assert.deepEqual(selectTaskCheckout(base, task), target);
  assert.throws(() => selectTaskCheckout(base, task, cwd), /already registered/);
  rmSync(declaration);
  assert.deepEqual(selectTaskCheckout(base, task), target);
  assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
});

// Call the adapter in isolation; no native terminal, provider, or stage authority is created.
async function adapter(cwd, entries = [], sessionId = randomUUID()) {
  const loader = new DefaultResourceLoader({ cwd, agentDir: cwd, noExtensions: true, noSkills: true,
    noPromptTemplates: true, noThemes: true, noContextFiles: true, additionalExtensionPaths: [extensionPath] });
  await loader.reload();
  const { extensions, runtime, errors } = loader.getExtensions();
  assert.deepEqual(errors, []);
  const [extension] = extensions;
  const notices = [];
  const manager = { getSessionId: () => sessionId, getEntries: () => entries, getBranch: () => entries, getLeafId: () => null, getHeader: () => ({}),
    getSessionFile: () => join(cwd, 'fixture.jsonl') };
  const ctx = { cwd, mode: 'tui', isIdle: () => true, getContextUsage: () => undefined, sessionManager: manager,
    ui: { notify: message => notices.push(message), setStatus() {}, setFooter() {} } };
  runtime.getCommands = () => ['ask', 'work'].map(skill => ({ source: 'skill', name: `skill:${skill}` }));
  runtime.appendEntry = (customType, data) => entries.push({ type: 'custom', customType, data });
  const invoke = async (name, event) => {
    for (const handler of extension.handlers.get(name)) {
      const result = await handler(event, ctx);
      if (result) return result;
    }
  };
  await invoke('session_start', { reason: 'startup' });
  return { input: text => invoke('input', { source: 'interactive', text }), entries, notices, sessionId };
}

const state = path => [git(path, 'rev-parse', 'HEAD'), git(path, 'branch', '--show-current'), git(path, '--no-optional-locks', 'status', '--porcelain')];

for (const situation of ['dirty', 'diverged']) {
  test(`Work status is not admission to a ${situation} checkout`, async t => {
    const cwd = gitFixture(t), target = join(cwd, '.runs/worktrees/task-79111');
    git(cwd, 'worktree', 'add', '-b', branch, target);
    if (situation === 'dirty') writeFileSync(join(target, 'pending-edit'), 'preserve');
    else {
      git(cwd, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Advance develop');
      git(cwd, 'update-ref', 'refs/remotes/origin/develop', 'HEAD');
    }
    const pi = await adapter(cwd);
    await pi.input(`${work} status --checkout ${target}`);
    const before = { main: state(cwd), target: state(target), entries: [...pi.entries] };
    assert.deepEqual(await pi.input(work), { action: 'handled' });
    assert.match(pi.notices.at(-1), situation === 'dirty' ? /pending changes/ : /does not contain the fetched origin\/develop/);
    assert.deepEqual(pi.entries, before.entries);
    assert.deepEqual(state(cwd), before.main);
    assert.deepEqual(state(target), before.target);
    assert.equal(existsSync(join(cwd, '.runs/build', task, 'active')), false);
  });
}

for (const kind of ['explicit', 'default']) {
  test(`Work resumes its ${kind} checkout after inspection and refuses conflicting selections`, async t => {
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
    await pi.input('/skill:ask');
    // Cover both in-terminal re-entry and restart with inspection as the latest checkpoint.
    const resumed = kind === 'explicit' ? pi : await adapter(cwd, pi.entries, pi.sessionId);
    const main = state(cwd), registrations = git(cwd, 'worktree', 'list', '--porcelain');
    assert.equal((await resumed.input(work)).action, 'transform', resumed.notices.at(-1));
    assert.deepEqual(resumed.entries.at(-1).data, admitted);
    await resumed.input('/skill:ask');
    const before = [...resumed.entries];
    for (const request of [
      `${work} --checkout ${join(cwd, 'not-registered')}`,
      '/skill:work TASK-79112',
    ]) {
      assert.deepEqual(await resumed.input(request), { action: 'handled' });
      assert.match(resumed.notices.at(-1), /already (assigned|has)/);
    }
    assert.deepEqual(resumed.entries, before);
    assert.equal(readFileSync(join(target, 'pending-edit'), 'utf8'), 'preserve admitted work');
    assert.equal(readFileSync(owner, 'utf8'), marker);
    assert.equal(git(cwd, 'worktree', 'list', '--porcelain'), registrations);
    assert.deepEqual(state(cwd), main);
  });
}
