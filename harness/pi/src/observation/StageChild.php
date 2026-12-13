<?php

declare(strict_types=1);

namespace Fight\Harness\Observation;

use RuntimeException;

/**
 * Class StageChild
 */
final class StageChild
{
    private readonly array $pipes;
    private readonly int $pid;
    private readonly mixed $process;
    private mixed $startup;
    private ?int $exitCode = null;

    /**
     * Constructs StageChild
     */
    public function __construct(array $command, array $environment, string $receipt)
    {
        // Wait for the monitor to verify the new group before exec. Pi itself sees EOF on stdin.
        $bootstrap = <<<'PHP'
            if (posix_setsid() < 0 || fread(STDIN, 1) !== "1") { exit(1); }
            // The lock survives failed exec attempts but a successful exec closes this descriptor.
            $receipt = @fopen($argv[1], 'r+e');
            if (!$receipt || !flock($receipt, LOCK_EX)) { exit(1); }
            $fail = static function () use ($receipt): never {
                rewind($receipt);
                fwrite($receipt, 'fail');
                fflush($receipt);
                exit(1);
            };
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, $fail);
            if (fwrite($receipt, 'exec') !== 4 || !fflush($receipt)) { $fail(); }
            $path = getenv('PATH');
            foreach (explode(PATH_SEPARATOR, $path === false ? '/bin:/usr/bin' : $path) as $directory) {
                @pcntl_exec(($directory === '' ? '.' : $directory) . '/' . $argv[2], array_slice($argv, 3));
            }
            $fail();
            PHP;
        $this->process = @proc_open(
            [PHP_BINARY, '-r', $bootstrap, '--', $receipt, ...$command],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            null,
            $environment
        );
        if (!is_resource($this->process)) {
            throw new RuntimeException('Pi process unavailable');
        }
        $this->startup = $pipes[0];
        unset($pipes[0]);
        $this->pipes = $pipes;
        $status = proc_get_status($this->process);
        $this->pid = $status['pid'];
        $this->rememberExit($status);
        foreach ($pipes as $pipe) {
            stream_set_blocking($pipe, false);
        }
    }

    /**
     * Returns the process ID for the private launch receipt
     */
    public function pid(): int
    {
        return $this->pid;
    }

    /**
     * Returns the pipes drained by the monitor loop
     */
    public function outputPipes(): array
    {
        return $this->pipes;
    }

    /**
     * Returns the child's observed exit code, or null while it is running
     */
    public function result(): ?int
    {
        if ($this->exitCode === null) {
            $this->rememberExit(proc_get_status($this->process));
        }

        return $this->exitCode;
    }

    /**
     * Releases the waiting bootstrap only after the child owns its process group
     */
    public function allowExec(): void
    {
        if ($this->startup !== null && $this->result() === null && posix_getpgid($this->pid) === $this->pid) {
            $written = @fwrite($this->startup, '1');
            $this->closeStartup();
            if ($written !== 1) {
                throw new RuntimeException('Cannot release Pi bootstrap');
            }
        }
    }

    /**
     * Prevents startup or signals only the still-owned child process group
     */
    public function stop(int $signal, StageProgress $progress, mixed $errors): void
    {
        if ($this->startup !== null && $signal === SIGTERM) {
            // EOF prevents exec even if the bootstrap still belongs to the inherited group.
            $this->closeStartup();

            return;
        }
        if ($this->result() !== null) {
            $this->diagnostic($progress, $errors, 'killpg', 'leader-exited', $signal);
        } elseif (posix_getpgid($this->pid) !== $this->pid) {
            $this->diagnostic($progress, $errors, 'killpg', 'group-changed', $signal);
        } elseif (!posix_kill(-$this->pid, $signal) && ($errno = posix_get_last_error()) !== 3) {
            $this->diagnostic($progress, $errors, 'killpg', 'signal-unavailable', $signal, $errno);
        }
    }

    /**
     * Reads the child result within the supplied wait budget
     */
    public function wait(float $seconds): ?int
    {
        $deadline = monotonic() + $seconds;
        while (($result = $this->result()) === null && monotonic() < $deadline) {
            usleep(20_000);
        }

        return $result;
    }

    /**
     * Records an unverified shutdown and directs the reader to private evidence
     */
    public function diagnostic(
        StageProgress $progress,
        mixed $errors,
        string $operation,
        string $reason,
        ?int $signal = null,
        ?int $errno = null
    ): void {
        $record = ['operation' => $operation, 'reason' => $reason, 'pid' => $this->pid];
        if ($signal !== null) {
            $record['signal'] = $signal;
        }
        if ($errno !== null) {
            $record['errno'] = $errno;
        }
        fwrite($errors, stageRecord($record));
        fflush($errors);
        $progress->emit(
            "Process-group shutdown unverified ($reason); descendants may remain; inspect private stderr.log"
        );
    }

    /**
     * Releases pipes without blocking on an unreaped process
     */
    public function close(): void
    {
        $this->closeStartup();
        foreach ($this->pipes as $pipe) {
            fclose($pipe);
        }
        // proc_close would wait without a deadline if the leader remained unreaped.
        if ($this->result() !== null) {
            proc_close($this->process);
        }
    }

    /**
     * Records the observed exit or signal as a signed child result
     */
    private function rememberExit(array $status): void
    {
        if (!$status['running']) {
            $this->exitCode = $status['signaled'] ? -$status['termsig'] : $status['exitcode'];
        }
    }

    /**
     * Ends input to the bootstrap so it cannot keep waiting for permission
     */
    private function closeStartup(): void
    {
        if ($this->startup !== null) {
            fclose($this->startup);
            $this->startup = null;
        }
    }
}
