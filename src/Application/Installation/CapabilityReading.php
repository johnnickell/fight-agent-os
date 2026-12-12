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
        private CapabilityReason $reason,
        private ?CapabilityVersion $version = null,
        private array $roots = []
    ) {
        if (count($roots) > 16) {
            throw new InvalidArgumentException('Too many approved roots.');
        }
    }

    /**
     * Returns the reason for the observed state
     */
    public function reason(): CapabilityReason
    {
        return $this->reason;
    }

    /**
     * Returns the observed safe version, if available
     */
    public function version(): ?CapabilityVersion
    {
        return $this->version;
    }

    /**
     * Returns the safe approved-root observations
     *
     * @return list<ApprovedRootCapability>
     */
    public function roots(): array
    {
        return $this->roots;
    }
}
