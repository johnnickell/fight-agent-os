import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, readFileSync, readdirSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const destination = mkdtempSync(join(tmpdir(), 'pi-harness-pack.'));
const engine = 'vendor/pi-subagents';
try {
  execFileSync('npm', ['pack', '--ignore-scripts', '--loglevel=warn', '--pack-destination', destination],
    { cwd: root, stdio: ['ignore', 'ignore', 'inherit'] });
  const archives = readdirSync(destination);
  assert.equal(archives.length, 1, 'Expected one local package archive');
  const [filename] = archives;
  const archive = join(destination, filename);
  const extract = (path) => execFileSync('tar', ['-xOf', archive, `package/${path}`]);
  const manifest = JSON.parse(extract('package.json'));
  const engineManifest = JSON.parse(extract(`${engine}/package.json`));
  const files = execFileSync('tar', ['-tf', archive], { encoding: 'utf8' }).trim().split('\n')
    .map((path) => path.replace(/^package\//, ''));
  for (const path of [
    ...Object.values(manifest.bin), ...manifest.pi.extensions,
    ...engineManifest.pi.extensions.map((path) => `${engine}/${path.replace(/^\.\//, '')}`),
    'README.md', 'SUBAGENTS.md', 'WORKFLOW.md', 'WORKFLOW_RULE.md',
    'docs/audit-runs/README.md', 'docs/audit-runs/audit-report-flow.png',
    'docs/pi-build-publication/README.md', 'docs/pi-build-publication/publication-flow.png', 'docs/pi-build-publication/simplify-flow.png',
    'build-admission-recovery/README.md', 'build-admission-recovery/draft-admission.png', 'build-admission-recovery/refused-stage.png',
    'COMPACTION.md', 'TOOL_POLICY.md', 'bin/fight-theme', 'agnoster/fight-theme.zsh',
    `${engine}/src/ui/fleet-list.ts`, `${engine}/src/ui/conversation-viewer.ts`,
    `${engine}/README.md`, `${engine}/docs/packages.md`,
  ]) assert.ok(files.includes(path.replace(/^\.\//, '')), `Missing packaged file: ${path}`);
  for (const directory of [...manifest.pi.subagents.agents, 'profiles']) {
    assert.ok(files.some((path) => path.startsWith(`${directory.replace(/^\.\//, '')}/`)),
      `Missing packaged directory: ${directory}`);
  }
  const bundled = files.filter(path => path.startsWith('node_modules/'));
  assert.deepEqual([...new Set(bundled.map(path => path.split('/')[1]))], ['nanoid']);
  assert.equal(JSON.parse(extract('node_modules/nanoid/package.json')).version, manifest.dependencies.nanoid);
  assert.ok(!files.some(path => !bundled.includes(path) && /(^|\/)(node_modules|tests?|scripts)\//.test(path)),
    'Packaged development files');
  assert.ok(!files.some(path => /(^|\/)(\.npmrc|\.env[^/]*|auth\.json|settings\.json|\.git)(\/|$)/.test(path)),
    'Packaged local configuration');
  assert.ok(!files.some(path => path.startsWith(`${engine}/`) &&
    /(?:^|\/)(?:workflows?(?:[\/-]|\.md$)|schedule(?:[-.]|\/)|nested-tools\.ts$|worktree\.ts$)/.test(path)),
  'Packaged retired worker automation');
  assert.ok(!files.some((path) => path.endsWith('.py')), 'Packaged Python source');
  for (const path of ['LICENSE', `${engine}/LICENSE`]) {
    assert.deepEqual(extract(path), readFileSync(join(root, path)), `Changed packaged license: ${path}`);
  }
  assert.match(extract(`${engine}/LICENSE`).toString(), /Copyright[^\n]*tintinweb/i);
  assert.equal(engineManifest.author, 'tintinweb');
  assert.equal(engineManifest.license, 'MIT');
  console.log(`${filename}: ${files.length} files; runtime entries, docs and tintinweb MIT attribution verified.`);

} finally {
  rmSync(destination, { recursive: true, force: true });
}
