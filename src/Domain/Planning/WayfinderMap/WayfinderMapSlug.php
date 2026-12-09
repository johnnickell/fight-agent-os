<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap;

use App\Domain\Planning\WayfinderMap\Exception\WayfinderMapInputRejected;
use Fight\Common\Domain\Value\ValueObject;

/**
 * Class WayfinderMapSlug
 *
 * Names a map within its Project without identifying its stream
 */
final readonly class WayfinderMapSlug extends ValueObject
{
    private string $value;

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

    /**
     * @inheritDoc
     */
    public static function fromString(string $value): static
    {
        return new self($value);
    }

    /**
     * @inheritDoc
     */
    public function toString(): string
    {
        return $this->value;
    }
}
