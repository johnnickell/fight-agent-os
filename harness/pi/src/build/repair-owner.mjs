import { execFileSync } from 'node:child_process';
import { glob, open, readFile, realpath, stat } from 'node:fs/promises';
import { isAbsolute, join } from 'node:path';

const quote = value => "'" + value.replaceAll("'", "'\\''") + "'";
const printable = value => typeof value === 'string' && !/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u.test(value);
const sessionId = /^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i;

export function worktreeRoots(cwd) {
  return execFileSync('git', ['-C', cwd, 'worktree', 'list', '--porcelain', '-z'],
    { encoding: 'utf8', timeout: 3000 }).split('\0').filter(row => row.startsWith('worktree ')).map(row => row.slice(9));
}

// A stage receipt narrows discovery. Only the coordinator's own saved entries identify its repair history.
async function savedHistory(file, id, task, roots) {
  if (!file || !isAbsolute(file) || !printable(file)) return;
  const handle = await open(file, 'r');
  try {
    let cwd, history;
    for await (const line of handle.readLines()) {
      if (cwd === undefined) {
        const header = JSON.parse(line);
        if (header.type !== 'session' || header.id !== id || !roots.includes(header.cwd) || !printable(header.cwd)) return;
        cwd = header.cwd;
      } else if (line.includes('fight-build-sdk-attempt-v1')) {
        const { type, customType, data } = JSON.parse(line);
        if (type === 'custom' && customType === 'fight-build-sdk-attempt-v1' && data?.parent === id && data.task === task) {
          history = data;
        }
      }
    }
    if (history?.workflow === 'build' && Number.isSafeInteger(history.repairsUsed) && Number.isSafeInteger(history.repairLimit)) {
      return { id, cwd, file, history };
    }
  } finally { await handle.close(); }
}

export async function repairOwnerHint({ roots, current, task, find }) {
  const base = roots[0], taskDir = join(base, '.runs/build', task);
  const parents = new Set();
  if (await realpath(taskDir).catch(() => null) === taskDir) {
    for await (const relative of glob('**/sdk-outcome.json', { cwd: taskDir, exclude: ['**/sessions/**'] })) {
      const file = join(taskDir, relative);
      try {
        if (await realpath(file) !== file) continue;
        const info = await stat(file);
        if (!info.isFile() || info.size > 64 * 1024) continue;
        const receipt = JSON.parse(await readFile(file, 'utf8'));
        if (receipt.workflow === 'build' && receipt.task === task && receipt.base === base &&
            join(receipt.attempt, 'sdk-outcome.json') === file && sessionId.test(receipt.parent)) parents.add(receipt.parent);
      } catch { /* A missing or incomplete receipt cannot identify a session. */ }
    }
  }
  const owners = [];
  for (const id of parents) {
    for (const cwd of roots) {
      try {
        const owner = await savedHistory(find(cwd, id), id, task, roots);
        if (owner) { owners.push(owner); break; }
      } catch { /* Try the next registered checkout. */ }
    }
  }
  if (!owners.length) return `Could not verify a saved Build session for ${task} from this project's stage receipts. In the original Build terminal, check /session and /fight-workflow.`;
  const format = ({ id, history }) => `${id} (${history.repairsUsed} of ${history.repairLimit} repairs used)`;
  const here = owners.find(owner => owner.id === current);
  if (here) return `This session owns Build history for ${task}: ${format(here)}. Check /fight-workflow and select the original Build and checkout before retrying.`;
  const heading = owners.length === 1 ? `You are in a different Pi session. Resume the Build for ${task} from a shell:` :
    `Multiple Build sessions have history for ${task}. Choose the intended run before resuming from a shell:`;
  return [heading, ...owners.map(owner => `${format(owner)}\ncd -- ${quote(owner.cwd)} && pi --session ${quote(owner.file)}`)].join('\n');
}
