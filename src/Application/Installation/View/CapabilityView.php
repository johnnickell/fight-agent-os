<?php

declare(strict_types=1);

namespace App\Application\Installation\View;

use App\Application\Installation\Capability;
use App\Application\Installation\CapabilityReading;
use DateTimeImmutable;

/**
 * Class CapabilityView
 *
 * Identifies and timestamps one safe capability reading
 */
final readonly class CapabilityView
{
    /**
     * Constructs CapabilityView
     */
    public function __construct(
        public Capability $capability,
        public CapabilityReading $reading,
        public DateTimeImmutable $observedAt,
        public bool $stale
    ) {
    }
}
