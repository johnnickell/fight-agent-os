<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Host\Query;

use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class FindInitialHost
 *
 * Requests current enrollment state without creating a record or granting physical access
 */
final readonly class FindInitialHost implements Query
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
