import test from 'node:test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { chmodSync, existsSync, mkdirSync, mkdtempSync, readFileSync, realpathSync,
  readdirSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { spawn } from 'node:child_process';
import { join } from 'node:path';
import { canonicalPath, ToolPolicy } from '../src/tool-policy/policy.mjs';
import { runScript as executeScript } from '../src/tool-policy/effects.mjs';
import { trackRuntimeHooks } from '../src/tool-policy/runtime.mjs';

// The focused check deliberately mounts /tmp noexec. Only tests inject a trusted interpreter;
// production's default direct spawn is separately qualified in real Pi with disposable scripts.
const runScript = (policy, operation) => executeScript(policy, operation,
  (path, args, options) => spawn('/bin/sh', [path, ...args], options));

function fixture(t, change = () => {}) {
  const base = realpathSync(mkdtempSync(join(tmpdir(), 'fight-policy-')));
  t.after(() => rmSync(base, { recursive: true, force: true }));
  const root = join(base, 'workspace'), config = join(base, 'operator'), source = join(root, 'guard.mjs');
  mkdirSync(root); mkdirSync(join(root, '.git')); mkdirSync(config, { mode: 0o700 });
  writeFileSync(source, '// trusted source');
  const script = join(config, 'check');
  writeFileSync(script, '#!/bin/sh\nprintf "approved:%s" "$1"\nprintf done > script-effect\n', { mode: 0o700 });
  const policyPath = join(config, 'policy.json');
  const data = { version: 1, profile: 'local-check', revision: 1, roots: [root],
    protectedPaths: [join(root, 'private')], tools: ['read', 'write', 'edit', 'bash'],
    effects: ['read', 'write', 'execute'], scripts: [{ path: script,
      sha256: createHash('sha256').update(readFileSync(script)).digest('hex'), cwd: root,
      args: [['check']], effects: ['write', 'execute'] }] };
  change(data);
  const save = () => writeFileSync(policyPath, JSON.stringify(data), { mode: 0o600 });
  save();
  const guard = new ToolPolicy({ policyPath, cwd: root, resources: [source], sources: [source] });
  const runtime = { version: '1.2.0', platform: 'darwin', hooks: true };
  const start = () => guard.start('session-one', runtime);
  const begin = (tool, input, signal) => guard.begin(tool, input, 'session-one', root, signal);
  return { base, root, script, source, config, policyPath, data, save, guard, runtime, start, begin };
}
const blocked = (action, code) => assert.throws(action, (error) => error.code === code && !error.message.includes('PRIVATE'));

test('the filesystem probe is private and disposed on cancellation', (t) => {
  const f = fixture(t); assert.equal(f.start().state, 'active');
  const probes = readdirSync(f.config).filter((name) => name.startsWith('.fight-policy-names-'));
  assert.equal(probes.length, 1);
  assert.equal(statSync(join(f.config, probes[0])).mode & 0o777, 0o700);
  f.guard.cancel();
  assert.equal(existsSync(join(f.config, probes[0])), false);
  assert.equal(f.start().state, 'active');
  chmodSync(f.config, 0o755); f.guard.cancel();
  assert.equal(f.start().reason, 'unsafe-policy-directory');
});

test('filesystem aliases cannot place an operator policy inside the workspace', (t) => {
  const f = fixture(t);
  const local = join(f.root, 'policy.json'); writeFileSync(local, JSON.stringify(f.data), { mode: 0o600 });
  const alias = local.replace('/workspace/', '/WORKSPACE/');
  if (!existsSync(alias)) return; // Distinct on this filesystem, not an alternate workspace location.
  const guard = new ToolPolicy({ policyPath: alias, cwd: f.root });
  assert.notEqual(guard.start('s', f.runtime).state, 'active');
});

test('explicit versioned policy and runtime qualifications are required, with redacted status', (t) => {
  const f = fixture(t);
  assert.equal(f.guard.inspect().state, 'unavailable');
  assert.equal(f.start().state, 'active');
  assert.equal(f.guard.inspect().protection, 'deterministic protection only');
  assert.equal(f.guard.inspect().profile, 'local-check');
  assert.equal(f.guard.start('session-one', { ...f.runtime, version: '2.0.0' }).reason, 'unsupported-runtime-or-hooks');
  assert.equal(f.guard.start('session-one', { ...f.runtime, hooks: false }).state, 'unavailable');
  f.start(); chmodSync(f.policyPath, 0o644);
  assert.equal(f.guard.inspect().reason, 'unsafe-policy-file');
  assert.ok(!JSON.stringify(f.guard.inspect()).includes(f.base));
  assert.equal(canonicalPath(join(f.base, '@scope', 'package')), join(f.base, '@scope', 'package'));
});

