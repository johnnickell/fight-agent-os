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
        private Capability $capability,
        private CapabilityReading $reading,
        private DateTimeImmutable $observedAt,
        private bool $stale
    ) {
    }

    /**
     * Returns the observed capability
     */
    public function capability(): Capability
    {
        return $this->capability;
    }

    /**
     * Returns the safe probe reading
     */
    public function reading(): CapabilityReading
    {
        return $this->reading;
    }

    /**
     * Returns when the observation started
     */
    public function observedAt(): DateTimeImmutable
    {
        return $this->observedAt;
    }

    /**
     * Reports whether the reading is stale
     */
    public function stale(): bool
    {
        return $this->stale;
    }
}
