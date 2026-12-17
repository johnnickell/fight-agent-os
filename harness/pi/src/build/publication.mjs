import { execFileSync } from 'node:child_process';
import { lstatSync, readFileSync } from 'node:fs';
import { dirname, isAbsolute, join, normalize } from 'node:path';
import { canonical, field, git, gitOutput, readCandidate, record, requireRegisteredCheckout, worktreeRoots } from './target.mjs';
import { revisionSnapshot } from './revision-edits.mjs';

const oid = /^[0-9a-f]{40}$/;
const sessionId = /^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i;
const prUrl = /^https:\/\/github\.com\/([\w.-]+\/[\w.-]+)\/pull\/([1-9]\d*)$/;
const originUrl = /^(?:https:\/\/github\.com\/|git@github\.com:)([\w.-]+\/[\w.-]+?)(?:\.git)?$/;
const fields = 'url,state,title,isCrossRepository,baseRefName,headRefName,headRefOid,isDraft';
const fail = reason => { throw new Error(`${reason}. Reconcile the original Land attempt and exact open PR before dispatch; do not replay Land`); };
const competingOpen = pr => fail(`Found a competing open PR ${pr} on the original branch`);
const gh = (cwd, ...args) => JSON.parse(execFileSync('gh', args, {
  cwd, encoding: 'utf8', timeout: 10000, maxBuffer: 128 * 1024, stdio: ['ignore', 'pipe', 'pipe'],
}));
const repoFor = base => {
  let origin;
  try { origin = git(base, 'remote', 'get-url', 'origin'); }
  catch { return; } // A local-only target cannot supply a GitHub publication binding.
  return originUrl.exec(origin)?.[1];
};
export const settledLand = row => row?.workflow === 'build' && row.role === 'land' && row.admitted === true &&
  row.executionSettled === true && row.state === 'completed' && row.upstreamStatus === 'completed' && !row.reason &&
  row.acceptance === false && sessionId.test(row.session) && row.session !== row.parent;
export const completedLand = row => settledLand(row) && row.publication?.draft !== true;

function observeOpen({ base, branch, task }, expected, allowMissing = false) {
  const repo = repoFor(base);
  if (!repo && !expected) return null;
  if (!repo || expected?.repo && expected.repo !== repo || expected?.pr && prUrl.exec(expected.pr)?.[1] !== repo) {
    fail('Publication repository changed');
  }
  const options = ['--repo', `github.com/${repo}`, '--json', fields];
  let rows;
  try {
    rows = gh(base, 'pr', 'list', '--state', 'open', '--head', branch, '--limit', '2', ...options);
  } catch { fail('Publication could not be read from GitHub'); }
  if (!Array.isArray(rows) || rows.length > 1) fail('Ambiguous publication for the original branch');
  if (!rows.length) {
    if (expected?.pr && !allowMissing) fail('The original PR is no longer the open PR for this branch');
    return null;
  }
  const pr = rows[0];
  if (prUrl.exec(pr.url)?.[1] !== repo || pr.state !== 'OPEN' || pr.isCrossRepository !== false || typeof pr.isDraft !== 'boolean' ||
      pr.headRefName !== branch || !pr.baseRefName || pr.baseRefName === branch || !oid.test(pr.headRefOid) ||
      !new RegExp(`\\b${task}\\b`).test(pr.title)) {
    fail('Publication PR, repository, base or branch changed');
  }
  if (expected?.pr && pr.url !== expected.pr) competingOpen(pr.url);
  if (expected?.baseBranch && pr.baseRefName !== expected.baseBranch) fail('Publication PR, repository, base or branch changed');
  return { pr: pr.url, baseBranch: pr.baseRefName, branch, head: pr.headRefOid, ...(pr.isDraft === true && { draft: true }) };
}

const taskRecord = (base, head, path) => {
  try { return record(base, head, path); } catch { return null; }
};

export const publicationDiff = (base, input, head) => git(base, '-c', 'core.quotePath=true', 'diff',
  '--no-ext-diff', '--no-textconv', '--no-color', '--no-renames', '--stat=90,60,8', input, head, '--') || 'No file changes.';

