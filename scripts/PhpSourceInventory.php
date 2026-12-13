<?php

declare(strict_types=1);

namespace Tooling\Build;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Class PhpSourceInventory
 *
 * Enumerates local source read by the PHP checks without walking generated output
 */
final class PhpSourceInventory
{
    private const array ROOTS = ['bootstrap', 'config', 'database/migrations', 'public', 'scripts', 'src', 'tests',
        'cli-config.php', 'deptrac.php', 'migrations.php', 'rector.php'];

    /**
     * Lists actual source files regardless of Git ignore rules
     *
     * @return list<string>
     */
    public static function paths(string $root, bool $syntaxOnly = false): array
    {
        $paths = [];
        foreach (self::ROOTS as $path) {
            $absolutePath = $root.'/'.$path;
            if (is_file($absolutePath)) {
                $paths[] = $path;
                continue;
            }
            if (is_link($absolutePath)) {
                throw new RuntimeException('Aliased PHP source root '.$path);
            }
            if (!is_dir($absolutePath)) {
                if ($syntaxOnly || file_exists($absolutePath)) {
                    throw new RuntimeException('Cannot read PHP source root '.$path);
                }
                continue;
            }
            $entries = new RecursiveDirectoryIterator($absolutePath, FilesystemIterator::SKIP_DOTS);
            $source = new RecursiveCallbackFilterIterator(
                $entries,
                static fn (SplFileInfo $entry): bool => $entry->getPathname() !== $root.'/public/build'
            );
            foreach (new RecursiveIteratorIterator($source) as $entry) {
                if ($entry->isFile() && (!$syntaxOnly || $entry->getExtension() === 'php')) {
                    $paths[] = substr($entry->getPathname(), strlen($root) + 1);
                }
            }
        }
        sort($paths, SORT_STRING);

        return $paths;
    }
}
