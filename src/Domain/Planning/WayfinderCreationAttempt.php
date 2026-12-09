<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class WayfinderCreationAttempt
 *
 * Carries only the operation name in a creation failure notification
 */
final readonly class WayfinderCreationAttempt implements Command
{
    /**
     * Constructs WayfinderCreationAttempt
     *
     * Constructs a redacted description of the failed operation
     */
    public function __construct(private string $operation)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self($data['operation']);
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['operation' => $this->operation];
    }
}