test('stable compatible Pi releases admit approved scripts while unsupported runtimes and absent hooks hold', (t) => {
  const f = fixture(t);
  const policyBytes = readFileSync(f.policyPath);
  for (const version of ['1.2.0', '1.2.1', '1.3.0', '1.4.0', '1.99.123']) {
    assert.equal(f.guard.start('session-one', { ...f.runtime, version }).state, 'active', version);
    const op = f.begin('bash', { command: f.script + ' check' });
    op.close();
  }
  for (const runtime of [null, {}, ...['0.99.0', '1.0.0', '1.1.99', '2.0.0', '1.3.0-rc.1', '1.3.0+unknown',
    'v1.3.0', '1.3', '1.03.0', '1.3.00', '1.9007199254740992.0', '1.3.9007199254740992', '1.3.0\n', '', 1.3, undefined]
    .map(version => ({ ...f.runtime, version })),
    ...[false, undefined, 'true', 1, {}].map(hooks => ({ ...f.runtime, version: '1.3.0', hooks })),
    { ...f.runtime, platform: 'linux' }]) {
    assert.equal(f.guard.start('session-one', runtime).reason, 'unsupported-runtime-or-hooks');
    blocked(() => f.begin('bash', { command: f.script + ' check' }), 'unsupported-runtime-or-hooks');
  }
  assert.deepEqual(readFileSync(f.policyPath), policyBytes);
});

test('activation requires every registered boundary hook and API, not a truthy assumption', (t) => {
  const f = fixture(t);
  const events = ['session_start', 'tool_call', 'session_before_switch',
    'session_before_fork', 'session_before_tree', 'session_shutdown', 'user_bash'];
  const methods = ['on', 'registerTool', 'getAllTools', 'getActiveTools', 'setActiveTools', 'getFlag'];
  const api = () => Object.fromEntries(methods.map(name => [name, () => () => {}]));
  const activate = hooks => f.guard.start('session-one', { ...f.runtime, version: '1.4.0', hooks: hooks.available() });
  for (const omitted of events) {
    const hooks = trackRuntimeHooks(api());
    for (const name of events.filter(name => name !== omitted)) hooks.on(name, () => {});
    assert.equal(activate(hooks).reason, 'unsupported-runtime-or-hooks', omitted);
    hooks.on(omitted, () => {});
    assert.equal(activate(hooks).state, 'active', omitted);
  }
  for (const missing of methods) {
    const pi = api(), hooks = trackRuntimeHooks(pi);
    for (const name of events) hooks.on(name, () => {});
    pi[missing] = undefined;
    assert.equal(activate(hooks).reason, 'unsupported-runtime-or-hooks', missing);
  }
  for (const unacknowledged of events) {
    const pi = api(); pi.on = name => name === unacknowledged ? undefined : () => {};
    const hooks = trackRuntimeHooks(pi);
    for (const name of events) hooks.on(name, () => {});
    assert.equal(activate(hooks).reason, 'unsupported-runtime-or-hooks', unacknowledged);
  }
  const pi = api(), hooks = trackRuntimeHooks(pi);
  pi.getSettings = undefined; // The standalone policy does not consume settings or before_agent_start.
  const removers = events.map(name => hooks.on(name, () => {}));
  assert.equal(activate(hooks).state, 'active');
  removers[1]();
  assert.equal(activate(hooks).reason, 'unsupported-runtime-or-hooks');
});

test('a legacy file-only profile still activates without admitting Bash', (t) => {
  const f = fixture(t, (p) => { p.tools = ['read', 'write', 'edit']; p.effects = ['read']; });
  assert.equal(f.start().state, 'active');
  blocked(() => f.begin('bash', { command: f.script + ' check' }), 'disallowed-tool');
});

test('only the exact approved script, cwd, digest and finite argv alternatives execute', async (t) => {
  const f = fixture(t); f.start();
  const op = f.begin('bash', { command: f.script + ' check' });
  const result = await runScript(f.guard, op); op.close();
  assert.equal(result.exitCode, 0); assert.equal(result.output, 'approved:check');
  assert.equal(readFileSync(join(f.root, 'script-effect'), 'utf8'), 'done');
  for (const command of [f.script + ' other', f.script + ' check; touch PRIVATE', f.script + ' $(id)',
    'sh ' + f.script, f.script + ' "check"', f.script + '\ncheck', f.script + '  check', 'env ' + f.script,
    f.script + ' check > PRIVATE', 'echo PRIVATE', f.script + ' check/../PRIVATE']) {
    assert.throws(() => f.begin('bash', { command }), /Fight policy blocked/);
  }
  const pending = f.begin('bash', { command: f.script + ' check' });
  writeFileSync(f.script, '#!/bin/sh\nprintf changed > PRIVATE\n');
  await assert.rejects(runScript(f.guard, pending), { code: 'script-changed' }); pending.close();
  assert.equal(existsSync(join(f.root, 'PRIVATE')), false);
});

