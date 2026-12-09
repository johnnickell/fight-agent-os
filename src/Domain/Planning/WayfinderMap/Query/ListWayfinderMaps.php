<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap\Query;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Repository\Pagination;

/**
 * Class ListWayfinderMaps
 */
final readonly class ListWayfinderMaps implements Query
{
    /**
     * Constructs ListWayfinderMaps
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private Pagination $pagination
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
            Pagination::strict($data['page'], $data['per_page'], $data['orderings'])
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
            'page'         => $this->pagination->page(),
            'per_page'     => $this->pagination->perPage(),
            'orderings'    => $this->pagination->orderings()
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
     * Returns the pagination
     */
    public function getPagination(): Pagination
    {
        return $this->pagination;
    }
}