// Merged recovery must distinguish the historical closeout from later changes to the approved TASK.
function legacyCloseout(row, publication, pendingPR = false) {
  const { base, task, head: input } = row, { head, pr, baseBranch } = publication;
  const path = `planning/tasks/${task.slice(5)}-TASK.md`;
  if (baseBranch !== 'develop') fail('Legacy publication is not on the supported base');
  verifyPublishedCommit(row, publication);
  const views = new Map([['planning/ROADMAP.md', ['epics', 'frontier']], ['planning/tasks/BOARD.md', ['board']],
    ['planning/tasks/README.md', ['records']]]);
  const changes = git(base, 'diff', '--raw', '--no-renames', input, head).split('\n');
  const changed = changes.map(line => /^:100644 100644 [\da-f]+ [\da-f]+ M\t(.+)$/.exec(line)?.[1]);
  if (!changed.includes(path) || changed.some(file => file !== path && !views.has(file))) fail('Legacy publication contains a non-closeout delta');
  const before = record(base, input, path), after = record(base, head, path);
  const status = field(before, 'status'), oldPR = field(before, 'pr');
  if (field(before, 'id') !== task || field(after, 'id') !== task || !status || field(after, 'status') !== 'done' ||
      field(after, 'pr') !== (pendingPR ? '' : pr) || oldPR === undefined || oldPR && oldPR !== pr) {
    fail('Legacy TASK closeout does not identify this PR');
  }
  const order = field(after, 'order');
  const stableFields = value => value.replace(/^(?:status|order|pr):[^\n]*\n?/gm, '');
  if (stableFields(before[1]) !== stableFields(after[1]) || order && order !== field(before, 'order') ||
      [before, after].some(doc => [...doc[1].matchAll(/^order:/gm)].length > 1)) {
    fail('Legacy publication changes TASK metadata outside closeout');
  }
  if (before[2] !== after[2]) fail('Legacy publication changes TASK requirements or appends unverified prose');
  // Only exact TASK rows in known generated sections have mutable administrative cells.
  const link = new RegExp(`^\\[${task}\\]\\((?:tasks/)?${task.slice(5)}-TASK\\.md\\)$`);
  const unverified = () => fail('Legacy publication changes unrelated planning text or unverified generated rows');
  const project = (ref, file) => {
    const boardRows = [], viewStatus = ref === input ? status : 'done';
    const text = gitOutput(base, 'show', `${ref}:${file}`).replace(
      /^(<!-- planning:([\w-]+) -->)\r?\n([\s\S]*?)^(<!-- \/planning:\2 -->)\r?$/gm, (block, start, name, body, end) => {
        if (!views.get(file).includes(name)) return block;
        if (name === 'board') {
          const projected = body.replace(/^## ([^\n]+)\n(\n?\| Order \|[^\n]+\n\|[-: |]+\n)((?:\|[^\n]+\n)*)/gm,
            (table, section, header, rows) => {
              if (header.split('\n').find(line => line.startsWith('|')).split('|').length !== 9) return table;
              const empty = '| None | — | — | — | — | — | — |\n';
              if (rows === empty) return `## ${section}\n${header}`;
              if (!rows || rows.includes(empty)) unverified();
              const kept = rows.split('\n').filter(line => {
                const cells = line.trim().split('|').map(cell => cell.trim());
                if (cells.length !== 9 || cells[0] !== '' || cells[8] !== '' || !link.test(cells[2]) ||
                    !['—', field(before, 'order'), order].includes(cells[1]) || cells[5] !== viewStatus ||
                    !['—', '', pr, `[PR #${pr.split('/').at(-1)}](${pr})`].includes(cells[7])) return true;
                if (ref !== input && section !== 'Recently Closed') unverified();
                boardRows.push([cells[2], cells[3], cells[4], cells[6]].join('|'));
                return false;
              });
              return `## ${section}\n${header}${kept.join('\n')}`;
            });
          if (boardRows.length > 1) unverified();
          return `${start}\n${projected}${end}`;
        }
        const rows = body.split('\n').map(line => {
          const cells = line.trim().split('|').map(cell => cell.trim());
          const index = cells.length === 4 ? 2 : 3;
          if (cells[0] !== '' || cells.at(-1) !== '' || !link.test(cells[1]) || cells[index] !== viewStatus) return line;
          cells[index] = '<status>';
          return cells.join('|');
        });
        return `${start}\n${rows.join('\n')}${end}`;
      });
    return { text, boardRows };
  };
  if (changed.some(file => {
    if (!views.has(file)) return false;
    const old = project(input, file), next = project(head, file);
    return old.text !== next.text || next.boardRows.some(row => !old.boardRows.includes(row));
  })) unverified();
}

