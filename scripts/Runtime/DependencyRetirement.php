<?php

declare(strict_types=1);

namespace Fight\Runtime;

use Fight\Tooling\Provider;
use Generator;
use RuntimeException;

/**
 * Class DependencyRetirement
 *
 * @phpstan-type Inventory array{ancestors: array<string,string>, entries: array<string,string>}
 */
final class DependencyRetirement
{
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
        Provider::require(1, ['dependency-hard-links']);
        $checkout = $installation->checkout;
        clearstatcache(true);
        $fileStat = @lstat($checkout);
        Native::require(is_array($fileStat), 'Cannot identify dependency filesystem');
        $device = $fileStat['dev'];
        $selection = self::selection($checkout, $device);
        if ($selection['entries'] === []) {
            return;
        }

        $roots = array_filter(
            self::ROOTS,
            static fn (string $relative): bool => isset($selection['entries'][$checkout.'/'.$relative])
        );
        SourceProtection::checkDependencyEntries(
            $installation->main,
            array_keys($selection['ancestors'] + $selection['entries'])
        );
        $removed = 0;
        try {
            foreach ($roots as $relative) {
                $root = $checkout.'/'.$relative;
                $entries = array_filter(
                    $selection['entries'],
                    static fn (string $path): bool => Native::beneath($path, $root),
                    ARRAY_FILTER_USE_KEY
                );
                $ancestors = array_filter(
                    $selection['ancestors'],
                    static fn (string $path): bool => Native::beneath($root, $path),
                    ARRAY_FILTER_USE_KEY
                );
                $installation->verifyTeardownIdentity();
                SourceProtection::checkRoots(
                    $installation->main,
                    'dependency retirement',
                    ['dependency install' => $root],
                    static fn () => Teardown::requireAbsent($installation)
                );
                $recheckSource();
                $current = self::selection($checkout, $device, [$relative]);
                Native::require(
                    $current === ['ancestors' => $ancestors, 'entries' => $entries],
                    'Dependency selection changed: '.$relative
                );
                SourceProtection::checkDependencyEntries($installation->main, array_keys($ancestors + $entries));
                $installation->verifyTeardownIdentity();
                self::removeRoot($installation->main, $root);
                ++$removed;
            }
        } catch (RuntimeException $error) {
            $progress = sprintf(
                'Dependency retirement stopped after removing %d of %d install directories',
                $removed,
                count($roots)
            );
            throw new RuntimeException($progress.': '.$error->getMessage(), previous: $error);
        }
        printf("Retired %d dependency install directories\n", $removed);
    }

    /**
     * Rejects Linux mount points even when a bind mount has the same device number
     */
    public static function checkMounts(string $checkout): void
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
            Native::require(!Native::beneath($point, $checkout), 'Mounted checkout content retained: '.$point);
        }
    }

    /**
     * Removes one verified directory without following links or crossing devices
     */
    private static function removeRoot(string $main, string $root): void
    {
        $sameDevice = PHP_OS_FAMILY === 'Darwin' ? '-x' : '--one-file-system';
        try {
            [$exit] = Native::process(['/bin/rm', '-rf', $sameDevice, '--', $root], $main, capture: true);
        } catch (RuntimeException $error) {
            throw new RuntimeException('Removal may be partial at '.$root.': '.$error->getMessage(), previous: $error);
        }
        Native::require(
            $exit === 0 && !Native::exists($root),
            'Removal did not complete at '.$root.' (exit '.$exit.'); inspect partial effects'
        );
    }

    /**
     * Lists only the designated Git-ignored directories and their physical ancestors
     *
     * @phpstan-param list<string> $roots
     * @return Inventory
     */
    private static function selection(string $checkout, int $device, array $roots = self::ROOTS): array
    {
        self::checkMounts($checkout);
        $ancestors = [$checkout => self::directory($checkout, $device)];
        $entries = [];
        $tracked = null;
        foreach ($roots as $relative) {
            $path = $checkout;
            $parents = [];
            $parts = explode('/', $relative);
            $leaf = array_pop($parts);
            foreach ($parts as $part) {
                $path .= '/'.$part;
                if (!Native::exists($path)) {
                    continue 2;
                }
                $parents[$path] = self::directory($path, $device);
            }
            $path .= '/'.$leaf;
            if (!Native::exists($path)) {
                continue;
            }
            Native::require(
                !is_link($path) && is_dir($path),
                'Dependency root is aliased or not a directory: '.$relative
            );
            $parents[$path] = self::directory($path, $device);
            $ancestors += $parents;
            // Only a present install needs an ownership check below the registered checkout.
            for ($parent = dirname($path); $parent !== $checkout; $parent = dirname($parent)) {
                self::checkGitBoundary($parent);
            }
            $tracked ??= self::trackedPaths($checkout);
            self::checkTracked($checkout, $relative, $tracked);
            [$ignored] = Native::process(['git', 'check-ignore', '--quiet', '--', $relative], $checkout);
            Native::require($ignored === 0, 'Dependency root is not confirmed ignored: '.$relative);
            Provider::requireConfinedHardLinks(self::inventory($path, $device, $entries));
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
     * Records entry snapshots and yields regular-file stats without following links
     *
     * @phpstan-param array<string,string> $entries
     * @return Generator<string, array{dev: int, ino: int, nlink: int}>
     */
    private static function inventory(string $path, int $device, array &$entries): Generator
    {
        $stat = self::entry($path, $device);
        $entries[$path] = self::identity($stat);
        $kind = $stat['mode'] & 0170000;
        if ($kind === 0100000) {
            yield $path => $stat;
        } elseif ($kind === self::DIRECTORY) {
            Native::require(realpath($path) === $path, 'Dependency directory is aliased: '.$path);
            $names = scandir($path);
            Native::require($names !== false, 'Cannot inspect dependency directory: '.$path);
            self::checkGitBoundary($path);
            foreach ($names as $name) {
                if ($name !== '.' && $name !== '..') {
                    yield from self::inventory($path.'/'.$name, $device, $entries);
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
    private static function directory(string $path, int $device): string
    {
        $stat = self::entry($path, $device);
        Native::require(
            ($stat['mode'] & 0170000) === self::DIRECTORY && realpath($path) === $path,
            'Dependency root ancestor is aliased or not a directory: '.$path
        );
        self::checkSpelling($path);

        return self::identity($stat);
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
     * Reads and qualifies entry metadata without opening files or following links
     *
     * @return array{dev: int, ino: int, mode: int, nlink: int, mtime: int, ctime: int, size: int}
     */
    private static function entry(string $path, int $device): array
    {
        clearstatcache(true);
        $fileStat = @lstat($path);
        Native::require(
            is_array($fileStat) && $fileStat['uid'] === posix_getuid() && $fileStat['dev'] === $device
            && realpath(dirname($path)) === dirname($path),
            'Dependency entry changed or has an alias, foreign owner or filesystem: '.$path
        );
        $kind = $fileStat['mode'] & 0170000;
        Native::require(
            $kind === self::DIRECTORY || $kind === 0100000 || ($kind === 0120000 && $fileStat['nlink'] === 1),
            'Special or hard-linked symlink dependency entry retained: '.$path
        );

        return $fileStat;
    }

    /**
     * Records the comparison fields for the pre-removal inventory recheck
     *
     * @param array{ino: int, mode: int, nlink: int, mtime: int, ctime: int, size: int} $stat
     */
    private static function identity(array $stat): string
    {
        $kind = $stat['mode'] & 0170000;
        $identity = $kind.':'.$stat['ino'].':'.$stat['mode'];
        if ($kind === self::DIRECTORY) {
            // Our own unlinks change directory timestamps and link counts.
            return $identity;
        }

        return $identity.':'.$stat['mtime'].':'.$stat['ctime'].':'.$stat['size'].':'.$stat['nlink'];
    }
}
