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
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public WayfinderMapId $mapId,
        public PlanningActor $actor,
        public WayfinderMapSlug $slug,
        public WayfinderMapContent $content,
        public ?MessageId $correlationId = null,
        public ?string $requestCorrelationId = null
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
            'slug'                   => $this->slug->value,
            'destination'            => $this->content->destination,
            'done_condition'         => $this->content->doneCondition,
            'correlation_id'         => $this->correlationId?->toString(),
            'request_correlation_id' => $this->requestCorrelationId
        ];
    }
}
