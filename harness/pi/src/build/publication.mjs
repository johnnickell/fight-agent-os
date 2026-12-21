import { execFileSync } from 'node:child_process';
import { lstatSync, readFileSync } from 'node:fs';
import { dirname, isAbsolute, join, normalize } from 'node:path';
import { canonical, field, git, gitOutput, readCandidate, record, requireRegisteredCheckout, worktreeRoots } from './target.mjs';
import { revisionSnapshot } from './revision-edits.mjs';

const oid = /^[0-9a-f]{40}$/;
const sessionId = /^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i;
const prUrl = /^https:\/\/github\.com\/([\w.-]+\/[\w.-]+)\/pull\/([1-9]\d*)$/;
const originUrl = /^(?:https:\/\/github\.com\/|git@github\.com:)([\w.-]+\/[\w.-]+?)(?:\.git)?$/;
const fields = 'url,state,title,isCrossRepository,baseRefName,headRefName,headRefOid';
const openFields = `${fields},isDraft`;
const fail = reason => { throw new Error(`${reason}. Reconcile the original Land attempt and exact open PR before dispatch; do not replay Land`); };
const competingOpen = pr => fail(`Found a competing open PR ${pr} on the original branch`);
export class ForgeUnavailable extends Error {
  constructor(message = 'Publication could not be read from GitHub (PR history unavailable)') { super(message); }
}
const gh = (cwd, ...args) => JSON.parse(execFileSync('gh', args, {
  cwd, encoding: 'utf8', timeout: 10000, maxBuffer: 128 * 1024, stdio: ['ignore', 'pipe', 'pipe'],
}));
export const githubOriginRepo = origin => originUrl.exec(origin)?.[1];
const repoFor = base => {
  try { return githubOriginRepo(git(base, 'remote', 'get-url', 'origin')); }
  catch { return; } // A local-only target cannot supply a GitHub publication binding.
};
export { repoFor as originRepo };

// Identify the TASK for an explicit PR; Build recovery still verifies its full publication.
export function simplifyPR(base, url) {
  const repo = repoFor(base);
  if (!repo || prUrl.exec(url)?.[1] !== repo) throw Error('Select a PR in the verified origin repository');
  const pr = gh(base, 'pr', 'view', url, '--repo', `github.com/${repo}`, '--json', fields);
  const tasks = pr.title?.match(/\bTASK-\d{5}\b/g);
  const branch = `feature/${tasks?.[0]?.toLowerCase()}`;
  if (pr.url !== url || pr.isCrossRepository !== false || !oid.test(pr.headRefOid) || tasks?.length !== 1 ||
      !(pr.headRefName === branch || pr.headRefName?.startsWith(`${branch}-`))) throw Error('The PR does not identify one owned Build TASK and head');
  if (!['OPEN', 'MERGED'].includes(pr.state)) throw Error('The PR is closed without a verified merge; no work started');
  return { task: tasks[0], branch: pr.headRefName, head: pr.headRefOid, baseBranch: pr.baseRefName };
}
export const boundLand = row => row?.workflow === 'build' && row.role === 'land' && row.admitted === true &&
  row.executionSettled === true && row.acceptance === false && sessionId.test(row.session) && row.session !== row.parent;
export const settledLand = row => boundLand(row) && row.state === 'completed' && row.upstreamStatus === 'completed' && !row.reason;
export const completedLand = row => settledLand(row) && !row.publication?.draft && !row.publication?.isDraft;
export const unverifiedLand = row => row?.state === 'error' && row.upstreamStatus === 'completed' &&
  row.reason === 'stage-publication-unverified' && typeof row.publicationError === 'string' && !!row.publicationError;
export const interruptedLand = row => boundLand(row) && !row.repair && row.publication === undefined && (unverifiedLand(row) ||
  row.state === 'stopped' && row.upstreamStatus === 'stopped' && ['abort', 'timeout'].includes(row.reason));
export const recoverableCloseout = row => boundLand(row) && row.route === 'upstream-sdk-stage' &&
  !row.publication && !row.publicationAdmissionError && !row.revisionPublication && !row.deliveryPublication && !row.cleanupOnly &&
  !(row.landAdmission?.draft && row.landHead) && (row.localLand || unverifiedLand(row) || row.landAdmission?.repo && interruptedLand(row));

