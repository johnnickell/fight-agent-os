<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Query;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class ListProjectCheckouts
 *
 * Reads confirmed physical links and current observed availability
 */
final readonly class ListProjectCheckouts implements Query
{
    /**
     * Constructs ListProjectCheckouts
     *
     * Receives the independently admitted Project scope
     */
    public function __construct(public WorkspaceId $workspaceId, public ProjectId $projectId)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(WorkspaceId::fromString($data['workspace_id']), ProjectId::fromString($data['project_id']));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['workspace_id' => $this->workspaceId->toString(), 'project_id' => $this->projectId->toString()];
    }
}
