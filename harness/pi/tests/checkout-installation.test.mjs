import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { lstatSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test } from 'node:test';

const installer = fileURLToPath(new URL('../bin/agent-os-harness', import.meta.url));

test('checkout check diagnoses a missing selection without creating a profile', () => {
  const home = realpathSync(mkdtempSync(join(tmpdir(), 'harness-checkout-')));
  try {
    const profile = join(home, 'profile');
    const result = spawnSync(process.execPath, [installer, 'checkout', home, '--check'], {
      encoding: 'utf8', env: { PATH: process.env.PATH, HOME: home, PI_CODING_AGENT_DIR: profile },
    });
    assert.equal(result.status, 2, result.stderr);
    assert.match(result.stderr, /No personal Harness is selected.*\.\/bin\/install-harness/);
    assert.equal(lstatSync(profile, { throwIfNoEntry: false }), undefined);
    assert.equal(lstatSync(join(home, '.local'), { throwIfNoEntry: false }), undefined);
  } finally {
    rmSync(home, { recursive: true });
  }
});

function snapshotFixture(t, legacy = false) {
  const home = realpathSync(mkdtempSync(join(tmpdir(), 'harness-checkout-')));
  t.after(() => rmSync(home, { recursive: true }));
  const profile = join(home, 'profile');
  const settings = join(profile, 'settings.json');
  const id = 'a'.repeat(64);
  const commit = 'b'.repeat(40);
  const path = join(profile, 'fight-harness', 'releases', id);
  mkdirSync(path, { recursive: true });
  const bytes = readFileSync(new URL('../package.json', import.meta.url));
  const version = JSON.parse(bytes).version;
  const packageName = '@fight/agent-os-pi';
  writeFileSync(join(path, 'package.json'), bytes, { mode: 0o600 });
  const seal = createHash('sha256').update(JSON.stringify(['package.json', 0, bytes.length])).update(bytes).digest('hex');
  const { receipt, file } = legacy ? { receipt: { name: packageName, id, head: commit, seal }, file: `${path}.json` } :
    { receipt: { package: packageName, id, commit, version, dirty: false, seal }, file: join(path, 'snapshot.json') };
  writeFileSync(file, JSON.stringify(receipt));
  const config = JSON.stringify({ packages: legacy ? [] : [path] });
  writeFileSync(settings, config);
  const run = (...args) => spawnSync(process.execPath, [installer, ...args], {
    encoding: 'utf8', env: { PATH: process.env.PATH, HOME: home, PI_CODING_AGENT_DIR: profile },
  });
  return { run, id, commit, version, packageName, seal, config, settings, home, path };
}

test('checkout check distinguishes a missing selected directory from a missing receipt', t => {
  const { run, config, settings, home, path } = snapshotFixture(t);
  rmSync(join(path, 'snapshot.json'));
  const missingReceipt = run('checkout', home, '--check');
  assert.equal(missingReceipt.status, 2, missingReceipt.stderr);
  assert.match(missingReceipt.stderr, /No readable exact release or checkout snapshot receipt; preserve the existing copy/);

  rmSync(path, { recursive: true });
  const missingCopy = run('checkout', home, '--check');
  assert.equal(missingCopy.status, 2, missingCopy.stderr);
  assert.match(missingCopy.stderr, /The selected Harness directory is missing.*\.\/bin\/install-harness/);
  assert.equal(readFileSync(settings, 'utf8'), config);
  assert.equal(lstatSync(path, { throwIfNoEntry: false }), undefined);
  assert.equal(lstatSync(join(home, '.local'), { throwIfNoEntry: false }), undefined);
});

test('inspect reports the verified selection and identifies a missing launcher without repairing it', t => {
  const { run, id, commit, version, packageName, seal, config, settings, home } = snapshotFixture(t);
  const result = run('inspect');
  assert.equal(result.status, 2, result.stderr);
  assert.deepEqual(result.stdout && JSON.parse(result.stdout), {
    mode: 'checkout-snapshot', package: packageName, id, version, commit, dirty: false, seal,
    selected: true, launchersMatch: false,
  });
  assert.match(result.stderr, /Launcher agent-os-harness is missing or does not match/);
  assert.equal(readFileSync(settings, 'utf8'), config);
  assert.equal(lstatSync(join(home, '.local'), { throwIfNoEntry: false }), undefined);
});

test('snapshot rollback distinguishes a retained legacy copy from a damaged one', t => {
  const { run, id, config, settings, path } = snapshotFixture(t, true);
  const intact = run('select-snapshot', id);
  assert.equal(intact.status, 2, intact.stderr);
  assert.match(intact.stderr, /Legacy checkout snapshot is retained, but select-snapshot only supports current checkout snapshots/);
  writeFileSync(join(path, 'package.json'), '{}');
  const damaged = run('select-snapshot', id);
  assert.equal(damaged.status, 2, damaged.stderr);
  assert.match(damaged.stderr, /Legacy checkout snapshot receipt or installed files differ/);
  assert.equal(readFileSync(settings, 'utf8'), config);
});
