#!/usr/bin/env python3
"""Probe an installed fight-run-cleanup beside disposable binds on local OrbStack.

Usage: python3 scripts/qualify-run-cleanup-bind-alias.py COMMAND SCRATCH LOCAL_IMAGE
LOCAL_IMAGE must already be installed and provide /bin/sh. Use a private SCRATCH.
"""

import hashlib
import json
import os
from pathlib import Path
import stat
import subprocess
import sys
from tempfile import TemporaryDirectory
import time


def run(*args, status=0, env=None):
    result = subprocess.run(args, capture_output=True, text=True, env=env, timeout=90)
    if result.returncode != status:
        raise RuntimeError(f'{Path(args[0]).name} {args[1]}: expected exit {status}, got '
                           f'{result.returncode}\n{result.stdout}{result.stderr}')
    return result.stdout


def peer_state(container):
    return json.loads(run('docker', 'inspect', '--format', '{{json .State}}', container))


def healthy(container, since=''):
    deadline = time.monotonic() + 60
    while time.monotonic() < deadline:
        state = peer_state(container)
        if not state['Running']:
            raise RuntimeError('Owned fixture peer stopped')
        health = state['Health']
        if health['Status'] == 'healthy' and health['Log'][-1]['End'] > since:
            return state['StartedAt'], health['Log'][-1]['End']
        time.sleep(0.25)
    raise RuntimeError('No fresh successful data probe from the owned peer')


