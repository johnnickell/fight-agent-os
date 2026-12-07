<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project\Query;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class ListProjectHistory
 *
 * Reads a bounded page of the retained source and lifecycle history
 */
final readonly class ListProjectHistory implements Query
{
    /**
     * Constructs ListProjectHistory
     *
     * Validates the page independently of the entry adapter
     */
    public function __construct(
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public int $offset = 0,
        public int $limit = 25
    ) {
        if ($offset < 0 || $offset > 100000 || $limit < 1 || $limit > 100) {
            throw new ProjectInputRejected();
        }
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(
            WorkspaceId::fromString($data['workspace_id']),
            ProjectId::fromString($data['project_id']),
            $data['offset'],
            $data['limit']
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
            'offset'       => $this->offset,
            'limit'        => $this->limit
        ];
    }
}
