"""Exercise the monitor against finite owned children, without provider or workflow authority."""
import json
import os
from pathlib import Path
import signal
import shutil
import socket
import stat
import subprocess
import sys
import tempfile
import time

package = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else Path(__file__).resolve().parents[2]
monitor = package / 'src/observation/run-stage.php'


def until(check, process, timeout=8):
    end = time.monotonic() + timeout
    while time.monotonic() < end:
        if check():
            return
        assert process.poll() is None, 'Monitor exited before fixture was ready'
        time.sleep(.02)
    raise AssertionError('Owned fixture did not become ready')


with tempfile.TemporaryDirectory(prefix='fph-stage-', dir='/tmp') as name:
    root = Path(name).resolve()
    child = root / 'pi'
    child.write_text('#!' + sys.executable + '\n' + '''import json, os, pathlib, signal, sys, time
mode = os.environ['FIXTURE']
attempt = pathlib.Path(sys.argv[sys.argv.index('--session-dir') + 1]).parent
with (attempt / 'binding').open('x') as f:
    json.dump([os.getpid(), os.getpgrp(), os.getsid(0), os.getcwd(), os.environ['FIGHT_WORKFLOW_PHASE'],
        os.environ['FIGHT_WORKFLOW_TASK'], os.environ['FIGHT_WORKFLOW_CHECKOUT'], sys.argv[1:]], f)
if mode == 'exit127':
    sys.exit(127)
if mode == 'malformed':
    print('PRIVATE_INVALID_EVENT', flush=True)
    sys.exit(0)
print('{"type":"agent_start"}', flush=True)
if mode == 'timeout':
    signal.signal(signal.SIGTERM, signal.SIG_IGN)
(attempt / 'ready').touch()
if mode == 'stalled-progress':
    signal.alarm(30)
    while not (attempt / 'continue').exists():
        time.sleep(.02)
    print('{"type":"tool_execution_start","toolName":"fixture-progress"}', flush=True)
    signal.pause()
if mode in ('cancel', 'timeout', 'socket'):
    end = time.monotonic() + 14
    while time.monotonic() < end and not (attempt / 'continue').exists():
        time.sleep(.02)
if mode in ('success', 'socket'):
    print(json.dumps({'type':'message_end','message':{'role':'assistant','stopReason':'stop',
        'content':[{'type':'text','text':'finished'},{'type':'thinking','thinking':'PRIVATE_THINKING'}]}}), flush=True)
    print('{"type":"agent_settled","aborted":false}', flush=True)
''')
    child.chmod(0o700)
    (root / 'var').mkdir(mode=0o700)
    endpoint = root / 'var/o.sock'
    env = dict(os.environ, PATH=str(root) + os.pathsep + os.environ['PATH'])
    php_cli = shutil.which('php')
    for mode, contents in [('missing', None), ('bad-interpreter', '#!/nonexistent/fight-fixture-interpreter\n')]:
        path = root / mode
        path.mkdir()
        if contents is not None:
            (path / 'pi').write_text(contents)
            (path / 'pi').chmod(0o700)
        attempt = path / 'attempt'
        attempt.mkdir()
        (attempt / 'request.md').write_text('Never launch.\n')
        result = subprocess.run([php_cli, str(monitor), '--attempt', str(attempt), '--task', 'TASK-00585',
            '--role', 'land', '--provider', 'fixture', '--model', 'controlled', '--thinking', 'off',
            '--timeout', '4', '--observe-socket', str(endpoint)], cwd=root, env=dict(env, PATH=str(path)),
            capture_output=True, timeout=12)
        assert result.returncode == 1, (mode, result.returncode, result.stdout, result.stderr)
        assert (attempt / 'exit-code').read_text() == '1\n'
        assert b'Cannot start Pi' in result.stdout + result.stderr
        assert b'Process-group shutdown unverified' not in result.stdout + result.stderr
        assert not (attempt / 'process.json').exists() and not (attempt / 'pi-exit-code').exists()
        assert not (attempt / 'dispatch.lock/exec').exists() and not endpoint.exists()
    for mode, expected in [('success', 0), ('unsettled', 1), ('malformed', 1), ('exit127', 127), ('cancel', 143), ('timeout', 124), ('socket', 0)]:
        attempt = root / f'{mode} attempt'
        attempt.mkdir()
        (attempt / 'request.md').write_text('Finite test only; no provider or actual assignment.\n')
        command = ['php', str(monitor), '--attempt', str(attempt), '--task', 'TASK-00585', '--role', 'Release Manager',
                   '--provider', 'fixture;literal', '--model', 'controlled', '--thinking', 'off', '--heartbeat', '1',
                   '--timeout', '2' if mode == 'timeout' else '12', '--harness-package', str(package)]
        if mode == 'socket':
            command += ['--observe-socket', str(endpoint)]
        with subprocess.Popen(command, cwd=root, env=dict(env, FIXTURE=mode), stdout=subprocess.PIPE, stderr=subprocess.PIPE) as process:
            try:
                if mode == 'cancel':
                    until((attempt / 'ready').exists, process)
                    process.terminate()
                if mode == 'socket':
                    until((attempt / 'ready').exists, process)
                    assert stat.S_IMODE(endpoint.stat().st_mode) == 0o600
                    # A second attempt must not replace the owned endpoint.
                    collision = root / 'collision'; collision.mkdir()
                    (collision / 'request.md').write_text('Never launch.\n')
                    other = list(command); other[3] = str(collision)
                    refused = subprocess.run(other, cwd=root, env=env, capture_output=True, timeout=5)
                    assert refused.returncode == 1 and not (collision / 'process.json').exists()
                    with socket.socket(socket.AF_UNIX) as peer:
                        peer.settimeout(6)
                        peer.connect(str(endpoint))
                        with peer.makefile('rb') as records:
                            initial = json.loads(records.readline())
                            assert initial['kind'] == 'snapshot' and initial['identity']['worktree'] == str(root)
                            (attempt / 'continue').touch()
                            progress = [json.loads(line) for line in records]
                            assert progress[-1]['lifecycle'] == 'completed' and progress[-1]['exitCode'] == 0
                out, err = process.communicate(timeout=16)
            finally:
                if process.poll() is None:
                    # The exact owned stage process handles its own Pi group shutdown.
                    process.terminate()
                    process.communicate(timeout=24)
        assert process.returncode == expected, (mode, process.returncode, out, err)
        assert (attempt / 'exit-code').read_text() == f'{expected}\n'
        assert (attempt / 'final.txt').read_text() == ('finished' if expected == 0 else '')
        assert b'PRIVATE_' not in out + err
        evidence = json.loads((attempt / 'process.json').read_text())
        pid, group, session, cwd, role, task, checkout, argv = json.loads((attempt / 'binding').read_text())
        assert evidence == {'monitor_pid': process.pid, 'pi_pid': pid}
        assert pid == group == session and role == 'land' and task == 'TASK-00585' and cwd == checkout == str(root)
        assert argv[0:2] == ['-e', str(package)] and 'fixture;literal' in argv and argv[-1] == '@' + str(attempt / 'request.md')
        assert not (attempt / 'dispatch.lock/exec').exists() and not endpoint.exists()
        pi_code = (attempt / 'pi-exit-code').read_text()
        if mode == 'success':
            assert b'] finished\n' in out and b'Process complete (exit 0)' in out
        if mode == 'exit127':
            assert pi_code == '127\n' and b'Cannot start Pi' not in out + err
        if mode in ('timeout', 'cancel'):
            assert pi_code == ('-9\n' if mode == 'timeout' else '-15\n'), (mode, pi_code, out)
            assert b'leader-exited' in out  # Do not signal a reaped leader/group again.
        try:
            os.kill(pid, 0)
        except ProcessLookupError:
            pass
        else:
            raise AssertionError('Owned Pi fixture did not exit')
        assert stat.S_IMODE((attempt / 'events.jsonl').stat().st_mode) == 0o600
    for blocking in (True, False):
        attempt = root / f'stdout socket blocking={blocking}'
        attempt.mkdir()
        (attempt / 'request.md').write_text('Finite test only; no provider or actual assignment.\n')
        command = ['php', str(monitor), '--attempt', str(attempt), '--task', 'TASK-00585', '--role', 'land',
                   '--provider', 'fixture', '--model', 'controlled', '--thinking', 'off',
                   '--timeout', '6', '--observe-socket', str(endpoint)]
        reader, writer = socket.socketpair()
        with reader, writer:
            writer.setblocking(blocking)
            result = subprocess.run(command, cwd=root, env=dict(env, FIXTURE='success'),
                                    stdout=writer, stderr=subprocess.PIPE, timeout=16)
            assert result.returncode == 0, result.stderr
            actual = os.get_blocking(writer.fileno())
            assert actual == blocking, f'Monitor changed caller stdout blocking mode from {blocking} to {actual}'
            writer.close()
            with reader.makefile('rb') as live:
                out = live.read()
            assert b'] finished\n' in out and b'Process complete (exit 0)' in out, out
            assert (attempt / 'exit-code').read_text() == '0\n' and not endpoint.exists()
    stalled = []
    for stop, expected, reason in [('timeout', 124, 'Stage timed out'), ('cancel', 143, 'Cancellation requested')]:
        attempt = root / f'undrained {stop}'
        attempt.mkdir()
        (attempt / 'request.md').write_text('Finite test only; no provider or actual assignment.\n')
        command = ['php', str(monitor), '--attempt', str(attempt), '--task', 'TASK-00585', '--role', 'land',
                   '--provider', 'fixture', '--model', 'controlled', '--thinking', 'off',
                   '--timeout', '6' if stop == 'timeout' else '30', '--heartbeat', '60',
                   '--observe-socket', str(endpoint)]
        progress = attempt / 'progress.log'
        reader, writer = socket.socketpair()
        with reader, writer, subprocess.Popen(command, cwd=root, env=dict(env, FIXTURE='stalled-progress'),
                                               stdout=writer, stderr=subprocess.DEVNULL) as process:
            try:
                until((attempt / 'ready').exists, process)
                # While the fixture is parked, fill stdout and restore the monitor's chosen mode.
                fd = writer.fileno()
                blocking = os.get_blocking(fd)
                os.set_blocking(fd, False)
                try:
                    for chunk in (b'x' * 4096, b'x'):
                        try:
                            while True:
                                os.write(fd, chunk)
                        except BlockingIOError:
                            pass
                finally:
                    os.set_blocking(fd, blocking)
                (attempt / 'continue').touch()
                until(lambda: 'Started fixture-progress' in progress.read_text(), process)
                if stop == 'cancel':
                    process.terminate()
                process.wait(timeout=13)  # The connected reader has not consumed a byte.
            except subprocess.TimeoutExpired:
                stalled.append(stop)
                continue
            finally:
                if process.poll() is None:
                    reader.close()  # Unblock a broken monitor so it can reap its own fixture.
                    process.terminate()
                    process.wait(timeout=16)
        assert process.returncode == expected and (attempt / 'exit-code').read_text() == f'{expected}\n'
        assert (attempt / 'pi-exit-code').read_text() == f'{-signal.SIGTERM}\n'
        logged = progress.read_text()
        assert reason in logged and f'Process complete (exit {expected})' in logged
        # The leader exit was observed, but group shutdown is not inferred from that exit.
        assert 'Process-group shutdown unverified (leader-exited)' in logged
        assert '"reason":"leader-exited"' in (attempt / 'stderr.log').read_text()
        assert not endpoint.exists()
    assert not stalled, f'Monitor did not exit with undrained progress on: {", ".join(stalled)}'
    # Instrument a scratch copy, not the package: hold the PHP bootstrap before setsid
    # and release it only after the monitor has handled cancellation in its main loop.
    instrumented = root / 'instrumented'
    observation = instrumented / 'src/observation'
    observation.mkdir(parents=True)
    for path in ('src/stage-roles.json', 'src/observation/stage-observation.php', 'src/observation/stage-discovery.php'):
        shutil.copyfile(package / path, instrumented / path)
    php = monitor.read_text()
    before_setsid = 'if (posix_setsid() < 0'
    after_cancel = '            if ($terminationAt !== null && $now - $terminationAt >= 5) {'
    assert php.count(before_setsid) == php.count(after_cancel) == 1
    php = php.replace(before_setsid,
        'file_put_contents("bootstrap-held", getmypid() . "\\n"); $end = hrtime(true) + 10_000_000_000; '
        'while (!file_exists("bootstrap-release")) { if (hrtime(true) >= $end) { exit(98); } usleep(20_000); } '
        + before_setsid)
    php = php.replace(after_cancel,
        '            if ($forced && !file_exists("cancel-handled")) { touch("cancel-handled"); }\n' + after_cancel)
    controlled = observation / monitor.name
    controlled.write_text(php)
    attempt = root / 'startup cancellation'
    attempt.mkdir()
    (attempt / 'request.md').write_text('Finite test only; no provider or actual assignment.\n')
    command = ['php', str(controlled), '--attempt', str(attempt), '--task', 'TASK-00585', '--role', 'land',
               '--provider', 'fixture', '--model', 'controlled', '--thinking', 'off', '--timeout', '20',
               '--harness-package', str(instrumented), '--observe-socket', str(endpoint)]
    # Isolate even the inherited group to this fixture; do not put the test runner in it.
    with subprocess.Popen(command, cwd=root, env=dict(env, FIXTURE='success'), start_new_session=True,
                          stdout=subprocess.PIPE, stderr=subprocess.PIPE) as process:
        try:
            held = root / 'bootstrap-held'
            until(lambda: held.exists() and held.read_text().endswith('\n'), process)
            pid = int(held.read_text())
            assert os.getpgid(pid) == process.pid != pid
            process.send_signal(signal.SIGTERM)
            until((root / 'cancel-handled').exists, process)
        finally:
            (root / 'bootstrap-release').touch()
            if not (root / 'cancel-handled').exists() and process.poll() is None:
                process.terminate()
            out, err = process.communicate(timeout=24)
    assert process.returncode == 143 and (attempt / 'exit-code').read_text() == '143\n', (out, err)
    assert not (attempt / 'binding').exists(), 'Pi executed after cancellation before setsid'
    assert not (attempt / 'process.json').exists() and not (attempt / 'pi-exit-code').exists()
    assert not endpoint.exists()

print('Monitor: fourteen owned process cases passed (plus socket collision refusal); no provider or stage authority.')
