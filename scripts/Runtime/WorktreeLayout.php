<?php

declare(strict_types=1);

namespace Fight\Runtime;

use FilesystemIterator;
use SplFileInfo;

/**
 * Class WorktreeLayout
 *
 * Describes this repository's registered source and generated runtime locations
 */
final class WorktreeLayout
{
    /**
     * Derives the repository-scoped sibling workspace
     */
    public static function external(string $main): string
    {
        return dirname($main).'/.worktrees/'.basename($main);
    }

    /**
     * Resolves the source root for a fresh allocation using the target's declared layout
     */
    public static function allocationRoot(string $main, string $target): string
    {
        $marker = $target.'/.config/fight-worktree-layout';
        self::check(dirname($marker));
        if (!Native::exists($marker)) {
            return $main.'/.runs/worktrees';
        }
        Native::require(
            !is_link($marker) && is_file($marker) && filesize($marker) === strlen("sibling-v1\n")
            && Native::read($marker) === "sibling-v1\n",
            'Invalid worktree layout declaration: '.$marker
        );

        return self::external($main).'/source';
    }

    /**
     * Lists the current and former native slots for one QA-purpose ref
     *
     * @return list<string>
     */
    public static function qaSlots(string $main, string $task, string $oid): array
    {
        $slug = 'qa-'.$task.'-'.$oid;

        return [
            $main.'/.runs/worktrees/'.$slug,
            dirname($main).'/.worktrees/'.$slug,
            self::external($main).'/source/'.$slug
        ];
    }

    /**
     * Checks for a single source slot, not an arbitrary descendant of a shared prefix
     */
    public static function slot(string $checkout, string $root): bool
    {
        return dirname($checkout) === $root && basename($checkout) !== '.' && basename($checkout) !== '..';
    }

    /**
     * Checks an exact canonical directory or an unoccupied prospective path
     */
    public static function check(string $path): void
    {
        Native::require(Native::canonical($path) === $path, 'Aliased worktree/runtime path: '.$path);
        for ($current = $path; $current !== dirname($current); $current = dirname($current)) {
            Native::require(
                !is_link($current) && (!Native::exists($current) || is_dir($current)),
                'Aliased or non-directory worktree/runtime path: '.$current
            );
        }
    }

    /**
     * Reads physical directory identity or proves absence through the original path
     *
     * @return array{int,int}|null
     */
    public static function directoryIdentity(string $path, string $kind): ?array
    {
        clearstatcache(true);
        $info = @lstat($path);
        if ($info === false) {
            // Only ENOENT proves traversal reached a missing component.
            Native::require(
                !posix_access($path) && posix_get_last_error() === 2,
                $kind.' visibility unavailable: '.$path
            );

            return null;
        }
        Native::require(($info['mode'] & 0170000) === 0040000, $kind.' is not a directory: '.$path);

        return [$info['dev'], $info['ino']];
    }

    /**
     * Requires a fresh absence check of the canonical original source path
     */
    public static function requireSourceAbsent(string $checkout): void
    {
        self::check($checkout);
        Native::require(
            self::directoryIdentity($checkout, 'Original source path') === null,
            'Unregistered original source path retained: '.$checkout
        );
    }

    /**
     * Returns both state roots; existing legacy state or cache pins the legacy layout
     *
     * @return array{string,string}
     */
    public static function roots(string $main): array
    {
        return [$main.'/var/worktrees', self::external($main).'/runtime'];
    }

    /**
     * Resolves one state path without migrating or modifying either candidate
     */
    public static function state(string $main, string $checkout, string $project): string
    {
        [$legacy, $external] = self::roots($main);
        $old = $legacy.'/'.$project;
        $new = $external.'/'.$project;
        $cache = $main.'/.runs/compose/'.$project;
        foreach ([$old, $new, $cache] as $path) {
            self::check($path);
        }
        $oldPresent = Native::exists($old) || Native::exists($cache);
        $newPresent = Native::exists($new);
        Native::require(!$oldPresent || !$newPresent, 'Competing runtime state: '.$old.' (or '.$cache.') and '.$new);
        $externalSource = self::slot($checkout, self::external($main).'/source');
        Native::require(
            !$newPresent || $externalSource,
            'External runtime has no matching external source slot: '.$new
        );

        return $externalSource && !$oldPresent ? $new : $old;
    }

    /**
     * Returns locator files in both reserved state roots
     *
     * Discovery skips unsafe directories; exact selection still validates their paths
     *
     * @phpstan-param list<string>|null $projects
     * @return list<string>
     */
    public static function locators(string $main, ?array $projects = null, bool $discover = false): array
    {
        $result = [];
        foreach (self::roots($main) as $root) {
            self::check($root);
            if (!is_dir($root)) {
                continue;
            }
            if ($projects !== null) {
                foreach ($projects as $project) {
                    $directory = $root.'/'.$project;
                    self::check($directory);
                    if (Native::exists($directory.'/locator.json')) {
                        $result[] = $directory.'/locator.json';
                    }
                }
                continue;
            }
            foreach (new FilesystemIterator($root) as $entry) {
                Native::require($entry instanceof SplFileInfo, 'Cannot inspect runtime locator root: '.$root);
                if (preg_match('/^fight-wt-[a-f0-9]{12}$/D', $entry->getFilename()) !== 1) {
                    continue;
                }
                $directory = $entry->getPathname();
                if (!$discover) {
                    self::check($directory);
                } elseif ($entry->isLink() || !$entry->isDir()) {
                    continue;
                }
                $locator = $directory.'/locator.json';
                if (Native::exists($locator)) {
                    $result[] = $locator;
                }
            }
        }

        return $result;
    }
}
