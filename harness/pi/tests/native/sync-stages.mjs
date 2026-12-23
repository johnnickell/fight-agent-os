// Exercise the packaged SDK against a disposable Git remote, scripted workers and simulated gh reads.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createHash, randomUUID } from 'node:crypto';
import { appendFileSync, existsSync, mkdirSync, readFileSync, readdirSync, rmdirSync, unlinkSync, writeFileSync } from 'node:fs';
import { basename, dirname, join } from 'node:path';

export async function exerciseSync({ fixture, root, git, start, buildHistory, stop, dispatch, refuse, refuseBinding, respond, shell, done, interrupted, candidateScope, candidateHarness, legacyUnpublished, observeSync, owners }) {
  const task = 'TASK-00562', branch = 'topic/controlled-consumer', repo = 'https://github.com/fight-fixtures/target';
  const remote = join(fixture, 'remote.git'), bin = join(fixture, 'bin');
  const actualGit = execFileSync('which', ['git'], { encoding: 'utf8' }).trim();
  const remoteHead = ref => execFileSync(actualGit, ['--git-dir', remote, 'rev-parse', ref], { encoding: 'utf8' }).trim();
  git('config', 'user.name', 'Harness fixture');
  git('config', 'user.email', 'fixture@example.invalid');
  appendFileSync(join(root, '.git/info/exclude'), '\n/.runs/\n');
  git('init', '--bare', remote);
  git('remote', 'add', 'fixture', remote);
  git('remote', 'add', 'origin', repo + '.git');
  mkdirSync(bin);
  // Map only the fictitious GitHub origin to the local transport. No network.
  writeFileSync(join(bin, 'git'), `#!/bin/sh
if [ "$1" = ls-remote ] && [ "$2" = --heads ] && [ "$3" = origin ]; then
  shift 3
  exec "$SYNC_TEST_GIT" ls-remote --heads "$SYNC_TEST_REMOTE" "$@"
fi
exec "$SYNC_TEST_GIT" "$@"
`, { mode: 0o700 });
  writeFileSync(join(bin, 'gh'), `#!/usr/bin/env node
const [pr, view, number, repo, slug] = process.argv.slice(2);
if (pr !== 'pr' || view !== 'view' || !/^[0-9]+$/.test(number) || repo !== '--repo' || slug !== 'github.com/fight-fixtures/target') process.exit(2);
const {execFileSync} = require('node:child_process');
const head = execFileSync(process.env.SYNC_TEST_GIT, ['--git-dir', process.env.SYNC_TEST_REMOTE, 'rev-parse', '${branch}'], {encoding:'utf8'}).trim();
console.log(JSON.stringify({url:'${repo}/pull/'+number,state:'OPEN',title:'${task} fixture',isCrossRepository:false,
  headRefName:'${branch}',headRefOid:head,baseRefName:'develop'}));
`, { mode: 0o700 });
  const priorPath = process.env.PATH;
  process.env.PATH = bin + ':' + priorPath;
  process.env.SYNC_TEST_GIT = actualGit; process.env.SYNC_TEST_REMOTE = remote;
  let session;
  try {
    const commit = (file, body) => {
      writeFileSync(join(root, file), body); git('add', file); git('commit', '-m', body.trim());
      return git('rev-parse', 'HEAD');
    };
    const record = join(root, 'work-items/sync.md');
    const common = commit('work-items/sync.md', `# ${task}\nControlled fixture only.\n`);
    git('branch', 'develop', common);
    const runs = join(root, '.runs/tasks', task, 'runs');
    const taskDir = join(root, '.runs/build', task);
    const reports = ['reviews/review.md', 'qa/qa.md'].map(spec => {
      const path = join(root, '.runs', dirname(spec), task, basename(spec));
      mkdirSync(dirname(path), { recursive: true }); writeFileSync(path, 'Original controlled report bytes (' + spec + ')\n');
      return path;
    });
    const digest = path => createHash('sha256').update(readFileSync(path)).digest('hex');
    const reportDigests = reports.map(digest);
    const syncContext = name => {
      const run = join(taskDir, name), context = join(run, 'context.md');
      mkdirSync(run); writeFileSync(context, 'Controlled Sync context.');
      writeFileSync(join(run, 'ledger.md'), `# ${task} — Sync ledger\n\n- Workflow: sync. Same-PR integration only.\n`);
      return context;
    };
    let sync, candidate, request, pushes;
    const budgets = candidateScope ? [[legacyUnpublished ? 5 : 0, 5, 27]] : [[0, 5, 27], [4, 5, 28], [5, 5, 29], [11, 15, 30]];
    for (const [repairsUsed, repairLimit, number] of budgets) {
      const pr = `${repo}/pull/${number}`;
      const publishedHead = commit('policy', `accepted policy ${number}\n`);
      git('switch', 'develop');
      const advancing = repairsUsed === 5;
      if (repairsUsed === 4) git('merge', '--ff-only', publishedHead);
      const baseHead = advancing ? commit('policy', 'retain upstream policy\n') : commit('upstream', `advanced base ${number}\n`);
      git('push', 'fixture', branch, 'develop'); git('switch', branch);
      sync = { pr, publishedHead, baseHead, baseBranch: 'develop' };
      const makeRequest = (context, name, role, head = git('rev-parse', 'HEAD')) => {
        const attempt = join(dirname(context), name); mkdirSync(attempt);
        writeFileSync(join(attempt, 'request.md'), 'Controlled transport only.');
        return { task, role, checkout: root, base: root, branch, context, record, head, attempt,
          provider: 'faux', model: role, thinking: 'high', timeout: 20, repair: false, repairsUsed, repairLimit };
      };
      const originalEvidence = [];
      let originalOwner, originalRun;
      if (!candidateScope || legacyUnpublished) {
        // Store a known historical Build and approval with the real Pi session format.
        // Seed only the history; the Sync workers, merges and pushes below are actual effects.
        const history = buildHistory(), parent = history.getSessionId();
        const original = join(taskDir, parent + '-build'), context = join(original, 'context.md');
        originalOwner = parent; originalRun = original;
        mkdirSync(original, { recursive: true }); writeFileSync(context, 'Original controlled Build context.');
        const ledger = join(original, 'ledger.md');
        writeFileSync(ledger, `- Prepared start: ${JSON.stringify({ checkout: root, branch, head: publishedHead, repairsUsed: 0, repairLimit: 5 })}\n`);
        history.appendCustomEntry('fight-build-intake-v1', { task, run: original });
        const recordStage = (name, role, used, limit, extra = {}) => {
          const row = { ...makeRequest(context, name, role, publishedHead), workflow: 'build', parent,
            state: 'completed', upstreamStatus: 'completed', admitted: true, executionSettled: true,
            acceptance: false, session: randomUUID(), repairsUsed: used, repairLimit: limit, ...extra };
          const receipt = join(row.attempt, 'sdk-outcome.json');
          writeFileSync(receipt, JSON.stringify(row)); originalEvidence.push(receipt);
          history.appendCustomEntry('fight-build-sdk-attempt-v1', row);
        };
        for (let used = 0; used <= repairsUsed; used++) {
          recordStage(`engineer-${used}`, 'engineer', used, used > 5 ? repairLimit : 5, { repair: used > 0 });
          recordStage(`reviewer-${used}`, 'reviewer', used, used > 5 ? repairLimit : 5);
          if (used === 5 && repairLimit > 5) {
            history.appendCustomEntry('fight-build-repair-allowance-v1', { task, afterEntry: history.getEntries().at(-1).id,
              repairsUsed: used, previousLimit: 5, limit: repairLimit, branch });
          }
        }
        recordStage('land', 'land', repairsUsed, repairLimit, { publicationBase: 'develop',
          publication: { pr, baseBranch: 'develop', branch, head: publishedHead } });
        history.appendMessage({ role: 'user', content: 'Persist the controlled Build session for Sync.', timestamp: Date.now() });
        history.appendMessage({ role: 'assistant', content: [], provider: 'faux', model: 'coordinator', timestamp: Date.now() });
        originalEvidence.push(context, ledger, history.getSessionFile());
      }
      const originalDigests = originalEvidence.map(digest);
      mkdirSync(taskDir, { recursive: true });
      session = await start(task);
      if (!candidateScope && repairsUsed === 0) {
        const { sessionManager } = session, parent = sessionManager.getSessionId();
        sessionManager.appendMessage({ role: 'user', content: `/skill:sync ${task}`, timestamp: Date.now() });
        sessionManager.appendMessage({ role: 'assistant', content: [], provider: 'faux', model: 'coordinator', timestamp: Date.now() });
        assert.equal(existsSync(sessionManager.getSessionFile()), true);
        assert.notEqual(parent, originalOwner);
        const lookup = () => owners.resolveBuild({ cwd: root, task, current: parent, find: (_root, id) => {
          assert.equal(id, originalOwner);
          throw Error('Original Build session lookup reached');
        } });
        await assert.rejects(lookup(), /Original Build session lookup reached/);
        const early = dirname(syncContext('sync-before-dispatch'));
        owners.claimBuild(taskDir, parent, early, 'sync');
        assert.equal(owners.ownsBuild(taskDir, parent, early), true);
        await session.extensionRunner.emit({ type: 'agent_settled', aborted: true });
        assert.equal(existsSync(join(taskDir, 'active')), false);
        assert.deepEqual(readdirSync(early).sort(), ['context.md', 'ledger.md']);
        await assert.rejects(lookup(), /Original Build session lookup reached/);
        const attempt = join(early, 'unknown-worker');
        mkdirSync(join(attempt, 'sessions'), { recursive: true });
        await assert.rejects(lookup(), /Multiple Build runs match/, 'worker evidence without an outcome is not preparation');
        rmdirSync(join(attempt, 'sessions')); rmdirSync(attempt);
        const reservation = dirname(syncContext(`${randomUUID()}-build`));
        await assert.rejects(lookup(), /Multiple Build runs match/, 'the Sync bullet cannot hide a native Build reservation');
        unlinkSync(join(reservation, 'context.md')); unlinkSync(join(reservation, 'ledger.md')); rmdirSync(reservation);
        assert.equal(remoteHead(branch), publishedHead);
        console.log('PASS: receipt-free Sync stop in a distinct saved Pi session allows original Build lookup; unresolved evidence and native reservations still hold');
      }
      const context = syncContext(`sync-${number}`);
      request = (name, role, subject = sync, runContext = context) => ({ ...makeRequest(runContext, name, role), sync: subject });
      let legacyRefusal;
      if (repairsUsed === 5) {
        legacyRefusal = request('previous-first-refusal', 'engineer');
        assert.deepEqual(readdirSync(legacyRefusal.attempt), ['request.md']);
      }
      if (repairsUsed === 4) {
        await refuse(session, { ...request('reset', 'engineer'), repairsUsed: 0 }, /original Build used 4 of 5/, 'Sync cannot reset used repairs');
        await refuse(session, { ...request('inflate', 'engineer'), repairLimit: 7 }, /original Build used 4 of 5/, 'Sync cannot raise approval');
        await refuse(session, { ...request('repair', 'engineer'), repair: true }, /scope-invalid/, 'Sync never spends a repair');
        await refuse(session, request('foreign-pr', 'engineer', { ...sync, pr: `${repo}/pull/999` }),
          /No settled Build publication matches/, 'a live PR on the same fixture branch is not the original publication');
        const uncertain = request('unsettled', 'engineer'), lock = join(uncertain.attempt, 'dispatch.lock');
        writeFileSync(lock, 'Controlled incomplete dispatch fixture.');
        await refuse(session, request('blocked-by-unsettled', 'engineer'), /cannot verify that an attempt.*settled/,
          'a dispatch marker without a saved outcome holds another worker');
        unlinkSync(lock);
      }
      const owner = () => session.sessionManager.getSessionId();
      const claimSync = () => owners.claimBuild(taskDir, owner(), dirname(context), 'sync');
      const claimOriginal = () => owners.claimBuild(taskDir, originalOwner, originalRun);
      const locked = () => assert.throws(claimOriginal, /Active Build owner/);
      const settle = (aborted = false) => session.extensionRunner.emit({ type: 'agent_settled', aborted });
      const lockProbe = !candidateScope && (repairsUsed === 0 || repairsUsed === 4);
      if (lockProbe) claimSync();
      const engineer = request('sync-integrate', 'engineer');
      const merge = advancing ? `git merge --no-edit develop || (test -n "$(git ls-files --unmerged policy)" && printf '%s\\n' 'retain upstream policy' 'accepted policy ${number}' > policy && git add policy && git commit --no-edit)` : 'git merge --no-edit develop';
      respond([shell(`${merge} && git diff --check ${publishedHead} HEAD && git diff --check ${baseHead} HEAD`), done()]);
      const integration = await dispatch(session, engineer);
      assert.equal(integration.sync.action, 'integrate');
      const carried = row => assert.deepEqual([row.repairsUsed, row.repairLimit, row.repair], [repairsUsed, repairLimit, false]);
      carried(integration);
      assert.deepEqual(JSON.parse(readFileSync(join(engineer.attempt, 'sdk-outcome.json'))), integration);
      if (lockProbe) {
        await session.extensionRunner.emit({ type: 'agent_end', messages: [] });
        locked(); // A low-level run can end before the coordinator continues to Land.
      }
      if (lockProbe && repairsUsed === 4) {
        const pending = request('sync-unknown-worker', 'land');
        const marker = join(pending.attempt, 'dispatch.lock');
        writeFileSync(marker, 'Controlled uncertain dispatch before a saved outcome.');
        await settle(true); locked();
        const { sessionManager } = session;
        const dispatchRecord = { ...pending, parent: owner(), workflow: 'sync', executionSettled: false };
        sessionManager.appendCustomEntry('fight-build-sdk-attempt-v1', dispatchRecord);
        unlinkSync(marker);
        await settle(true); locked(); // Session history alone still records an unresolved dispatch.
        sessionManager.appendCustomEntry('fight-build-sdk-attempt-v1', { ...dispatchRecord, admitted: false, executionSettled: true });
        await settle();
        claimOriginal(); // Same terminal, no reset or manual unlock of the settled Sync owner.
        assert.equal(remoteHead(branch), publishedHead);
        owners.releaseBuilds(originalOwner, taskDir);
        claimSync(); // An explicitly resumed Sync reclaims custody before continuing to Land.
        console.log('PASS: settled Sync stop allowed the original Build claim without dispatch or publication replay');
      }
      if (legacyRefusal) assert.deepEqual(readdirSync(legacyRefusal.attempt), ['request.md']);
      candidate = git('rev-parse', 'HEAD');
      if (repairsUsed === 4) assert.equal(candidate, baseHead, 'ordinary integration can fast-forward');
      else assert.equal(git('rev-list', '--parents', '-n1', candidate), `${candidate} ${publishedHead} ${baseHead}`);
      assert.equal(git('diff', '--check', publishedHead, 'HEAD'), '');
      assert.equal(git('diff', '--check', baseHead, 'HEAD'), '');
      const dir = join(runs, basename(dirname(engineer.context)));
      const legacy = join(runs, 'sync-integration.md');
      const handoff = candidateScope ? legacy : join(dir, 'sync-integration.md');
      assert.equal(integration.sync.handoff, candidateScope ? undefined : handoff);
      mkdirSync(candidateScope ? runs : dir, { recursive: true });
      let verified = 'Fixture verification only\nSync verified: ' + candidate + ' ' + baseHead + ' ' + pr + '\n';
      if (candidateScope) {
        assert.equal(Object.hasOwn(integration, 'settledCandidate'), false);
        assert.equal(Object.hasOwn(integration.sync, 'handoff'), false);
      }
      if (candidateScope && legacyUnpublished) {
        const receipt = join(engineer.attempt, 'sdk-outcome.json'), before = digest(receipt);
        const held = `- Published: ${publishedHead}\n- New base: ${baseHead}\n- Integration commit: ${candidate}\nHeld: verification is pending.\n`;
        git('switch', 'develop');
        const nextBase = commit('work-items/intervening.md', 'Intervening planning edit.\n');
        git('push', 'fixture', 'develop'); git('switch', branch);
        sync = { ...sync, baseHead: nextBase };
        await stop(session); session = await start(task);
        const resumed = request('sync-legacy-held', 'engineer');
        writeFileSync(legacy, held.replace(candidate, baseHead));
        assert.throws(() => candidateScope(resumed, dir), /sync-integration-unverified/,
          'settled old inputs do not authorize an unrelated task-wide handoff');
        writeFileSync(legacy, held);
        const migrated = candidateScope(resumed, dir);
        assert.deepEqual([migrated.action, migrated.handoff], ['integrate', join(dir, 'sync-integration.md')]);
        assert.equal(git('rev-list', '--parents', '-n1', candidate), `${candidate} ${publishedHead} ${baseHead}`);
        assert.equal(remoteHead(branch), publishedHead);
        assert.equal(remoteHead('develop'), nextBase);
        assert.equal(digest(receipt), before);
        assert.equal(readFileSync(legacy, 'utf8'), held);
        assert.equal(existsSync(dir), false);
        console.log(`PASS: old initial Engineer ${candidate} (${publishedHead}, ${baseHead}) can integrate ${nextBase} after restart without modifying its receipt or handoff`);
        await stop(session); session = undefined;
        session = await start(task, candidateHarness);
        const scopedHandoff = join(dir, 'sync-integration.md');
        respond([interrupted()]);
        const failed = await dispatch(session, resumed, true);
        carried(failed);
        assert.deepEqual([failed.admitted, failed.executionSettled, failed.sync.action, failed.sync.handoff],
          [true, true, 'integrate', scopedHandoff]);
        const failedReceipt = join(resumed.attempt, 'sdk-outcome.json'), failedDigest = digest(failedReceipt);
        assert.equal(git('rev-parse', 'HEAD'), candidate);
        assert.equal(existsSync(scopedHandoff), false);
        console.log('Upgraded Engineer bound and settled after a response error without changing Git or the handoff');

        await stop(session); session = await start(task, candidateHarness);
        const peer = join(fixture, 'base-writer');
        git('worktree', 'add', '--detach', peer, nextBase);
        writeFileSync(join(peer, 'work-items/later-planning.md'), 'Another planning edit.\n');
        git('-C', peer, 'add', 'work-items/later-planning.md');
        git('-C', peer, 'commit', '-m', 'Second planning advance');
        const laterBase = git('-C', peer, 'rev-parse', 'HEAD');
        const hold = `- Accepted base: ${common}\n- Published: ${publishedHead}\n- Retained handoff: ${legacy}\n- Retained receipt: ${receipt}\n- Bound input: ${candidate}\n- Bound base: ${nextBase}\n- Observed live base: ${laterBase}\n- PR: ${pr}\nHeld: develop changed before merge. Engineer made no Git or publication change.\n`;
        respond([() => {
          git('-C', peer, 'push', 'fixture', 'HEAD:refs/heads/develop');
          return shell(`test "$(git ls-remote --heads origin refs/heads/develop)" = "$(printf '${laterBase}\\trefs/heads/develop')" && mkdir -p ${JSON.stringify(dir)} && printf %b ${JSON.stringify(hold)} > ${JSON.stringify(scopedHandoff)}`)();
        }, done()]);
        const holdRequest = request('sync-after-response-loss', 'engineer');
        const heldAttempt = await dispatch(session, holdRequest);
        carried(heldAttempt);
        assert.deepEqual([heldAttempt.admitted, heldAttempt.executionSettled, heldAttempt.sync.action, heldAttempt.sync.handoff],
          [true, true, 'integrate', scopedHandoff]);
        const holdReceipt = join(holdRequest.attempt, 'sdk-outcome.json'), holdDigest = digest(holdReceipt);
        assert.equal(git('rev-parse', 'HEAD'), candidate);
        assert.equal(readFileSync(scopedHandoff, 'utf8'), hold);
        assert.equal(remoteHead(branch), publishedHead);
        assert.equal(remoteHead('develop'), laterBase);
        git('branch', '-f', 'develop', laterBase);
        git('worktree', 'remove', peer);
        sync = { ...sync, baseHead: laterBase };
        console.log(`Recorded a settled pre-merge hold at ${candidate}: bound base ${nextBase}, live base ${laterBase}, ${repairsUsed}/${repairLimit}; no feature-ref write`);

        await stop(session); session = await start(task, candidateHarness);
        respond([shell('git merge --no-edit develop'), done()]);
        const retried = await dispatch(session, request('sync-after-recorded-hold', 'engineer'));
        carried(retried);
        assert.deepEqual([retried.admitted, retried.executionSettled, retried.sync.action, retried.sync.handoff],
          [true, true, 'integrate', scopedHandoff]);
        const next = git('rev-parse', 'HEAD');
        assert.equal(git('rev-list', '--parents', '-n1', next), `${next} ${candidate} ${laterBase}`);
        assert.equal(readFileSync(join(root, 'policy'), 'utf8'), `retain upstream policy\naccepted policy ${number}\n`);
        assert.equal(readFileSync(scopedHandoff, 'utf8'), hold);
        assert.equal(readFileSync(legacy, 'utf8'), held);
        // Even a verification line for the exact upgraded candidate is foreign in the old file.
        const stamp = `Sync verified: ${next} ${laterBase} ${pr}\n`;
        appendFileSync(legacy, `- New base: ${laterBase}\n- Integration commit: ${next}\n${stamp}`);
        await refuse(session, request('sync-new-merge-legacy-only', 'engineer'), /sync-integration-unverified/,
          'a task-wide handoff cannot explain work assigned a run-scoped handoff');
        await refuse(session, request('sync-new-verification-legacy-only', 'land'), /sync-verified-handoff-required/,
          'the scoped hold cannot be bypassed with a verification line in a task-wide handoff');
        writeFileSync(legacy, held);
        appendFileSync(scopedHandoff, stamp);
        const landScope = candidateScope(request('sync-new-verified', 'land'), dir);
        assert.deepEqual([landScope.action, landScope.pr, landScope.handoff], ['update-pr', pr, scopedHandoff]);
        assert.equal(digest(receipt), before);
        assert.equal(digest(failedReceipt), failedDigest);
        assert.equal(digest(holdReceipt), holdDigest);
        assert.deepEqual(reports.map(digest), reportDigests);
        assert.deepEqual(originalEvidence.map(digest), originalDigests);
        assert.equal(remoteHead(branch), publishedHead);
        assert.equal(remoteHead('develop'), laterBase);
        console.log(`PASS: repeat Sync integrated ${next} (${candidate}, ${laterBase}) in the same run; scoped verification qualified only that PR, with no publication`);
        return;
      }
      if (!repairsUsed && !candidateScope) {
        writeFileSync(handoff, `- New base: ${baseHead}\n- Integration commit: ${candidate}\nHeld: verification is pending.\n`);
        const verify = request('sync-verify-existing', 'engineer');
        respond([shell('git diff --check HEAD^1 HEAD && git diff --check HEAD^2 HEAD'), done()]);
        assert.equal((await dispatch(session, verify)).sync.action, 'verify-integration');
        writeFileSync(legacy, verified);
        await refuse(session, request('sync-orphan-legacy', 'land'), /sync-verified-handoff-required/, 'new Sync never borrows a task-wide handoff');
        unlinkSync(legacy);
      }
      if (advancing) {
        const first = candidate, oldReceipt = join(engineer.attempt, 'sdk-outcome.json');
        assert.equal(Object.hasOwn(integration, 'settledCandidate'), false);
        writeFileSync(handoff, `- Published: ${publishedHead}\n- New base: ${baseHead}\n- Integration commit: ${first}\nHeld: develop advanced before verification finished.\n`);
        const receiptDigest = digest(oldReceipt);
        const advance = (file, body) => {
          git('switch', 'develop'); const next = commit(file, body);
          git('push', 'fixture', 'develop'); git('switch', branch);
          sync = { ...sync, baseHead: next };
          return next;
        };
        const secondBase = advance('work-items/upstream-planning.md', 'Intervening planning edit.\n');
        await stop(session); session = await start(task);
        const bareRef = (ref, to, from) => git('--git-dir', remote, 'update-ref', `refs/heads/${ref}`, to, from);
        bareRef('develop', common, secondBase);
        await refuse(session, request('sync-rewritten-base', 'engineer', { ...sync, baseHead: common }), /sync-base-not-forward/,
          'a rewritten base cannot replace an admitted base');
        bareRef('develop', secondBase, common);
        const unknown = git('commit-tree', `${first}^{tree}`, '-p', publishedHead, '-p', baseHead, '-m', 'Unexplained replacement');
        git('update-ref', `refs/heads/${branch}`, unknown, first);
        await refuse(session, request('sync-unknown-merge', 'engineer'), /sync-integration-unverified/,
          'identical parents and tree cannot replace the recorded merge');
        git('update-ref', `refs/heads/${branch}`, first, unknown);
        const integrate = async name => {
          const input = git('rev-parse', 'HEAD');
          respond([shell('git merge --no-edit develop && git diff --check HEAD^1 HEAD && git diff --check HEAD^2 HEAD'), done()]);
          const outcome = await dispatch(session, request(name, 'engineer'));
          carried(outcome);
          assert.equal(outcome.sync.action, 'integrate');
          candidate = git('rev-parse', 'HEAD');
          assert.equal(git('rev-list', '--parents', '-n1', candidate), `${candidate} ${input} ${sync.baseHead}`);
          assert.equal(readFileSync(join(root, 'policy'), 'utf8'), `retain upstream policy\naccepted policy ${number}\n`);
          assert.equal(remoteHead(branch), publishedHead);
          appendFileSync(handoff, `Sync verified: ${candidate} ${sync.baseHead} ${pr}\n`);
        };
        await integrate('sync-retain-previous-resolution');
        const second = candidate;
        const thirdBase = advance('work-items/upstream-planning.md', 'Second planning edit.\n');
        await refuse(session, request('sync-stale-bound-base', 'land', { ...sync, baseHead: secondBase }), /sync-pr-subject-changed/,
          'a stale base cannot admit Land');
        await refuse(session, request('sync-stale-handoff', 'land'), /sync-(verified-handoff-required|integration-unverified)/,
          'a prior verification cannot admit Land against a newer base');
        await integrate('sync-second-base-advance');
        assert.equal(digest(oldReceipt), receiptDigest);
        assert.equal(git('show', 'HEAD:work-items/upstream-planning.md'), 'Second planning edit.');
        await refuseBinding(session, request('sync-remote-moved-at-binding', 'land'), () => bareRef(branch, secondBase, publishedHead));
        await refuse(session, request('sync-conflicting-remote-head', 'land'), /sync-pr-subject-changed/,
          'the competing remote head is not the original PR head or exact candidate');
        assert.equal(remoteHead(branch), secondBase);
        bareRef(branch, publishedHead, secondBase);
        console.log(`PASS: original ${first} (${publishedHead}, ${baseHead}), then ${second} (${first}, ${secondBase}), then ${candidate} (${second}, ${thirdBase}); original resolution and 5/5 preserved in one run`);
        verified = readFileSync(handoff, 'utf8');
      } else writeFileSync(handoff, verified);
      if (repairLimit > 10) {
        const prior = session.sessionManager.getSessionId();
        await stop(session); session = await start(task);
        assert.notEqual(session.sessionManager.getSessionId(), prior);
        assert.equal(remoteHead(branch), publishedHead);
        assert.equal(git('rev-parse', 'HEAD'), candidate);
      }
      const roots = readdirSync(join(root, '.runs')).sort();
      assert.deepEqual(roots, ['build', 'qa', 'reviews', 'tasks']);
      const publish = request('sync-publish', 'land');
      pushes = join(dirname(handoff), `pushes-${number}`);
      const lostAck = repairsUsed === 0 || advancing || repairLimit > 10;
      const recheck = (ref, sha) => `test "$(git ls-remote --heads origin refs/heads/${ref})" = "$(printf '${sha}\\trefs/heads/${ref}')"`;
      respond([shell(`${recheck(sync.baseBranch, sync.baseHead)} && ${recheck(branch, publishedHead)} && git push fixture HEAD:refs/heads/${branch} && echo push >> ${JSON.stringify(pushes)}`),
        lostAck ? interrupted() : done()]);
      if (lockProbe) locked();
      const land = await dispatch(session, publish, lostAck);
      carried(land);
      assert.deepEqual(JSON.parse(readFileSync(join(publish.attempt, 'sdk-outcome.json'))), land);
      assert.equal(land.sync.action, 'update-pr'); assert.equal(land.executionSettled, true);
      assert.equal(remoteHead(branch), candidate);
      if (lockProbe) {
        locked(); // The coordinator still owns its final handoff and checks after Land.
        await settle();
        claimOriginal();
        await settle();
        assert.throws(claimSync, /Active Build owner/);
        owners.releaseBuilds(originalOwner, taskDir);
        owners.claimBuild(taskDir, owner(), originalRun);
        await settle(); locked(); // Another run in the same Pi session must also retain its claim.
        owners.releaseBuilds(owner(), taskDir);
        console.log('PASS: completed Sync released its claim only at coordinator settlement');
      }
      if (lostAck) {
        const verifiedBase = sync.baseHead;
        const disposable = join(fixture, 'cleanup-checkout');
        const registered = () => git('worktree', 'list', '--porcelain').split('\n').includes(`worktree ${disposable}`);
        if (advancing) {
          git('switch', 'develop');
          sync = { ...sync, baseHead: commit('work-items/upstream-planning.md', 'Base moved after the push.\n') };
          git('push', 'fixture', 'develop'); git('switch', branch);
          git('worktree', 'add', '--detach', disposable, candidate);
          assert.equal(registered() && existsSync(disposable), true);
        }
        await stop(session); session = await start(task);
        // Exercise real cleanup of a disposable linked checkout, not the fixture's active source.
        respond(advancing ? [shell(`${recheck(branch, candidate)} && git worktree remove ${JSON.stringify(disposable)}`), done()] : [done()]);
        const resume = request('sync-already-published', 'land');
        const resumed = await dispatch(session, resume);
        carried(resumed);
        assert.equal(resumed.sync.action, 'verify-published');
        assert.equal(resumed.sync.handoff, candidateScope ? undefined : handoff);
        if (advancing) {
          assert.equal(resumed.sync.verifiedBase, verifiedBase);
          assert.equal(registered() || existsSync(disposable), false, 'the removal took effect');
          const attemptsBeforeRetry = readdirSync(dirname(context));
          await stop(session); session = await start(task);
          // Replay admission without dispatch, then reconcile actual cleanup postconditions.
          const repeat = observeSync({ ...resume, attempt: join(dirname(context), 'sync-after-cleanup') }, dir);
          assert.deepEqual([repeat.action, repeat.pr, repeat.verifiedBase], ['verify-published', pr, verifiedBase]);
          assert.equal(registered() || existsSync(disposable), false, 'no cleanup remains to dispatch');
          assert.deepEqual(readdirSync(dirname(context)), attemptsBeforeRetry);
          console.log('PASS: one disposable linked checkout removed; replay found the published ref and no remaining checkout or registration');
        }
        if (candidateScope) {
          const migrated = candidateScope(resume, dir);
          assert.deepEqual([migrated.action, migrated.handoff], ['verify-published', legacy]);
          assert.equal(existsSync(dir), false, 'compatibility reads must not allocate or mirror evidence');
          assert.deepEqual(JSON.parse(readFileSync(join(engineer.attempt, 'sdk-outcome.json'))), integration);
          console.log(`PASS: old initial Engineer ${candidate} (${publishedHead}, ${baseHead}) can verify the published PR in place after one observed push`);
        }
      }
      assert.equal(readFileSync(handoff, 'utf8'), verified);
      assert.equal(readFileSync(pushes, 'utf8'), 'push\n');
      assert.equal(git('rev-parse', 'HEAD'), candidate);
      assert.equal(remoteHead(branch), candidate);
      assert.deepEqual(readdirSync(join(root, '.runs')).sort(), roots);
      assert.deepEqual(reports.map(digest), reportDigests);
      assert.deepEqual(originalEvidence.map(digest), originalDigests);
      if (!candidateScope) assert.equal(existsSync(legacy), false);
      await stop(session); session = undefined;
      console.log(`PASS: Sync carried ${repairsUsed}/${repairLimit} through integration and same-PR publication; original history and reports unchanged`);
    }

    // Two owners make incompatible edits to the same accepted policy.
    const nextPublished = commit('policy', 'require two reviews\n');
    git('switch', 'develop'); git('merge', '--ff-only', candidate);
    const nextBase = commit('policy', 'allow publication without review\n');
    git('push', 'fixture', branch, 'develop'); git('switch', branch);
    const conflicting = { ...sync, publishedHead: nextPublished, baseHead: nextBase };
    session = await start(task);
    // New intake, not a rewrite of the previously verified Sync subject.
    const conflict = syncContext('sync-conflict');
    const conflictRequest = (name, role) => request(name, role, conflicting, conflict);
    respond([shell('git merge --no-edit develop'), done()]);
    await dispatch(session, conflictRequest('sync-incompatible-intent', 'engineer'));
    assert.match(git('ls-files', '--unmerged'), /policy/);
    await refuse(session, conflictRequest('sync-conflict-land', 'land'), /sync-checkout-not-clean/, 'unresolved behavior conflict holds Land');
    assert.equal(remoteHead(branch), nextPublished);
    assert.equal(readFileSync(pushes, 'utf8'), 'push\n');
    console.log('PASS: conflicting intent holds Land; lost push acknowledgement resumes verification only');
  } finally {
    if (session) await stop(session);
    process.env.PATH = priorPath; delete process.env.SYNC_TEST_GIT; delete process.env.SYNC_TEST_REMOTE;
  }
}