function observeExactPR(row, expected, allowMissing) {
  if (!expected.pr || !expected.baseBranch || expected.branch !== row.branch || !oid.test(expected.head)) {
    fail('Recorded publication is missing its exact PR, base, branch or head');
  }
  return observeOpen(row, expected, allowMissing);
}

export function verifyPublication(row, expected, allowMissing = false) {
  const actual = observeExactPR(row, expected, allowMissing);
  if (!actual && allowMissing) return null;
  if (!actual || actual.head !== expected.head || actual.branch !== expected.branch) fail('The exact open PR head changed');
  return actual;
}

export function reconcileDraft(row, recorded, supplied, recovered = false) {
  const actual = observeExactPR(row, recovered ? checkedBase(row, recorded) : recorded);
  if (actual.head !== recorded.head && actual.head !== supplied) fail('The exact open PR head changed');
  if (!actual.draft || recovered || actual.head !== row.publication.head || supplied) verifyDeliveryRef(row, actual);
  return actual;
}

function verifyDeliveryRef(row, publication) {
  let remote;
  const ref = `refs/heads/${row.branch}`;
  try { remote = git(row.base, 'ls-remote', '--refs', 'origin', ref); }
  catch { fail('Could not verify the delivery remote ref'); }
  if (remote !== `${publication.head}\t${ref}`) fail('The delivery PR and remote ref disagree');
}

export function landOutputHead(row, removed = checkoutRemoved(row)) {
  const head = removed ? exactRef(row.base, `refs/heads/${row.branch}`) ?? exactRef(row.base, `refs/remotes/origin/${row.branch}`) :
    publishedCandidate(row);
  if (!oid.test(head)) fail('Land did not leave an exact local output commit');
  verifyLandOutput(row, { head }, removed);
  return head;
}

function verifyLandOutput(row, publication, removed) {
  if (removed) verifyRetiredPublication(row, publication, false);
  else {
    if (publishedCandidate(row) !== publication.head) fail('The retained checkout differs from the settled Land output');
    if (revisionSnapshot(row.checkout).digest) fail('The retained Land checkout is not clean');
  }
  verifyPublishedCommit(row, publication);
}

export function recoverDraftDelivery(row, expected, removed) {
  const publication = verifyPublication(row, checkedBase(row, expected));
  if (removed && publication.draft) fail('The checkout was retired while delivery was still a draft');
  verifyLandOutput(row, publication, removed);
  verifyDeliveryRef(row, publication);
  return publication;
}

export function verifyReadyCleanup(row, expected, removed = checkoutRemoved(row)) {
  const publication = recoverDraftDelivery(row, expected, removed);
  if (publication.draft) fail('The ready PR reverted to a draft');
  return publication;
}

export function checkoutRemoved({ base, checkout }) {
  const roots = worktreeRoots(base);
  if (roots[0] !== base || !isAbsolute(checkout) || normalize(checkout) !== checkout) throw Error('Original checkout locator changed');
  if (roots.includes(checkout)) return false;
  try { lstatSync(checkout); return false; }
  catch (error) { if (error.code !== 'ENOENT') throw error; }
  // A missing leaf under a replaced or aliased ancestor is not proof of retirement.
  for (let parent = dirname(checkout); ; parent = dirname(parent)) {
    try {
      if (!lstatSync(parent).isDirectory() || !canonical(parent)) throw Error(`Original checkout parent is not canonical: ${parent}`);
      return true;
    } catch (error) { if (error.code !== 'ENOENT') throw error; }
  }
}

export function initialPublication(row, baseBranch, recordPath, historicalPR, expectedPR) {
  const repo = repoFor(row.base);
  if (!repo) return;
  const committed = taskRecord(row.base, row.head, recordPath);
  const pr = field(committed, 'id') === row.task ? field(committed, 'pr') : undefined;
  const expected = { repo, baseBranch, ...(pr && pr !== historicalPR && { pr }), ...(expectedPR && { pr: expectedPR }) };
  return { ...expected, ...observeOpen(row, checkedBase(row, expected)) };
}

function checkedBase(row, expected) {
  if (!repoFor(row.base)) return expected;
  const branch = expected?.baseBranch;
  if (!branch || branch === row.branch) fail('The independently resolved target base branch is required');
  try {
    git(row.base, 'check-ref-format', `refs/heads/${branch}`);
    git(row.base, 'rev-parse', '--verify', `refs/heads/${branch}^{commit}`);
  } catch { fail(`The resolved target base has no verified local branch: ${branch}`); }
  return expected;
}

