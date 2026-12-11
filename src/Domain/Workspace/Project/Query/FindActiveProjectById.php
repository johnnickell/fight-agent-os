<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project\Query;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class FindActiveProjectById
 *
 * Finds an active Project in the given Workspace
 */
final readonly class FindActiveProjectById implements Query
{
    /**
     * Constructs FindActiveProjectById
     */
    public function __construct(private WorkspaceId $workspaceId, private ProjectId $projectId)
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

    /**
     * Returns the Workspace ID
     */
    public function getWorkspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    /**
     * Returns the Project ID
     */
    public function getProjectId(): ProjectId
    {
        return $this->projectId;
    }
}
