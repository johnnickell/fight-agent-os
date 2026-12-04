<?php

declare(strict_types=1);

namespace App\Application\Installation\Query;

use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class GetInstallationCapabilities
 *
 * Requests the safe diagnostics for the current installation
 */
final readonly class GetInstallationCapabilities implements Query
{
    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self();
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [];
    }
}
