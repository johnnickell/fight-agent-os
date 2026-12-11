<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project\Query;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class PreviewProjectSourceChange
 *
 * Previews replacement source claims without changing the Project
 */
final readonly class PreviewProjectSourceChange implements Query
{
    /**
     * Constructs PreviewProjectSourceChange
     *
     * Carries normalized proposed source evidence in Project scope
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private ProjectSources $sources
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
            ProjectSources::fromArray($data['sources'])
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
            'sources'      => $this->sources->toArray()
        ];
    }

    /**
     * Returns the workspace ID
     */
    public function getWorkspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    /**
     * Returns the project ID
     */
    public function getProjectId(): ProjectId
    {
        return $this->projectId;
    }

    /**
     * Returns the sources
     */
    public function getSources(): ProjectSources
    {
        return $this->sources;
    }
}
