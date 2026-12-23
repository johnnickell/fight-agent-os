import { spawn } from 'node:child_process';
import { PolicyDenied } from './policy.mjs';

/** Execute only the exact digest-bound script/argv, never a shell command string */
export async function runScript(policy, operation, spawnProcess = spawn) {
  const selected = policy.command(operation);
  const signal = operation.controller.signal;
  if (signal.aborted) throw new PolicyDenied('stale-operation');
  // command() rechecks policy, sources, script digest and cwd immediately before spawn.
  const child = spawnProcess(selected.path, selected.args, { cwd: selected.cwd, detached: true,
    env: { PATH: '/usr/bin:/bin', LANG: 'C', LC_ALL: 'C' }, stdio: ['ignore', 'pipe', 'pipe'] });
  let output = Buffer.alloc(0), truncated = false, timedOut = false;
  const collect = (chunk) => {
    const remaining = 65536 - output.length;
    if (chunk.length > remaining) truncated = true;
    output = Buffer.concat([output, chunk.subarray(0, remaining)]);
  };
  child.stdout.on('data', collect);
  child.stderr.on('data', collect);
  const kill = () => { try { if (child.pid) process.kill(-child.pid, 'SIGKILL'); } catch { /* Already gone */ } };
  signal.addEventListener('abort', kill, { once: true });
  if (signal.aborted) kill();
  const timer = setTimeout(() => { timedOut = true; kill(); }, selected.timeout * 1000);
  try {
    // exit, not close: a detached descendant may retain stdout after the direct child exits.
    const exitCode = await new Promise((resolve, reject) => {
      child.once('error', () => reject(new PolicyDenied('script-start-failed')));
      child.once('exit', (code) => resolve(code ?? 1));
    });
    if (signal.aborted) throw new PolicyDenied('stale-operation');
    if (timedOut) throw new PolicyDenied('script-timeout');
    return { output: output.toString('utf8'), truncated, exitCode };
  } finally {
    clearTimeout(timer);
    signal.removeEventListener('abort', kill);
    kill();
    child.stdout.destroy(); child.stderr.destroy();
  }
}
