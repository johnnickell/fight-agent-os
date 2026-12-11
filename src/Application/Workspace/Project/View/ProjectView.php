<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project\View;

use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectLifecycle;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class ProjectView
 *
 * Projects safe immutable current facts, not an HTTP response or physical availability
 */
final readonly class ProjectView
{
    /**
     * Constructs ProjectView
     *
     * @phpstan-param list<SourceDescriptor> $equivalentSources
     */
    private function __construct(
        private ProjectId $projectId,
        private WorkspaceId $workspaceId,
        private string $displayName,
        private string $slug,
        private ?SourceDescriptor $primarySource,
        private array $equivalentSources,
        private UserId $createdBy,
        private UserId $updatedBy,
        private DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
        private int $metadataRevision,
        private int $sourceRevision,
        private int $lifecycleRevision,
        private ProjectLifecycle $lifecycle,
        private ?SourceDescriptor $upstreamSource,
        private ?ProjectConflicts $restoreConflicts
    ) {
    }

    /**
     * Projects validated current Project facts without a transport representation
     */
    public static function fromProject(Project $project, ?ProjectConflicts $restoreConflicts = null): self
    {
        $sources = $project->getSources();

        return new self(
            $project->getId(),
            $project->getWorkspaceId(),
            $project->getDisplayName(),
            $project->getSlug(),
            $sources->getPrimary(),
            $sources->getEquivalent(),
            $project->getCreatedBy(),
            $project->getUpdatedBy(),
            $project->getCreatedAt(),
            $project->getUpdatedAt(),
            $project->getMetadataRevision(),
            $project->getSourceRevision(),
            $project->getLifecycleRevision(),
            $project->getLifecycle(),
            $sources->getUpstream(),
            $restoreConflicts
        );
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
     * Returns the display name
     */
    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    /**
     * Returns the slug
     */
    public function getSlug(): string
    {
        return $this->slug;
    }

    /**
     * Returns the primary source
     */
    public function getPrimarySource(): ?SourceDescriptor
    {
        return $this->primarySource;
    }

    /**
     * Returns the equivalent sources
     *
     * @return list<SourceDescriptor>
     */
    public function getEquivalentSources(): array
    {
        return $this->equivalentSources;
    }

    /**
     * Returns the created by
     */
    public function getCreatedBy(): UserId
    {
        return $this->createdBy;
    }

    /**
     * Returns the updated by
     */
    public function getUpdatedBy(): UserId
    {
        return $this->updatedBy;
    }

    /**
     * Returns the created at
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the updated at
     */
    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Returns the metadata revision
     */
    public function getMetadataRevision(): int
    {
        return $this->metadataRevision;
    }

    /**
     * Returns the source revision
     */
    public function getSourceRevision(): int
    {
        return $this->sourceRevision;
    }

    /**
     * Returns the lifecycle revision
     */
    public function getLifecycleRevision(): int
    {
        return $this->lifecycleRevision;
    }

    /**
     * Returns the lifecycle
     */
    public function getLifecycle(): ProjectLifecycle
    {
        return $this->lifecycle;
    }

    /**
     * Returns the upstream source
     */
    public function getUpstreamSource(): ?SourceDescriptor
    {
        return $this->upstreamSource;
    }

    /**
     * Returns the restore conflicts
     */
    public function getRestoreConflicts(): ?ProjectConflicts
    {
        return $this->restoreConflicts;
    }
}
