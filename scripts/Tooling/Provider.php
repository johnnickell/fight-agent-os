<?php

declare(strict_types=1);

namespace Fight\Tooling;

use RuntimeException;

/**
 * Class Provider
 */
final class Provider
{
    public const int API = 1;
    public const array CAPABILITIES = [
        'runtime', 'retirement', 'ingress', 'build', 'planning', 'archive',
        'runtime-workflow', 'consumer-recheck', 'ingress-workflow', 'build-workflow',
        'configured-mounts', 'protected-files', 'verification-selection'
    ];

    /**
     * Requires the consumer's explicit interface version and capabilities
     *
     * @phpstan-param list<string> $capabilities
     */
    public static function require(int $api, array $capabilities): void
    {
        if ($api !== self::API || array_diff($capabilities, self::CAPABILITIES) !== []) {
            $requested = 'API '.$api.' and '.implode(', ', $capabilities);
            throw new RuntimeException('Incompatible Fight PHP tooling: require '.$requested);
        }
        $series = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        if (PHP_SAPI !== 'cli' || !in_array($series, ['8.4', '8.5'], true) || !function_exists('proc_open')) {
            throw new RuntimeException('Fight PHP tooling needs CLI PHP 8.4 or 8.5 with proc_open.');
        }
        if (
            array_intersect($capabilities, [
                'runtime', 'retirement', 'ingress', 'runtime-workflow', 'consumer-recheck', 'ingress-workflow',
                'configured-mounts', 'protected-files'
            ]) !== []
            && (!extension_loaded('posix') || !extension_loaded('ctype'))
        ) {
            throw new RuntimeException('Runtime, retirement and ingress need PHP POSIX and ctype.');
        }
    }

    /**
     * Identifies the loaded provider bytes for cache qualification
     */
    public static function fingerprint(): string
    {
        $files = glob(__DIR__.'/*.php');
        if ($files === false || $files === []) {
            throw new RuntimeException('Cannot inventory Fight PHP tooling.');
        }
        $identity = [];
        foreach ($files as $file) {
            $digest = hash_file('sha256', $file);
            if ($digest === false) {
                throw new RuntimeException('Cannot hash Fight PHP tooling.');
            }
            $identity[basename($file)] = $digest;
        }

        return hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
    }
}