test('script effect class is authoritative even for an exact command', (t) => {
  const f = fixture(t, (p) => { p.effects = ['read', 'execute']; }); f.start();
  blocked(() => f.begin('bash', { command: f.script + ' check' }), 'disallowed-effect');
  assert.equal(existsSync(join(f.root, 'script-effect')), false);
});

test('policy/source/session drift and cancellation invalidate waiting scripts', async (t) => {
  for (const change of ['policy', 'source', 'shutdown', 'session', 'abort']) {
    const f = fixture(t); f.start();
    const controller = new AbortController();
    const op = f.begin('bash', { command: f.script + ' check' }, controller.signal);
    if (change === 'policy') { f.data.revision++; f.save(); }
    if (change === 'source') writeFileSync(f.source, '// changed source');
    if (change === 'shutdown') f.guard.cancel('shutdown-or-reload');
    if (change === 'session') f.guard.start('session-two', f.runtime);
    if (change === 'abort') controller.abort();
    const code = { policy: 'policy-changed', source: 'guard-source-changed' }[change] ?? 'stale-operation';
    await assert.rejects(runScript(f.guard, op), { code });
    assert.equal(existsSync(join(f.root, 'script-effect')), false); op.close();
  }
});

test('shutdown cancels a running approved direct process without admitting its delayed effect', async (t) => {
  const f = fixture(t);
  writeFileSync(f.script, '#!/bin/sh\nprintf started\nsleep 2\nprintf PRIVATE > delayed\n');
  f.data.scripts[0].sha256 = createHash('sha256').update(readFileSync(f.script)).digest('hex'); f.save(); f.start();
  const op = f.begin('bash', { command: f.script + ' check' });
  const pending = runScript(f.guard, op);
  setTimeout(() => f.guard.cancel('shutdown-or-reload'), 50);
  await assert.rejects(pending, { code: 'stale-operation' }); op.close();
  assert.equal(existsSync(join(f.root, 'delayed')), false);
});

test('unsafe operator policies, mutable scripts and workspace policies never activate', (t) => {
  const f = fixture(t); f.data.version = 2; f.save();
  assert.equal(f.start().state, 'unavailable');
  f.data.version = 1; f.data.scripts[0].args = [['$(id)']]; f.save();
  assert.equal(f.start().reason, 'invalid-script');
  const p = fixture(t);
  const local = join(p.root, 'policy.json'); writeFileSync(local, JSON.stringify(p.data), { mode: 0o600 });
  const guard = new ToolPolicy({ policyPath: local, cwd: p.root });
  assert.equal(guard.start('s', p.runtime).reason, 'policy-in-workspace');
  writeFileSync(f.policyPath, '{broken json');
  assert.equal(f.start().reason, 'invalid-policy');
  rmSync(f.policyPath);
  assert.equal(f.start().reason, 'resource-unavailable');
  rmSync(join(p.root, '.git'), { recursive: true });
  assert.equal(p.start().state, 'active', 'An operator policy outside a non-Git workspace remains usable');
  p.data.roots = ['/']; p.save();
  assert.equal(p.start().reason, 'invalid-root');
});

test('script output is bounded and timeouts cannot admit a delayed effect', async (t) => {
  const f = fixture(t);
  writeFileSync(f.script, '#!/bin/sh\n/usr/bin/head -c 70000 /dev/zero\n');
  f.data.scripts[0].sha256 = createHash('sha256').update(readFileSync(f.script)).digest('hex'); f.save(); f.start();
  const op = f.begin('bash', { command: f.script + ' check' });
  const result = await runScript(f.guard, op); op.close();
  assert.equal(result.exitCode, 0); assert.equal(result.truncated, true);
  assert.equal(Buffer.byteLength(result.output), 65536);
  writeFileSync(f.script, '#!/bin/sh\nsleep 2\nprintf PRIVATE > timed-out-effect\n');
  f.data.scripts[0].sha256 = createHash('sha256').update(readFileSync(f.script)).digest('hex'); f.save(); f.start();
  const timed = f.begin('bash', { command: f.script + ' check', timeout: 0.05 });
  await assert.rejects(runScript(f.guard, timed), { code: 'script-timeout' }); timed.close();
  assert.equal(existsSync(join(f.root, 'timed-out-effect')), false);
});
