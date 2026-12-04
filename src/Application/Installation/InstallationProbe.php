<?php

declare(strict_types=1);

namespace App\Application\Installation;

/**
 * Interface InstallationProbe
 *
 * Reads one declared capability within a bounded attempt, without corrective effects
 */
interface InstallationProbe
{
    /**
     * Returns one read-only diagnostic result
     */
    public function observe(Capability $capability): CapabilityReading;
}
