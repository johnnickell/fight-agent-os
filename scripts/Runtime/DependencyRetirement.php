<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class DependencyRetirement
 */
final class DependencyRetirement
{
    private const array INSTALLS = [
        'client/node_modules'                         => '.package-lock.json',
        'harness/pi/node_modules'                     => '.package-lock.json',
        'harness/pi/vendor/pi-subagents/node_modules' => '.package-lock.json',
        'vendor'                                      => 'composer/installed.json'
    ];

    /**
     * Checks the exact roots without following directory aliases
     *
     * @return list<string>
     */
    public static function qualify(string $checkout): array
    {
        $ignored = Native::text(['git', 'ls-files', '-z', '--others', '--ignored', '--exclude-standard'], $checkout);
        foreach (explode("\0", $ignored) as $path) {
            if ($path === '') {
                continue;
            }
            foreach (array_keys(self::INSTALLS) as $relative) {
                if (str_starts_with($path, $relative.'/')) {
                    continue 2;
                }
            }
            throw new \RuntimeException('Unqualified ignored output remains; dependencies retained');
        }
        $qualified = [];
        $device = lstat($checkout)['dev'] ?? null;
        Native::require(is_int($device), 'Cannot identify checkout filesystem');
        foreach (self::INSTALLS as $relative => $marker) {
            $path = $checkout.'/'.$relative;
            if (!Native::exists($path)) {
                continue;
            }
            Native::require(
                realpath($path) === $path && is_dir($path) && !is_link($path)
                && Native::text(['git', 'ls-files', '-z', '--', $relative], $checkout) === '',
                'Dependency path is aliased, missing or contains tracked files: '.$relative
            );
            $receipt = $path.'/'.$marker;
            Native::require(
                realpath($receipt) === $receipt && is_file($receipt),
                'Missing local installer metadata: '.$relative
            );
            $metadata = json_decode((string) file_get_contents($receipt), true, flags: JSON_THROW_ON_ERROR);
            Native::require(
                is_array($metadata) && is_array($metadata['packages'] ?? null),
                'Unqualified installer metadata: '.$relative
            );
            self::checkEntry($path, $device);
            $qualified[] = $path;
        }

        return $qualified;
    }

    /**
     * Checks for foreign ownership, filesystem crossings and unusual entries
     */
    private static function checkEntry(string $path, int $device): void
    {
        clearstatcache(true, $path);
        $info = lstat($path);
        Native::require(
            is_array($info) && $info['uid'] === posix_getuid() && $info['dev'] === $device,
            'Dependency ownership or filesystem is unqualified: '.$path
        );
        $kind = $info['mode'] & 0170000;
        if ($kind === 0040000) {
            foreach (new \FilesystemIterator($path) as $entry) {
                Native::require(
                    $entry instanceof \SplFileInfo && $entry->getFilename() !== '.git',
                    'Nested Git metadata or unknown dependency entry retained'
                );
                self::checkEntry($entry->getPathname(), $device);
            }

            return;
        }
        Native::require(
            $kind === 0120000 || ($kind === 0100000 && $info['nlink'] === 1),
            'Special or hard-linked dependency entry retained: '.$path
        );
    }
}
