import { execFileSync } from 'node:child_process';

import { lstatSync, readdirSync, readFileSync, realpathSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { boundSettlement, sdkTerminalStatus } from './history.mjs';

const oid = /^[0-9a-f]{40}$/;
const run = (command, args, cwd) => execFileSync(command, args, {
  cwd, encoding: 'utf8', timeout: 15000, maxBuffer: 16384, stdio: ['ignore', 'pipe', 'pipe'],
}).trim();

function readEvidence(path) {
  const info = lstatSync(path);
  if (realpathSync(path) !== path || !info.isFile() || info.size < 1 || info.size > 128 * 1024) throw new Error();
  return readFileSync(path, 'utf8');
}

export const sameSyncSubject = (row, request) =>
  ['base', 'task', 'context', 'checkout', 'branch'].every(key => row[key] === request[key]) &&
  ['pr', 'baseBranch', 'publishedHead'].every(key => row.sync?.[key] === request.sync[key]);

function syncAttempts(request) {
  const root = dirname(request.context);
  return readdirSync(root, { withFileTypes: true }).flatMap(entry => {
    if (entry.isSymbolicLink()) throw new Error('sync-run-evidence-unverified');
    if (!entry.isDirectory()) return [];
    const attempt = join(root, entry.name);
    if (attempt === request.attempt) return []; // Own in-flight dispatch at worker binding.
    let row;
    try { row = JSON.parse(readEvidence(join(attempt, 'sdk-outcome.json'))); }
    catch (error) {
      if (error.code === 'ENOENT' && !readdirSync(attempt).some(name => ['dispatch.lock', 'sessions'].includes(name))) return [];
      throw new Error('Sync cannot verify that an attempt settled: ' + attempt);
    }
    if (row?.executionSettled !== true) throw new Error('Sync cannot verify that an attempt settled: ' + attempt);
    if (row.workflow !== 'sync' || row.attempt !== attempt || !sameSyncSubject(row, request) ||
        !oid.test(row.head) || !oid.test(row.sync.baseHead)) throw new Error('sync-pr-subject-changed');
    if (row.repair !== false || row.repairsUsed !== request.repairsUsed || row.repairLimit !== request.repairLimit) {
      throw new Error('stage-repair-accounting-changed');
    }
    return [row];
  });
}

function integrationHandoff(request, evidenceDir, engineers) {
  let path = join(evidenceDir, 'sync-integration.md');
  try { return { path, text: readEvidence(path), engineers }; }
  catch (error) { if (error.code !== 'ENOENT') throw new Error('sync-integration-handoff-unreadable'); }
  // A newer receipt can name a destination without writing it. The task-wide handoff
  // can still prove retained work, but only against assignments that used that handoff.
  const legacyEngineers = engineers.filter(row => !Object.hasOwn(row.sync, 'handoff'));
  if (request.head !== request.sync.publishedHead && legacyEngineers.some(row => row.sync.action === 'integrate')) {
    const legacy = join(request.base, '.runs/tasks', request.task, 'runs/sync-integration.md');
    try {
      const text = readEvidence(legacy);
      return { path: request.role === 'land' ? legacy : path, text, engineers: legacyEngineers };
    } catch (error) { if (error.code !== 'ENOENT') throw new Error('sync-integration-handoff-unreadable'); }
  }
  return { path, text: '', engineers };
}

function retainedIntegration(request, attempts, engineers, text, git, ancestor) {
  const { sync, head } = request;
  const hold = () => { throw new Error('sync-integration-unverified: the clean HEAD is not explained by the settled Engineer merges and run handoff'); };
  const recorded = new Set(text.match(/\b[0-9a-f]{40}\b/g));
  const inputs = engineers.filter(row => row.sync.action === 'integrate');
  if (attempts.some(row => row.admitted && !ancestor(row.head, head))) hold();

  // Legacy receipts record the input, not the output. Use the exact commits named by the handoff,
  // including an incomplete handoff, and join them to their assignments by actual Git parents.
  const integrations = new Map();
  for (const candidate of recorded) {
    const fastForward = inputs.filter(row => row.head !== candidate && row.sync.baseHead === candidate && ancestor(row.head, candidate));
    let parents;
    try { parents = git('rev-list', '--parents', '-n1', candidate); }
    catch { continue; } // The handoff can mention other OIDs, such as an older report subject.
    const matches = inputs.filter(row => recorded.has(row.sync.baseHead) && parents === `${candidate} ${row.head} ${row.sync.baseHead}`);
    const possible = matches.length ? matches : fastForward;
    if (!possible.length) continue;
    const [row] = possible;
    if (possible.some(other => other.head !== row.head || other.sync.baseHead !== row.sync.baseHead) || !ancestor(candidate, head)) hold();
    integrations.set(candidate, row);
  }
  let current = head, laterBase = sync.baseHead;
  while (current !== sync.publishedHead) {
    const row = integrations.get(current);
    if (!row || !ancestor(row.sync.baseHead, laterBase)) hold();
    try { git('diff', '--check', row.sync.baseHead, current); }
    catch { throw new Error('sync-integration-unverified: inspect the effective diff of ' + current); }
    laterBase = row.sync.baseHead;
    current = row.head;
  }
}

// The coordinator owns acceptance and the integration handoff. Bind its request
// to the current PR before the SDK gives either worker an assignment.
export function syncScope(request, evidenceDir) {
  const { sync, checkout, branch, head, task, role } = request;
  const repo = /^https:\/\/github\.com\/([\w.-]+\/[\w.-]+)\/pull\/([1-9]\d*)$/.exec(sync?.pr);
  if (!repo || !oid.test(sync.publishedHead) || !oid.test(sync.baseHead) || !sync.baseBranch ||
      role === 'engineer' && request.repair) throw new Error('sync-subject-required');
  const git = (...args) => run('git', args, checkout);
  const history = (...args) => git('--no-replace-objects', ...args);
  const ancestor = (older, newer) => {
    try { history('merge-base', '--is-ancestor', older, newer); return true; }
    catch { return false; }
  };
  let pr, remote;
  try {
    const origin = git('remote', 'get-url', 'origin');
    const urls = ['https://github.com/', 'git@github.com:'].flatMap(prefix =>
      [prefix + repo[1], prefix + repo[1] + '.git']);
    if (!urls.includes(origin)) throw new Error();
    pr = JSON.parse(run('gh', ['pr', 'view', repo[2], '--repo', 'github.com/' + repo[1], '--json',
      'url,state,title,isCrossRepository,baseRefName,headRefName,headRefOid'], checkout));
    // GitHub's PR baseRefOid can remain at the old comparison base as the target branch advances.
    const refs = git('ls-remote', '--heads', 'origin', 'refs/heads/' + sync.baseBranch, 'refs/heads/' + branch);
    remote = new Map(refs.split('\n').map(line => line.split('\t').reverse()));
  } catch { throw new Error('sync-pr-observation-unavailable'); }
  if (pr.url !== sync.pr || pr.state !== 'OPEN' || pr.isCrossRepository !== false ||
      !new RegExp(`\\b${task}\\b`).test(pr.title) || pr.baseRefName !== sync.baseBranch ||
      remote.get('refs/heads/' + sync.baseBranch) !== sync.baseHead || remote.get('refs/heads/' + branch) !== pr.headRefOid || pr.headRefName !== branch || !oid.test(pr.headRefOid) ||
      (pr.headRefOid !== sync.publishedHead && pr.headRefOid !== head)) throw new Error('sync-pr-subject-changed');
  if (history('status', '--porcelain', '--untracked-files=all') || history('ls-files', '--unmerged') ||
      ['MERGE_HEAD', 'CHERRY_PICK_HEAD', 'REVERT_HEAD', 'rebase-merge', 'rebase-apply'].some(name =>
        lstatSync(resolve(checkout, git('rev-parse', '--git-path', name)), { throwIfNoEntry: false }))) {
    throw new Error('sync-checkout-not-clean');
  }
  const attempts = syncAttempts(request);
  if (!attempts.every(row => !row.admitted || ancestor(row.sync.baseHead, sync.baseHead))) {
    throw new Error('sync-base-not-forward: the live base does not descend from an admitted Sync base');
  }
  const settledEngineers = attempts.filter(row => row.role === 'engineer' && boundSettlement(row) &&
    sdkTerminalStatus(row.state) && sdkTerminalStatus(row.upstreamStatus));
  const { path: handoff, text, engineers } = integrationHandoff(request, evidenceDir, settledEngineers);
  const published = pr.headRefOid === head;
  if (attempts.some(row => row.role === 'land' && row.admitted && row.sync.action === 'verify-published' && row.head !== pr.headRefOid)) {
    throw new Error('sync-pr-subject-changed');
  }
  if (role === 'engineer' && head !== sync.publishedHead && published) throw new Error('sync-candidate-already-published');
  if (role === 'engineer') {
    retainedIntegration(request, attempts, engineers, text, history, ancestor);
    return { ...sync, handoff, action: head !== sync.publishedHead && ancestor(sync.baseHead, head) ? 'verify-integration' : 'integrate' };
  }
  const verified = text.trimEnd().split('\n').at(-1)?.split(' ');
  const verifiedBase = verified?.[3];
  const priorPush = published && attempts.some(row => row.role === 'land' && boundSettlement(row) &&
    row.head === head && row.sync.action === 'update-pr' && row.sync.baseHead === verifiedBase);
  if (!oid.test(verifiedBase) || verified.join(' ') !== `Sync verified: ${head} ${verifiedBase} ${sync.pr}` ||
      !ancestor(verifiedBase, head) || verifiedBase !== sync.baseHead && !priorPush) {
    throw new Error('sync-verified-handoff-required');
  }
  retainedIntegration(request, attempts, engineers, text, history, ancestor);
  return { ...sync, handoff, action: published ? 'verify-published' : 'update-pr',
    ...(verifiedBase !== sync.baseHead && { verifiedBase }) };
}

export const syncInstructions = {
  integrate: 'Merge the bound base into the assigned HEAD, including any retained integration commit. Verify its provenance and effective diff and preserve earlier resolutions. If the intents require a behavior decision, stop and identify it. Never repair or publish. Return the verified integration handoff or the concrete hold.',
  'verify-integration': 'Verify the existing committed integration and the owning gate. Preserve its exact candidate and original reports. Never repeat the merge, repair or publish. Refresh the integration handoff only on verified evidence.',
  'update-pr': 'Require the verified integration handoff and original independent acceptance. Recheck the live base, PR and branch head immediately before a non-force push of the exact verified candidate. Return drift to Sync without merging or publishing. Never create a PR or implement a repair.',
  'verify-published': 'This candidate is already published. Verify the same PR, finish only missing authorized metadata and cleanup. Do not push again, create commits, or repeat integration.',
};