function observeOpen({ base, branch, task }, expected, allowMissing = false, requireIdentity = false) {
  const repo = repoFor(base);
  if (!repo && !expected) return null;
  if (!repo || expected?.repo && expected.repo !== repo || expected?.pr && prUrl.exec(expected.pr)?.[1] !== repo) {
    fail('Publication repository changed');
  }
  const options = ['--repo', `github.com/${repo}`, '--json', openFields];
  let rows;
  try {
    rows = gh(base, 'pr', 'list', '--state', 'open', '--head', branch, '--limit', '2', ...options);
  } catch (error) {
    if (error instanceof SyntaxError) fail('Publication could not be read: invalid GitHub response');
    throw new ForgeUnavailable();
  }
  if (!Array.isArray(rows) || rows.length > 1) fail('Ambiguous publication for the original branch');
  if (!rows.length) {
    if (expected?.pr && !allowMissing) fail('The original PR is no longer the open PR for this branch');
    return null;
  }
  const pr = rows[0];
  if (prUrl.exec(pr.url)?.[1] !== repo || pr.state !== 'OPEN' || pr.isCrossRepository !== false ||
      pr.headRefName !== branch || !pr.baseRefName || pr.baseRefName === branch || !oid.test(pr.headRefOid) ||
      !new RegExp(`\\b${task}\\b`).test(pr.title)) {
    fail('Publication PR, repository, base or branch changed');
  }
  if (expected?.pr && pr.url !== expected.pr) competingOpen(pr.url);
  if (requireIdentity && !expected?.pr) fail('The original PR identity is missing from the Land receipt and committed TASK');
  if (expected?.baseBranch && pr.baseRefName !== expected.baseBranch) fail('Publication PR, repository, base or branch changed');
  requireReadinessFlag(pr);
  return { pr: pr.url, baseBranch: pr.baseRefName, branch, head: pr.headRefOid, ...(pr.isDraft && { draft: true }) };
}

function requireReadinessFlag(pr) {
  if (typeof pr.isDraft !== 'boolean') throw Error('PR readiness could not be verified');
}

export function requireReadyPublication(publication) {
  if (publication?.draft || publication?.isDraft) fail(`The exact PR ${publication.pr} is draft; readiness is still outstanding`);
  return publication;
}

const taskRecord = (base, head, path) => {
  try { return record(base, head, path); } catch { return null; }
};

export function originalPR(row, head, { input, continuedPR, checkpoints = [], historicalPR } = {}) {
  const { base, task } = row;
  const retained = row.closeoutLocal?.head;
  if (retained) ancestor(base, retained, head);
  const path = `planning/tasks/${task.slice(5)}-TASK.md`;
  const pins = new Set([row.publication?.pr, row.publicationPR, continuedPR, ...checkpoints.map(point => point.pr)].filter(Boolean));
  for (const commit of new Set([input, retained, head, ...checkpoints.map(point => point.head)])) {
    if (!oid.test(commit)) continue;
    const doc = taskRecord(base, commit, path), pr = field(doc, 'pr');
    if (field(doc, 'id') === task && pr && !(pr === historicalPR &&
        ['ready-for-agent', 'in-progress'].includes(field(doc, 'status')))) pins.add(pr);
  }
  if (pins.size > 1) fail('The Land receipt and committed TASK contain conflicting original PR identities');
  return pins.values().next().value;
}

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

function observeRecordedPublication(row, expected, allowMissing = false, historicalPR, readRefs) {
  if (!expected?.pr || !expected.baseBranch || expected.branch !== row.branch || !oid.test(expected.head)) {
    fail('Recorded publication is missing its exact PR, base, branch or head');
  }
  const pr = originalPR(row, expected.head, { continuedPR: expected.pr, historicalPR });
  if (pr === historicalPR && historicalPR) competingOpen(pr);
  const actual = observeExactPR(row, checkedBase(row, { ...expected, pr }), allowMissing);
  if (!actual && allowMissing) return null;
  if (!actual || actual.head !== expected.head || actual.branch !== expected.branch) fail('The exact open PR head changed');
  verifyOriginHead(row, actual, readRefs);
  return actual;
}

