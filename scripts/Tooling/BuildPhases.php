<?php

declare(strict_types=1);

namespace Fight\Tooling;

use Fight\Runtime\Native;

/**
 * Class BuildPhases
 *
 * Runs build phases and admits only evidence tied to unchanged inputs
 */
final class BuildPhases
{
    /**
     * Runs one named phase, preserving both output streams and its exact status
     *
     * @phpstan-param list<string> $command
     * @phpstan-param callable(callable(bool,string): void): int $execute
     * @return array{name:string,command:list<string>,exit:int,seconds:float}
     */
    public static function run(string $name, array $command, string $logPath, callable $execute): array
    {
        printf("\n==> %s\n", $name);
        $log = @fopen($logPath, 'wb');
        Native::require(is_resource($log), 'Cannot open phase evidence');
        try {
            Native::require(chmod($logPath, 0644), 'Cannot make phase evidence readable by its host consumer');
            $start = microtime(true);
            $exit = $execute(static function (bool $error, string $output) use ($log): void {
                fwrite($error ? STDERR : STDOUT, $output);
                Native::require(fwrite($log, $output) === strlen($output), 'Cannot retain complete phase evidence');
            });
            $seconds = round(microtime(true) - $start, 3);
            printf("Phase finished: %s in %.2fs (exit %d)\n", $name, $seconds, $exit);

            return compact('name', 'command', 'exit', 'seconds');
        } finally {
            fclose($log);
        }
    }

    /**
     * Qualifies the shared success fields of a build receipt
     *
     * @param array<string,mixed> $receipt
     */
    public static function qualifies(array $receipt, int $schema, string $fingerprint): bool
    {
        return ($receipt['schema_version'] ?? null) === $schema
            && ($receipt['result'] ?? null) === 'pass' && ($receipt['exit'] ?? null) === 0
            && ($receipt['source_unchanged'] ?? null) === true && ($receipt['inputs_unchanged'] ?? null) === true
            && ($receipt['input_fingerprint'] ?? null) === $fingerprint;
    }
}
