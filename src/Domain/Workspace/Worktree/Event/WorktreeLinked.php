<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Worktree\Event;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\Common\Domain\Messaging\Event\Event;

/**
 * Class WorktreeLinked
 *
 * Announces that the first Worktree link committed
 */
final readonly class WorktreeLinked implements Event
{
    /**
     * Constructs WorktreeLinked
     *
     * Identifies the committed Worktree, its Checkout and exact operation
     */
    public function __construct(
        public WorkspaceId $workspaceId,
        public CheckoutId $checkoutId,
        public WorktreeId $worktreeId,
        public CheckoutLinkOperationId $operationId
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(
            WorkspaceId::fromString($data['workspace_id']),
            CheckoutId::fromString($data['checkout_id']),
            WorktreeId::fromString($data['worktree_id']),
            CheckoutLinkOperationId::fromString($data['operation_id'])
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'workspace_id' => $this->workspaceId->toString(),
            'checkout_id'  => $this->checkoutId->toString(),
            'worktree_id'  => $this->worktreeId->toString(),
            'operation_id' => $this->operationId->toString()
        ];
    }
}
