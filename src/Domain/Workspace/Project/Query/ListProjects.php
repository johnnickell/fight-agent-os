<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project\Query;

use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class ListProjects
 */
final readonly class ListProjects implements Query
{
    /**
     * Constructs ListProjects
     */
    public function __construct(private WorkspaceId $workspaceId, private int $offset = 0, private int $limit = 25)
    {
        if ($offset < 0 || $offset > 100000 || $limit < 1 || $limit > 100) {
            throw new ProjectInputRejected();
        }
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(WorkspaceId::fromString($data['workspace_id']), $data['offset'], $data['limit']);
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['workspace_id' => $this->workspaceId->toString(), 'offset' => $this->offset, 'limit' => $this->limit];
    }

    /**
     * Returns the workspace ID
     */
    public function getWorkspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    /**
     * Returns the offset
     */
    public function getOffset(): int
    {
        return $this->offset;
    }

    /**
     * Returns the limit
     */
    public function getLimit(): int
    {
        return $this->limit;
    }
}
