// Exercise the packaged SDK against a disposable Git remote, scripted workers and simulated gh reads.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createHash, randomUUID } from 'node:crypto';
import { appendFileSync, existsSync, mkdirSync, readFileSync, readdirSync, unlinkSync, writeFileSync } from 'node:fs';
import { basename, dirname, join } from 'node:path';

export async function exerciseSync({ fixture, root, git, start, buildHistory, stop, dispatch, refuse, refuseBinding, respond, shell, done, interrupted, candidateScope }) {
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
      writeFileSync(join(run, 'ledger.md'), 'Same-PR integration only.');
      return context;
    };
    let sync, candidate, request, pushes;
    const budgets = candidateScope ? [[0, 5, 27]] : [[0, 5, 27], [4, 5, 28], [5, 5, 29], [11, 15, 30]];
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
      if (!candidateScope) {
        // Store a known historical Build and approval with the real Pi session format.
        // Seed only the history; the Sync workers, merges and pushes below are actual effects.
        const history = buildHistory(), parent = history.getSessionId();
        const original = join(taskDir, parent + '-build'), context = join(original, 'context.md');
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
      const context = syncContext(`sync-${number}`);
      request = (name, role, subject = sync, runContext = context) => ({ ...makeRequest(runContext, name, role), sync: subject });
      session = await start(task);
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
      const engineer = request('sync-integrate', 'engineer');
      const merge = advancing ? `git merge --no-edit develop || (test -n "$(git ls-files --unmerged policy)" && printf '%s\\n' 'retain upstream policy' 'accepted policy ${number}' > policy && git add policy && git commit --no-edit)` : 'git merge --no-edit develop';
      respond([shell(`${merge} && git diff --check ${publishedHead} HEAD && git diff --check ${baseHead} HEAD`), done()]);
      const integration = await dispatch(session, engineer);
      assert.equal(integration.sync.action, 'integrate');
      const carried = row => assert.deepEqual([row.repairsUsed, row.repairLimit, row.repair], [repairsUsed, repairLimit, false]);
      carried(integration);
      assert.deepEqual(JSON.parse(readFileSync(join(engineer.attempt, 'sdk-outcome.json'))), integration);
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
      if (!repairsUsed) {
        writeFileSync(handoff, `- New base: ${baseHead}\n- Integration commit: ${candidate}\nHeld: verification is pending.\n`);
        const verify = request('sync-verify-existing', 'engineer');
        respond([shell('git diff --check HEAD^1 HEAD && git diff --check HEAD^2 HEAD'), done()]);
        assert.equal((await dispatch(session, verify)).sync.action, 'verify-integration');
        if (!candidateScope) {
          writeFileSync(legacy, verified);
          await refuse(session, request('sync-orphan-legacy', 'land'), /sync-verified-handoff-required/, 'new Sync never borrows a task-wide handoff');
          unlinkSync(legacy);
        }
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
      const land = await dispatch(session, publish, lostAck);
      carried(land);
      assert.deepEqual(JSON.parse(readFileSync(join(publish.attempt, 'sdk-outcome.json'))), land);
      assert.equal(land.sync.action, 'update-pr'); assert.equal(land.executionSettled, true);
      assert.equal(remoteHead(branch), candidate);
      if (lostAck) {
        const cleanups = join(dirname(handoff), `cleanups-${number}`);
        const verifiedBase = sync.baseHead;
        if (advancing) {
          git('switch', 'develop');
          sync = { ...sync, baseHead: commit('work-items/upstream-planning.md', 'Base moved after the push.\n') };
          git('push', 'fixture', 'develop'); git('switch', branch);
        }
        await stop(session); session = await start(task);
        respond([shell(`printf 'cleanup\\n' > ${JSON.stringify(cleanups)}`), done()]);
        const resume = request('sync-already-published', 'land');
        const resumed = await dispatch(session, resume);
        carried(resumed);
        assert.equal(resumed.sync.action, 'verify-published');
        assert.equal(resumed.sync.handoff, candidateScope ? undefined : handoff);
        if (advancing) assert.equal(resumed.sync.verifiedBase, verifiedBase);
        assert.equal(readFileSync(cleanups, 'utf8'), 'cleanup\n');
        if (candidateScope) {
          const migrated = candidateScope(resume, dir);
          assert.deepEqual([migrated.action, migrated.handoff], ['verify-published', legacy]);
          assert.equal(existsSync(dir), false, 'compatibility reads must not allocate or mirror evidence');
          console.log('PASS: older installed host resumed its legacy handoff; candidate reader verified the same bytes in place');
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
