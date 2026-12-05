<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class CheckoutLinkConfirmationSubject
 *
 * Identifies one admitted human's native proposal in a Project
 */
final readonly class CheckoutLinkConfirmationSubject
{
    /**
     * Constructs CheckoutLinkConfirmationSubject
     */
    public function __construct(
        public WorkspaceId $workspace,
        public ProjectId $project,
        public UserId $actor,
        public CheckoutLinkOperationId $operation
    ) {
    }

    /**
     * Restores the private command or query subject
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            WorkspaceId::fromString($data['workspace_id']),
            ProjectId::fromString($data['project_id']),
            UserId::fromString($data['actor_id']),
            CheckoutLinkOperationId::fromString($data['operation_id'])
        );
    }

    /**
     * Encodes the private command or query subject
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'workspace_id' => $this->workspace->toString(),
            'project_id'   => $this->project->toString(),
            'actor_id'     => $this->actor->toString(),
            'operation_id' => $this->operation->toString()
        ];
    }
}
