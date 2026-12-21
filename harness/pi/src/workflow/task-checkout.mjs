import { lstatSync, mkdirSync, realpathSync } from 'node:fs';
import { join } from 'node:path';
import { allocationRoot, field, git, gitOutput, legacyWorktreeRoot, readCandidate, record, requireCanonicalDirectories, requireRegisteredCheckout } from '../build/target.mjs';
import { registeredProject, runProject } from './project-command.mjs';

const registrationRows = cwd => git(cwd, 'worktree', 'list', '--porcelain', '-z').split('\0\0').filter(Boolean).map(row => row.split('\0'));
const present = path => {
  try { return lstatSync(path); } catch (error) { if (error.code !== 'ENOENT') throw error; }
};

// Native Git preparation is Agent OS policy. Shared skills still read other targets' own rules.
export function agentOsBase(cwd) {
  let manifest;
  try { manifest = git(cwd, 'show', 'HEAD:harness/pi/package.json'); }
  catch { return; }
  if (JSON.parse(manifest).name !== '@fight/agent-os-pi') return;
  const base = registrationRows(cwd)[0][0].slice(9);
  requireRegisteredCheckout(cwd, { base, checkout: git(cwd, 'rev-parse', '--show-toplevel') });
  return base;
}

export function requireCanonicalRunRoot(base) {
  for (const path of [join(base, '.runs'), join(base, '.runs/build')]) {
    const info = present(path);
    if (info && (!info.isDirectory() || realpathSync(path) !== path)) throw Error(`Not a canonical scratch directory: ${path}`);
  }
}

const taskFile = task => `planning/tasks/${task.slice(5)}-TASK.md`;
function approvedTask(base, head, task) {
  const read = (id, archive = false) => {
    try { return record(base, head, archive ? `planning/tasks/archive/${id.slice(5)}-TASK.md` : taskFile(id)); }
    catch { throw Error(`${id}: no readable TASK record at ${head}. Verify the approved base and TASK.`); }
  };
  const taskRecord = read(task), blockers = field(taskRecord, 'blocked_by');
  if (field(taskRecord, 'id') !== task || !['ready-for-agent', 'in-progress'].includes(field(taskRecord, 'status')) || blockers === undefined) {
    throw Error(`${task}: the committed TASK is not runnable at ${head}.`);
  }
  for (const blocker of blockers ? blockers.split(',').map(id => id.trim()) : []) {
    if (!/^TASK-\d{5}$/.test(blocker)) throw Error(`${task}: invalid blocker ${blocker}.`);
    let dependency;
    try { dependency = read(blocker); } catch { dependency = read(blocker, true); }
    if (field(dependency, 'id') !== blocker || !['done', 'wontfix'].includes(field(dependency, 'status'))) throw Error(`${task}: unresolved blocker ${blocker}.`);
  }
  return taskRecord;
}

