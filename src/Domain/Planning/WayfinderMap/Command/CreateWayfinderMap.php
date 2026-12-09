<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap\Command;

use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Messaging\MessageId;

/**
 * Class CreateWayfinderMap
 */
final readonly class CreateWayfinderMap implements Command
{
    /**
     * Constructs CreateWayfinderMap
     *
     * Constructs CreateWayfinderMap with an entry-generated identity
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private WayfinderMapId $mapId,
        private PlanningActor $actor,
        private WayfinderMapSlug $slug,
        private WayfinderMapContent $content,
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
            PlanningActor::fromArray($data),
            new WayfinderMapSlug($data['slug']),
            new WayfinderMapContent($data['destination'], $data['done_condition']),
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
            'slug'                   => $this->slug->toString(),
            'destination'            => $this->content->getDestination(),
            'done_condition'         => $this->content->getDoneCondition(),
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
     * Returns the actor
     */
    public function getActor(): PlanningActor
    {
        return $this->actor;
    }

    /**
     * Returns the slug
     */
    public function getSlug(): WayfinderMapSlug
    {
        return $this->slug;
    }

    /**
     * Returns the content
     */
    public function getContent(): WayfinderMapContent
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
