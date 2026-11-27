<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class DependencyRetirement
 */
final class DependencyRetirement
{
    private const array ROOTS = [
        'client/node_modules',
        'harness/pi/node_modules',
        'harness/pi/vendor/pi-subagents/node_modules',
        'vendor'
    ];

    /**
     * Removes proven empty dependency roots after checking all source protections
     */
    public static function retire(Installation $installation): void
    {
        $checkout = $installation->checkout;
        $device = lstat($checkout)['dev'] ?? null;
        Native::require(is_int($device), 'Cannot identify checkout filesystem');
        $qualified = [];
        foreach (self::ROOTS as $relative) {
            $path = $checkout.'/'.$relative;
            if (!Native::exists($path)) {
                continue;
            }
            Native::require(
                Native::text(['git', 'ls-files', '-z', '--', $relative], $checkout) === '',
                'Dependency path contains tracked files: '.$relative
            );
            self::checkEmptyRoot($path, $device);
            $qualified[] = $path;
        }
        Native::require(
            Native::text(['git', 'ls-files', '-z', '--others', '--ignored', '--exclude-standard'], $checkout) === '',
            'Unqualified ignored output remains; dependencies retained'
        );
        SourceProtection::check($installation, true);
        foreach ($qualified as $path) {
            self::checkEmptyRoot($path, $device);
            Native::require(rmdir($path), 'Empty dependency root changed or could not be removed: '.$path);
            printf("Retired empty dependency root: %s\n", $path);
        }
    }

    /**
     * Rejects aliases, foreign roots and any contents without proven provenance
     */
    private static function checkEmptyRoot(string $path, int $device): void
    {
        clearstatcache(true);
        $info = @lstat($path);
        Native::require(
            is_array($info) && $info['uid'] === posix_getuid() && $info['dev'] === $device
            && ($info['mode'] & 0170000) === 0040000 && realpath($path) === $path,
            'Dependency path or filesystem is unqualified: '.$path
        );
        Native::require(
            !(new \FilesystemIterator($path))->valid(),
            'Dependency contents lack provenance; nonempty root retained: '.$path
        );
    }
}
