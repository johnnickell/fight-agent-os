<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project\Command;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class RegisterProject
 *
 * Carries entry-generated identity and trusted attribution, never an original-response request
 */
final readonly class RegisterProject implements Command
{
    /**
     * Constructs RegisterProject
     */
    public function __construct(
        private ProjectId $projectId,
        private WorkspaceId $workspaceId,
        private UserId $actorId,
        private ProjectMetadata $metadata,
        private ProjectSources $sources
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(
            ProjectId::fromString($data['project_id']),
            WorkspaceId::fromString($data['workspace_id']),
            UserId::fromString($data['actor_id']),
            new ProjectMetadata($data['display_name'], $data['slug']),
            new ProjectSources(
                $data['primary_source'] === null ? null : SourceDescriptor::reconstitute($data['primary_source']),
                array_values(array_map(SourceDescriptor::reconstitute(...), $data['equivalent_sources']))
            )
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'project_id'         => $this->projectId->toString(),
            'workspace_id'       => $this->workspaceId->toString(),
            'actor_id'           => $this->actorId->toString(),
            'display_name'       => $this->metadata->getDisplayName(),
            'slug'               => $this->metadata->getSlug(),
            'primary_source'     => $this->sources->getPrimary()?->toArray(),
            'equivalent_sources' => array_map(
                static fn(SourceDescriptor $source): array => $source->toArray(),
                $this->sources->getEquivalent()
            )
        ];
    }

    /**
     * Returns the project ID
     */
    public function getProjectId(): ProjectId
    {
        return $this->projectId;
    }

    /**
     * Returns the workspace ID
     */
    public function getWorkspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    /**
     * Returns the actor ID
     */
    public function getActorId(): UserId
    {
        return $this->actorId;
    }

    /**
     * Returns the metadata
     */
    public function getMetadata(): ProjectMetadata
    {
        return $this->metadata;
    }

    /**
     * Returns the sources
     */
    public function getSources(): ProjectSources
    {
        return $this->sources;
    }
}
