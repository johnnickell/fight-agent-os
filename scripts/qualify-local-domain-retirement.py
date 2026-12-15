#!/usr/bin/env python3
"""Exercise the owning local-domain CLI in disposable Git repositories."""

import argparse
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

SOURCE = Path(__file__).resolve().parents[1]
TASK = 'TASK-00753'
YII = '81fffb178b533a00ce82c459aa4a20373552990a'


def run(*args, cwd=SOURCE, check=True, **kwargs):
    result = subprocess.run(args, cwd=cwd, text=True, capture_output=True, **kwargs)
    if check and result.returncode:
        raise AssertionError(f'{args[0]} failed ({result.returncode}): {result.stderr}')
    return result


def git(cwd, *args):
    return run('git', *args, cwd=cwd).stdout.strip()


def supplier_fixture(base):
    supplier = base / 'supplier'
    (supplier / 'bin').mkdir(parents=True)
    shutil.copy2(SOURCE / 'bin/local-domain', supplier / 'bin')
    shutil.copy2(SOURCE / 'bin/ingress', supplier / 'bin')
    shutil.copytree(SOURCE / 'scripts/Runtime', supplier / 'scripts/Runtime')
    for name in ('runtime-php', 'local-network.php', 'LocalNetworkCommand.php'):
        shutil.copy2(SOURCE / 'scripts' / name, supplier / 'scripts')
    # Inject stops only in this copy, at the owning atomic rename and plan unlink.
    hook = supplier / 'scripts/retirement-fixture.php'
    hook.write_text(r'''<?php
namespace Fight\Runtime;
function rename($from, $to) {
    if (getenv('RETIREMENT_STOP') === 'before' && basename($to) === 'hosts.json') {
        posix_kill(getmypid(), 9);
    }
    return \rename($from, $to);
}
function unlink($path) {
    if ($path === getenv('RETIREMENT_STOP')) {
        posix_kill(getmypid(), 9);
    }
    return \unlink($path);
}
function flock($stream, $operation) {
    if (getenv('RETIREMENT_WRITER') && $operation === LOCK_EX) {
        echo "writer attempting lock\n";
    }
    return \flock($stream, $operation);
}
''')
    entry = supplier / 'scripts/local-network.php'
    entry.write_text(entry.read_text().replace('require_once', "require_once __DIR__.'/retirement-fixture.php';\nrequire_once", 1))
    git(supplier, 'init', '-q')
    (supplier / 'etc').mkdir()
    (supplier / 'etc/local-tooling.json').write_text(json.dumps({'project': base.name.replace('_', '-'), 'https_tools': ['s3']}))
    records = supplier / 'planning/tasks'
    records.mkdir(parents=True)
    (records / '00753-TASK.md').write_text(f'id: {TASK}\n')
    git(supplier, 'add', 'etc/local-tooling.json', 'planning')
    git(supplier, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
        'commit', '-qm', 'Disposable supplier')
    common = Path(git(SOURCE, 'rev-parse', '--path-format=absolute', '--git-common-dir'))
    cache = supplier / '.git/fight-runtime-php'
    cache.mkdir()
    for binary in (common / 'fight-runtime-php').iterdir():
        if re.fullmatch(r'[0-9a-f]{64}', binary.name) and binary.is_file() and not binary.is_symlink():
            shutil.copy2(binary, cache / binary.name)
    return supplier


def registry_cases(cli, registry):
    missing = cli('status', check=False)
    assert missing.returncode != 0 and json.loads(missing.stdout)['availability'] == 'missing', (
        f'missing registry was not reported as unavailable: {missing.stdout.strip()}'
    )
    assert not registry.parent.exists(), 'inspection initialized state'
    registry.parent.mkdir(parents=True)
    registry.write_text('{')
    assert json.loads(cli('status', check=False).stdout)['availability'] == 'invalid'
    registry.write_text('{"version":1,"projects":{}}')
    assert json.loads(cli('status').stdout)['availability'] == 'legacy'
    cli('initialize')
    original = json.loads(cli('status').stdout)
    assert original['projects'] == {} and original['availability'] == 'available'
    registry.chmod(0)
    try:
        assert json.loads(cli('status', check=False).stdout)['availability'] == 'unreadable'
    finally:
        registry.chmod(0o600)
    cli('initialize')
    assert json.loads(cli('status').stdout) == original
    registry.unlink()
    cli('initialize')
    replaced = json.loads(cli('status', '--expect-registry', original['registry_id'], check=False).stdout)
    assert replaced['availability'] == 'replaced' and replaced['projects'] is None
    assert json.loads(cli('status').stdout)['projects'] == original['projects']
    print('Inventory: missing, invalid, legacy, unreadable, empty and equivalent replacement distinguished')


