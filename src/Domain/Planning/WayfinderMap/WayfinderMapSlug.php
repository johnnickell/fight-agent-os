<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap;

/**
 * Class WayfinderMapSlug
 *
 * Names a map within its Project without identifying its stream
 */
final readonly class WayfinderMapSlug
{
    public string $value;

    /**
     * Constructs WayfinderMapSlug
     *
     * Normalizes a bounded kebab-case slug
     */
    public function __construct(string $value)
    {
        $value = strtolower(trim($value, " \t"));
        if (strlen($value) > 80 || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $value) !== 1) {
            throw new WayfinderMapInputRejected('Invalid Wayfinder map slug.');
        }

        $this->value = $value;
    }
}