export function selectTaskCheckout(base, task, selected = null, continuing = false, project = registeredProject(base)) {
  const prefix = `task-${task.slice(5)}`;
  const ownsBranch = branch => branch === `feature/${prefix}` || branch.startsWith(`feature/${prefix}-`);
  let onto;
  try { git(base, 'remote', 'get-url', 'origin'); onto = git(base, 'rev-parse', '--verify', 'refs/remotes/origin/develop^{commit}'); }
  catch { throw Error(`${task}: verify origin and fetch origin/develop before starting.`); }
  const approved = approvedTask(base, onto, task);
  const verifySubject = (checkout, candidate) => {
    try { if (!continuing) git(base, 'merge-base', '--is-ancestor', onto, candidate.head); }
    catch { throw Error(`${task}: ${checkout} does not contain the fetched origin/develop. Reconcile the base first.`); }
    approvedTask(base, candidate.head, task);
    if (['MERGE_HEAD', 'CHERRY_PICK_HEAD', 'REVERT_HEAD', 'rebase-merge', 'rebase-apply', 'sequencer', 'BISECT_START', 'index.lock'].some(name =>
      present(git(checkout, 'rev-parse', '--path-format=absolute', '--git-path', name))) ||
      !continuing && git(checkout, '--no-optional-locks', 'status', '--porcelain=v1', '--untracked-files=all', '--ignore-submodules=none')) {
      throw Error(`${task}: ${checkout} has pending changes or a Git operation. Leave them in place and reconcile the checkout.`);
    }
  };
  if (project && selected !== base) {
    const result = runProject(project, { base, checkout: selected, task }, 'worktree', { onto });
    if (!result.ok) throw Error(result.diagnostic ?? 'fight-project could not select the TASK checkout');
    const checkout = result.checkout;
    requireRegisteredCheckout(base, { base, checkout });
    const candidate = readCandidate(checkout);
    if (checkout === base || !ownsBranch(candidate.branch) || !result.completed.includes('checkout_ready')) {
      throw Error(`${task}: fight-project did not return an isolated TASK checkout`);
    }
    verifySubject(checkout, candidate);
    return { ...candidate, checkout, project };
  }
  const slug = (field(approved, 'title') ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 70).replace(/-$/, '') || 'work';
  const branches = gitOutput(base, 'for-each-ref', '--format=%(refname:lstrip=2)', `refs/heads/feature/${prefix}`, `refs/heads/feature/${prefix}-*`).split('\n').filter(ownsBranch);
  const rows = registrationRows(base);
  if (branches.length > 1) throw Error(`${task}: multiple local TASK branches. Reconcile ownership before starting.`);
  const branch = branches[0] ?? `feature/${prefix}-${slug}`;
  const ref = `branch refs/heads/${branch}`;
  const registered = rows.find(row => row.includes(ref));
  const registeredPath = registered?.[0].slice(9);
  if (selected && registeredPath && selected !== registeredPath || !selected && registeredPath === base) {
    throw Error(`${task}: its branch is already registered at ${registeredPath}. Use that exact checkout explicitly or reconcile it first.`);
  }
  const root = selected || registered ? null : allocationRoot(base);
  const checkout = selected ?? registeredPath ?? join(root, prefix);
  const verify = (canStartMain = false) => {
    try { requireRegisteredCheckout(base, { base, checkout }); }
    catch { throw Error(`${task}: ${checkout} is not an exact registered checkout of this repository.`); }
    const row = registrationRows(base).find(row => row[0] === `worktree ${checkout}`);
    const candidate = readCandidate(checkout);
    const startMain = canStartMain && checkout === base && candidate.branch === 'develop' && candidate.head === onto && !registered;
    if (((!ownsBranch(candidate.branch) || candidate.branch !== branch) && !startMain) || row.some(item => /^(locked|prunable)( |$)/.test(item))) {
      throw Error(`${task}: ${checkout} is locked or not on the expected TASK branch or clean main develop base.`);
    }
    verifySubject(checkout, candidate);
    return { ...candidate, checkout, startMain, ...(project && { project: { ...project, main: selected === base } }) };
  };
  const verifyExistingBranch = () => {
    if (!branches.length) return;
    const head = git(base, 'rev-parse', '--verify', `refs/heads/${branch}^{commit}`);
    try { git(base, 'merge-base', '--is-ancestor', onto, head); }
    catch { throw Error(`${task}: ${branch} does not contain the fetched origin/develop. Reconcile the base first.`); }
    approvedTask(base, head, task);
  };
  if (selected || registered) {
    const current = verify(!continuing);
    if (!current.startMain) return current;
    verifyExistingBranch();
    try { git(base, '-c', 'core.hooksPath=/dev/null', 'switch', '--no-overwrite-ignore', ...(branches.length ? [branch] : ['-c', branch, onto])); }
    catch (error) { throw Error(`${task}: could not select main. ${error.stderr?.trim() || error.message}`); }
    return verify();
  }
  if (present(checkout)) throw Error(`${task}: worktree destination already exists: ${checkout}. Nothing was reused or replaced.`);
  try {
    requireCanonicalDirectories(root);
    if (root === legacyWorktreeRoot(base)) git(base, 'check-ignore', '--no-index', '--', `${checkout}/`);
    verifyExistingBranch();
    mkdirSync(root, { recursive: true, mode: 0o700 });
    if (realpathSync(root) !== root) throw Error('worktree directory is not canonical');
    git(base, '-c', 'core.hooksPath=/dev/null', 'worktree', 'add', ...(branches.length ? [checkout, branch] : ['-b', branch, checkout, onto]));
    return verify();
  } catch (error) {
    throw Error(`${task}: could not prepare ${checkout}; inspect that path and Git registration before retrying. ${error.stderr?.trim() || error.message}`);
  }
}
