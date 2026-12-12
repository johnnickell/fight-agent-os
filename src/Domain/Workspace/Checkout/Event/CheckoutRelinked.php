<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Event;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Project\ProjectId;
use Fight\Common\Domain\Messaging\Event\Event;

/**
 * Class CheckoutRelinked
 *
 * Reports a committed physical link change without minting a Checkout identity
 */
final readonly class CheckoutRelinked implements Event
{
    /**
     * Constructs CheckoutRelinked
     *
     * Receives the committed IDs
     */
    public function __construct(private ProjectId $projectId, private CheckoutId $checkoutId)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(ProjectId::fromString($data['project_id']), CheckoutId::fromString($data['checkout_id']));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['project_id' => $this->projectId->toString(), 'checkout_id' => $this->checkoutId->toString()];
    }
}
