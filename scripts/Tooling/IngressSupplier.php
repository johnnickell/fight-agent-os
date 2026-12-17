<?php

declare(strict_types=1);

namespace Fight\Tooling;

use Fight\Runtime\Native;

/**
 * Class IngressSupplier
 *
 * Resolves the supplier's original Git root independently of the consumer's runtime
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

        return CheckoutSelection::main($source, $entries[0]['path']);
    }
}
