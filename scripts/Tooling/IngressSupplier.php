<?php

declare(strict_types=1);

namespace Fight\Tooling;

use Fight\Runtime\Native;

/**
 * Class IngressSupplier
 *
 * Coordinates exact checkout HTTPS through the original supplier without granting route authority
 */
final class IngressSupplier
{
    /**
     * Resolves an explicit supplier checkout without consulting branch names or a running service
     */
    public static function root(string $source): string
    {
        Native::require(
            realpath($source) === $source && is_dir($source),
            'Select a canonical ingress supplier checkout'
        );
        $entries = Native::registrations($source);
        Native::require($entries !== [], 'Ingress supplier has no native Git registration');

        $root = CheckoutSelection::main($source, $entries[0]['path']);
        $expected = getenv('FIGHT_INGRESS_SUPPLIER');
        Native::require(
            $expected === false || $expected === $root,
            'Ingress executable resolves to a different supplier; use the exact supplier bin/ command'
        );

        return $root;
    }

    /**
     * Requires supplier readiness and an exact-name leaf before deployment, then verifies the live route
     *
     * @phpstan-param callable(): void $ready
     * @phpstan-param callable(): string $selectedLeaf
     * @phpstan-param (callable(string): void)|null $deploy
     * @phpstan-param callable(): void $verifyRoute
     */
    public static function https(
        callable $ready,
        callable $selectedLeaf,
        ?callable $deploy,
        callable $verifyRoute
    ): void {
        $ready();
        $certificate = $selectedLeaf();
        if ($deploy !== null) {
            $deploy($certificate);
        }
        $verifyRoute();
    }

    /**
     * Removes selected leaves only after the project's route and consumer checks permit removal
     *
     * @phpstan-param callable(): void $requireUnused
     * @phpstan-param list<string> $files
     */
    public static function retireLeaf(callable $requireUnused, array $files): void
    {
        $requireUnused();
        foreach ($files as $file) {
            clearstatcache(true, $file);
            Native::require(!is_link($file), 'Aliased ingress leaf/key refused');
            Native::require(!file_exists($file) || (is_file($file) && unlink($file)), 'Cannot remove owned leaf/key');
        }
    }
}
