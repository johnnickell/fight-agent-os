<?php

declare(strict_types=1);

namespace App\Domain\Messaging;

use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class RedactedCommandAttempt
 *
 * Identifies the attempted operation without carrying its private inputs
 */
final readonly class RedactedCommandAttempt implements Command
{
    /**
     * Constructs RedactedCommandAttempt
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