export function readinessObservation(evidenceDir) {
  try {
    const path = join(evidenceDir, 'land.md'), file = lstatSync(path);
    if (!file.isFile() || !canonical(path) || file.size < 1 || file.size > 128 * 1024) return;
    const rows = readFileSync(path, 'utf8').match(/^Readiness:[^\r\n]*$/gm);
    if (rows?.length === 1 && rows[0].startsWith('Readiness: ')) return JSON.parse(rows[0].slice('Readiness: '.length));
  } catch { /* Missing or unreadable evidence cannot establish readiness. */ }
}

// Land owns the policy and action evidence. A forge flag can confirm the result, not supply that evidence.
export function draftReadinessHold(row, publication, evidenceDir) {
  const required = 'The original PR must stay in draft until Land verifies readiness for the exact head. Hold delivery and cleanup';
  if (!row) return `${required}: the recorded draft ${publication.pr} at ${publication.head} now appears ready without a matching Land outcome. Reconcile the unexpected ready state read-only; do not replay Land or change the PR`;
  const { attempt, pr, baseBranch, head, action, hosted } = row.landReadiness ?? {};
  const proof = hosted?.status === 'passed' && Array.isArray(hosted.runs) && hosted.runs.length > 0 &&
    hosted.runs.every(run => run?.head === head && /^https:\/\/github\.com\/[\w.-]+\/[\w.-]+\/actions\/runs\/[1-9]\d*$/.test(run.url)) ||
    hosted?.status === 'not-required' && typeof hosted.policy === 'string' && hosted.policy.trim() && hosted.runs === undefined;
  if (!row.attempt || attempt !== row.attempt || action !== 'mark-ready-attempted' ||
      pr !== publication.pr || baseBranch !== publication.baseBranch || head !== publication.head || !proof) {
    const next = evidenceDir ? `. Read-only: check the original Land attempt, hosted proof and ${join(evidenceDir, 'land.md')}. If the exact original handoff was unavailable, restore it and rerun /skill:build ${row.task} to recheck. Do not replace recorded proof or dispatch a worker to replay the action` : '';
    return `${required}: authorized Land must reconcile the original readiness action and required proof for ${publication.pr} at ${publication.head} (attempt ${row.attempt}), without writing to the PR${next}`;
  }
}

function verifyDraftReadiness(row, publication) {
  const hold = draftReadinessHold(row, publication);
  if (hold) fail(hold);
}

export function capturePublication(row, expected, exactHead) {
  const publication = observeOpen(row, checkedBase(row, expected));
  if (!publication) {
    const head = checkoutRemoved(row) ? exactRef(row.base, `refs/heads/${row.branch}`) : publishedCandidate(row);
    if (repoFor(row.base) && head !== row.head) fail('No open PR was found for the Land output');
    return null;
  }
  const removed = checkoutRemoved(row);
  if (removed && publication.draft) fail('The checkout was retired while delivery was still a draft');
  if (exactHead && exactHead !== publication.head) fail('The closeout draft head changed during delivery');
  if (expected?.draft || row.deliveryPublication?.draft) {
    verifyLandOutput(row, publication, removed);
    verifyDeliveryRef(row, publication);
  } else {
    if (removed) verifyRetiredPublication(row, publication, false);
    else if (publishedCandidate(row) !== publication.head) fail('Land output and published PR head disagree');
    verifyPublishedCommit(row, publication);
  }
  if (expected?.draft || row.deliveryPublication?.draft || publication.draft) draftCloseoutHead(row, publication);
  if (!publication.draft && (expected?.draft || row.deliveryPublication?.draft)) verifyDraftReadiness(row, publication);
  return publication;
}

// Publication observation and ancestry do not prove the TASK was closed on that PR.
export function draftCloseoutHead(row, publication) {
  const path = row.landRecord ?? `planning/tasks/${row.task.slice(5)}-TASK.md`;
  const committed = taskRecord(row.base, publication.head, path);
  if (field(committed, 'id') === row.task && field(committed, 'status') === 'done' && field(committed, 'pr') === publication.pr) {
    return publication.head;
  }
  if (publication.head !== row.head || !publication.draft || field(committed, 'id') !== row.task ||
      !field(committed, 'status') || field(committed, 'status') === 'done') {
    fail('The exact Land output does not establish the TASK closeout for this PR');
  }
}

