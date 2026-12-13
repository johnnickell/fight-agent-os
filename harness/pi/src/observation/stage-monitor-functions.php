<?php

declare(strict_types=1);

namespace Fight\Harness\Observation;

use InvalidArgumentException;
use RuntimeException;
use stdClass;
use Throwable;

const EVENT_LIMIT = 16 * 1024 * 1024;
const ROLE_ERROR = 'unknown stage role; use engineer, reviewer, qa or land';

/**
 * Reads the monotonic clock in seconds
 */
function monotonic(): float
{
    return hrtime(true) / 1_000_000_000;
}

/**
 * Serializes a single observation or evidence record as JSON Lines
 */
function stageRecord(array $record): string
{
    return json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
}

/**
 * Strips control characters and bounds text shown in live progress
 */
function display(mixed $value, int $limit = 320): string
{
    $text = is_scalar($value) ? (string) $value : '';
    $text = preg_replace('/\x1b\[[0-?]*[ -\/]*[@-~]/', '', $text);
    $text = trim(preg_replace('/[\p{C}\s]+/u', ' ', $text) ?? '');

    return preg_match('/\A.{0,'.$limit.'}/us', $text, $match) && $match[0] !== $text ? $match[0].'…' : $text;
}

/**
 * Parses the stage command line and normalizes the role
 */
function stageArguments(array $argv): array
{
    $required = ['attempt', 'task', 'role', 'provider', 'model', 'thinking'];
    $options = array_fill_keys($required, null) + [
        'timeout'         => 1800,
        'heartbeat'       => 30,
        'harness-package' => null,
        'observe-socket'  => null
    ];
    for ($index = 1; $index < count($argv); $index++) {
        $argument = $argv[$index];
        if (in_array($argument, ['--help', '-h'], true)) {
            echo "Run one Pi role with visible progress and private evidence.\n",
                "Usage: php run-stage.php --attempt DIR --task TASK-NNNNN --role ROLE ",
                "--provider PROVIDER --model MODEL --thinking LEVEL\n",
                "  [--timeout SECONDS] [--heartbeat SECONDS] [--harness-package DIR] [--observe-socket PATH]\n";
            exit(0);
        }
        if ($argument === '--' && $index === count($argv) - 1) {
            break;
        }
        [$key, $value] = array_pad(explode('=', $argument, 2), 2, null);
        if (!str_starts_with($key, '--') || !array_key_exists($name = substr($key, 2), $options)) {
            throw new InvalidArgumentException('unknown stage option');
        }
        if ($value === null) {
            $value = $argv[++$index] ?? null;
            if ($value === null || str_starts_with($value, '--')) {
                throw new InvalidArgumentException("missing value for --$name");
            }
        }
        $options[$name] = $value;
    }
    foreach ($required as $name) {
        if (trim($options[$name] ?? '') === '') {
            throw new InvalidArgumentException("--$name is required and must not be empty");
        }
    }
    foreach (['timeout', 'heartbeat'] as $name) {
        $value = $options[$name];
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value <= 0) {
            throw new InvalidArgumentException("--$name must be a finite positive number");
        }
        $options[$name] = (float) $value;
    }
    $roles = json_decode(file_get_contents(__DIR__.'/../stage-roles.json'), true, 512, JSON_THROW_ON_ERROR);
    $key = preg_replace('/\s+/u', '-', strtolower(trim($options['role'])));
    foreach ($roles as $canonical => $aliases) {
        if (in_array($key, $aliases, true)) {
            $options['role'] = $canonical;

            return $options;
        }
    }
    throw new InvalidArgumentException(ROLE_ERROR);
}

/**
 * Creates a private evidence file without replacing an existing path
 */
function createEvidence(string $path): mixed
{
    return @fopen($path, 'xb') ?: throw new RuntimeException('Cannot create private evidence');
}

/**
 * Checks the unlocked startup receipt for a completed exec
 */
function confirmedExec(mixed $receipt): bool
{
    if (!flock($receipt, LOCK_SH | LOCK_NB)) {
        return false;
    }
    try {
        rewind($receipt);

        return fread($receipt, 4) === 'exec';
    } finally {
        flock($receipt, LOCK_UN);
    }
}

/**
 * Writes an entire private evidence file or reports a failed write
 */
function writeEvidence(string $path, string $contents): void
{
    $file = createEvidence($path);
    try {
        if (fwrite($file, $contents) !== strlen($contents)) {
            throw new RuntimeException('Cannot write private evidence');
        }
    } finally {
        fclose($file);
    }
}

