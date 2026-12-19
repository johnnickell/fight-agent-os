import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { lstatSync, mkdtempSync, realpathSync, rmSync } from 'node:fs';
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
