<?php

declare(strict_types=1);

namespace Fight\Runtime;

use RuntimeException;

/**
 * Class DependencyRetirement
 *
 * @phpstan-type Inventory array{ancestors: array<string,string>, entries: array<string,string>}
 */
final class DependencyRetirement
{
    private const int CONSUMER_RECHECK_INTERVAL_NS = 5_000_000_000;
    private const int DIRECTORY = 0040000;
    private const array ROOTS = [
        'client/node_modules',
        'harness/pi/node_modules',
        'harness/pi/vendor/pi-subagents/node_modules',
        'vendor'
    ];

    /**
     * Removes only the four checkout-local dependency installs
     *
     * @phpstan-param (callable(): void) $recheckSource
     */
    public static function retire(Installation $installation, callable $recheckSource): void
    {
        $checkout = $installation->checkout;
        clearstatcache(true);
        $info = @lstat($checkout);
        Native::require(is_array($info), 'Cannot identify dependency filesystem');
        $device = $info['dev'];
        $selection = self::selection($checkout, $device);
        if ($selection['entries'] === []) {
            return;
        }

        SourceProtection::check($installation, true);
        $recheckSource();
        Native::require($selection === self::selection($checkout, $device), 'Dependency selection changed');
        $entries = $selection['entries'];
        foreach (array_keys($entries) as $path) {
            SourceProtection::checkDependencyEntry($installation->main, $path);
        }
        $recheckSource();
        $nextConsumerCheck = 0;
        $removed = 0;
        try {
            foreach (array_reverse($entries, true) as $path => $expected) {
                if (hrtime(true) >= $nextConsumerCheck) {
                    SourceProtection::checkConsumers($installation);
                    self::checkMounts($checkout);
                    $nextConsumerCheck = hrtime(true) + self::CONSUMER_RECHECK_INTERVAL_NS;
                }
                SourceProtection::checkDependencyEntry($installation->main, $path);
                $parent = dirname($path);
                while (true) {
                    $boundary = $selection['ancestors'][$parent] ?? null;
                    Native::require(
                        self::directory($parent, $device, $boundary !== null) === ($boundary ?? $entries[$parent]),
                        'Dependency ancestor changed: '.$parent
                    );
                    if ($parent === $checkout) {
                        break;
                    }
                    self::checkGitBoundary($parent);
                    $parent = dirname($parent);
                }
                Native::require(self::entry($path, $device) === $expected, 'Dependency entry changed: '.$path);
                if (isset($selection['ancestors'][$path])) {
                    self::checkSpelling($path);
                }
                $directory = str_starts_with($expected, self::DIRECTORY.':');
                if ($directory) {
                    self::checkGitBoundary($path);
                }
                Native::require(
                    $directory ? @rmdir($path) : @unlink($path),
                    'Could not remove verified dependency entry: '.$path
                );
                ++$removed;
            }
        } catch (RuntimeException $error) {
            $progress = sprintf(
                'Dependency retirement stopped after removing %d of %d entries',
                $removed,
                count($entries)
            );
            throw new RuntimeException($progress.': '.$error->getMessage(), previous: $error);
        }
        printf("Retired %d dependency entries\n", $removed);
    }

    /**
     * Lists only the designated Git-ignored directories and their physical ancestors
     *
     * @return Inventory
     */
    private static function selection(string $checkout, int $device): array
    {
        self::checkMounts($checkout);
        $ancestors = [$checkout => self::directory($checkout, $device)];
        $entries = [];
        $tracked = null;
        foreach (self::ROOTS as $relative) {
            $path = $checkout;
            $parts = explode('/', $relative);
            $leaf = array_pop($parts);
            foreach ($parts as $part) {
                $path .= '/'.$part;
                if (!Native::exists($path)) {
                    continue 2;
                }
                $ancestors[$path] = self::directory($path, $device);
            }
            $path .= '/'.$leaf;
            if (!Native::exists($path)) {
                continue;
            }
            Native::require(
                !is_link($path) && is_dir($path),
                'Dependency root is aliased or not a directory: '.$relative
            );
            $ancestors[$path] = self::directory($path, $device);
            // Only a present install needs an ownership check below the registered checkout.
            for ($parent = dirname($path); $parent !== $checkout; $parent = dirname($parent)) {
                self::checkGitBoundary($parent);
            }
            $tracked ??= self::trackedPaths($checkout);
            self::checkTracked($checkout, $relative, $tracked);
            [$ignored] = Native::process(['git', 'check-ignore', '--quiet', '--', $relative], $checkout);
            Native::require($ignored === 0, 'Dependency root is not confirmed ignored: '.$relative);
            self::inventory($path, $device, $entries);
        }

        return ['ancestors' => $ancestors, 'entries' => $entries];
    }

    /**
     * Reads index pathnames without case filtering or trimming pathname bytes
     *
     * @return list<string>
     */
    private static function trackedPaths(string $checkout): array
    {
        [$exit, $paths] = Native::process(['git', 'ls-files', '-z'], $checkout, capture: true);
        Native::require($exit === 0, 'Cannot read tracked Git paths (exit '.$exit.')');
        if ($paths === '') {
            return [];
        }
        Native::require(str_ends_with($paths, "\0"), 'Incomplete tracked Git path inventory');

        return explode("\0", substr($paths, 0, -1));
    }