export function verifyPublication(row, expected, readRefs) {
  return requireReadyPublication(observeRecordedPublication(row, expected, false, undefined, readRefs));
}

export function reconcileDraft(row, recorded, supplied, recovered = false, readRefs) {
  const actual = observeExactPR(row, recovered ? checkedBase(row, recorded) : recorded);
  if (actual.head !== recorded.head && actual.head !== supplied) fail('The exact open PR head changed');
  verifyOriginHead(row, actual, readRefs);
  return actual;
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

export function recoverDraftDelivery(row, expected, removed, historicalPR, readRefs) {
  const publication = observeRecordedPublication(row, expected, false, historicalPR, readRefs);
  if (removed && publication.draft) fail('The checkout was retired while delivery was still a draft');
  if (removed || publication.draft) verifyLandOutput(row, publication, removed);
  else {
    // Ready delivery is verified at the bound head. Source eligibility is a separate decision.
    landCheckout(row, row.base);
    verifyPublishedCommit(row, publication);
  }
  return publication;
}

export function verifyRetainedCloseoutReady(row, publication, removed, evidenceDir) {
  const issue = draftReadinessHold(retainedReadinessEvidence(row, evidenceDir), publication, evidenceDir);
  if (issue) return { issue };
  draftCloseoutHead(row, publication);
  if (removed) verifyRetiredPublication(row, publication, true);
  return { publication };
}

export function verifyReadyCleanup(row, expected, removed = checkoutRemoved(row), readRefs) {
  const publication = verifyPublication(row, expected, readRefs);
  return readyCleanupCheckout(row, publication, removed);
}

// An admission may already have observed live publication; don't read it again for Git/source eligibility.
export function readyCleanupCheckout(row, publication, removed = checkoutRemoved(row)) {
  verifyPublishedCommit(row, publication);
  // Cleanup admission already binds a verified output; a removed checkout may have no ref left.
  if (removed) {
    const localRef = verifyRetiredPublication(row, publication, true);
    return { publication, removed, localRef };
  }
  const { head } = landCheckout(row, row.base);
  return { publication, removed, head, localIssue: retainedSourceHold(row, head, publication.head) };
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

function checkDestination({ base }, repo, cwd) {
  const fetchRepo = path => githubOriginRepo(git(path, 'remote', 'get-url', '--all', 'origin'));
  if (!repo || !repoFor(base) || fetchRepo(base) !== repo) throw Error('The original publication repository is missing or changed');
  if (cwd !== base && (!repoFor(cwd) || fetchRepo(cwd) !== repo)) throw Error('The Land checkout origin does not match the original publication repository');
  const push = git(cwd, 'remote', 'get-url', '--push', '--all', 'origin');
  if (originUrl.exec(push)?.[1] !== repo) throw Error('The Land checkout origin push destination does not match the original publication repository');
}

export function publicationBinding(row, baseBranch, recordPath, historicalPR, originalRepo, expectedPR) {
  const retired = checkoutRemoved(row), cwd = retired ? row.base : row.checkout;
  const repo = originalRepo === undefined ? prUrl.exec(historicalPR)?.[1] : originalRepo;
  if (!repo) {
    if (repoFor(row.base) || repoFor(cwd)) throw Error('The original Build repository is missing or changed');
    return;
  }
  checkDestination(row, repo, cwd);
  const committed = taskRecord(row.base, row.head, recordPath);
  const pr = field(committed, 'id') === row.task ? field(committed, 'pr') : undefined;
  if (expectedPR && pr && pr !== historicalPR && pr !== expectedPR) fail('The TASK record names a different PR from the verified draft');
  return checkedBase(row, { repo, baseBranch, ...(pr && pr !== historicalPR && { pr }), ...(expectedPR && { pr: expectedPR }) });
}

export function initialPublication(row, baseBranch, recordPath, historicalPR, originalRepo, expectedPR, evidence = {}) {
  const expected = publicationBinding(row, baseBranch, recordPath, historicalPR, originalRepo, expectedPR);
  if (!expected) return;
  const observed = Object.hasOwn(evidence, 'open');
  const live = observed ? evidence.open : observeOpen(row, expected);
  if (expected.pr && !live) fail('The original PR is no longer the open PR for this branch');
  if (live && (live.branch !== row.branch || live.baseBranch !== baseBranch || expected.pr && live.pr !== expected.pr)) {
    fail('The observed PR does not match the initial publication binding');
  }
  if (live && !observed) {
    if (Object.hasOwn(evidence, 'remoteHead')) requireOpenHead(evidence.remoteHead, live.head);
    else verifyOriginHead(row, live, evidence.readRefs);
  }
  return { ...expected, ...live };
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

// Fill a missing observation from the original handoff, never override conflicting saved proof.
export function retainedReadinessEvidence(row, evidenceDir) {
  return row && (Object.hasOwn(row, 'landReadiness') ? row : { ...row, landReadiness: readinessObservation(evidenceDir) });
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
    const next = evidenceDir ? `. Read-only: check the original Land attempt, hosted proof and ${join(evidenceDir, 'land.md')}. If the exact original handoff was unavailable, restore it and return the observation to the original Build to recheck the hold. Do not replace recorded proof or dispatch a worker to replay the action` : '';
    return `${required}: authorized Land must reconcile the original readiness action and required proof for ${publication.pr} at ${publication.head} (attempt ${row.attempt}), without writing to the PR${next}`;
  }
}

export function verifyDraftReadiness(row, publication) {
  const hold = draftReadinessHold(row, publication);
  if (hold) fail(hold);
}

export function capturePublication(row, expected, exactHead, closeout, historicalPR, observeIdentity = () => {}) {
  const retired = checkoutRemoved(row);
  const cwd = retired ? row.base : row.checkout;
  const repo = expected?.repo ?? prUrl.exec(expected?.pr)?.[1];
  if (repo) checkDestination(row, repo, cwd);
  else if (repoFor(row.base) || repoFor(cwd)) throw Error('The original Build repository is missing or changed');
  const head = () => retired ? exactRef(row.base, `refs/heads/${row.branch}`) : publishedCandidate(row);
  const published = closeout && (retired ? landOutputHead(row, true) : head());
  const live = closeout && observeCloseout({ ...row, head: closeout.input ?? row.head }, closeout.repo, published,
    { settled: true, continuedPR: closeout.pr, historicalPR });
  if (live && (live.state !== 'open' || live.prHead !== published)) fail('Land did not verify the exact PR and origin head');
  const publication = live ? { pr: live.pr, baseBranch: live.baseBranch, branch: live.branch, head: live.prHead,
    ...(live.isDraft && { draft: true }) } : observeOpen(row, checkedBase(row, expected));
  if (!publication) {
    if (repoFor(row.base) && head() !== row.head) fail('No open PR was found for the Land output');
    return null;
  }
  if (retired && publication.draft) fail('The checkout was retired while delivery was still a draft');
  if (exactHead && exactHead !== publication.head) fail('The closeout draft head changed during delivery');
  const knownDraft = expected?.draft || row.deliveryPublication?.draft || closeout && !closeout.readinessOnly;
  if (knownDraft) verifyLandOutput(row, publication, retired);
  else {
    if (retired) verifyRetiredPublication(row, publication, false);
    else if (publishedCandidate(row) !== publication.head) fail('Land output and published PR head disagree');
    verifyPublishedCommit(row, publication);
  }
  const pr = originalPR(row, publication.head, { continuedPR: expected?.pr, historicalPR });
  if (publication.pr === historicalPR || pr && pr !== publication.pr) competingOpen(publication.pr);
  observeIdentity(publication.pr);
  if (!live) verifyOriginHead(row, publication);
  const previouslyReady = expected?.readinessOnly && row.closeoutFrom === expected.attempt && publication.head === exactHead;
  const needsReadiness = !publication.draft && (knownDraft || closeout?.readinessOnly || row.landAdmission && !row.landAdmission.head);
  if (knownDraft || needsReadiness || publication.draft && !previouslyReady) draftCloseoutHead(row, publication);
  if (needsReadiness) verifyDraftReadiness(row, publication);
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

const ancestor = (base, older, newer) => {
  if (!oid.test(older) || !oid.test(newer)) throw Error('An exact commit ID is missing');
  git(base, '--no-replace-objects', 'merge-base', '--is-ancestor', older, newer);
};

export function landCheckout(row, cwd) {
  requireRegisteredCheckout(cwd, row);
  const candidate = readCandidate(row.checkout);
  const owners = branchCheckouts(row.base, `refs/heads/${row.branch}`);
  if (candidate.branch !== row.branch || !oid.test(candidate.head) || owners.length !== 1 || owners[0] !== row.checkout) {
    throw Error('The retained Land checkout does not own the original branch');
  }
  return candidate;
}

export function cleanLandCheckout(checkout) {
  const dir = git(checkout, 'rev-parse', '--absolute-git-dir');
  if (['index.lock', 'HEAD.lock', 'MERGE_HEAD', 'CHERRY_PICK_HEAD', 'REVERT_HEAD', 'rebase-merge', 'rebase-apply', 'sequencer']
    .some(file => lstatSync(join(dir, file), { throwIfNoEntry: false }))) throw Error('A Git writer or unfinished Git operation owns the Land checkout');
  if (git(checkout, '--no-optional-locks', 'status', '--porcelain=v1', '--untracked-files=all', '--ignore-submodules=none')) {
    throw Error('The Land checkout has uncommitted changes');
  }
}

export function retainedSourceHold(row, head, publishedHead) {
  if (head !== publishedHead) {
    try { ancestor(row.base, publishedHead, head); }
    catch { throw Error('The retained Land checkout does not contain the published head'); }
    return 'The local HEAD differs from the published head; preserve the checkout and branch';
  }
  try { cleanLandCheckout(row.checkout); } catch (error) { return error.message; }
}

export function recordLocalLand(row, repo) {
  if (!repo || checkoutRemoved(row)) return;
  const { head } = landCheckout(row, row.base);
  ancestor(row.base, row.head, head);
  return { repo, head };
}

export function readOriginRefs(cwd, wanted) {
  let remote;
  try { remote = git(cwd, 'ls-remote', '--refs', 'origin', ...wanted); }
  catch { throw Error(`Could not verify ${wanted.map(ref => `origin/${ref.slice('refs/heads/'.length)}`).join(' and ')}`); }
  const refs = new Map();
  for (const line of remote ? remote.split('\n') : []) {
    const [sha, name, extra] = line.split('\t');
    if (!oid.test(sha) || extra !== undefined || !wanted.includes(name) || refs.has(name)) {
      throw Error('Origin returned conflicting branch or base refs');
    }
    refs.set(name, sha);
  }
  return refs;
}

function originHeads(cwd, branch, baseBranch, readRefs) {
  const ref = `refs/heads/${branch}`, baseRef = baseBranch && `refs/heads/${baseBranch}`;
  const refs = readRefs(cwd, baseRef ? [ref, baseRef] : [ref]);
  return { remoteHead: refs.get(ref) ?? null, baseHead: refs.get(baseRef) };
}

function requireOpenHead(remoteHead, prHead) {
  if (remoteHead !== prHead) throw Error('The open PR head disagrees with the exact origin branch');
}

export function verifyOriginHead(row, publication, readRefs = readOriginRefs) {
  const cwd = checkoutRemoved(row) ? row.base : row.checkout;
  checkDestination(row, prUrl.exec(publication.pr)?.[1], cwd);
  requireOpenHead(originHeads(cwd, row.branch, undefined, readRefs).remoteHead, publication.head);
}

/** Observe effects without fetching, mutating GitHub, or inferring acceptance from a commit. */
export function observeCloseout(row, repo, head, { settled = false, continuedPR, historicalPR, exactHead, readRefs = readOriginRefs } = {}) {
  const { base, branch, task, publicationBase: baseBranch } = row;
  // Settlement can observe a ready PR after Land has already retired its checkout.
  const cwd = settled && checkoutRemoved(row) ? base : row.checkout;
  checkDestination(row, repo, cwd);
  checkedBase(row, { baseBranch });
  const recorded = originalPR(row, head, { input: row.head, continuedPR, historicalPR });
  let rows;
  try {
    rows = gh(base, 'pr', 'list', '--state', 'all', '--head', branch, '--limit', '2', '--repo', `github.com/${repo}`,
      '--json', `${openFields},mergeCommit`);
  } catch (error) {
    if (error instanceof SyntaxError) throw Error(`Could not read PR history for ${branch} in ${repo}: invalid GitHub response`);
    throw new ForgeUnavailable();
  }
  const { remoteHead, baseHead } = originHeads(cwd, branch, baseBranch, readRefs);
  // An already-ready PR needs the exact branch; a closeout that can still write also needs the live base.
  if (!baseHead && (!exactHead || rows?.[0]?.isDraft === true)) throw Error(`The intended base origin/${baseBranch} is missing`);
  if (exactHead && Array.isArray(rows) && rows.length === 1 && rows[0]?.url === recorded &&
      rows[0]?.state === 'OPEN' && rows[0].headRefOid !== exactHead) {
    fail('The exact open PR head changed');
  }
  const related = commit => {
    try { ancestor(base, row.head, commit); ancestor(base, commit, head); }
    catch { throw Error('Publication head is not on the verified Land history'); }
  };
  if (remoteHead) related(remoteHead);
  if (row.closeoutRemoteHead && remoteHead) {
    try { ancestor(base, row.closeoutRemoteHead, remoteHead); }
    catch { throw Error('The origin branch no longer retains the head verified in the earlier Land attempt'); }
  }
  if (!Array.isArray(rows) || rows.length > 1) throw Error('PR history for the original branch is ambiguous');
  const pr = rows[0], binding = { repo, branch, baseBranch, baseHead, remoteHead };
  if (!pr && !recorded) {
    if (!remoteHead && row.closeoutRemoteHead) throw Error('The origin branch verified in the earlier Land attempt is now missing');
    return { ...binding, state: remoteHead ? 'branch-only' : 'unpublished' };
  }
  if (recorded && !pr) throw Error(`PR history is missing the recorded PR ${recorded}; the original PR is no longer the open PR for this branch`);
  if (recorded && recorded !== pr.url) {
    throw Error(`PR history reports ${pr.state === 'OPEN' ? 'competing open PR ' : ''}${pr.url} instead of the recorded PR ${recorded}`);
  }
  if (pr.url === historicalPR || prUrl.exec(pr.url)?.[1] !== repo ||
      pr.isCrossRepository !== false || pr.headRefName !== branch || pr.baseRefName !== baseBranch ||
      !new RegExp(`\\b${task}\\b`).test(pr.title) || !['OPEN', 'CLOSED', 'MERGED'].includes(pr.state) ||
      (pr.state === 'MERGED' ? !oid.test(pr.mergeCommit?.oid) : pr.mergeCommit != null)) {
    throw Error('PR history does not match the original repository, TASK, branch, base or recorded PR');
  }
  requireReadinessFlag(pr);
  related(pr.headRefOid);
  if (pr.state === 'OPEN') requireOpenHead(remoteHead, pr.headRefOid);
  return { ...binding, state: pr.state.toLowerCase(), pr: pr.url, prHead: pr.headRefOid, isDraft: pr.isDraft,
    ...(pr.state === 'MERGED' && { merge: pr.mergeCommit.oid }) };
}

function verifyPublishedCommit(row, publication) {
  try {
    if (git(row.base, 'cat-file', '-t', publication.head) !== 'commit') throw new Error();
    ancestor(row.base, row.head, publication.head);
  } catch { fail('The published head is not a local commit descending from the Land input'); }
}

function exactRef(base, ref) {
  return git(base, 'for-each-ref', '--format=%(refname)%09%(objectname)', ref).split('\n')
    .find(line => line.startsWith(`${ref}\t`))?.split('\t')[1];
}

function branchCheckouts(base, ref) {
  return gitOutput(base, 'worktree', 'list', '--porcelain', '-z').split('\0\0')
    .map(block => block.split('\0')).filter(rows => rows.includes(`branch ${ref}`))
    .map(rows => rows[0].slice('worktree '.length));
}

const branchRegistered = (base, ref) => branchCheckouts(base, ref).length > 0;

export function verifyRestoredPublication(land, replacement, onUnavailable, readRefs) {
  if (!checkoutRemoved(land)) fail('The original checkout is not retired');
  if (!land.publication || land.publicationBase !== undefined && land.publicationBase !== land.publication.baseBranch) {
    fail('The settled Land base does not match its recorded publication');
  }
  const restored = replacement && !checkoutRemoved({ base: land.base, checkout: replacement });
  let publication, unavailable;
  const subject = restored ? { ...land, checkout: replacement } : land;
  if (restored) checkDestination(land, prUrl.exec(land.publication.pr)?.[1], land.base);
  try { publication = verifyPublication(subject, land.publication, readRefs); }
  catch (error) {
    if (!(error instanceof ForgeUnavailable) || !onUnavailable || !restored) throw error;
    publication = requireReadyPublication(land.publication);
    unavailable = error;
  }
  verifyPublishedCommit(land, publication);
  verifyPublicationCheckout(land, publication, replacement);
  if (unavailable) {
    verifyOriginHead(subject, publication, readRefs);
    onUnavailable(unavailable);
  }
  return publication;
}

function verifyPublicationCheckout(row, publication, checkout) {
  const { base, branch } = row;
  if (!checkout || checkoutRemoved({ base, checkout })) {
    verifyRetiredPublication(row, publication, true);
    return base;
  }
  requireRegisteredCheckout(base, { base, checkout });
  const checkouts = branchCheckouts(base, `refs/heads/${branch}`);
  if (checkouts.length !== 1 || checkouts[0] !== checkout || readCandidate(checkout).branch !== branch) {
    fail('The original publication branch is not exclusive to the verified checkout');
  }
  return checkout;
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
  return local;
}

function publishedCandidate(row) {
  requireRegisteredCheckout(row.base, row);
  const candidate = readCandidate(row.checkout);
  if (candidate.branch !== row.branch) fail('The original checkout branch changed');
  return candidate.head;
}

export function observeMerged(row, { exactCheckout } = {}) {
  const { base, branch, task } = row, recorded = row.publication;
  const repo = repoFor(base), priorPR = recorded?.pr, requireExact = exactCheckout !== undefined;
  if (requireExact && (!repo || !priorPR)) throw Error('The settled Land and exact recorded PR could not be verified');
  if (!repo || recorded === null) return;
  if (recorded && (recorded.branch !== branch || recorded.baseBranch !== 'develop' || !oid.test(recorded.head) ||
      prUrl.exec(priorPR)?.[1] !== repo)) throw Error('Recorded Land publication does not match this repository, branch and develop');
  if (requireExact) {
    const checkout = verifyPublicationCheckout(row, recorded, exactCheckout);
    checkDestination(row, repo, checkout);
    checkedBase(row, recorded);
    verifyPublishedCommit(row, recorded);
    originalPR(row, recorded.head);
  }
  const options = ['--repo', `github.com/${repo}`, '--json', `${fields},mergeCommit`];
  let rows;
  try {
    rows = priorPR ? [gh(base, 'pr', 'view', priorPR, ...options)] :
      gh(base, 'pr', 'list', '--state', 'merged', '--head', branch, '--limit', '2', ...options);
  } catch (error) {
    if (error instanceof SyntaxError) throw Error('Invalid merged PR response from GitHub');
    throw new ForgeUnavailable(`Could not check the merged PR for ${branch} in ${repo}`);
  }
  if (!Array.isArray(rows) || rows.length > 1) throw Error('Ambiguous merged publication for the original branch');
  const pr = rows[0];
  if (!requireExact && (!pr || priorPR && pr.state !== 'MERGED')) return;
  if (!pr || prUrl.exec(pr.url)?.[1] !== repo || priorPR && pr.url !== priorPR ||
      pr.isCrossRepository !== false || pr.headRefName !== branch ||
      !new RegExp(`\\b${task}\\b`).test(pr.title) || !oid.test(pr.headRefOid)) {
    throw Error('The observed PR does not match the original TASK, repository or branch');
  }
  if (requireExact && pr.state === 'OPEN' && pr.mergeCommit == null &&
      pr.baseRefName === recorded.baseBranch && pr.headRefOid === recorded.head) return;
  if (requireExact && pr.state === 'CLOSED' && pr.mergeCommit == null) {
    throw Error('The original PR is closed without a verified merge');
  }
  if (pr.state !== 'MERGED' || !oid.test(pr.mergeCommit?.oid)) throw Error('The original PR state or merge commit could not be verified');
  if (row.publicationBase !== undefined && row.publicationBase !== pr.baseRefName) {
    throw Error(`Land recorded base ${JSON.stringify(row.publicationBase)}, but the merged PR targeted ${JSON.stringify(pr.baseRefName)}. Verify the original Land and PR before retrying.`);
  }
  if (pr.baseRefName !== 'develop') throw Error('Merged PR does not match the required develop base');
  if (requireExact) {
    try { ancestor(base, recorded.head, pr.headRefOid); }
    catch { throw Error('The merged PR head does not retain the verified Land publication'); }
  }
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

// A recorded publication is verified at its saved subject, not at the current checkout HEAD.
export function recoverRecordedPublication(row, removed, allowMissing = false, observed, readRefs) {
  if (observed === null && !allowMissing) fail('The original PR is no longer the open PR for this branch');
  if (observed && observed !== row.publication) fail('The live observation does not match the recorded Land output');
  const publication = observed === undefined ? observeRecordedPublication(row, row.publication, allowMissing, undefined, readRefs) : observed;
  if (!publication) return;
  if (removed) {
    requireReadyPublication(publication);
    // Matched history and receipt already bind the locally verified output; no tracking ref need survive restart.
    verifyRetiredPublication(row, publication, true);
  }
  verifyRecordedLandOutput(row, publication);
  return publication;
}

// Historical output checks do not establish current PR state.
export function verifyRecordedLandOutput(row, publication) {
  verifyPublishedCommit(row, publication);
  if (row.landAdmission?.draft || row.deliveryPublication?.draft || row.closeoutFrom && !publication.draft) {
    draftCloseoutHead(row, publication);
    if (!row.cleanupOnly && !publication.draft && !row.publication.draft) verifyDraftReadiness(row, publication);
  }
  if (row.cleanupOnly && ![row.head, row.landAdmission?.head].every(head => publication.head === head)) fail('The ready cleanup head changed');
}

export function recoverPublication(row, candidate, removed, allowMissing = false, observed, readRefs) {
  if (row.publication !== undefined && row.publication !== null) {
    const publication = recoverRecordedPublication(row, removed, allowMissing, observed, readRefs);
    if (publication && !removed && publication.head !== candidate.head) fail('Original checkout and published PR head disagree');
    return publication;
  }
  if (row.publication === null) {
    if (candidate?.head !== row.head || observeOpen(row)) fail('Land did not record publication of the current head');
    return null;
  }
  // Bind legacy candidates from committed evidence, not live PR metadata or pending edits.
  const head = candidate?.head;
  if (head && head !== row.head) verifyPublishedCommit(row, { head });
  const pr = originalPR(row, head, { input: row.head });
  const expected = row.publicationBase !== undefined ? checkedBase(row, { baseBranch: row.publicationBase, pr }) : pr ? { pr } : undefined;
  const publication = observed === undefined ? observeOpen(row, expected, false, true) : observed;
  if (!publication) {
    if (candidate?.head !== row.head) fail('No open PR proves the changed checkout head');
    return null;
  }
  if (observed && (!pr || observed.pr !== pr || observed.branch !== row.branch ||
      expected?.baseBranch && observed.baseBranch !== expected.baseBranch)) fail('The observed publication does not match the legacy Land output');
  if (publication.head !== candidate?.head) fail('Original checkout and published PR head disagree');
  checkedBase(row, publication);
  if (!oid.test(row.head)) fail('The legacy Land input is not an exact commit ID');
  if (!observed) verifyOriginHead(row, publication, readRefs);
  return publication;
}
