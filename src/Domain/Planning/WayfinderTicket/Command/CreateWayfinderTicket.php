<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderTicket\Command;

use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Messaging\MessageId;

/**
 * Class CreateWayfinderTicket
 */
final readonly class CreateWayfinderTicket implements Command
{
    /**
     * Constructs CreateWayfinderTicket
     *
     * Constructs CreateWayfinderTicket with an entry-generated identity but no tentative reference
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private WayfinderMapId $mapId,
        private WayfinderTicketId $ticketId,
        private PlanningActor $actor,
        private WayfinderTicketContent $content,
        private ?MessageId $correlationId = null,
        private ?string $requestCorrelationId = null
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
            WayfinderTicketId::fromString($data['ticket_id']),
            PlanningActor::fromArray($data),
            new WayfinderTicketContent($data['question'], $data['boundary']),
            isset($data['correlation_id']) ? MessageId::fromString($data['correlation_id']) : null,
            $data['request_correlation_id'] ?? null
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return $this->actor->toArray() + [
            'workspace_id'           => $this->workspaceId->toString(),
            'project_id'             => $this->projectId->toString(),
            'map_id'                 => $this->mapId->toString(),
            'ticket_id'              => $this->ticketId->toString(),
            'question'               => $this->content->getQuestion(),
            'boundary'               => $this->content->getBoundary(),
            'correlation_id'         => $this->correlationId?->toString(),
            'request_correlation_id' => $this->requestCorrelationId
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
     * Returns the ticket ID
     */
    public function getTicketId(): WayfinderTicketId
    {
        return $this->ticketId;
    }

    /**
     * Returns the actor
     */
    public function getActor(): PlanningActor
    {
        return $this->actor;
    }

    /**
     * Returns the content
     */
    public function getContent(): WayfinderTicketContent
    {
        return $this->content;
    }

    /**
     * Returns the correlation ID
     */
    public function getCorrelationId(): ?MessageId
    {
        return $this->correlationId;
    }

    /**
     * Returns the request correlation ID
     */
    public function getRequestCorrelationId(): ?string
    {
        return $this->requestCorrelationId;
    }
}
