<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderTicket\Query;

use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class PreviewWayfinderTicketCreation
 */
final readonly class PreviewWayfinderTicketCreation implements Query
{
    /**
     * Constructs PreviewWayfinderTicketCreation
     */
    public function __construct(
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public WayfinderMapId $mapId,
        public WayfinderTicketContent $content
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
            WayfinderMapId::fromString($data['map_id']),
            new WayfinderTicketContent($data['question'], $data['boundary'])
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
            'question'     => $this->content->question,
            'boundary'     => $this->content->boundary
        ];
    }
}
