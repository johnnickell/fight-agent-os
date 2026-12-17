<?php

declare(strict_types=1);

namespace Fight\Tooling;

use Fight\Runtime\Native;
use RuntimeException;

/**
 * Class MountGuard
 *
 * Qualifies native Docker consumers without stopping or executing code in peers
 *
 * @phpstan-type Ancestors non-empty-array<string,string>
 * @phpstan-type PathProof array{?string,Ancestors}
 * @phpstan-type Inventory array{socket:string,daemon:string,containers:list<array<string,mixed>>,
 *     volumes:array<string,array<string,mixed>>}
 */
final class MountGuard
{
    /**
     * Qualifies the effective local Docker endpoint
     */
    public static function socket(string $root): string
    {
        $context = Native::query(['docker', 'context', 'inspect'], $root)[0]['Endpoints']['docker']['Host'] ?? '';
        $effective = getenv('DOCKER_HOST') ?: $context;
        Native::require(
            is_string($context) && str_starts_with($context, 'unix://') && $effective === $context,
            'Only an explicit local Unix Docker socket is supported'
        );
        $socket = substr($context, strlen('unix://'));
        Native::require(@filetype($socket) === 'socket', 'Local Docker socket unavailable');

        return $socket;
    }

    /**
     * Requires a complete, stable native inventory and separation from every protected root
     *
     * @phpstan-param non-empty-list<string> $directories
     * @phpstan-param (callable(): void)|null $checkHost
     */
    public static function check(string $root, array $directories, ?callable $checkHost = null): void
    {
        $protected = self::protected($directories);
        $before = self::inventory($root);
        $paths = self::qualify($before, $protected);
        if ($checkHost !== null) {
            $checkHost();
        }
        $after = self::inventory($root);
        $current = self::protected($directories);
        Native::require(
            $after === $before && $current === $protected && self::qualify($after, $current) === $paths,
            'Docker mount inventory or protected paths changed during qualification'
        );
    }

    /**
     * Checks the reported mounts and returns the observed stopped backing paths
     *
     * @phpstan-param Inventory $inventory
     * @phpstan-param list<Ancestors> $protected
     * @phpstan-return list<PathProof>
     */
    private static function qualify(array $inventory, array $protected): array
    {
        $paths = [];
        foreach ($inventory['containers'] as $container) {
            $id = substr($container['Id'], 0, 12);
            foreach ($container['Mounts'] as $mount) {
                $type = $mount['Type'] ?? null;
                $source = $mount['Source'] ?? null;
                if ($type === 'tmpfs') {
                    continue;
                }
                if ($type === 'volume') {
                    $volume = $inventory['volumes'][$mount['Name']];
                    $options = $volume['Options'];
                    if ($options === null || $options === []) {
                        // The native local driver without options does not use a caller-selected host backing.
                        continue;
                    }
                    $flags = is_string($options['o'] ?? null) ? explode(',', $options['o']) : [];
                    Native::require(
                        ($options['type'] ?? null) === 'none'
                        && (in_array('bind', $flags, true) || in_array('rbind', $flags, true)),
                        'Unknown Docker volume backing: '.$id
                    );
                    $source = $options['device'] ?? null;
                } else {
                    Native::require($type === 'bind', 'Unknown Docker mount type: '.$id);
                }
                $paths[] = self::checkConfiguredPath($source, $protected, $id);
                // Existing and missing names alike can describe a different object from the live mount.
                Native::require(
                    !$container['State']['Running'] && !$container['State']['Restarting']
                    && $container['State']['Pid'] === 0,
                    'Docker mount has no qualified engine/host live root: '.$id
                );
            }
        }

        return $paths;
    }

