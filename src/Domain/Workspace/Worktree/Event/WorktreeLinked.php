<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Worktree\Event;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\Common\Domain\Messaging\Event\Event;

/**
 * Class WorktreeLinked
 *
 * Reports a newly committed Worktree within its Checkout
 */
final readonly class WorktreeLinked implements Event
{
    /**
     * Constructs WorktreeLinked
     *
     * Receives the committed IDs
     */
    public function __construct(private CheckoutId $checkoutId, private WorktreeId $worktreeId)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(CheckoutId::fromString($data['checkout_id']), WorktreeId::fromString($data['worktree_id']));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['checkout_id' => $this->checkoutId->toString(), 'worktree_id' => $this->worktreeId->toString()];
    }
}
