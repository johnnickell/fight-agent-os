<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderTicket\Query;

use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class GetWayfinderTicket
 */
final readonly class GetWayfinderTicket implements Query
{
    /**
     * Constructs GetWayfinderTicket
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private WayfinderTicketId $ticketId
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
            WayfinderTicketId::fromString($data['ticket_id'])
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
            'ticket_id'    => $this->ticketId->toString()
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
     * Returns the ticket ID
     */
    public function getTicketId(): WayfinderTicketId
    {
        return $this->ticketId;
    }
}