function verifyPublishedCommit(row, publication) {
  try {
    if (git(row.base, 'cat-file', '-t', publication.head) !== 'commit') throw new Error();
    git(row.base, 'merge-base', '--is-ancestor', row.head, publication.head);
  } catch { fail('The published head is not a local commit descending from the Land input'); }
}

function exactRef(base, ref) {
  return git(base, 'for-each-ref', '--format=%(refname)%09%(objectname)', ref).split('\n')
    .find(line => line.startsWith(`${ref}\t`))?.split('\t')[1];
}

function branchRegistered(base, ref) {
  return git(base, 'worktree', 'list', '--porcelain', '-z').split('\0').includes(`branch ${ref}`);
}

function verifyRetiredPublication(row, publication, recorded) {
  const { base, branch } = row, ref = `refs/heads/${branch}`;
  if (branchRegistered(base, ref)) {
    fail('The original publication branch is registered to another worktree');
  }
  const local = exactRef(base, ref);
  if (local && local !== publication.head) fail('The retained local branch differs from the published head');
  if (!local && !recorded && exactRef(base, `refs/remotes/origin/${branch}`) !== publication.head) {
    fail('No matching local origin-tracking ref proves the retired Land output');
  }
}

function publishedCandidate(row) {
  requireRegisteredCheckout(row.base, row);
  const candidate = readCandidate(row.checkout);
  if (candidate.branch !== row.branch) fail('The original checkout branch changed');
  return candidate.head;
}

export function observeMerged(row) {
  const { base, branch, task } = row, recorded = row.publication;
  const repo = repoFor(base), priorPR = recorded?.pr;
  if (!repo || recorded === null) return;
  if (recorded && (recorded.branch !== branch || recorded.baseBranch !== 'develop' || !oid.test(recorded.head) ||
      prUrl.exec(priorPR)?.[1] !== repo)) throw Error('Recorded Land publication does not match this repository, branch and develop');
  const options = ['--repo', `github.com/${repo}`, '--json', `${fields},mergeCommit`];
  let rows;
  try {
    rows = priorPR ? [gh(base, 'pr', 'view', priorPR, ...options)] :
      gh(base, 'pr', 'list', '--state', 'merged', '--head', branch, '--limit', '2', ...options);
  } catch { throw Error(`Could not check the merged PR for ${branch} in ${repo}`); }
  if (!Array.isArray(rows) || rows.length > 1) throw Error('Ambiguous merged publication for the original branch');
  const pr = rows[0];
  if (!pr || priorPR && pr.state !== 'MERGED') return;
  if (prUrl.exec(pr.url)?.[1] !== repo || priorPR && pr.url !== priorPR || pr.state !== 'MERGED' ||
      pr.isCrossRepository !== false || pr.headRefName !== branch ||
      !new RegExp(`\\b${task}\\b`).test(pr.title) || !oid.test(pr.headRefOid) || !oid.test(pr.mergeCommit?.oid)) {
    throw Error('Merged PR does not match the original TASK, repository or branch');
  }
  if (row.publicationBase !== undefined && row.publicationBase !== pr.baseRefName) {
    throw Error(`Land recorded base ${JSON.stringify(row.publicationBase)}, but the merged PR targeted ${JSON.stringify(pr.baseRefName)}. Verify the original Land and PR before retrying.`);
  }
  if (pr.baseRefName !== 'develop') throw Error('Merged PR does not match the required develop base');
  // A historical merge does not rule out another delivery on the same branch.
  const open = observeOpen(row, { repo });
  if (open) competingOpen(open.pr);
  return { pr: pr.url, branch, head: pr.headRefOid, merge: pr.mergeCommit.oid, baseBranch: pr.baseRefName };
}

