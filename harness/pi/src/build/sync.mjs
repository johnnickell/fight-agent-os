import { execFileSync } from 'node:child_process';

import { lstatSync, readdirSync, readFileSync, realpathSync } from 'node:fs';
import { dirname, join } from 'node:path';

const oid = /^[0-9a-f]{40}$/;
const run = (command, args, cwd) => execFileSync(command, args, {
  cwd, encoding: 'utf8', timeout: 15000, maxBuffer: 16384, stdio: ['ignore', 'pipe', 'pipe'],
}).trim();

function readEvidence(path) {
  const info = lstatSync(path);
  if (realpathSync(path) !== path || !info.isFile() || info.size < 1 || info.size > 128 * 1024) throw new Error();
  return readFileSync(path, 'utf8');
}

function legacyHandoff(request) {
  // The old task-wide filename can only be read for a settled old Engineer in this run.
  const { base, task, context, branch, head, sync } = request;
  const run = dirname(context);
  const attempts = readdirSync(run, { withFileTypes: true }).flatMap(entry => {
    if (!entry.isDirectory()) return [];
    const attempt = join(run, entry.name);
    try {
      const row = JSON.parse(readEvidence(join(attempt, 'sdk-outcome.json')));
      return row.workflow === 'sync' && row.role === 'engineer' && row.base === base && row.task === task &&
        row.context === context && row.attempt === attempt && row.branch === branch &&
        ['pr', 'baseHead', 'baseBranch', 'publishedHead'].every(key => row.sync?.[key] === sync[key]) ? [row] : [];
    } catch { return []; }
  });
  // Old Sync recorded the input HEAD, not the result of an integration commit.
  if (attempts.some(row => 'handoff' in row.sync) || !attempts.some(row => row.sync.action === 'verify-integration' &&
    row.head === head && row.state === 'completed' && row.admitted === true && row.executionSettled === true)) throw new Error();
  return join(base, '.runs/tasks', task, 'runs/sync-integration.md');
}

// The coordinator owns acceptance and the integration handoff. Bind its request
// to the current PR before the SDK gives either worker an assignment.
export function syncScope(request, evidenceDir) {
  const { sync, checkout, branch, head, task, role } = request;
  const repo = /^https:\/\/github\.com\/([\w.-]+\/[\w.-]+)\/pull\/([1-9]\d*)$/.exec(sync?.pr);
  if (!repo || !oid.test(sync.publishedHead) || !oid.test(sync.baseHead) || !sync.baseBranch ||
      role === 'engineer' && request.repair) throw new Error('sync-subject-required');
  const git = (...args) => run('git', args, checkout);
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
  if (git('status', '--porcelain') || git('ls-files', '--unmerged')) throw new Error('sync-checkout-not-clean');
  try {
    git('merge-base', '--is-ancestor', sync.publishedHead, head);
    if (role === 'land' || head !== sync.publishedHead) git('merge-base', '--is-ancestor', sync.baseHead, head);
  } catch { throw new Error('sync-integration-unverified'); }
  let handoff = join(evidenceDir, 'sync-integration.md');
  if (role === 'engineer') {
    if (head !== sync.publishedHead && pr.headRefOid === head) throw new Error('sync-candidate-already-published');
    return { ...sync, handoff, action: head === sync.publishedHead ? 'integrate' : 'verify-integration' };
  }
  const receipt = `Sync verified: ${head} ${sync.baseHead} ${sync.pr}`;
  try {
    let text;
    try { text = readEvidence(handoff); }
    catch (error) {
      if (error.code !== 'ENOENT') throw error;
      handoff = legacyHandoff(request);
      text = readEvidence(handoff);
    }
    if (text.trimEnd().split('\n').at(-1) !== receipt) throw new Error();
  } catch { throw new Error('sync-verified-handoff-required'); }
  const action = pr.headRefOid === head ? 'verify-published' : 'update-pr';
  return { ...sync, handoff, action };
}

export const syncInstructions = {
  integrate: 'Integrate only the accepted TASK with the bound base. Preserve both intents. If they require a behavior decision, stop and identify it. Never repair or publish. Return the verified integration handoff or the concrete hold.',
  'verify-integration': 'Verify the existing committed integration and the owning gate. Preserve its exact candidate and original reports. Never repeat the merge, repair or publish. Refresh the integration handoff only on verified evidence.',
  'update-pr': 'Require the verified integration handoff and original independent acceptance. Recheck the same open PR and both heads before a non-force update. Stop if the subject changed. Never create a PR or implement a repair.',
  'verify-published': 'This candidate is already published. Verify the same PR, finish only missing authorized metadata and cleanup. Do not push again, create commits, or repeat integration.',
};
