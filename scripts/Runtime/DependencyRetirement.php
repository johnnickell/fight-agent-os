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
                    Native::require(
                        self::directory($parent, $device) === ($selection['ancestors'][$parent] ?? $entries[$parent]),
                        'Dependency ancestor changed: '.$parent
                    );
                    if ($parent === $checkout) {
                        break;
                    }
                    $parent = dirname($parent);
                }
                Native::require(self::entry($path, $device) === $expected, 'Dependency entry changed: '.$path);
                Native::require(
                    str_starts_with($expected, self::DIRECTORY.':') ? @rmdir($path) : @unlink($path),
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
            Native::require(
                Native::text(['git', 'ls-files', '-z', '--', $relative], $checkout) === '',
                'Dependency root contains tracked files: '.$relative
            );
            [$ignored] = Native::process(['git', 'check-ignore', '--quiet', '--', $relative], $checkout);
            Native::require($ignored === 0, 'Dependency root is not confirmed ignored: '.$relative);
            self::inventory($path, $device, $entries);
        }

        return ['ancestors' => $ancestors, 'entries' => $entries];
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
            foreach ($names as $name) {
                if ($name !== '.' && $name !== '..') {
                    Native::require($name !== '.git', 'Nested Git metadata retained: '.$path);
                    self::inventory($path.'/'.$name, $device, $entries);
                }
            }
        }
    }

    /**
     * Identifies a real directory and refuses aliases even above a missing install
     */
    private static function directory(string $path, int $device): string
    {
        $entry = self::entry($path, $device);
        Native::require(
            str_starts_with($entry, self::DIRECTORY.':') && realpath($path) === $path,
            'Dependency root ancestor is aliased or not a directory: '.$path
        );

        return $entry;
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
