// Exercise the shared SDK route with scripted worker responses and a local bare
// remote. The gh fixture describes exactly one open PR backed by those Git refs.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { appendFileSync, existsSync, mkdirSync, readFileSync, readdirSync, unlinkSync, writeFileSync } from 'node:fs';
import { basename, dirname, join } from 'node:path';

export async function exerciseSync({ fixture, root, git, start, stop, dispatch, refuse, fresh, respond, shell, done, interrupted, candidateScope }) {
  const branch = 'topic/controlled-consumer', pr = 'https://github.com/fight-fixtures/target/pull/27';
  const remote = join(fixture, 'remote.git'), bin = join(fixture, 'bin');
  const actualGit = execFileSync('which', ['git'], { encoding: 'utf8' }).trim();
  const remoteHead = ref => execFileSync(actualGit, ['--git-dir', remote, 'rev-parse', ref], { encoding: 'utf8' }).trim();
  git('config', 'user.name', 'Harness fixture');
  git('config', 'user.email', 'fixture@example.invalid');
  appendFileSync(join(root, '.git/info/exclude'), '\n/.runs/\n');
  git('init', '--bare', remote);
  git('remote', 'add', 'fixture', remote);
  git('remote', 'add', 'origin', 'https://github.com/fight-fixtures/target.git');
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
if (process.argv.slice(2, 7).join(' ') !== 'pr view 27 --repo github.com/fight-fixtures/target') process.exit(2);
const {execFileSync} = require('node:child_process');
const head = execFileSync(process.env.SYNC_TEST_GIT, ['--git-dir', process.env.SYNC_TEST_REMOTE, 'rev-parse', '${branch}'], {encoding:'utf8'}).trim();
console.log(JSON.stringify({url:'${pr}',state:'OPEN',title:'TASK-00561 fixture',isCrossRepository:false,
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
    const common = git('rev-parse', 'HEAD');
    const publishedHead = commit('policy', 'require review\n');
    git('switch', '-c', 'develop', common);
    const baseHead = commit('upstream', 'new base\n');
    git('push', 'fixture', branch, 'develop'); git('switch', branch);
    const sync = { pr, publishedHead, baseHead, baseBranch: 'develop' };
    const request = (name, role, subject = sync) => ({ ...fresh(name, role), sync: subject });
    session = await start();
    const engineer = request('sync-integrate', 'engineer');
    respond([shell('git merge --no-edit develop'), done()]);
    const integration = await dispatch(session, engineer);
    assert.equal(integration.sync.action, 'integrate');
    const candidate = git('rev-parse', 'HEAD');
    assert.equal(git('rev-parse', 'HEAD^1'), publishedHead);
    assert.equal(git('rev-parse', 'HEAD^2'), baseHead);
    const runs = join(root, '.runs/tasks/TASK-00561/runs');
    const dir = join(runs, basename(dirname(engineer.context)));
    const legacy = join(runs, 'sync-integration.md');
    const handoff = candidateScope ? legacy : join(dir, 'sync-integration.md');
    assert.equal(integration.sync.handoff, candidateScope ? undefined : handoff);
    mkdirSync(candidateScope ? runs : dir, { recursive: true });
    const verify = request('sync-verify-existing', 'engineer');
    respond([shell('git diff --check HEAD^1 HEAD && git diff --check HEAD^2 HEAD'), done()]);
    assert.equal((await dispatch(session, verify)).sync.action, 'verify-integration');
    const verified = 'Fixture verification only\nSync verified: ' + candidate + ' ' + baseHead + ' ' + pr + '\n';
    if (!candidateScope) {
      writeFileSync(legacy, verified);
      await refuse(session, request('sync-orphan-legacy', 'land'), /sync-verified-handoff-required/, 'new Sync never borrows a task-wide handoff');
      unlinkSync(legacy);
    }
    writeFileSync(handoff, verified);
    const roots = readdirSync(join(root, '.runs')).sort();
    assert.deepEqual(roots, ['build', 'qa', 'reviews', 'tasks']);
    const publish = request('sync-publish', 'land');
    // Lose the worker response immediately after its actual non-force Git push.
    const pushes = join(dirname(handoff), 'pushes');
    respond([shell('git push fixture HEAD:refs/heads/' + branch + ' && echo push >> ' + JSON.stringify(pushes)), interrupted()]);
    const lost = await dispatch(session, publish, true);
    assert.equal(lost.sync.action, 'update-pr'); assert.equal(lost.executionSettled, true);
    assert.equal(remoteHead(branch), candidate);
    await stop(session); session = await start();
    assert.deepEqual(readdirSync(join(root, '.runs')).sort(), roots);
    respond([done()]);
    const resume = request('sync-already-published', 'land');
    const resumed = await dispatch(session, resume);
    assert.equal(resumed.sync.action, 'verify-published');
    assert.equal(resumed.sync.handoff, candidateScope ? undefined : handoff);
    assert.equal(readFileSync(handoff, 'utf8'), verified);
    assert.equal(readFileSync(pushes, 'utf8'), 'push\n');
    assert.deepEqual(readdirSync(join(root, '.runs')).sort(), roots);
    if (candidateScope) {
      const migrated = candidateScope(resume, dir);
      assert.deepEqual([migrated.action, migrated.handoff], ['verify-published', legacy]);
      assert.equal(existsSync(dir), false, 'compatibility reads must not allocate or mirror evidence');
      console.log('PASS: older installed host resumed its legacy handoff; candidate reader verified the same bytes in place');
    } else {
      assert.equal(existsSync(legacy), false);
    }
    assert.equal(remoteHead(branch), candidate);

    // Two owners make incompatible edits to the same accepted policy.
    const nextPublished = commit('policy', 'require two reviews\n');
    git('switch', 'develop'); git('merge', '--ff-only', candidate);
    const nextBase = commit('policy', 'allow publication without review\n');
    git('push', 'fixture', branch, 'develop'); git('switch', branch);
    const conflicting = { ...sync, publishedHead: nextPublished, baseHead: nextBase };
    await stop(session); session = await start();
    respond([shell('git merge --no-edit develop'), done()]);
    await dispatch(session, request('sync-incompatible-intent', 'engineer', conflicting));
    assert.match(git('ls-files', '--unmerged'), /policy/);
    await refuse(session, request('sync-conflict-land', 'land', conflicting), /sync-checkout-not-clean/, 'unresolved behavior conflict holds Land');
    assert.equal(remoteHead(branch), nextPublished);
    assert.equal(readFileSync(pushes, 'utf8'), 'push\n');
    console.log('PASS: same-PR integration and publication, conflicting intent holds Land, lost push acknowledgement resumes verification only');
  } finally {
    if (session) await stop(session);
    process.env.PATH = priorPath; delete process.env.SYNC_TEST_GIT; delete process.env.SYNC_TEST_REMOTE;
  }
}
