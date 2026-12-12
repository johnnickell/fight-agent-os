<?php

declare(strict_types=1);

namespace Fight\Tooling\PostgresPilot;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Starts a Docker client without delivering terminal signals to an in-flight Docker request
 *
 * @param array $command Command arguments
 * @param array $environment Extra environment
 *
 * @phpstan-param list<string> $command
 * @phpstan-param array<string, string> $environment
 */
function pilotStart(array $command, array $environment = []): Process
{
    $process = new Process($command, null, $environment, null, 60);
    pcntl_sigprocmask(SIG_BLOCK, [SIGINT, SIGTERM], $previous);
    try {
        $process->start();
    } finally {
        pcntl_sigprocmask(SIG_SETMASK, $previous);
    }

    return $process;
}

/**
 * Runs a bounded pilot command without printing arguments, environment or raw daemon errors
 *
 * @param array $command Command arguments
 * @param array $environment Extra environment
 *
 * @phpstan-param list<string> $command
 * @phpstan-param array<string, string> $environment
 */
function pilotCommand(array $command, array $environment = []): string
{
    $process = pilotStart($command, $environment);
    if ($process->wait() !== 0) {
        throw new RuntimeException('Docker request failed');
    }

    return trim($process->getOutput());
}

/**
 * Selects only objects carrying this invocation's unique label
 *
 * @param array $docker Docker command prefix
 * @param string $kind Object kind
 * @param string $label Ownership label filter
 *
 * @phpstan-param list<string> $docker
 * @phpstan-return list<string>
 */
function pilotInventory(array $docker, string $kind, string $label): array
{
    $flags = $kind === 'container' ? ['--all', '--no-trunc'] : [];
    $output = pilotCommand([...$docker, $kind, 'ls', '--quiet', ...$flags, '--filter', 'label='.$label]);

    return $output === '' ? [] : explode("\n", $output);
}