    /**
     * Reads the exact daemon, container start/mount state and referenced volume driver metadata
     *
     * @phpstan-return Inventory
     */
    private static function inventory(string $root): array
    {
        $socket = self::socket($root);
        $daemon = Native::text(['docker', 'info', '--format', '{{.ID}}'], $root);
        Native::require($daemon !== '', 'Docker daemon identity unavailable');
        $ids = Native::lines(Native::text(['docker', 'ps', '-aq', '--no-trunc'], $root));
        sort($ids);
        $records = $ids === [] ? [] : Native::query(['docker', 'inspect', '--type', 'container', ...$ids], $root);
        Native::require(
            array_is_list($records) && array_column($records, 'Id') === $ids,
            'Docker container inventory changed or is incomplete'
        );
        $containers = $volumes = [];
        foreach ($records as $record) {
            $state = $record['State'] ?? [];
            $mounts = $record['Mounts'] ?? null;
            Native::require(
                is_bool($state['Running'] ?? null) && is_bool($state['Restarting'] ?? null)
                && is_int($state['Pid'] ?? null) && is_string($state['StartedAt'] ?? null)
                && is_array($mounts) && array_is_list($mounts),
                'Docker mount or container state unavailable'
            );
            $containers[] = [
                'Id'     => $record['Id'],
                'State'  => array_intersect_key($state, array_flip(['Running', 'Restarting', 'Pid', 'StartedAt'])),
                'Mounts' => $mounts
            ];
            foreach ($mounts as $mount) {
                if (($mount['Type'] ?? null) !== 'volume') {
                    continue;
                }
                $name = $mount['Name'] ?? null;
                Native::require(
                    is_string($name) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D', $name) === 1,
                    'Docker volume name unavailable'
                );
                if (isset($volumes[$name])) {
                    continue;
                }
                $result = Native::query(['docker', 'volume', 'inspect', '--', $name], $root);
                $volume = $result[0] ?? [];
                Native::require(
                    count($result) === 1 && ($volume['Name'] ?? null) === $name
                    && ($volume['Driver'] ?? null) === 'local' && ($volume['Scope'] ?? null) === 'local'
                    && ($mount['Driver'] ?? null) === 'local' && array_key_exists('Options', $volume)
                    && ($volume['Options'] === null || is_array($volume['Options'])),
                    'Unknown Docker volume driver or backing: '.$name
                );
                $volumes[$name] = $volume;
            }
        }

        return compact('socket', 'daemon', 'containers', 'volumes');
    }

    /**
     * Maps each protected root and its physical ancestors
     *
     * @phpstan-param non-empty-list<string> $directories
     * @phpstan-return list<Ancestors>
     */
    private static function protected(array $directories): array
    {
        $protected = [];
        foreach ($directories as $directory) {
            clearstatcache(true);
            Native::require(realpath($directory) === $directory && is_dir($directory), 'Protected bind target changed');
            $protected[] = self::ancestors($directory);
        }

        return $protected;
    }

    /**
     * Rejects uncertain, aliased and overlapping configured paths, including missing stopped binds
     *
     * @phpstan-param list<Ancestors> $protected
     * @phpstan-return PathProof
     */
    private static function checkConfiguredPath(mixed $source, array $protected, string $id): array
    {
        $unknown = 'Docker bind source cannot be resolved; consumer visibility unavailable: '.$id;
        Native::require(is_string($source) && str_starts_with($source, '/') && !str_contains($source, "\0"), $unknown);
        $parts = $source === '/' ? [] : explode('/', trim($source, '/'));
        Native::require(array_intersect($parts, ['', '.', '..']) === [], $unknown);
        clearstatcache(true);
        $parent = '/';
        foreach ($parts as $part) {
            Native::require(is_dir($parent) && posix_access($parent, POSIX_R_OK | POSIX_X_OK), $unknown);
            $entry = rtrim($parent, '/').'/'.$part;
            $resolved = realpath($entry);
            if ($resolved === false) {
                Native::require(
                    @lstat($entry) === false && !posix_access($entry) && posix_get_last_error() === 2,
                    $unknown
                );
                $ancestors = self::ancestors($parent);
                foreach ($protected as $root) {
                    Native::require(
                        !isset($ancestors[array_key_first($root)]),
                        'Missing Docker bind overlaps a protected directory: '.$id
                    );
                }

                return [$entry, $ancestors];
            }
            // Do not infer a missing component is separate through an alias that can change its target.
            Native::require(!is_link($entry), $unknown);
            $parent = $resolved;
        }
        $stat = @stat($parent);
        if (is_dir($parent)) {
            $accessible = posix_access($parent, POSIX_R_OK | POSIX_X_OK);
        } else {
            $accessible = is_array($stat) && $stat['nlink'] === 1 && posix_access($parent, POSIX_R_OK);
        }
        Native::require(is_array($stat) && $accessible, $unknown);
        $ancestors = self::ancestors($parent);
        self::requireDisjoint($ancestors, $protected, $id);

        return [null, $ancestors];
    }

    /**
     * Checks containment in both directions using device/inode, not string prefixes
     *
     * @phpstan-param Ancestors $ancestors
     * @phpstan-param list<Ancestors> $protected
     */
    private static function requireDisjoint(array $ancestors, array $protected, string $id): void
    {
        foreach ($protected as $root) {
            if (isset($ancestors[array_key_first($root)]) || isset($root[array_key_first($ancestors)])) {
                throw new RuntimeException('Docker mount overlaps a protected directory: '.$id);
            }
        }
    }

    /**
     * Maps physical parent identities, including case and Unicode aliases
     *
     * @phpstan-return Ancestors
     */
    private static function ancestors(string $path): array
    {
        $ancestors = [];
        while (true) {
            clearstatcache(true, $path);
            $entry = @stat($path);
            Native::require(is_array($entry), 'Docker bind path identity unavailable');
            $ancestors[$entry['dev'].':'.$entry['ino']] ??= $path;
            if ($path === '/') {
                return $ancestors;
            }
            $path = dirname($path);
        }
    }
}
