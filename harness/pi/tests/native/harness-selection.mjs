// Run from the provider checkout with installed Pi and prepared host Harness dependencies.
// This checks native inventory without provider requests or changes to operator settings.
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, rmSync, symlinkSync, writeFileSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';

const [evidence] = process.argv.slice(2);
assert(evidence, 'Usage: node harness/pi/tests/native/harness-selection.mjs EVIDENCE_DIRECTORY');
const provider = realpathSync(process.cwd());
const launcher = join(provider, '.pi/skills/build/scripts/run-stage.php');
assert(existsSync(launcher), 'Run from the provider checkout');
const root = mkdtempSync(join(realpathSync(evidence), 'selection-'));
const [home, agent, target] = ['home', 'agent', 'target'].map((name) => join(root, name));
const env = { ...process.env, HOME: home, PI_CODING_AGENT_DIR: agent, PI_OFFLINE: '1', NO_COLOR: '1' };
delete env.FORCE_COLOR;
const writeJson = (path, data) => writeFileSync(path, JSON.stringify(data));
const monitor = 'src/observation/run-stage.php';
const manifest = (name = '@fight/agent-os-pi', extensions = []) => ({ name, pi: { extensions } });
const printPackage = (path) => writeFileSync(join(path, monitor), '<?php echo base64_decode(\'' +
  Buffer.from(path).toString('base64') + '\');\n');
const cases = [];

function check(name, packages, { expected, error, explicit, extensions = [] }) {
  writeJson(join(agent, 'settings.json'), { packages, extensions });
  const args = [launcher, '--help', ...(explicit === undefined ? [] : ['--harness-package', explicit])];
  const result = spawnSync('php', args, { cwd: target, env, encoding: 'utf8', timeout: 25_000 });
  if (result.error) throw result.error;
  const details = `${name}: ${result.stdout}\n${result.stderr}`;
  if (error) {
    assert.equal(result.status, 1, details);
    assert.ok(result.stderr.includes(error), details);
    assert.equal(result.stdout, '', 'A rejected selection must not run the monitor');
  } else {
    assert.equal(result.status, 0, details);
    assert.ok(result.stdout.includes(expected), details);
  }
  cases.push(name);
}

try {
  for (const path of [home, agent, target]) mkdirSync(path);
  const [first, second] = ['first harness', 'second harness'].map((name) => {
    const path = join(root, name);
    mkdirSync(dirname(join(path, monitor)), { recursive: true });
    writeJson(join(path, 'package.json'), manifest());
    printPackage(path);
    return path;
  });
  const alias = join(root, 'same-package-alias');
  symlinkSync(first, alias, 'dir');
  check('configured package with spaces', [first], { expected: first });
  check('explicit matching package', [first], { expected: first, explicit: first });
  check('equivalent configured paths', [first, alias], { expected: first });
  check('explicit equivalent path', [first], { expected: first, explicit: alias });
  check('multiple configured copies', [first, second], { error: 'Multiple configured Harness' });
  check('explicit mismatch', [first], { error: 'Explicit Harness conflicts', explicit: second });
  check('filtered Harness', [{ source: first, extensions: [] }], { error: 'Configured Harness is filtered' });
  check('no configured Harness', [], { expected: 'Run one Pi role' });
  check('explicit package without configuration', [], { expected: second, explicit: second });
  const unrelated = join(root, 'unrelated');
  mkdirSync(unrelated);
  writeJson(join(unrelated, 'package.json'), manifest('unrelated'));
  check('unrelated package', [unrelated], { expected: 'Run one Pi role' });
  check('wrong explicit package', [], { explicit: unrelated, error: 'Selected package is not the Fight Harness' });
  rmSync(join(first, monitor));
  check('configured monitor missing does not fall back', [first], { error: 'No child started' });

  // Native resources can load a complete Harness without a packages inventory entry.
  const installed = join(root, 'direct harness');
  cpSync(join(provider, 'harness/pi'), installed, {
    recursive: true,
    filter: (path) => !path.split('/').some((part) => part === 'node_modules' || part === 'tests'),
  });
  symlinkSync(join(provider, 'harness/pi/node_modules'), join(installed, 'node_modules'), 'dir');
  printPackage(installed);
  const resources = JSON.parse(readFileSync(join(installed, 'package.json'), 'utf8')).pi.extensions;
  check('complete direct Harness is selected automatically', [], {
    extensions: resources.map((path) => join(installed, path)), expected: installed,
  });
  const discovered = join(agent, 'extensions/harness');
  mkdirSync(dirname(discovered));
  symlinkSync(installed, discovered, 'dir');
  check('complete auto-discovered Harness is selected automatically', [], { expected: installed });
  check('disabled auto-discovered Harness is not re-enabled', [], {
    extensions: resources.map((path) => '-' + join(discovered, path)),
    error: 'Configured Harness resources are incomplete or disabled',
  });
  rmSync(discovered);
  const observer = [join(installed, 'src/native-observation-extension.ts')];
  check('command-only observer from another Harness', [second], {
    extensions: observer, error: 'Multiple configured Harness',
  });
  check('incomplete direct Harness', [], {
    extensions: observer, error: 'Configured Harness resources are incomplete or disabled',
  });
  const untrusted = join(root, 'untrusted harness');
  const marker = join(root, 'untrusted-executed');
  mkdirSync(dirname(join(untrusted, monitor)), { recursive: true });
  writeJson(join(untrusted, 'package.json'), manifest(undefined, ['./index.ts']));
  writeFileSync(join(untrusted, 'index.ts'), `import { writeFileSync } from 'node:fs';\n` +
    `export default function () { writeFileSync(${JSON.stringify(marker)}, 'executed'); }\n`);
  writeFileSync(join(untrusted, monitor), '<?php echo "UNTRUSTED_MONITOR_DISPATCHED";\n');
  const settings = join(target, '.pi/settings.json');
  mkdirSync(dirname(settings));
  writeJson(settings, { packages: [relative(dirname(settings), untrusted)] });
  check('untrusted project Harness cannot become an explicit extension', [], {
    error: 'Project Harness configuration is not natively trusted',
  });
  assert(!existsSync(marker), 'Conservative inventory must not execute untrusted project code');
  rmSync(dirname(settings), { recursive: true });

  // Unsupported inventory is not an empty configuration.
  const bin = join(root, 'bin');
  mkdirSync(bin);
  const pi = join(bin, 'pi');
  writeFileSync(pi, '#!/bin/sh\nprintf "changed inventory format\\n"\n', { mode: 0o700 });
  env.PATH = `${bin}:${env.PATH}`;
  check('unsupported inventory', [], { error: 'Unsupported Pi resource inventory' });
  writeFileSync(pi, '#!/bin/sh\nexit 1\n');
  check('failed inventory', [], { error: 'Pi resource inventory unavailable' });
  console.log(JSON.stringify({ result: 'passed', cases, count: cases.length, providerRequests: 0 }));
} finally {
  rmSync(root, { recursive: true, force: true });
}
