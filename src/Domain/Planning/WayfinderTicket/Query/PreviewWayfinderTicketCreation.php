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
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private WayfinderMapId $mapId,
        private WayfinderTicketContent $content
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
            'question'     => $this->content->getQuestion(),
            'boundary'     => $this->content->getBoundary()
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
     * Returns the map ID
     */
    public function getMapId(): WayfinderMapId
    {
        return $this->mapId;
    }

    /**
     * Returns the content
     */
    public function getContent(): WayfinderTicketContent
    {
        return $this->content;
    }
}