def primary_assignment_case(cli, supplier, base):
    checkout = base / 'before-primary'
    git(supplier, 'worktree', 'add', '-q', '--detach', str(checkout))
    try:
        binding = json.loads(cli('plan', '--namespace', 'local.retirement.example',
                                 '--worktree', checkout, '--task', TASK).stdout)
        cli('apply', binding['plan'])
        planned = json.loads(cli('plan', '--remove', '--worktree', checkout).stdout)
        cli('apply', planned['plan'])
        receipt = planned['retirement']
        proof = json.dumps(receipt)
        marker = supplier / '.git/fight-local-checkout-id'
        assert not marker.exists()
        assert json.loads(cli('retirement', proof).stdout)['cleanup'] == 'registered'
        primary = json.loads(cli('plan', '--primary').stdout)
        cli('apply', primary['plan'])
        assert marker.is_file()
        for phase in ('registered', 'removed'):
            result = json.loads(cli('retirement', proof).stdout)
            assert result == {'state': 'retired', 'cleanup': phase}, (phase, result)
            assert cli('with-retirement', json.dumps(receipt | {'root': str(base / 'foreign')}),
                       phase, '--', '/usr/bin/true', check=False).returncode != 0
            # A copy has identical Git data and markers at the same paths, but is not the original repository.
            common = supplier / '.git'
            original = supplier / '.git-original'
            common.rename(original)
            try:
                shutil.copytree(original, common)
                assert json.loads(cli('retirement', proof).stdout) == {'state': 'retired', 'cleanup': 'hold'}
                assert cli('with-retirement', proof, phase, '--', '/usr/bin/true', check=False).returncode != 0
            finally:
                shutil.rmtree(common)
                original.rename(common)
            command = ('/usr/bin/git', '-C', supplier, 'worktree', 'remove', '--', checkout) \
                if phase == 'registered' else ('/usr/bin/true',)
            cli('with-retirement', proof, phase, '--', *command)
        print('First primary assignment preserves both cleanup phases; same-path Git replacement and foreign proof hold')
    finally:
        if checkout.exists():
            git(supplier, 'worktree', 'remove', str(checkout))


def interrupted_cases(cli, registry, supplier, base):
    checkout = base / 'linked'
    git(supplier, 'worktree', 'add', '-q', '--detach', str(checkout))
    try:
        cli('ensure', '--worktree', checkout, '--task', TASK)
        # Save a route opt-in and a peer reservation (v2); neither may be recreated by retry.
        inbox = json.loads(cli('plan', '--worktree', checkout, '--task', TASK, '--mailpit', 'on').stdout)
        cli('apply', inbox['plan'])
        browser_tool = json.loads(cli('plan', '--worktree', checkout, '--task', TASK,
                                      '--tool', 's3', '--tool-state', 'on').stdout)
        cli('apply', browser_tool['plan'])
        reservation = json.loads(cli('plan', '--app-slug', 'peer').stdout)
        cli('apply', reservation['plan'])
        planned = json.loads(cli('plan', '--remove', '--worktree', checkout).stdout)
        prior = registry.read_bytes()
        stopped = cli('apply', planned['plan'], check=False,
                      env=dict(os.environ, RETIREMENT_STOP='before'))
        assert stopped.returncode == -9 and registry.read_bytes() == prior
        if 'retirement' in planned:
            assert json.loads(cli('retirement', json.dumps(planned['retirement'])).stdout)['state'] == 'uncommitted'
        stopped = cli('apply', planned['plan'], check=False,
                      env=dict(os.environ, RETIREMENT_STOP=planned['plan']))
        assert stopped.returncode == -9 and registry.read_bytes() != prior
        assert Path(planned['plan']).is_file() and not stopped.stdout
        assert 'retirement' in planned, 'apply committed without a recoverable retirement reference'
        receipt = planned['retirement']
        proof = json.dumps(receipt)
        committed = registry.read_bytes()
        observed, expected = json.loads(committed), json.loads(prior)
        expected['projects'][str(supplier)]['bindings'].pop(receipt['git_admin'])
        assert observed.pop('retirements')[receipt['operation']]['proof'] == receipt
        assert observed == {k: v for k, v in expected.items() if k != 'retirements'}
        assert json.loads(cli('retirement', proof).stdout) == {'state': 'retired', 'cleanup': 'registered'}
        assert cli('apply', planned['plan'], check=False).returncode != 0
        Path(planned['plan']).unlink()
        assert cli('apply', planned['plan'], check=False).returncode != 0
        assert registry.read_bytes() == committed
        for mismatch in ({'instance': receipt['operation']}, {'checkout': str(base / 'foreign')}):
            assert json.loads(cli('retirement', json.dumps(receipt | mismatch)).stdout)['state'] == 'foreign'
        simultaneous_writer(supplier, registry, checkout, proof)
        replacement = json.loads(cli('ensure', '--worktree', checkout, '--task', TASK).stdout)
        assert replacement['host'] == receipt['host'] and replacement['id'] == receipt['checkout_id']
        assert replacement['instance'] != receipt['instance']
        assert json.loads(cli('retirement', proof).stdout) == {'state': 'retired', 'cleanup': 'hold'}
        assert cli('with-retirement', proof, 'registered', '--', '/usr/bin/true', check=False).returncode != 0
        print('Apply: killed before registry rename and before plan consumption; one committed proof, peers and enrollment preserved')
        print('Cleanup: ordinary writer excluded through guarded effect after verifier SIGKILL; same name/UUID replacement holds')
    finally:
        git(supplier, 'worktree', 'remove', str(checkout))


