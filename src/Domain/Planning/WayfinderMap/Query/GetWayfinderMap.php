<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap\Query;

use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Query\Query;
use InvalidArgumentException;

/**
 * Class GetWayfinderMap
 */
final readonly class GetWayfinderMap implements Query
{
    /**
     * Constructs GetWayfinderMap
     */
    public function __construct(
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public WayfinderMapId $mapId,
        public int $offset = 0
    ) {
        if ($offset < 0) {
            throw new InvalidArgumentException('Wayfinder offset cannot be negative.');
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
            WayfinderMapId::fromString($data['map_id']),
            $data['offset']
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
            'map_id'       => $this->mapId->toString(),
            'offset'       => $this->offset
        ];
    }
}
