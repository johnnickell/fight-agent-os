import { execFileSync } from 'node:child_process';
import { lstatSync } from 'node:fs';
import { relative } from 'node:path';
import { git, readCandidate, requireRegisteredCheckout } from './target.mjs';

const oid = /^[0-9a-f]{40}$/;
const sessionId = /^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i;
const prUrl = /^https:\/\/github\.com\/([\w.-]+\/[\w.-]+)\/pull\/([1-9]\d*)$/;
const originUrl = /^(?:https:\/\/github\.com\/|git@github\.com:)([\w.-]+\/[\w.-]+?)(?:\.git)?$/;
const fields = 'url,state,title,isCrossRepository,baseRefName,headRefName,headRefOid';
const fail = reason => { throw new Error(`${reason}. Reconcile the original Land attempt and exact open PR before dispatch; do not replay Land`); };
const gh = (cwd, ...args) => JSON.parse(execFileSync('gh', args, {
  cwd, encoding: 'utf8', timeout: 10000, maxBuffer: 128 * 1024, stdio: ['ignore', 'pipe', 'pipe'],
}));
const repoFor = base => {
  let origin;
  try { origin = git(base, 'remote', 'get-url', 'origin'); }
  catch { return; } // A local-only target cannot supply a GitHub publication binding.
  return originUrl.exec(origin)?.[1];
};
export const completedLand = row => row?.workflow === 'build' && row.role === 'land' && row.admitted === true &&
  row.executionSettled === true && row.state === 'completed' && row.upstreamStatus === 'completed' && !row.reason &&
  row.acceptance === false && sessionId.test(row.session) && row.session !== row.parent;

function observeOpen({ base, branch, task }, expected) {
  const repo = repoFor(base);
  if (!repo && !expected) return null;
  const number = prUrl.exec(expected?.pr);
  if (!repo || expected && number?.[1] !== repo) fail('Publication repository changed');
  const options = ['--repo', `github.com/${repo}`, '--json', fields];
  let rows;
  try {
    rows = gh(base, 'pr', 'list', '--state', 'open', '--head', branch, '--limit', '2', ...options);
  } catch { fail('Publication could not be read from GitHub'); }
  if (!Array.isArray(rows) || rows.length > 1) fail('Ambiguous publication for the original branch');
  if (!rows.length) {
    if (expected) fail('The original PR is no longer the open PR for this branch');
    return null;
  }
  const pr = rows[0];
  if (prUrl.exec(pr.url)?.[1] !== repo || pr.state !== 'OPEN' || pr.isCrossRepository !== false ||
      pr.headRefName !== branch || !pr.baseRefName || pr.baseRefName === branch || !oid.test(pr.headRefOid) ||
      !new RegExp(`\\b${task}\\b`).test(pr.title) || expected && (pr.url !== expected.pr || pr.baseRefName !== expected.baseBranch)) {
    fail('Publication PR, repository, base or branch changed');
  }
  return { pr: pr.url, baseBranch: pr.baseRefName, branch, head: pr.headRefOid };
}

function taskMetadata(base, head, path) {
  try {
    const block = /^---\r?\n([\s\S]*?)\r?\n---(?:\r?\n|$)/.exec(git(base, 'show', `${head}:${path}`));
    const field = key => {
      const rows = [...(block?.[1] ?? '').matchAll(new RegExp(`^${key}:[ \\t]*(.*)$`, 'gm'))];
      return rows.length === 1 ? rows[0][1].trim() : undefined;
    };
    return { id: field('id'), pr: field('pr'), status: field('status') };
  } catch { return {}; }
}

