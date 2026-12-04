<?php

declare(strict_types=1);

namespace App\Application\Installation;

use InvalidArgumentException;

/**
 * Class CapabilityReading
 *
 * Carries a safe probe result without raw supplier output
 */
final readonly class CapabilityReading
{
    /**
     * Constructs CapabilityReading
     *
     * @phpstan-param list<ApprovedRootCapability> $roots
     */
    public function __construct(
        public CapabilityReason $reason,
        public ?CapabilityVersion $version = null,
        public array $roots = []
    ) {
        if (count($roots) > 16) {
            throw new InvalidArgumentException('Too many approved roots.');
        }
    }
}
