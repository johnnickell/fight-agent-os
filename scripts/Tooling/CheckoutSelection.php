<?php

declare(strict_types=1);

namespace Fight\Tooling;

use Fight\Runtime\Native;

/**
 * Class CheckoutSelection
 *
 * Resolves worktrees through native Git registration, not guessed directories
 */
final class CheckoutSelection
{
    /**
     * Verifies that the primary registration belongs to the invoking checkout
     */
    public static function main(string $root, string $main): string
    {
        $common = static fn (string $path): string => Native::text([
            'git', 'rev-parse', '--path-format=absolute', '--git-common-dir'
        ], $path);
        Native::require(
            realpath($main) === $main && $common($root) === $common($main)
            && Native::text(['git', 'rev-parse', '--show-toplevel'], $main) === $main,
            'Canonical checkout belongs to a different Git repository'
        );

        return $main;
    }

    /**
     * Resolves a selector from exact registered and owner-qualified recovery candidates
     *
     * @phpstan-param list<array{path:string,branch:string}> $entries
     * @return array{path:string,branch:string}|null
     */
    public static function match(array $entries, string $selector): ?array
    {
        $matches = array_values(array_filter($entries, static fn (array $entry): bool => in_array(
            $selector,
            [$entry['path'], $entry['branch'], basename($entry['path'])],
            true
        ) || (preg_match('/^task-\d{5}$/D', $selector) === 1
            && ($entry['branch'] === 'feature/'.$selector
                || str_starts_with($entry['branch'], 'feature/'.$selector.'-')))));
        Native::require(count($matches) <= 1, 'Ambiguous worktree: '.implode(', ', array_column($matches, 'path')));

        return $matches[0] ?? null;
    }

    /**
     * Derives a branch-independent identity from exact canonical paths
     */
    public static function project(string $prefix, string $main, string $checkout): string
    {
        return $prefix.substr(hash('sha256', $main."\0".$checkout), 0, 12);
    }
}
