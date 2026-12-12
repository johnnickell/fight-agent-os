<?php

declare(strict_types=1);

namespace App\Application\Installation\View;

use DateTimeImmutable;

/**
 * Class InstallationCapabilitiesView
 *
 * Reports the finite versioned installation observations, not operational authority
 */
final readonly class InstallationCapabilitiesView
{
    public const int VERSION = 1;

    /**
     * Constructs InstallationCapabilitiesView
     *
     * @phpstan-param list<CapabilityView> $capabilities
     */
    public function __construct(private DateTimeImmutable $reportedAt, private array $capabilities)
    {
    }

    /**
     * Returns when the report was assembled
     */
    public function reportedAt(): DateTimeImmutable
    {
        return $this->reportedAt;
    }

    /**
     * Returns the capability observations in report order
     *
     * @return list<CapabilityView>
     */
    public function capabilities(): array
    {
        return $this->capabilities;
    }
}
