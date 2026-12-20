<?php

declare(strict_types=1);

namespace Fight\Tooling;

use Fight\Runtime\Native;
use FilesystemIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Class MountGuard
 *
 * Qualifies configured Docker mounts on a trusted local host without executing code in peers
 *
 * @phpstan-type Ancestors non-empty-array<string,string>
 * @phpstan-type ProtectedPath array{type: int, ancestors: Ancestors}
 * @phpstan-type PathProof array{?string, Ancestors, ?int}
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
     * Requires a stable native inventory and separation from every protected directory or exact regular file
     *
     * The $directories parameter also accepts canonical regular files; its name preserves existing named calls.
     *
     * @phpstan-param non-empty-list<string> $directories
     * @phpstan-param (callable(): void)|null $checkHost
     */
    public static function check(string $root, array $directories, ?callable $checkHost = null): void
    {
        $protected = self::protected($directories);
        $before = self::qualify(self::inventory($root), $protected);
        if ($checkHost !== null) {
            $checkHost();
        }
        $after = self::inventory($root);
        $current = self::protected($directories);
        Native::require(
            self::qualify($after, $current) === $before && $current === $protected,
            'Docker mount inventory or protected paths changed during qualification'
        );
    }

    /**
     * Checks configured host paths and returns the qualified inventory and physical identities
     *
     * @phpstan-param Inventory $inventory
     * @phpstan-param list<ProtectedPath> $protected
     * @phpstan-return array{Inventory,list<PathProof>}
     */
    private static function qualify(array $inventory, array $protected): array
    {
        $paths = [];
        foreach ($inventory['containers'] as $index => $container) {
            $id = substr($container['Id'], 0, 12);
            foreach ($container['Mounts'] as $mount) {
                $type = $mount['Type'] ?? null;
                if ($type === 'tmpfs') {
                    continue;
                }
                $source = match ($type) {
                    'bind' => $mount['Source'] ?? null,
                    'volume' => self::volumeSource($mount, $inventory['volumes'][$mount['Name']]),
                    default => throw new RuntimeException('Unknown Docker mount storage ownership: '.$id)
                };
                if ($type === 'volume' && $source === false) {
                    continue;
                }
                $path = self::checkConfiguredPath($source, $protected, $id);
                if ($path[0] !== null) {
                    Native::require(
                        !$container['State']['Running'] && !$container['State']['Restarting']
                        && $container['State']['Pid'] === 0,
                        'Unresolved running Docker mount source: '.$id
                    );
                }
                $paths[] = $path;
            }
            // Lifecycle state qualifies missing paths; it is not a mount identity.
            unset($inventory['containers'][$index]['State']);
        }

        return [$inventory, $paths];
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
                $volumes[$name] = $name;
            }
        }
        if ($volumes !== []) {
            $names = array_values($volumes);
            $inventory = Native::query(['docker', 'volume', 'inspect', '--', ...$names], $root);
            Native::require(
                array_is_list($inventory) && array_column($inventory, 'Name') === $names,
                'Docker volume inventory changed or is incomplete'
            );
            $volumes = array_column($inventory, null, 'Name');
        }

        return compact('socket', 'daemon', 'containers', 'volumes');
    }

    /**
     * Returns a configured host path or false for ordinary Docker-managed storage
     *
     * @param array<string,mixed> $mount
     * @param array<string,mixed> $volume
     */
    private static function volumeSource(array $mount, array $volume): string|false
    {
        $unknown = 'Unknown Docker volume storage ownership: '.$volume['Name'];
        Native::require(
            ($mount['Driver'] ?? null) === 'local' && ($volume['Driver'] ?? null) === 'local'
            && ($volume['Scope'] ?? null) === 'local' && array_key_exists('Options', $volume)
            && is_string($volume['Mountpoint'] ?? null) && str_starts_with($volume['Mountpoint'], '/')
            && ($mount['Source'] ?? null) === $volume['Mountpoint'],
            $unknown
        );
        $options = $volume['Options'];
        if ($options === null || $options === []) {
            return false;
        }
        Native::require(
            is_array($options) && count($options) === 3
            && in_array($options['type'] ?? null, ['none', 'bind'], true)
            && is_string($options['device'] ?? null) && is_string($options['o'] ?? null),
            $unknown
        );
        $flags = explode(',', $options['o']);
        // These Moby flags do not replace the initial bind device; explicit remount is not admitted.
        Native::require(
            array_intersect($flags, ['bind', 'rbind']) !== []
            && array_diff($flags, [
                'bind', 'rbind', 'defaults',
                'ro', 'rw', 'dev', 'nodev', 'exec', 'noexec', 'suid', 'nosuid',
                'sync', 'async', 'dirsync', 'mand', 'nomand',
                'atime', 'noatime', 'diratime', 'nodiratime', 'relatime', 'norelatime', 'strictatime', 'nostrictatime',
                'private', 'rprivate', 'shared', 'rshared', 'slave', 'rslave', 'unbindable', 'runbindable'
            ]) === [],
            $unknown
        );

        return $options['device'];
    }

    /**
     * Maps each protected path's type, object identity and physical ancestors
     *
     * @phpstan-param non-empty-list<string> $targets
     * @phpstan-return list<ProtectedPath>
     */
    private static function protected(array $targets): array
    {
        $protected = [];
        foreach ($targets as $target) {
            clearstatcache(true);
            Native::require(realpath($target) === $target, 'Protected bind target changed');
            $stat = @lstat($target);
            Native::require(is_array($stat), 'Protected bind target changed');
            $type = $stat['mode'] & 0170000;
            Native::require(in_array($type, [0040000, 0100000], true), 'Protected bind target changed');
            $ancestors = self::ancestors($target);
            Native::require(
                array_key_first($ancestors) === $stat['dev'].':'.$stat['ino'],
                'Protected bind target changed'
            );
            $protected[] = compact('type', 'ancestors');
        }

        return $protected;
    }

    /**
     * Rejects uncertain, aliased and overlapping configured paths, including missing stopped binds
     *
     * @phpstan-param list<ProtectedPath> $protected
     * @phpstan-return PathProof
     */
    private static function checkConfiguredPath(mixed $source, array $protected, string $id): array
    {
        $unknown = 'Docker bind source cannot be resolved; consumer visibility unavailable: '.$id;
        Native::require(is_string($source) && str_starts_with($source, '/') && !str_contains($source, "\0"), $unknown);
        $parts = $source === '/' ? [] : explode('/', trim($source, '/'));
        Native::require(array_intersect($parts, ['', '.', '..']) === [], $unknown);
        clearstatcache(true);
        $physical = realpath($source);
        $throughLink = false;
        $parent = '/';
        foreach ($parts as $part) {
            Native::require(is_dir($parent) && posix_access($parent, POSIX_R_OK | POSIX_X_OK), $unknown);
            $entry = rtrim($parent, '/').'/'.$part;
            $resolved = realpath($entry);
            if ($resolved === false) {
                Native::require(
                    $physical === false && !$throughLink
                    && @lstat($entry) === false && !posix_access($entry) && posix_get_last_error() === 2,
                    $unknown
                );
                $ancestors = self::ancestors($parent);
                foreach ($protected as $root) {
                    Native::require(
                        !isset($ancestors[array_key_first($root['ancestors'])]),
                        'Missing Docker bind overlaps a protected path: '.$id
                    );
                }

                return [$entry, $ancestors, null];
            }
            $throughLink = $throughLink || is_link($entry);
            $parent = $resolved;
        }
        Native::require($parent === $physical, $unknown);
        $stat = @stat($parent);
        $access = is_dir($parent) ? POSIX_R_OK | POSIX_X_OK : POSIX_R_OK;
        Native::require(is_array($stat) && posix_access($parent, $access), $unknown);
        $ancestors = self::ancestors($parent);
        $identity = array_key_first($ancestors);
        Native::require($identity === $stat['dev'].':'.$stat['ino'], $unknown);
        self::requireDisjoint($ancestors, $protected, $id);
        $type = $stat['mode'] & 0170000;
        if ($type !== 0040000 && $stat['nlink'] > 1) {
            foreach ($protected as $root) {
                if ($root['type'] === 0040000) {
                    self::checkFileAlias(reset($root['ancestors']), $identity, $id);
                }
            }
        }

        return [null, $ancestors, $type];
    }

    /**
     * Checks containment in both directions using device/inode, not string prefixes
     *
     * @phpstan-param Ancestors $ancestors
     * @phpstan-param list<ProtectedPath> $protected
     */
    private static function requireDisjoint(array $ancestors, array $protected, string $id): void
    {
        $sourceIdentity = array_key_first($ancestors);
        foreach ($protected as $root) {
            $target = $root['ancestors'];
            $targetIdentity = array_key_first($target);
            Native::require(
                $root['type'] !== 0100000 || $targetIdentity !== $sourceIdentity
                || $target[$targetIdentity] === $ancestors[$sourceIdentity],
                'Docker bind aliases the protected file: '.$id
            );
            Native::require(
                !isset($ancestors[$targetIdentity]),
                'Docker mount overlaps a protected path: '.$id
            );
            // The upstream parent probe needs docker exec. This provider must not execute in peers.
            Native::require(
                !isset($target[$sourceIdentity]),
                'Parent Docker mount visibility unavailable without executing in a peer: '.$id
            );
        }
    }

    /**
     * Checks a multiply linked mount source against a protected tree without following symlinks
     */
    private static function checkFileAlias(string $directory, string $identity, string $id): void
    {
        foreach (new FilesystemIterator($directory) as $file) {
            Native::require($file instanceof SplFileInfo, 'Docker bind alias check unavailable: '.$id);
            $path = $file->getPathname();
            clearstatcache(true, $path);
            $entry = @lstat($path);
            Native::require(is_array($entry), 'Docker bind alias check unavailable: '.$id);
            Native::require(
                $entry['dev'].':'.$entry['ino'] !== $identity,
                'Docker bind aliases the protected directory contents: '.$id
            );
            if (($entry['mode'] & 0170000) === 0040000) {
                self::checkFileAlias($path, $identity, $id);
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