def exercise(command, root, image):
    repo = root / 'repo'
    repo.mkdir()
    run('git', 'init', '-q', repo)
    (repo / '.gitignore').write_text('/.runs/\n')
    (repo / '.config').mkdir()
    (repo / '.config/fight-run-cleanup.json').write_text(json.dumps({'old-demo': {
        'owner': 'Fixture maintainer', 'reason': 'Synthetic evidence only', 'action': 'relocate',
        'locks': [], 'references': ['notes.txt'],
    }}))
    run('git', '-C', repo, 'add', '.')
    run('git', '-C', repo, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
        '-c', 'commit.gpgsign=false', '-c', 'core.hooksPath=/dev/null', 'commit', '-qm', 'Fixture rules')
    runs = repo / '.runs'
    runs.mkdir(mode=0o700)
    source = runs / 'old-demo'
    source.mkdir()
    source.chmod(0o750)
    notes = source / 'notes.txt'
    notes.write_bytes(b'synthetic\n')
    notes.chmod(0o640)
    (source / 'empty').mkdir()
    (source / 'empty').chmod(0o710)
    (runs / 'handoffs').mkdir(mode=0o700)
    batch = runs / 'handoffs/probe'
    batch.mkdir(mode=0o700)
    dest = batch / 'parked-old-demo'
    data = root / 'peer-data'
    data.mkdir()
    (data / 'notes.txt').write_bytes(b'synthetic\n')
    alias = root / 'peer-alias'
    alias.symlink_to(data)

    def cleanup(verb, *args, status=0, env=None):
        return run(command, '-C', repo, verb, 'probe', *args, status=status, env=env)

    def start(path):
        container = run('docker', 'run', '-d', '--pull=never', '--network=none', '--mount',
                        f'type=bind,src={path},dst=/fixture,readonly', '--entrypoint', '/bin/sh',
                        '--health-cmd', 'test "$(cat /fixture/notes.txt 2>/dev/null)" = synthetic',
                        '--health-interval', '1s', image, '-c', 'while :; do sleep 60; done').strip()
        containers.add(container)
        reported = run('docker', 'inspect', '--format', '{{(index .Mounts 0).Source}}', container).strip()
        assert reported == str(path), 'Docker normalized the configured bind; alias case not exercised'
        print(f'Docker reported configured source {Path(reported).relative_to(root)}', flush=True)
        return container

    def remove(container):
        run('docker', 'rm', '-f', container)
        containers.remove(container)
        assert not run('docker', 'ps', '-aq', '--no-trunc', '--filter', f'id={container}').strip()

    def location(verb, sha, expected, env=None):
        [item] = json.loads(cleanup(verb, sha, env=env))['items']
        assert item['state'] == ('pending' if expected == source else 'parked')
        assert not (dest if expected == source else source).exists()
        assert json.loads(cleanup('resolve', sha, notes))['verified'] == str(expected / notes.name)
        assert (expected / notes.name).read_bytes() == b'synthetic\n'
        for path, mode in [(expected, 0o750), (expected / notes.name, 0o640), (expected / 'empty', 0o710)]:
            assert stat.S_IMODE(path.stat().st_mode) == mode
        assert not list((expected / 'empty').iterdir())
        return expected.stat().st_ino

    def held(verb, sha, reason, expected, env=None):
        [item] = json.loads(cleanup(verb, sha, status=1, env=env))['items']
        assert item['state'] == 'held' and reason in item['reason'], item
        location('inspect', sha, expected)
        assert (batch / 'manifest.json').read_text() == plan

    containers = set()
    try:
        peer = start(alias)
        started, stamp = healthy(peer)
        plan = cleanup('plan', 'relocate', 'old-demo')
        plan_file = batch / 'plan.json'
        plan_file.touch(mode=0o600)
        plan_file.write_text(plan)
        sha = hashlib.sha256(plan.encode()).hexdigest()
        original = source.stat().st_ino
        assert location('apply', sha, dest) == location('inspect', sha, dest) == original
        assert location('apply', sha, dest) == original
        assert location('undo', sha, source) == location('undo', sha, source) == original
        print('Live disjoint alias: apply, inspect, resolve, undo and repeats preserve inode, bytes and modes')

        covering = root / 'parent-alias'
        covering.symlink_to(runs)
        guard = start(covering)
        held('apply', sha, 'overlaps', source)
        remove(guard)
        into_source = root / 'source-alias'
        into_source.symlink_to(source / 'notes.txt')
        guard = start(into_source)
        held('apply', sha, 'overlaps', source)
        remove(guard)
        assert location('apply', sha, dest) == original
        into_dest = root / 'destination-alias'
        into_dest.symlink_to(dest / 'empty')
        guard = start(into_dest)
        held('undo', sha, 'overlaps', dest)
        remove(guard)
        assert location('undo', sha, source) == original
        print('Live aliases into source, into destination at undo and to covering parent held; same batch resumed')
        final_start, _ = healthy(peer, stamp)
        assert final_start == started
        print('Owned peer kept its identity and start time and passed another synthetic data probe')
    finally:
        for container in sorted(containers):
            remove(container)

    # Controlled inventory for missing binds without moving a live container's backing path.
    shim = root / 'docker'
    real_docker = run('/usr/bin/which', 'docker').strip()
    shim.write_text(f'''#!{sys.executable}
import json, os, sys
args = sys.argv[1:]
if args[0] == 'context':
    os.execv({real_docker!r}, [{real_docker!r}, *args])
container = 'a' * 64
if args[2] == 'ps':
    print(container)
elif args[2] == 'inspect':
    print(container, os.environ['PROBE_STATE'], json.dumps([
        {{'Type': 'bind', 'Source': os.environ['PROBE_SOURCE']}}]))
else:
    sys.exit(2)
''')
    shim.chmod(0o700)
    simulated = dict(os.environ, PATH=f'{root}:{os.environ["PATH"]}',
                     PROBE_STATE='running', PROBE_SOURCE=str(data / 'missing'))
    held('apply', sha, 'Unresolved Docker bind source', source, env=simulated)
    loop = root / 'loop'
    loop.symlink_to(loop)
    simulated.update(PROBE_SOURCE=str(loop))
    held('apply', sha, 'Unresolved Docker bind source', source, env=simulated)
    data.chmod(0)
    try:
        simulated.update(PROBE_SOURCE=str(data))
        held('apply', sha, 'Unobservable Docker bind source', source, env=simulated)
    finally:
        data.chmod(0o700)
    simulated.update(PROBE_STATE='exited', PROBE_SOURCE=str(dest / 'missing'))
    held('apply', sha, 'overlaps', source, env=simulated)
    simulated.update(PROBE_SOURCE=str(alias / 'missing'))
    held('apply', sha, 'Unresolved Docker bind source', source, env=simulated)
    simulated.update(PROBE_SOURCE=str(data / 'missing'))
    assert location('apply', sha, dest, env=simulated) == original
    assert location('undo', sha, source, env=simulated) == original
    print('Controlled inventory: missing, looping and unreadable running binds held; stopped overlap '
          'and missing alias held; unaliased disjoint stopped bind allowed recovery')


if __name__ == '__main__':
    command, scratch, image = sys.argv[1:]
    assert run('docker', 'context', 'show').strip() == 'orbstack'
    image = run('docker', 'image', 'inspect', '--format', '{{.Id}}', image).strip()
    os.umask(0o077)
    with TemporaryDirectory(prefix='run-cleanup-bind-', dir=Path(scratch).resolve(strict=True)) as folder:
        exercise(Path(command).absolute(), Path(folder), image)
