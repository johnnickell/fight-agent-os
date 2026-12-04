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
    public function __construct(public DateTimeImmutable $reportedAt, public array $capabilities)
    {
    }
}