    /**
     * Rejects index paths at or below the root even when their spellings differ on disk
     *
     * @phpstan-param list<string> $tracked
     */
    private static function checkTracked(string $checkout, string $relative, array $tracked): void
    {
        $parts = explode('/', $relative);
        $depth = count($parts);
        $matches = [];
        foreach ($tracked as $name) {
            $indexed = explode('/', $name, $depth + 1);
            if (count($indexed) < $depth) {
                continue;
            }
            $parent = $checkout;
            foreach ($parts as $index => $part) {
                $path = $parent.'/'.$part;
                if ($part !== $indexed[$index]) {
                    // Look up one component under the verified parent; never traverse a link from the index.
                    $alias = $parent.'/'.$indexed[$index];
                    $matches[$alias] ??= self::sameEntry($path, $alias);
                    if (!$matches[$alias]) {
                        continue 2;
                    }
                }
                $parent = $path;
            }
            throw new RuntimeException('Dependency root contains tracked files: '.$relative);
        }
    }

    /**
     * Checks whether two physical directory entries are the same without following links
     */
    private static function sameEntry(string $path, string $alias): bool
    {
        clearstatcache(true);
        $named = @lstat($alias);
        if ($named === false) {
            return false;
        }
        $selected = @lstat($path);
        Native::require(is_array($selected), 'Cannot identify verified dependency path: '.$path);

        return $named['dev'] === $selected['dev'] && $named['ino'] === $selected['ino'];
    }

    /**
     * Rejects Linux mount points even when a bind mount has the same device number
     */
    private static function checkMounts(string $checkout): void
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            return;
        }
        $mountInfo = Native::read('/proc/self/mountinfo');
        Native::require(
            strlen($mountInfo) > 1 && str_ends_with($mountInfo, "\n"),
            'Cannot inspect dependency mount points'
        );
        // Drop exactly the kernel's final record terminator; an empty record still fails closed.
        foreach (Native::lines(substr($mountInfo, 0, -1)) as $line) {
            Native::require(
                preg_match('~^\d+ \d+ \d+:\d+ /\S* (/\S*) \S+ (?:\S+ )*- \S+ \S+ \S+$~D', $line, $fields) === 1,
                'Cannot inspect dependency mount points'
            );
            $point = (string) preg_replace_callback(
                '/\\\\([0-7]{3})/',
                static fn (array $match): string => chr((int) octdec($match[1]) & 255),
                $fields[1]
            );
            if (!Native::beneath($point, $checkout)) {
                continue;
            }
            foreach (self::ROOTS as $relative) {
                $root = $checkout.'/'.$relative;
                Native::require(
                    !Native::beneath($point, $root) && !Native::beneath($root, $point),
                    'Dependency path contains or crosses a mount point: '.$point
                );
            }
        }
    }

    /**
     * Records parents before descendants without following links
     *
     * @phpstan-param array<string,string> $entries
     */
    private static function inventory(string $path, int $device, array &$entries): void
    {
        $entry = self::entry($path, $device);
        $entries[$path] = $entry;
        if (str_starts_with($entry, self::DIRECTORY.':')) {
            Native::require(realpath($path) === $path, 'Dependency directory is aliased: '.$path);
            $names = scandir($path);
            Native::require($names !== false, 'Cannot inspect dependency directory: '.$path);
            self::checkGitBoundary($path);
            foreach ($names as $name) {
                if ($name !== '.' && $name !== '..') {
                    self::inventory($path.'/'.$name, $device, $entries);
                }
            }
        }
    }

    /**
     * Rejects independent Git metadata in a verified directory without following the metadata entry
     */
    private static function checkGitBoundary(string $path): void
    {
        // Let the filesystem resolve .git spelling, including aliases on case-insensitive filesystems.
        Native::require(@lstat($path.'/.git') === false, 'Nested Git metadata retained: '.$path);
    }

    /**
     * Identifies a real directory and refuses aliases even above a missing install
     */
    private static function directory(string $path, int $device, bool $exactSpelling = true): string
    {
        $entry = self::entry($path, $device);
        Native::require(
            str_starts_with($entry, self::DIRECTORY.':') && realpath($path) === $path,
            'Dependency root ancestor is aliased or not a directory: '.$path
        );
        if ($exactSpelling) {
            self::checkSpelling($path);
        }

        return $entry;
    }

    /**
     * Requires the exact name stored in the parent directory, not a realpath spelling
     */
    private static function checkSpelling(string $path): void
    {
        $names = @scandir(dirname($path), SCANDIR_SORT_NONE);
        Native::require($names !== false, 'Cannot inspect dependency path spelling: '.$path);
        Native::require(
            in_array(basename($path), $names, true),
            'Dependency path has different stored spelling: '.$path
        );
    }

    /**
     * Reads entry identity and change metadata without opening files or following links
     */
    private static function entry(string $path, int $device): string
    {
        clearstatcache(true);
        $info = @lstat($path);
        Native::require(
            is_array($info) && $info['uid'] === posix_getuid() && $info['dev'] === $device
            && realpath(dirname($path)) === dirname($path),
            'Dependency entry changed or has an alias, foreign owner or filesystem: '.$path
        );
        $kind = $info['mode'] & 0170000;
        $identity = $kind.':'.$info['ino'].':'.$info['mode'];
        if ($kind === self::DIRECTORY) {
            // Our own unlinks change directory timestamps and link counts.
            return $identity;
        }
        Native::require(
            in_array($kind, [0100000, 0120000], true) && $info['nlink'] === 1,
            'Special or hard-linked dependency entry retained: '.$path
        );

        return $identity.':'.$info['mtime'].':'.$info['ctime'].':'.$info['size'];
    }
}
