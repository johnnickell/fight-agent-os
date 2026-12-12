// Exercise the PHP Sync monitor with a private PATH that cannot resolve the real Pi.
import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { copyFileSync, existsSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { setTimeout as wait } from 'node:timers/promises';
import { fileURLToPath } from 'node:url';

const php = spawnSync('php', ['-r', 'echo PHP_BINARY;'], { env: { PATH: process.env.PATH }, encoding: 'utf8', timeout: 5000 });
assert.ifError(php.error);
assert.equal(php.status, 0, php.stderr);
const source = fileURLToPath(new URL('../../src/', import.meta.url));
const monitor = 'observation/run-stage.php';
// Keep the Unix socket path short even on hosts with a long TMPDIR.
const root = realpathSync(mkdtempSync('/tmp/fight-shutdown-'));

function replaceOnce(text, anchor, replacement) {
  assert.equal(text.split(anchor).length, 2, `Monitor changed; review the fixture anchor: ${anchor}`);
  return text.replace(anchor, () => replacement);
}

function controlledMonitor() {
  // Park only the bootstrap in a private copy; never instrument the monitor used by Sync.
  const src = join(root, 'controlled/src');
  mkdirSync(join(src, 'observation'), { recursive: true });
  for (const path of ['stage-roles.json', monitor, 'observation/stage-observation.php', 'observation/StageProgress.php',
    'observation/PassiveStageObservation.php', 'observation/SocketStageObservation.php']) {
    copyFileSync(join(source, path), join(src, path));
  }
  const bootstrap = 'observation/StageChild.php';
  const loop = 'observation/stage-monitor-functions.php';
  const beforeGroup = 'if (posix_setsid() < 0';
  const afterCancellation = 'if ($terminationAt !== null && $now - $terminationAt >= 5) {';
  const parked = replaceOnce(readFileSync(join(source, bootstrap), 'utf8'), beforeGroup, `touch('bootstrap-held');
            $deadline = hrtime(true) + 15_000_000_000;
            while (!file_exists('bootstrap-release')) {
                if (hrtime(true) >= $deadline) { exit(98); }
                usleep(20_000);
            }
            touch('bootstrap-released');
            ${beforeGroup}`);
  writeFileSync(join(src, bootstrap), parked);
  writeFileSync(join(src, loop), replaceOnce(readFileSync(join(source, loop), 'utf8'), afterCancellation,
    `if ($forced) { touch('cancel-handled'); }\n            ${afterCancellation}`));
  return join(src, monitor);
}

async function ready(path, child) {
  const deadline = performance.now() + 8000;
  while (!existsSync(path)) {
    assert(child.pid && child.exitCode === null && child.signalCode === null, `Monitor exited before ${path}`);
    assert(performance.now() < deadline, `Monitor did not reach ${path}`);
    await wait(20);
  }
}

async function check(name, expected, executable, cancel = false) {
  const cwd = join(root, name);
  const attempt = join(cwd, 'attempt');
  const socket = join(cwd, 'var/o.sock');
  const marker = join(cwd, 'pi-ran');
  mkdirSync(attempt, { recursive: true, mode: 0o700 });
  mkdirSync(join(cwd, 'var'), { mode: 0o700 });
  if (executable !== undefined) writeFileSync(join(cwd, 'pi'), executable, { mode: 0o700 });
  writeFileSync(join(attempt, 'request.md'), 'Inert process diagnostic only.\n');
  const child = spawn(php.stdout, [cancel ? controlledMonitor() : join(source, monitor),
    '--attempt', attempt, '--task', 'TASK-00000', '--role', 'engineer', '--provider', 'fixture', '--model', 'inert',
    '--thinking', 'off', '--timeout', '20', '--observe-socket', socket], {
    cwd, env: { PATH: cwd }, stdio: ['ignore', 'ignore', 'inherit'], detached: true, timeout: 30_000, killSignal: 'SIGKILL',
  });
  const completion = new Promise((resolve) => {
    child.once('error', resolve);
    child.once('close', (code, signal) => resolve({ code, signal }));
  });
  let result;
  try {
    if (cancel) {
      await ready(join(cwd, 'bootstrap-held'), child);
      assert(child.kill('SIGTERM'), 'Could not signal the owned monitor');
      await ready(join(cwd, 'cancel-handled'), child);
    }
  } finally {
    if (cancel) writeFileSync(join(cwd, 'bootstrap-release'), '');
    result = await completion;
  }
  if (result instanceof Error) throw result;
  const read = (path) => readFileSync(join(attempt, path), 'utf8');
  assert(existsSync(join(attempt, 'progress.log')), `${name}: monitor did not start (exit ${result.code}, signal ${result.signal})`);
  const progress = read('progress.log');
  assert.deepEqual(result, { code: expected, signal: null }, `${name}: ${progress}`);
  assert.equal(read('exit-code'), `${expected}\n`);
  if (expected === 127) {
    assert.doesNotMatch(progress, /Cannot start Pi/);
    assert.equal(read('pi-exit-code'), '127\n');
    assert.deepEqual(JSON.parse(read('process.json')), { monitor_pid: child.pid, pi_pid: Number(readFileSync(marker, 'utf8')) });
  } else {
    assert.match(progress, cancel ? /Cancellation requested/ : /Cannot start Pi/);
    if (cancel) {
      assert(existsSync(join(cwd, 'bootstrap-released')), 'Bootstrap did not resume after cancellation');
    } else {
      assert.doesNotMatch(progress, /Process-group shutdown unverified/);
    }
    for (const path of [marker, join(attempt, 'process.json'), join(attempt, 'pi-exit-code')]) {
      assert(!existsSync(path), `${name}: unexpected execution evidence at ${path}`);
    }
  }
  for (const path of [socket, join(attempt, 'dispatch.lock/exec'), join(attempt, 'sessions')]) {
    assert(!existsSync(path), `${name}: unexpected retained state at ${path}`);
  }
  console.log(`${name}: exit ${expected}, evidence matched`);
}

try {
  const inertPi = '#!/bin/sh\nprintf "%s\\n" "$$" > pi-ran\nexit 127\n';
  await check('missing-pi', 1);
  await check('missing-interpreter', 1, `#!${root}/missing-interpreter-executable\n`);
  await check('real-exit-127', 127, inertPi);
  await check('cancel-before-setsid', 143, inertPi, true);
} finally {
  rmSync(root, { recursive: true, force: true });
}
