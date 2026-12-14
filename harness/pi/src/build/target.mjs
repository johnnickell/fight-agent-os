import { execFileSync } from 'node:child_process';
import { lstatSync, readFileSync, realpathSync } from 'node:fs';
import { basename, dirname, isAbsolute, join } from 'node:path';

export const gitOutput = (cwd, ...args) => execFileSync('git', ['-C', cwd, ...args], {
  encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], timeout: 5000, maxBuffer: 1024 * 1024,
});
export const git = (...args) => gitOutput(...args).trim();
export const record = (base, head, path) => /^---\r?\n([\s\S]*?)\r?\n---\r?\n([\s\S]*)$/.exec(gitOutput(base, 'show', `${head}:${path}`));
export const field = (record, key) => {
  const rows = [...(record?.[1] ?? '').matchAll(new RegExp(`^${key}:[ \\t]*(.*)$`, 'gm'))];
  return rows.length === 1 ? rows[0][1].trim() : undefined;
};
export const canonical = path => typeof path === 'string' && isAbsolute(path) && realpathSync(path) === path;

const common = path => realpathSync(git(path, 'rev-parse', '--path-format=absolute', '--git-common-dir'));

export function worktreeRoots(cwd) {
  const roots = gitOutput(cwd, 'worktree', 'list', '--porcelain', '-z')
    .split('\0\0').filter(Boolean).map(block => block.split('\0')[0].slice('worktree '.length));
  // Git lists the primary worktree first, including from a linked subdirectory.
  const [base] = roots;
  if (!canonical(base) || git(base, 'rev-parse', '--show-toplevel') !== base || common(base) !== common(cwd)) {
    throw new Error('stage-base-mismatch');
  }
  return roots;
}

export const taskEvidenceDir = (base, task, run) => join(base, '.runs/tasks', task, 'runs', basename(run));
export const legacyWorktreeRoot = base => join(base, '.runs/worktrees');
export const siblingWorktreeRoot = base => join(dirname(base), '.worktrees', basename(base), 'source');

export function allocationRoot(base) {
  const directory = join(base, '.config');
  const declaration = join(directory, 'fight-worktree-layout');
  const layout = 'sibling-v1\n';
  const invalid = () => Error(`Invalid worktree layout declaration: ${declaration}`);
  try {
    if (!lstatSync(directory).isDirectory()) throw invalid();
    const info = lstatSync(declaration);
    if (!info.isFile() || info.size !== layout.length || !canonical(declaration) || readFileSync(declaration, 'utf8') !== layout) {
      throw invalid();
    }
  } catch (error) { if (error.code === 'ENOENT') return legacyWorktreeRoot(base); throw error; }
  return siblingWorktreeRoot(base);
}

export function requireCanonicalDirectories(root, kind = 'Worktree parent') {
  for (let parent = root; parent !== dirname(parent); parent = dirname(parent)) {
    try {
      if (!lstatSync(parent).isDirectory() || !canonical(parent)) throw Error(`${kind} is not canonical: ${parent}`);
    } catch (error) { if (error.code !== 'ENOENT') throw error; }
  }
}

export function requireRegisteredCheckout(cwd, { checkout, base }) {
  if (!canonical(checkout) || git(checkout, 'rev-parse', '--show-toplevel') !== checkout) throw new Error('stage-checkout-mismatch');
  const roots = worktreeRoots(cwd);
  if (roots[0] !== base) throw new Error('stage-base-mismatch');
  if (!roots.includes(checkout) || common(base) !== common(checkout)) throw new Error('stage-checkout-unregistered');
}

export function readCandidate(checkout) {
  return { head: git(checkout, 'rev-parse', 'HEAD'), branch: git(checkout, 'branch', '--show-current') };
}
