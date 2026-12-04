<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Event;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Event\Event;

/**
 * Class CheckoutLinked
 *
 * Announces that the first Checkout link committed
 */
final readonly class CheckoutLinked implements Event
{
    /**
     * Constructs CheckoutLinked
     *
     * Identifies the committed Checkout and exact operation
     */
    public function __construct(
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public HostId $hostId,
        public CheckoutId $checkoutId,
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
            ProjectId::fromString($data['project_id']),
            HostId::fromString($data['host_id']),
            CheckoutId::fromString($data['checkout_id']),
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
            'project_id'   => $this->projectId->toString(),
            'host_id'      => $this->hostId->toString(),
            'checkout_id'  => $this->checkoutId->toString(),
            'operation_id' => $this->operationId->toString()
        ];
    }
}