// No arbitrary Markdown, new records, rename, mode change or changed requirements qualify for legacy inference.
function legacyCloseout(row, publication) {
  const { base, task, head: input } = row, { head, pr, baseBranch } = publication;
  const path = `planning/tasks/${task.slice(5)}-TASK.md`;
  if (baseBranch !== 'develop' || git(base, 'rev-list', '--parents', '-n', '1', head) !== `${head} ${input}`) {
    fail('Legacy publication is not a direct closeout on the supported base');
  }
  const views = new Set(['planning/ROADMAP.md', 'planning/tasks/BOARD.md', 'planning/tasks/README.md']);
  const changes = git(base, 'diff', '--raw', '--no-renames', input, head).split('\n');
  const changed = changes.map(line => /^:100644 100644 [\da-f]+ [\da-f]+ M\t(.+)$/.exec(line)?.[1]);
  if (!changed.includes(path) || changed.some(file => file !== path && !views.has(file))) fail('Legacy publication contains a non-closeout delta');
  // Generated sections may refresh. Elsewhere a closeout can only change lines that identify this TASK or PR.
  const subject = new RegExp(`\\b${task}\\b|\\b${task.slice(5)}-TASK\\.md\\b`);
  const authored = (ref, file) => git(base, 'show', `${ref}:${file}`)
    .replace(/^(<!-- planning:([\w-]+) -->)\r?\n[\s\S]*?^(<!-- \/planning:\2 -->)$/gm, '$1\n$3')
    .split('\n').filter(line => !subject.test(line) && !line.includes(pr)).join('\n');
  if (changed.some(file => views.has(file) && authored(input, file) !== authored(head, file))) {
    fail('Legacy publication changes unrelated planning text');
  }
  const before = taskMetadata(base, input, path), after = taskMetadata(base, head, path);
  if (before.id !== task || after.id !== task || after.status !== 'done' || after.pr !== pr || before.pr && before.pr !== pr) {
    fail('Legacy TASK closeout does not identify this open PR');
  }
  const record = ref => /^---\r?\n([\s\S]*?)\r?\n---\r?\n([\s\S]*)$/.exec(git(base, 'show', `${ref}:${path}`));
  const [, oldFields, oldBody] = record(input) ?? [], [, newFields, newBody] = record(head) ?? [];
  const stableFields = value => value?.replace(/^(?:status|order|pr):[^\n]*\n?/gm, '');
  if (oldBody === undefined || newBody === undefined || stableFields(oldFields) !== stableFields(newFields)) fail('Legacy publication changes TASK metadata outside closeout');
  // Land may append a completion record; existing requirements must remain byte-for-byte intact.
  const suffix = newBody.slice(oldBody.length);
  if (newBody !== oldBody && (!newBody.startsWith(oldBody) || !/^\n\n## (?:Completion|Delivery)\b/.test(suffix))) {
    fail('Legacy publication changes TASK requirements');
  }
}

export function verifyPublication(row, expected) {
  const actual = observeOpen(row, expected);
  if (!actual || actual.head !== expected.head || actual.branch !== expected.branch) fail('The exact open PR head changed');
  return actual;
}

export function checkoutRemoved({ base, checkout }) {
  if (checkout === base) return false;
  try { lstatSync(checkout); return false; }
  catch (error) { if (error.code !== 'ENOENT') throw error; }
  return !git(base, 'worktree', 'list', '--porcelain', '-z').split('\0').includes(`worktree ${checkout}`);
}

export function capturePublication(row, previous) {
  const publication = observeOpen(row, previous);
  if (!publication) {
    if (repoFor(row.base) && publishedCandidate(row) !== row.head) fail('No open PR was found for the Land output');
    return null;
  }
  const actual = publishedCandidate(row);
  if (actual !== publication.head) fail('Land output and published PR head disagree');
  try { git(row.base, 'merge-base', '--is-ancestor', row.head, publication.head); }
  catch { fail('The published head does not descend from the Land input'); }
  return publication;
}

function publishedCandidate(row) {
  if (checkoutRemoved(row)) return git(row.base, 'rev-parse', '--verify', `refs/heads/${row.branch}`);
  requireRegisteredCheckout(row.base, row);
  const candidate = readCandidate(row.checkout);
  if (candidate.branch !== row.branch) fail('The original checkout branch changed');
  return candidate.head;
}

export function recoverPublication(row, candidate) {
  if (row.publication) return verifyPublication(row, row.publication);
  if (row.publication === null) {
    if (candidate?.head !== row.head || observeOpen(row)) fail('Land did not record publication of the current head');
    return null;
  }
  // Only older receipts can infer an output. Use committed TASK metadata, not pending edits or model prose.
  const record = taskMetadata(row.base, candidate?.head, `planning/tasks/${row.task.slice(5)}-TASK.md`);
  const publication = observeOpen(row, record.pr && { pr: record.pr, baseBranch: 'develop' });
  if (!publication) {
    if (candidate?.head !== row.head) fail('No open PR proves the changed checkout head');
    return null;
  }
  if (publication.head !== candidate?.head) fail('Original checkout and published PR head disagree');
  if (publication.head !== row.head) legacyCloseout(row, publication);
  else if (publication.baseBranch !== 'develop' || record.id !== row.task || record.pr !== publication.pr) {
    fail('Legacy publication is missing an exact TASK and base binding');
  }
  return publication;
}
