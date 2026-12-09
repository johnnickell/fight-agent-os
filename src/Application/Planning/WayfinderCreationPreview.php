<?php

declare(strict_types=1);

namespace App\Application\Planning;

/**
 * Class WayfinderCreationPreview
 *
 * Reports present eligibility without reserving an identity, slug or reference
 */
final readonly class WayfinderCreationPreview
{
    /**
     * Constructs WayfinderCreationPreview
     */
    public function __construct(private bool $eligible)
    {
    }

    /**
     * Reports whether creation is currently eligible
     */
    public function isEligible(): bool
    {
        return $this->eligible;
    }
}
