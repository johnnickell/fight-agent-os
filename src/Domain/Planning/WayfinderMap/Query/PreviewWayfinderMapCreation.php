<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap\Query;

use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class PreviewWayfinderMapCreation
 */
final readonly class PreviewWayfinderMapCreation implements Query
{
    /**
     * Constructs PreviewWayfinderMapCreation
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private WayfinderMapSlug $slug,
        private WayfinderMapContent $content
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
            new WayfinderMapSlug($data['slug']),
            new WayfinderMapContent($data['destination'], $data['done_condition'])
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'workspace_id'   => $this->workspaceId->toString(),
            'project_id'     => $this->projectId->toString(),
            'slug'           => $this->slug->toString(),
            'destination'    => $this->content->getDestination(),
            'done_condition' => $this->content->getDoneCondition()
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
}