/**
 * Parses complete Pi events and retains any bounded partial frame
 */
function consumeEvents(string &$buffer, string $chunk, StageProgress $progress): void
{
    $buffer .= $chunk;
    $offset = 0;
    while (($end = strpos($buffer, "\n", $offset)) !== false) {
        if ($end - $offset > EVENT_LIMIT) {
            throw new RuntimeException('oversized Pi event');
        }
        $event = json_decode(substr($buffer, $offset, $end - $offset), false, 512, JSON_THROW_ON_ERROR);
        if (!$event instanceof stdClass) {
            throw new RuntimeException('Pi event is not an object');
        }
        $progress->event($event);
        $offset = $end + 1;
    }
    $buffer = substr($buffer, $offset);
    if (strlen($buffer) > EVENT_LIMIT) {
        throw new RuntimeException('oversized partial Pi event');
    }
}

/**
 * Monitors the admitted stage and records its distinct process and monitor outcomes
 */
function runStage(array $stageOptions, int $observationStarted): int
{
    umask(0077);
    if (!preg_match('/\ATASK-[0-9]{5}\z/', $stageOptions['task'])) {
        throw new RuntimeException('invalid TASK identity');
    }
    $attempt = realpath($stageOptions['attempt']);
    if ($attempt === false || !is_file($attempt.'/request.md') || !@mkdir($attempt.'/dispatch.lock', 0700)) {
        throw new RuntimeException('attempt must be fresh and contain request.md');
    }
    $evidenceNames = [
        'events.jsonl', 'progress.log', 'stderr.log', 'final.txt',
        'exit-code', 'pi-exit-code', 'process.json', 'sessions'
    ];
    foreach ($evidenceNames as $name) {
        if (file_exists($attempt.'/'.$name) || is_link($attempt.'/'.$name)) {
            throw new RuntimeException('attempt already contains execution evidence');
        }
    }
    $package = dirname(__DIR__, 2);
    if ($stageOptions['harness-package'] !== null && realpath($stageOptions['harness-package']) !== $package) {
        throw new RuntimeException('selected package must own this monitor');
    }
    $checkout = realpath(getcwd());
    $identity = [];
    $identityLimits = [
        'task'     => 80,
        'role'     => 60,
        'provider' => 120,
        'model'    => 120,
        'thinking' => 40,
        'worktree' => 1024,
        'attempt'  => 1024
    ];
    foreach ($identityLimits as $name => $limit) {
        $identity[$name] = display($stageOptions[$name] ?? $checkout, $limit);
    }
    $identity['attempt'] = display($attempt, 1024);
    [
        'task'      => $task,
        'role'      => $role,
        'provider'  => $provider,
        'model'     => $model,
        'thinking'  => $thinking,
        'timeout'   => $timeout,
        'heartbeat' => $heartbeat
    ] = $stageOptions;
    $command = [
        'pi', '-e', $package, '--mode', 'json', '--session-dir', $attempt.'/sessions',
        '--name', "$task $role", '--provider', $provider, '--model', $model, '--thinking', $thinking,
        '--', '@'.$attempt.'/request.md'
    ];
    $environment = array_replace(getenv(), [
        'PI_PROVIDER'             => $provider,
        'PI_MODEL'                => $model,
        'PI_REASONING_LEVEL'      => $thinking,
        'FIGHT_WORKFLOW_PHASE'    => $role,
        'FIGHT_WORKFLOW_TASK'     => $task,
        'FIGHT_WORKFLOW_CHECKOUT' => $checkout
    ]);
    $cancelled = 0;
    pcntl_async_signals(true);
    pcntl_signal(SIGPIPE, SIG_IGN);
    $cancel = static function (int $signal) use (&$cancelled): void {
        $cancelled = 128 + $signal;
    };
    pcntl_signal(SIGINT, $cancel);
    pcntl_signal(SIGTERM, $cancel);

    $raw = createEvidence($attempt.'/events.jsonl');
    $errors = createEvidence($attempt.'/stderr.log');
    $log = createEvidence($attempt.'/progress.log');
    $progress = new StageProgress($role, $log);
    if ($stageOptions['observe-socket'] !== null) {
        $progress->observeThrough(new SocketStageObservation($stageOptions['observe-socket'], $identity, $heartbeat));
    }
    $progress->emit("Starting $task — $provider/$model, thinking=$thinking");
    $child = $receipt = null;
    $receiptPath = $attempt.'/dispatch.lock/exec';
    $executed = false;
    $forced = 0;
    $code = 1;
    $recordExec = static function () use (&$executed, &$receipt, &$child, $attempt): void {
        if (!$executed && confirmedExec($receipt)) {
            $executed = true;
            $process = stageRecord(['monitor_pid' => getmypid(), 'pi_pid' => $child->pid()]);
            writeEvidence($attempt.'/process.json', $process);
        }
    };
    try {
        $receipt = @fopen($receiptPath, 'x+be') ?: throw new RuntimeException('Cannot create Pi startup receipt');
        $child = new StageChild($command, $environment, $receiptPath);
        if ($stageOptions['observe-socket'] === null) {
            try {
                $progress->observeThrough(new PassiveStageObservation($identity, $heartbeat, $observationStarted));
            } catch (Throwable) {
                @fwrite(
                    STDERR,
                    "Child observation unavailable (adapter-setup-unavailable); stage execution unchanged\n"
                );
            }
        }
        $pipes = $child->outputPipes();
        $buffer = '';
        $terminationAt = null;
        while ($pipes !== [] || $child->result() === null) {
            $now = monotonic();
            $progress->pollObservation();
            if (!$forced && ($cancelled || $progress->hasTimedOut($now, $timeout))) {
                $forced = $cancelled ?: 124;
                $progress->emit($cancelled ? 'Cancellation requested' : 'Stage timed out');
                $terminationAt = $now;
                $child->stop(SIGTERM, $progress, $errors);
            }
            if (!$forced && !$cancelled) {
                $child->allowExec();
            }
            $recordExec();
            if ($terminationAt !== null && $now - $terminationAt >= 5) {
                break; // An escaped descendant may still hold a pipe.
            }
            if ($pipes !== []) {
                $ready = $pipes;
                $write = $except = null;
                if (@stream_select($ready, $write, $except, 0, 200_000) > 0) {
                    foreach ($ready as $pipe) {
                        $key = array_search($pipe, $pipes, true);
                        $chunk = fread($pipe, 65536);
                        if ($chunk === false) {
                            throw new RuntimeException('Cannot read Pi pipe');
                        }
                        if ($chunk !== '') {
                            fwrite($key === 1 ? $raw : $errors, $chunk);
                            if ($key === 1) {
                                consumeEvents($buffer, $chunk, $progress);
                            }
                        } elseif (feof($pipe)) {
                            unset($pipes[$key]);
                        }
                    }
                }
            } else {
                usleep(20_000);
            }
            $progress->heartbeatIfDue($heartbeat);
        }
        $forced = $forced ?: $cancelled;
        if ($forced) {
            $child->stop(SIGKILL, $progress, $errors);
        }
        $piCode = $child->wait(5);
        if ($piCode === null) {
            throw new RuntimeException('Pi did not exit');
        }
        $recordExec();
        if (!$executed && !$forced) {
            $progress->emit('Cannot start Pi; check the executable and its interpreter');
            fwrite($errors, "Cannot start Pi: executable unavailable or startup failed before exec\n");
        }
        $code = $forced ?: ($executed ? ($piCode >= 0 ? $piCode : 128 - $piCode) : 1);
        if ($code === 0 && !$progress->responseIsComplete($buffer !== '')) {
            $code = 1;
            $progress->emit('Incomplete or failed Pi response; inspect private events and session');
        }
    } catch (Throwable $error) {
        $code = $forced ?: ($cancelled ?: 1);
        $type = get_class($error);
        $progress->emit("Stage monitor failed ($type); inspect private logs");
        fwrite($errors, "$type\n");
    } finally {
        try {
            if ($child !== null) {
                $recordExec();
                if ($code && ($executed || $child->result() === null)) {
                    $child->stop(SIGTERM, $progress, $errors);
                    if ($child->wait(5) === null) {
                        $child->stop(SIGKILL, $progress, $errors);
                        if ($child->wait(5) === null) {
                            $child->diagnostic($progress, $errors, 'wait', 'leader-unreaped');
                        }
                    }
                }
                $piCode = $child->result();
                $child->close();
                if ($executed) {
                    writeEvidence($attempt.'/pi-exit-code', ($piCode ?? 'unknown')."\n");
                }
            }
            writeEvidence($attempt.'/final.txt', $progress->finalText());
            writeEvidence($attempt.'/exit-code', "$code\n");
            $progress->finish($code);
        } finally {
            if (is_resource($receipt)) {
                fclose($receipt);
                unlink($receiptPath);
            }
            $progress->closeObservation();
            fclose($raw);
            fclose($errors);
            fclose($log);
        }
    }

    return $code;
}
