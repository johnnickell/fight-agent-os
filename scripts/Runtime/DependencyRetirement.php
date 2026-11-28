<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class DependencyRetirement
 *
 * @phpstan-type Entry array{kind: int, contents: string, inode: int, mode: int}
 */
final class DependencyRetirement
{
    private const int CONSUMER_RECHECK_INTERVAL_NS = 5_000_000_000;
    private const array ROOTS = [
        'client/node_modules',
        'harness/pi/node_modules',
        'harness/pi/vendor/pi-subagents/node_modules',
        'vendor'
    ];
    private const array INPUTS = [
        'client/package.json', 'client/package-lock.json', 'client/.npmrc', 'packages/react/package.json',
        'harness/pi/package.json', 'harness/pi/package-lock.json',
        'harness/pi/vendor/pi-subagents/package.json', 'harness/pi/vendor/pi-subagents/package-lock.json',
        'composer.json', 'composer.lock'
    ];

    /**
     * Removes only entries matching the independently prepared reference install
     *
     * @phpstan-param (callable(): void)|null $recheckSource
     */
    public static function retire(
        Installation $installation,
        ?string $reference = null,
        ?callable $recheckSource = null
    ): void {
        $checkout = $installation->checkout;
        if ($reference !== null) {
            Native::require(
                realpath($reference) === $reference && is_dir($reference)
                && !Native::beneath($reference, $checkout) && !Native::beneath($checkout, $reference),
                'Dependency reference must be a separate canonical directory'
            );
            foreach (self::INPUTS as $input) {
                $path = $reference.'/'.$input;
                Native::require(
                    realpath($path) === $path && is_file($path) && hash_file('sha256', $path) !== false
                    && hash_file('sha256', $path) === hash_file('sha256', $checkout.'/'.$input),
                    'Reference install input differs: '.$input
                );
            }
        }
        $selected = self::selection($checkout, $reference);
        SourceProtection::check($installation, true);
        if ($recheckSource !== null) {
            $recheckSource();
        }
        Native::require($selected === self::selection($checkout, $reference), 'Dependency selection changed');
        foreach (array_keys($selected) as $relative) {
            SourceProtection::checkDependencyEntry($installation->main, $checkout.'/'.$relative);
        }
        $device = self::device($checkout);
        $nextConsumerCheck = 0;
        foreach (array_reverse($selected, true) as $relative => $expected) {
            if (hrtime(true) >= $nextConsumerCheck) {
                SourceProtection::checkConsumers($installation);
                $nextConsumerCheck = hrtime(true) + self::CONSUMER_RECHECK_INTERVAL_NS;
            }
            $path = $checkout.'/'.$relative;
            Native::require(self::entry($path, $device) === $expected, 'Dependency entry changed: '.$relative);
            SourceProtection::checkDependencyEntry($installation->main, $path);
            $removed = $expected['kind'] === 0040000 ? rmdir($path) : unlink($path);
            Native::require($removed, 'Could not remove verified dependency entry: '.$relative);
        }
        printf("Retired %d verified dependency entries\n", count($selected));
    }

    /**
     * Checks all target entries against the reference without following links
     *
     * @return array<string,Entry>
     */
    private static function selection(string $checkout, ?string $reference): array
    {
        $selected = [];
        $device = self::device($checkout);
        foreach (self::ROOTS as $relative) {
            $path = $checkout.'/'.$relative;
            if (!Native::exists($path)) {
                continue;
            }
            Native::require(
                realpath($path) === $path && is_dir($path)
                && Native::text(['git', 'ls-files', '-z', '--', $relative], $checkout) === '',
                'Dependency root is aliased or contains tracked files: '.$relative
            );
            $actual = self::tree($checkout, $relative, $device);
            if (count($actual) > 1) {
                Native::require($reference !== null, 'Dependency contents lack provenance: '.$relative);
                $expectedPath = $reference.'/'.$relative;
                Native::require(
                    realpath($expectedPath) === $expectedPath && is_dir($expectedPath),
                    'Missing canonical reference install: '.$relative
                );
                $expected = self::tree($reference, $relative, self::device($reference));
                foreach ($actual as $name => $entry) {
                    $match = $expected[$name] ?? null;
                    Native::require(
                        $match !== null && $match['kind'] === $entry['kind']
                        && $match['contents'] === $entry['contents'],
                        'Dependency differs from reference: '.$name
                    );
                }
                foreach (array_diff_key($expected, $actual) as $name => $_entry) {
                    throw new \RuntimeException('Dependency is missing relative to reference: '.$name);
                }
            }
            $selected += $actual;
        }
        foreach (Native::ignoredFiles($checkout) as $path) {
            Native::require(isset($selected[$path]), 'Unqualified ignored output remains: '.$path);
        }

        return $selected;
    }

    /**
     * Checks the filesystem identity of a checkout or reference root
     */
    private static function device(string $root): int
    {
        clearstatcache(true);
        $device = lstat($root)['dev'] ?? null;
        Native::require(is_int($device), 'Cannot identify dependency filesystem');

        return $device;
    }

    /**
     * Reads a stable parent-first directory inventory
     *
     * @return array<string,Entry>
     */
    private static function tree(string $root, string $relative, int $device): array
    {
        $path = $root.'/'.$relative;
        $entry = self::entry($path, $device);
        $entries = [$relative => $entry];
        if ($entry['kind'] === 0040000) {
            $names = scandir($path);
            Native::require($names !== false, 'Cannot inspect dependency directory: '.$relative);
            foreach ($names as $name) {
                if ($name !== '.' && $name !== '..') {
                    Native::require($name !== '.git', 'Nested Git metadata retained: '.$relative);
                    $entries += self::tree($root, $relative.'/'.$name, $device);
                }
            }
        }

        return $entries;
    }

    /**
     * Reads an owned entry without traversing symbolic links
     *
     * @return Entry
     */
    private static function entry(string $path, int $device): array
    {
        clearstatcache(true);
        $info = @lstat($path);
        Native::require(
            is_array($info) && $info['uid'] === posix_getuid() && $info['dev'] === $device
            && realpath(dirname($path)) === dirname($path),
            'Dependency entry has an alias, foreign owner or filesystem: '.$path
        );
        $kind = $info['mode'] & 0170000;
        $contents = match ($kind) {
            0040000 => '',
            0120000 => readlink($path),
            0100000 => $info['nlink'] === 1 ? hash_file('sha256', $path) : false,
            default => false,
        };
        Native::require($contents !== false, 'Special, unreadable or hard-linked dependency entry retained: '.$path);

        return ['kind' => $kind, 'contents' => $contents, 'inode' => $info['ino'], 'mode' => $info['mode']];
    }
}