def simultaneous_writer(supplier, registry, checkout, proof):
    local_domain = supplier / 'bin/local-domain'
    with subprocess.Popen([local_domain, 'with-retirement', proof, 'registered', '--', '/bin/sh', '-c',
                           'printf "effect entered\\n"; read proceed; printf "effect complete\\n"'],
                          text=True, stdin=subprocess.PIPE, stdout=subprocess.PIPE) as guard:
        assert guard.stdout.readline().strip() == 'effect entered'
        # A child continuing after an interrupted verifier must still hold the shared lock.
        guard.kill()
        assert guard.wait() == -9
        with subprocess.Popen([local_domain, 'ensure', '--worktree', checkout, '--task', TASK], text=True,
                              stdout=subprocess.PIPE, env=dict(os.environ, RETIREMENT_WRITER='1')) as writer:
            assert writer.stdout.readline().strip() == 'writer attempting lock'
            with (registry.parent / 'domains/bindings.lock').open('rb') as lock:
                try:
                    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
                except BlockingIOError:
                    pass
                else:
                    raise AssertionError('registry writer was not excluded during the guarded effect')
                finally:
                    guard.stdin.write('continue\n')
                    guard.stdin.flush()
            assert guard.stdout.readline().strip() == 'effect complete'
            assert json.loads(writer.stdout.read())['instance'] != json.loads(proof)['instance']
            assert writer.wait() == 0


