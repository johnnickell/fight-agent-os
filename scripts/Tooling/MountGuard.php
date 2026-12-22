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
     * Checks readers of one canonical regular file or directory without changing it
     *
     * @return array{state: 'open'|'idle'|'unknown', reason: string}
     */
    public static function hostReaders(string $root, string $target): array
    {
        Provider::require(1, ['host-readers']);
        clearstatcache(true);
        $entry = @lstat($target);
        if ($entry === false) {
            return ['state' => 'unknown', 'reason' => 'cannot inspect the target'];
        }
        $type = $entry['mode'] & 0170000;
        $directory = $type === 0040000;
        if (
            (!$directory && $type !== 0100000) || realpath($target) !== $target
            || !posix_access($target, $directory ? POSIX_R_OK | POSIX_X_OK : POSIX_R_OK)
        ) {
            return ['state' => 'unknown', 'reason' => 'target is not a visible canonical file or directory'];
        }
        $probe = @fopen($target, 'rb');
        if (!is_resource($probe)) {
            return ['state' => 'unknown', 'reason' => 'cannot open the target for a visibility check'];
        }
        try {
            $identity = static fn (array|false $stat): array => array_intersect_key($stat ?: [], array_flip([
                'dev', 'ino', 'mode'
            ]));
            $mounts = PHP_OS_FAMILY === 'Linux' ? @file_get_contents('/proc/self/mountinfo') : false;
            [$exit, $output, $error] = Native::process([
                'env', 'LC_ALL=C', 'lsof', '-nP', '-F0puaftni', ...($directory ? ['+D'] : ['--']), $target
            ], $root, capture: true, timeout: 60);
            clearstatcache(true);
            if (
                realpath($target) !== $target || $identity($entry) !== $identity(fstat($probe))
                || $identity($entry) !== $identity(@lstat($target))
            ) {
                return ['state' => 'unknown', 'reason' => 'target identity changed during the scan'];
            }
            $readers = self::readerFields($output);
            $probeName = self::readerName($target);
            $seen = null;
            $sharing = [];
            foreach ($readers as [$pid, $uid, $file]) {
                $descriptor = preg_match('/^\*?[0-9]+$/D', $file['f']) === 1;
                if (
                    $seen === null && $pid === (string) getmypid() && $uid === (string) posix_getuid()
                    && $descriptor && ($file['a'] ?? null) === 'r'
                    && ($file['t'] ?? null) === ($directory ? 'DIR' : 'REG')
                    && ($file['i'] ?? null) === (string) $entry['ino']
                ) {
                    // Defer at most one possible self read. Any additional handle still blocks.
                    $seen = $probeName !== null && ($file['n'] ?? null) === $probeName;
                    continue;
                }
                if (
                    PHP_OS_FAMILY === 'Darwin' && $uid === (string) posix_getuid() && $descriptor
                    && ($file['a'] ?? null) === 'r' && in_array($file['t'] ?? null, ['REG', 'DIR'], true)
                    && ($sharing[$pid] ??= self::dockerDesktopReader($root, $pid))
                ) {
                    continue;
                }

                return [
                    'state'  => 'open',
                    'reason' => 'native scan found an active reader, writer or working directory'
                ];
            }
            if ($seen === false) {
                return ['state' => 'unknown', 'reason' => 'native scan could not confirm the exact target name'];
            }
            if ($seen === null || !in_array($exit, [0, 1], true)) {
                return ['state' => 'unknown', 'reason' => 'scan did not establish target visibility (exit '.$exit.')'];
            }
            if ($error === '') {
                return ['state' => 'idle', 'reason' => 'native scan saw the target and no active readers'];
            }
            if (
                $mounts !== false && $mounts === @file_get_contents('/proc/self/mountinfo')
                && self::disjointWarnings($error, $mounts, $target, $entry['dev'])
            ) {
                return ['state' => 'idle', 'reason' => 'native scan saw the target; filesystem warnings are disjoint'];
            }

            return ['state' => 'unknown', 'reason' => 'native diagnostics could affect target visibility'];
        } catch (RuntimeException $error) {
            return ['state' => 'unknown', 'reason' => $error->getMessage()];
        } finally {
            fclose($probe);
        }
    }

    /**
     * Requires known idle host readers for the exact deletion target
     */
    public static function requireIdleHost(string $root, string $target, string $operation, string $targetClass): void
    {
        $observation = self::hostReaders($root, $target);
        $message = '%s retained %s %s (host readers: %s; %s). ';
        $message .= $observation['state'] === 'open' ? 'Clear the reader' : 'Restore target visibility';
        $message .= ' and retry the same operation.';
        Native::require($observation['state'] === 'idle', sprintf(
            $message,
            $operation,
            $targetClass,
            '"'.addcslashes($target, "\0..\37\177..\377\"\\").'"',
            $observation['state'],
            $observation['reason']
        ));
    }

    /**
     * Formats an exact pathname as lsof does in the C locale, unless the result is ambiguous
     */
    private static function readerName(string $path): ?string
    {
        // NUL framing does not disable lsof's C, caret or hexadecimal escapes.
        $name = preg_replace_callback('/[^\x20-\x7e]|\x5c/', static function (array $byte): string {
            $code = ord($byte[0]);

            return match ($code) {
                8       => '\b',
                9       => '\t',
                10      => '\n',
                12      => '\f',
                13      => '\r',
                92      => '\\\\',
                255     => '^?',
                default => $code < 32 ? '^'.chr($code + 64) : sprintf('\x%02x', $code)
            };
        }, $path);
        // Caret escapes are not quoted. Reject a caret spelling if it can consume a control byte.
        $caret = '/\^(?:[A-GKN-Z?\x5b\x5d-\x5f]';
        // For ^\ the remaining backslashes must still form pairs or an escape.
        $caret .= '|\x5c(?:\x5c\x5c)*(?:[^\x5c]|$|\x5c[bfrnt]|\x5cx[0-9a-f]{2}))/';

        return $name !== null && preg_match($caret, $name) === 0 ? $name : null;
    }

    /**
     * Reads the process and descriptor sets in native NUL-framed field output
     *
     * @return list<array{string,string,array{f:string,a?:string,t?:string,i?:string,n?:string,...<array-key,string>}}>
     */
    private static function readerFields(string $output): array
    {
        $readers = [];
        $pid = $uid = null;
        if ($output === '') {
            return [];
        }
        Native::require(str_ends_with($output, "\0\n"), 'Incomplete native reader records');
        foreach (explode("\0\n", substr($output, 0, -2)) as $set) {
            $fields = [];
            foreach (explode("\0", $set) as $field) {
                Native::require($field !== '' && !isset($fields[$field[0]]), 'Invalid native reader field');
                $fields[$field[0]] = substr($field, 1);
            }
            if (isset($fields['p'])) {
                $pid = $fields['p'];
                $uid = $fields['u'] ?? '';
                Native::require(ctype_digit($pid) && ctype_digit($uid), 'Invalid native reader process');
            } else {
                Native::require($pid !== null && isset($fields['f']), 'Invalid native reader record');
                $readers[] = [$pid, $uid, $fields];
            }
        }

        return $readers;
    }

    /**
     * Qualifies the existing read-only Docker Desktop file-sharing exception
     */
    private static function dockerDesktopReader(string $root, string $pid): bool
    {
        try {
            $executable = Native::text(['ps', '-p', $pid, '-o', 'comm='], $root);
            $account = posix_getpwuid(posix_getuid());
            $sharingExecutable = '/System/Library/Frameworks/Virtualization.framework/Versions/A/';
            $sharingExecutable .= 'XPCServices/com.apple.Virtualization.VirtualMachine.xpc/';
            $sharingExecutable .= 'Contents/MacOS/com.apple.Virtualization.VirtualMachine';
            if (!is_array($account) || $executable !== $sharingExecutable) {
                return false;
            }
            $disk = $account['dir'].'/Library/Containers/com.docker.docker/Data/vms/0/data/Docker.raw';
            [$exit, $output, $error] = Native::process(['lsof', '-nP', '-p', $pid, '-Fn'], $root, capture: true);

            return $exit === 0 && $error === '' && is_file($disk)
                && in_array('n'.$disk, Native::lines($output), true);
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * Checks that each recognized Linux filesystem warning concerns a separate mount
     */
    private static function disjointWarnings(string $error, string $inventory, string $target, int $device): bool
    {
        if (!str_ends_with($inventory, "\n") || !str_ends_with($error, "\n")) {
            return false;
        }
        // Linux dev_t packs a device's major and minor numbers into separate bit ranges.
        $major = (($device >> 8) & 0xfff) | (($device >> 32) & ~0xfff);
        $minor = ($device & 0xff) | (($device >> 12) & ~0xff);
        $targetDevice = $major.':'.$minor;
        $mounts = [];
        foreach (Native::lines(substr($inventory, 0, -1)) as $line) {
            if (preg_match('~^\d+ \d+ (\d+:\d+) /\S* (/\S*) \S+ (?:\S+ )*- (\S+) \S+ \S+$~D', $line, $row) !== 1) {
                return false;
            }
            $point = (string) preg_replace_callback('/\\\\([0-7]{3})/', static fn (array $byte): string => chr(
                (int) octdec($byte[1]) & 0xff
            ), $row[2]);
            if (str_starts_with($point, $target.'/')) {
                return false;
            }
            $mounts[$point][] = [$row[1], $row[3]];
        }
        $lines = Native::lines(substr($error, 0, -1));
        $statWarning = "~^lsof: WARNING: can't stat\\(\\) ([a-zA-Z0-9_.-]+) file system (/[^\\x00-\\x1f\\\\\\\\]+)$~D";
        foreach (array_chunk($lines, 2) as $warning) {
            if (
                ($warning[1] ?? '') !== '      Output information may be incomplete.'
                || preg_match($statWarning, $warning[0], $parts) !== 1
            ) {
                return false;
            }
            [, $type, $point] = $parts;
            $matches = $mounts[$point] ?? [];
            if (
                count($matches) !== 1 || $matches[0][0] === $targetDevice || $matches[0][1] !== $type
                || $point === '/' || $point === $target || str_starts_with($target, $point.'/')
            ) {
                return false;
            }
        }

        return true;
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
