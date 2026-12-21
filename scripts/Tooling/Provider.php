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
        'configured-mounts', 'protected-files', 'verification-selection', 'dependency-hard-links', 'host-readers'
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
                'configured-mounts', 'protected-files', 'host-readers'
            ]) !== []
            && (!extension_loaded('posix') || !extension_loaded('ctype'))
        ) {
            throw new RuntimeException('Runtime, retirement and ingress need PHP POSIX and ctype.');
        }
    }

    /**
     * Requires every hard link to be accounted for by regular-file entries in one install root
     *
     * @phpstan-param iterable<string, array{dev?: int, ino?: int, nlink?: int}> $files
     */
    public static function requireConfinedHardLinks(iterable $files): void
    {
        $singleLinks = [];
        $groups = [];
        foreach ($files as $path => $stat) {
            $count = $stat['nlink'] ?? null;
            if (!is_int($count) || $count < 1 || !is_int($stat['dev'] ?? null) || !is_int($stat['ino'] ?? null)) {
                throw new RuntimeException('Cannot account for dependency file links: '.$path);
            }
            $key = $stat['dev'].':'.$stat['ino'];
            $expected = $groups[$key]['expected'] ?? $count;
            if (isset($singleLinks[$key]) || $expected !== $count || isset($groups[$key]['paths'][$path])) {
                throw new RuntimeException('Dependency link inventory changed or repeated an entry: '.$path);
            }
            if ($count === 1) {
                $singleLinks[$key] = true;
            } else {
                $groups[$key] ??= ['expected' => $count, 'paths' => []];
                $groups[$key]['paths'][$path] = true;
            }
        }
        foreach ($groups as ['expected' => $expected, 'paths' => $paths]) {
            $found = count($paths);
            if ($expected !== $found) {
                throw new RuntimeException(sprintf(
                    'Dependency links not confined to one install root (found %d of %d): %s',
                    $found,
                    $expected,
                    array_key_first($paths)
                ));
            }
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