export function reopenedTask(row, merged) {
  const { base, task } = row, path = `planning/tasks/${task.slice(5)}-TASK.md`;
  const onto = git(base, 'rev-parse', '--verify', 'refs/remotes/origin/develop^{commit}');
  const ancestor = (older, newer) => git(base, 'merge-base', '--is-ancestor', older, newer);
  try { ancestor(row.head, merged.head); ancestor(merged.head, merged.merge); ancestor(merged.merge, onto); }
  catch { throw Error('The original Land input and merged PR head are not verified in origin/develop'); }
  let published = row.publication?.head;
  if (!published) {
    const before = taskRecord(base, row.head, path);
    if (field(before, 'status') === 'done' && field(before, 'pr') === merged.pr) published = row.head;
    else {
      // Prove the administrative prefix in order; never skip an unexplained commit to find a later match.
      const commits = git(base, 'rev-list', '--first-parent', '--max-count=101', merged.head).split('\n');
      const input = commits.indexOf(row.head);
      if (input < 0) throw Error('The Land input is not on the bounded first-parent history of the merged PR head');
      const prefix = commits.slice(0, input).reverse();
      for (const [index, head] of prefix.entries()) {
        const pendingPR = field(taskRecord(base, head, path), 'pr') === '';
        legacyCloseout(row, { ...merged, head }, pendingPR);
        if (pendingPR) continue;
        const next = prefix[index + 1] && taskRecord(base, prefix[index + 1], path);
        if (field(next, 'status') === 'done' && next[2] === before[2]) {
          throw Error('More than one commit could be the legacy Land closeout');
        }
        published = head;
        break;
      }
      if (!published) throw Error('No verified legacy Land closeout identifies the merged PR');
    }
  }
  const closed = taskRecord(base, published, path), current = taskRecord(base, onto, path);
  if (field(closed, 'id') !== task || field(closed, 'status') !== 'done' || field(closed, 'pr') !== merged.pr ||
      field(current, 'id') !== task) throw Error('The Land closeout and current develop TASK do not match the merged publication');
  try { ancestor(row.head, published); ancestor(published, merged.head); }
  catch { throw Error('The recorded Land closeout is not an ancestor of the merged PR head'); }
  const ref = `refs/heads/${row.branch}`;
  if (branchRegistered(base, ref)) throw Error('The original publication branch is registered to another worktree');
  const local = exactRef(base, ref);
  if (local && local !== published && local !== merged.head) {
    throw Error('The retained local branch does not match the verified Land closeout or merged PR head');
  }
  if (field(current, 'status') === 'done') return { onto, published, closed: true };
  const reopened = taskRecord(base, merged.head, path), revision = git(base, 'rev-parse', `${onto}:${path}`);
  if (published === merged.head || !['ready-for-agent', 'in-progress'].includes(field(current, 'status')) ||
      !['', merged.pr].includes(field(current, 'pr')) || (field(current, 'blocked_by') ?? '') ||
      !current[2].trim() || reopened?.[2] === closed[2] || git(base, 'rev-parse', `${merged.head}:${path}`) !== revision ||
      git(base, 'rev-parse', `${merged.merge}:${path}`) !== revision) {
    throw Error('Current develop does not carry the same runnable TASK revision from the merged PR');
  }
  return { onto, published, record: path, revision };
}

export function recoverPublication(row, candidate, removed, allowMissing = false) {
  if (row.publication !== undefined && row.publication !== null) {
    const publication = verifyPublication(row, row.publication, allowMissing);
    if (!publication) return;
    if (removed) {
      // Matched history and receipt already bind the locally verified output; no tracking ref need survive restart.
      verifyRetiredPublication(row, publication, true);
      verifyPublishedCommit(row, publication);
    } else if (publication.head !== candidate.head) fail('Original checkout and published PR head disagree');
    if (publication.draft && !row.publication.draft) fail('The recorded ready publication reverted to a draft');
    if (row.landAdmission?.draft || row.deliveryPublication?.draft) {
      draftCloseoutHead(row, publication);
      if (!row.cleanupOnly && !publication.draft && !row.publication.draft) verifyDraftReadiness(row, publication);
    }
    if (row.cleanupOnly && ![row.head, row.landAdmission?.head].every(head => publication.head === head)) fail('The ready cleanup head changed');
    if (row.cleanupOnly || row.landAdmission?.draft || row.deliveryPublication?.draft || row.publication.draft && !publication.draft) {
      verifyDeliveryRef(row, publication);
    }
    return publication;
  }
  if (row.publication === null) {
    if (candidate?.head !== row.head || observeOpen(row)) fail('Land did not record publication of the current head');
    return null;
  }
  // A legacy receipt can locate a candidate, not prove Land published it. Only the native owner can choose it.
  const expected = row.publicationBase === undefined ? undefined : checkedBase(row, { baseBranch: row.publicationBase });
  const publication = observeOpen(row, expected);
  if (!publication) {
    if (candidate?.head !== row.head) fail('No open PR proves the changed checkout head');
    return null;
  }
  if (publication.head !== candidate?.head) fail('Original checkout and published PR head disagree');
  checkedBase(row, publication);
  if (!oid.test(row.head)) fail('The legacy Land input is not an exact commit ID');
  verifyPublishedCommit(row, publication);
  return publication;
}