def yii_cases(cli, registry, supplier, base, yii_repo):
    yii = base / 'yii'
    yii.mkdir()
    git(yii, 'init', '-q')
    git(yii, 'fetch', '-q', '--no-tags', str(yii_repo), YII)
    git(yii, 'checkout', '-q', '--detach', YII)
    checkout = base / '.worktrees/yii/source/consumer'
    git(yii, 'worktree', 'add', '-qb', 'feature/task-00040-qualification', str(checkout), YII)
    helper = base / 'yii-cleanup-fixture.php'
    helper.write_text(r'''<?php
use YiiTooling\Ingress;
use YiiTooling\Native;
use YiiTooling\Runtime;
use YiiTooling\SourceProtection;
use YiiTooling\WorktreeRemoval;

[, $mode, $root, $checkout, $saved, $evidence] = $argv;
spl_autoload_register(static function (string $name) use ($root): void {
    if (str_starts_with($name, 'YiiTooling\\')) {
        require $root.'/scripts/Tooling/'.substr($name, 11).'.php';
    }
});
$record = json_decode(Native::read($evidence), true, flags: JSON_THROW_ON_ERROR);
$proof = $record['retirement'];
$state = dirname(dirname($saved));
$project = basename($state);
$registered = in_array($checkout, array_column(Native::registrations($root), 'path'), true);
$source = str_ends_with($mode, 'source');
Native::require($registered === $source && $proof['root'] === $root && $proof['checkout'] === $checkout,
    'The fixture selects only the original checkout and phase');
Native::require($saved === Ingress::origin($root, $checkout, $project) && !is_link($saved)
    && Native::read($saved) === $record['origin'] && json_decode($record['origin'])->host === $proof['host'],
    'Saved origin changed');

if (str_starts_with($mode, 'baseline-')) {
    try {
        if ($source) {
            Ingress::requireRetired($root, $checkout, $project);
        } else {
            (new ReflectionMethod(WorktreeRemoval::class, 'requireStandaloneOrigin'))->invoke(null, $saved);
        }
    } catch (RuntimeException $error) {
        Native::require(str_contains($error->getMessage(), 'Cannot verify'), 'Unexpected baseline failure');
        echo "Original Yii guard holds enrolled cleanup\n";
        exit(0);
    }
    throw new RuntimeException('Original Yii guard unexpectedly accepted enrolled cleanup');
}

// Fixture-only adoption: the supplier keeps its writer lock around these consumer-owned checks and effects.
(new ReflectionMethod(WorktreeRemoval::class, 'requireProjectAbsent'))->invoke(null, $root, $project, 'Fixture');
if ($source) {
    Runtime::requireEmptyLocalRuntime($root, $checkout);
    $admin = Native::text(['git', 'rev-parse', '--absolute-git-dir'], $checkout);
    Native::require(trim(Native::read($admin.'/fight-local-checkout-id')) === $proof['checkout_id']
        && Native::text(['git', 'rev-parse', 'HEAD'], $checkout) === $record['head']
        && Native::text(['git', 'status', '--porcelain'], $checkout) === '', 'Fixture source changed');
    SourceProtection::check($checkout, $root);
    Native::text(['git', '-c', 'core.hooksPath=/dev/null', 'worktree', 'remove', '--', $checkout], $root);
} else {
    Native::require(!Native::exists($checkout), 'Fixture source still exists');
    SourceProtection::check($state, $root);
    Native::require(unlink($saved), 'Fixture origin retained');
}
''')
    try:
        app = json.loads(cli('plan', '--app-slug', 'yii', '--app-project-root', yii).stdout)
        cli('apply', app['plan'])
        selection = ('--project-root', yii, '--worktree', checkout)
        old = retire(cli, selection)
        current = retire(cli, selection)
        project = 'fight-wt-' + hashlib.sha256(f'{yii}\0{checkout}'.encode()).hexdigest()[:12]
        state = base / '.worktrees/yii/runtime' / project
        saved = state / 'app-runtime/enrolled-preview.json'
        saved.parent.mkdir(parents=True)
        origin = json.dumps({'host': current['host'], 'peer': '192.0.2.23', 'alias': 'aabbccddeeff'}) + '\n'
        saved.write_text(origin)
        evidence = state / 'qualification-evidence.json'
        evidence.write_text(json.dumps({'retirement': current, 'origin': origin, 'head': YII}))
        helper_args = (supplier / 'scripts/runtime-php', helper)
        fixture_args = (yii, checkout, saved, evidence)
        for phase, decision in (('registered', 'source'), ('removed', 'saved')):
            run('/bin/sh', *helper_args, f'baseline-{decision}', *fixture_args, cwd=supplier)
            command = ('--', '/bin/sh', *helper_args, f'qualified-{decision}', *fixture_args)
            for proof in (old, current | {'root': str(base / 'foreign')}):
                assert cli('with-retirement', json.dumps(proof), phase, *command, check=False).returncode != 0
            original = registry.with_suffix('.original')
            registry.rename(original)
            try:
                assert cli('with-retirement', json.dumps(current), phase, *command, check=False).returncode != 0
            finally:
                original.rename(registry)
            assert checkout.exists() == (phase == 'registered') and saved.read_text() == origin
            assert json.loads(cli('retirement', json.dumps(current)).stdout)['cleanup'] == phase
            cli('with-retirement', json.dumps(current), phase, *command)
            assert not checkout.exists() and saved.exists() == (phase == 'registered')
        print(f'Yii {YII}: original source and saved-origin guards hold; fixture qualifies both effects only with current proof')
    finally:
        if checkout.exists():
            git(yii, 'worktree', 'remove', str(checkout))


def retire(cli, selection):
    cli('ensure', *selection, '--task', 'TASK-00040')
    planned = json.loads(cli('plan', '--remove', *selection).stdout)
    cli('apply', planned['plan'])
    return planned['retirement']


if __name__ == '__main__':
    arguments = argparse.ArgumentParser()
    arguments.add_argument('--scratch', type=Path)
    arguments.add_argument('--yii-repo', type=Path)
    args = arguments.parse_args()
    with tempfile.TemporaryDirectory(prefix='local-domain-retirement-', dir=args.scratch) as temporary:
        base = Path(temporary).resolve()
        supplier = supplier_fixture(base)

        def cli(*args, **kwargs):
            return run(supplier / 'bin/local-domain', *args, cwd=supplier, **kwargs)

        registry = supplier / 'var/local-ingress/hosts.json'
        registry_cases(cli, registry)
        primary_assignment_case(cli, supplier, base)
        interrupted_cases(cli, registry, supplier, base)
        if args.yii_repo:
            yii_cases(cli, registry, supplier, base, args.yii_repo.resolve())
