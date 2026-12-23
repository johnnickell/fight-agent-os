#!/usr/bin/env python3
"""Exercise allocation and task down with native Git and Worktrunk and controlled Docker and PR inputs."""

import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import sys
import tempfile

SOURCE = Path(__file__).resolve().parents[1]
TASK = 'TASK-99991'
INITIAL_BRANCH = 'feature/task-99991'
BRANCH = f'{INITIAL_BRANCH}-reviewed'
PR = 'https://github.com/fight-fixtures/retirement/pull/1'


def native_fixture(tool, args):
    base = Path(os.environ['RETIREMENT_FIXTURE'])
    if tool == 'git':
        if args[:1] == ['ls-remote']:
            assert args == ['ls-remote', '--exit-code', 'origin', f'refs/heads/{BRANCH}'], args
            print(f"{os.environ['FIGHT_PROJECT_RETIRE_OID']}\trefs/heads/{BRANCH}")
        else:
            os.execv(os.environ['FIXTURE_GIT'], ['git', *args])
    elif tool == 'gh':
        assert args[:3] == ['pr', 'view', PR], args
        print(json.dumps(dict(url=PR, state='OPEN', isDraft=True, isCrossRepository=False,
                              headRefName=BRANCH, headRefOid=os.environ['FIGHT_PROJECT_RETIRE_OID'],
                              baseRefName='develop')))
    elif tool == 'wt':
        actual = os.environ['FIXTURE_WT']
        if args[:1] == ['remove'] and os.environ.get('FIXTURE_INTERRUPT'):
            ref = f'refs/heads/{BRANCH}'
            oid = os.environ['FIGHT_PROJECT_RETIRE_OID']
            # Lock the real ref without changing it, so only branch deletion fails.
            with subprocess.Popen([os.environ['FIXTURE_GIT'], 'update-ref', '--stdin'],
                                  stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as lock:
                lock.stdin.write(f'start\nverify {ref} {oid}\nprepare\n')
                lock.stdin.flush()
                assert lock.stdout.readline().strip() == 'start: ok'
                assert lock.stdout.readline().strip() == 'prepare: ok'
                result = subprocess.run([actual, *args], check=False)
                lock.stdin.write('abort\n')
                lock.stdin.flush()
                assert lock.stdout.readline().strip() == 'abort: ok'
            return result.returncode
        os.execv(actual, ['wt', *args])
    else:
        return docker_fixture(base, args)
    return 0


def docker_fixture(base, args):
    active = base / 'running'
    attempts = base / 'compose-down'
    peer = base / 'peer-data'
    if args[:1] == ['context']:
        print(json.dumps([{'Endpoints': {'docker': {'Host': f'unix://{base}/s'}}}]))
    elif args[:1] == ['info']:
        print('fixture-daemon')
    elif args == ['ps', '-aq', '--no-trunc']:
        # Starting a disjoint peer between unscoped reads used to block removal.
        counter = base / 'inventory-reads'
        count = int(counter.read_text()) if counter.exists() else 0
        counter.write_text(str(count + 1))
        print('a' * 64)
        if count % 2:
            print('b' * 64)
    elif args[:1] == ['inspect']:
        print(json.dumps([dict(Id=id_, State=dict(Running=False, Restarting=False, Pid=0,
                                                  StartedAt='2026-01-01T00:00:00Z'),
                               Mounts=[dict(Type='bind', Source=str(peer), Destination='/peer')]) for id_ in args[3:]]))
    elif args[:1] == ['compose']:
        name = args[args.index('--project-name') + 1]
        assert args[args.index('--project-directory') + 1] == str(base / 'task-99991'), args
        if 'config' in args:
            print(json.dumps(dict(services={'app': {}})))
        elif 'up' in args:
            active.write_text(name)
        else:
            assert 'down' in args and '--volumes' in args and active.read_text() == name, args
            with attempts.open('a') as log:
                print(name, file=log)
            if os.environ.get('FIXTURE_COMPOSE_FAILURE'):
                print('fixture: selected compose down failed', file=sys.stderr)
                return 18
            active.unlink()
    elif args[:1] == ['ps']:
        container = base / 'allocation-container'
        if container.exists():
            name, checkout = json.loads(container.read_text())
        elif active.exists():
            name, checkout = active.read_text(), str(base / 'task-99991')
        else:
            return 0
        label = 'com.docker.compose.project'
        if any(f'label={value}' in args for value in (label, f'{label}={name}', f'{label}.working_dir={checkout}')):
            print(f'owned\t{name}\t{checkout}' if '--format' in args else 'owned')
    elif args[:2] not in (['image', 'ls'], ['volume', 'ls'], ['network', 'ls'], ['buildx', 'ls']):
        raise AssertionError(args)
    return 0


def qualify(base, bound):
    root, checkout, tools = (base / part for part in ('project', 'task-99991', 'tools'))
    for path in [root / 'planning/tasks', root / 'var/local-ingress', root / '.config', root / 'bin', tools]:
        path.mkdir(parents=True)
    (root / 'planning/tasks/99991-TASK.md').write_text(f'id: {TASK}\n')
    (root / '.gitignore').write_text('/var/\n/vendor/\n')
    (root / 'compose.yaml').write_text('services:\n  app:\n    image: nginx\n')
    shutil.copyfile(SOURCE / '.config/wt.toml', root / '.config/wt.toml')
    hook = root / 'bin/down'
    hook.write_text('#!/bin/sh\nexit 19 # Managed down already finished; do not rerun this hook.\n')
    hook.chmod(0o700)
    registry = root / 'var/local-ingress/hosts.json'
    (root / 'var/projects.json').write_text(json.dumps({'fixture': str(root)}))
    (base / 'outcome.md').write_text('Synthetic publication, outside disposable source.\n')
    peer = base / 'peer-data'
    peer.write_text('unrelated peer data')

    env = {**os.environ, 'HOME': str(base), 'GIT_CONFIG_NOSYSTEM': '1', 'FIGHT_RUNTIME_PHP_PREPARED_ONLY': '1',
           'XDG_CONFIG_HOME': str(base), 'PATH': f'{tools}:{os.environ["PATH"]}',
           'FIXTURE_GIT': shutil.which('git'), 'FIXTURE_WT': shutil.which('wt'),
           'RETIREMENT_FIXTURE': str(base), 'FIGHT_PROJECT_INSTALLATION': str(root),
           'FIGHT_PROJECT_CHECKOUT': str(checkout), 'FIGHT_PROJECT_BRANCH': INITIAL_BRANCH}
    for key in ('DOCKER_HOST', 'GIT_CONFIG_GLOBAL', 'FIGHT_INGRESS_SUPPLIER', 'FIGHT_PROJECT_ROOT',
                'FIGHT_PROJECT_RETIRE_OID', 'FIGHT_PROJECT_RETIRE_PR', 'FIGHT_PROJECT_RETIRE_OUTCOME'):
        env.pop(key, None)
    for tool in ('git', 'gh', 'docker', 'wt'):
        shim = tools / tool
        fallback = f'[ -n "${{RETIREMENT_FIXTURE:-}}" ] || exec "{env["FIXTURE_GIT"]}" "$@"\n' if tool == 'git' else ''
        shim.write_text(f'#!/bin/sh\n{fallback}exec "{sys.executable}" "{__file__}" {tool} "$@"\n')
        shim.chmod(0o700)

    def run(*args, expected=0, **overrides):
        result = subprocess.run(args, cwd=root, env=env | overrides, capture_output=True, text=True)
        assert (result.returncode == 0) == (expected == 0), (args, result.stdout, result.stderr)
        return result

    run('git', 'init', '-q', '--initial-branch=develop')
    run('git', 'remote', 'add', 'origin', 'git@github.com:fight-fixtures/retirement.git')
    run('git', 'add', '.')
    run('git', '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-qm', 'Fixture')
    oid = run('git', 'rev-parse', 'HEAD').stdout.strip()
    run('git', 'worktree', 'add', '-q', '-b', INITIAL_BRANCH, checkout)
    (checkout / 'vendor').mkdir()
    (checkout / 'vendor/autoload.php').write_text('<?php\n')
    (checkout / 'var').mkdir()
    (checkout / 'var/generated').write_text('disposable\n')
    launcher = (str(SOURCE / 'bin/project'), 'fixture')
    if bound:
        def allocation(expected=0):
            result = run(*launcher, 'allocation', TASK, expected=expected, FIGHT_PROJECT_ROOT=str(root))
            return json.loads(result.stdout.splitlines()[-1]), result.stderr

        absent, _ = allocation()
        assert absent['completed'] == ['unallocated'], absent
        name = absent['compose_project']
        container = base / 'allocation-container'
        # All rows represent stopped containers: an idle service is still evidence of allocation.
        for project_label, working_dir, expected in (
            ('different-project', checkout, 'conflict'),
            (name, base / 'other-checkout', 'conflict'),
            (name, checkout, 'allocated'),
            ('different-project', base / 'other-checkout', 'unallocated'),
        ):
            container.write_text(json.dumps([project_label, str(working_dir)]))
            result, error = allocation(expected=1 if expected == 'conflict' else 0)
            if expected == 'conflict':
                assert result['completed'] == [] and 'Container conflicts with selected checkout' in error, (result, error)
            else:
                assert result['completed'] == [expected], result
        container.unlink()
        print('PASS: allocation rejects either label mismatch, retains matching allocation and ignores a peer')
    project = json.loads(run(*launcher, 'up', TASK).stdout.splitlines()[-1])['compose_project']
    run('git', '-C', checkout, 'branch', '-m', BRANCH)
    if bound:
        env['FIGHT_PROJECT_BRANCH'] = BRANCH
    else:
        del env['FIGHT_PROJECT_BRANCH'], env['FIGHT_PROJECT_CHECKOUT']
    command = (*launcher, 'down', TASK)
    registry.write_text(json.dumps(dict(version=1, projects={str(root): dict(namespace='local.fixture.example', bindings={})})))
    original = registry.read_bytes()

    failed = run(*command, expected=1, FIXTURE_COMPOSE_FAILURE='1')
    assert 'selected compose down failed' in failed.stderr and 'down' in failed.stderr, failed.stderr
    assert (base / 'running').read_text() == project
    no_publication = run(*command, expected=1)
    assert 'supply the exact retirement OID' in no_publication.stderr, no_publication.stderr
    assert not (base / 'running').exists() and (checkout / 'vendor/autoload.php').is_file()
    env.update(FIGHT_PROJECT_RETIRE_OID=oid, FIGHT_PROJECT_RETIRE_PR=PR,
               FIGHT_PROJECT_RETIRE_OUTCOME=str(base / 'outcome.md'))
    (checkout / 'unpublished.txt').write_text('retain\n')
    denied = run(*command, expected=1)
    assert 'Dirty/unique source retained' in denied.stderr and (checkout / 'unpublished.txt').is_file(), denied.stderr
    (checkout / 'unpublished.txt').unlink()
    interrupted = run(*command, expected=1, FIXTURE_INTERRUPT='1')
    assert 'Worktrunk removal failed' in interrupted.stderr and '.lock' in interrupted.stderr, interrupted.stderr
    assert not checkout.exists()
    ref = f'refs/heads/{BRANCH}'
    assert run('git', 'rev-parse', '--verify', ref).stdout.strip() == oid
    remaining = list(base.rglob('locator.json'))
    assert len(remaining) == 1 and not (remaining[0].parent / 'domain-retirement.json').exists(), remaining
    for completion in ('source_retired', 'already_absent'):
        result = run(*command)
        assert completion in json.loads(result.stdout.splitlines()[-1])['completed'], result.stdout
        assert run('git', 'for-each-ref', '--format=%(refname)', ref).stdout == '', result.stdout
        assert not remaining[0].parent.exists()
    assert (base / 'compose-down').read_text().splitlines() == [project, project]
    assert not (base / 'inventory-reads').exists(), 'Unrelated Docker inventory was read'
    assert registry.read_bytes() == original and peer.read_text() == 'unrelated peer data' and root.is_dir()
    print('PASS: selected Compose failure and retry, unpublished and dirty source holds, explicit draft cleanup,')
    print(f'      {"bound" if bound else "standalone"} retry after native partial removal of renamed branch,')
    print('      unbound settings cleanup, harmless repeat and no unscoped inventory')


if __name__ == '__main__':
    if len(sys.argv) > 1:
        sys.exit(native_fixture(sys.argv[1], sys.argv[2:]))
    # Satisfy the old mount guard without ever connecting to a real Docker engine.
    for bound in (True, False):
        with tempfile.TemporaryDirectory(prefix='fight-retire-', dir='/tmp') as directory, socket.socket(socket.AF_UNIX) as sock:
            path = Path(directory).resolve()
            sock.bind(str(path / 's'))
            qualify(path, bound)
