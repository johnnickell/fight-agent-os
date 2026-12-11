<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project;

use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;

/**
 * Class Project
 *
 * Owns one collaboration target and source evidence without physical or execution authority
 */
final readonly class Project
{
    /**
     * Constructs Project
     */
    private function __construct(
        private ProjectId $id,
        private WorkspaceId $workspaceId,
        private ProjectMetadata $metadata,
        private ProjectSources $sources,
        private UserId $createdBy,
        private UserId $updatedBy,
        private DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
        private int $metadataRevision,
        private int $sourceRevision,
        private int $lifecycleRevision,
        private int $checkoutRevision = 1,
        private ProjectLifecycle $lifecycle = ProjectLifecycle::ACTIVE
    ) {
        if (min($metadataRevision, $sourceRevision, $lifecycleRevision, $checkoutRevision) < 1) {
            throw new LogicException('Invalid persisted Project revisions.');
        }
    }

    /**
     * Registers a target with the entry-generated identity and independent revision baselines
     */
    public static function register(
        ProjectId $projectId,
        WorkspaceId $workspaceId,
        ProjectMetadata $metadata,
        ProjectSources $sources,
        UserId $actorId,
        DateTimeImmutable $now
    ): self {
        return new self($projectId, $workspaceId, $metadata, $sources, $actorId, $actorId, $now, $now, 1, 1, 1);
    }

    /**
     * Restores facts without minting identities or overwriting historical authorship
     */
    public static function reconstitute(
        ProjectId $projectId,
        WorkspaceId $workspaceId,
        ProjectMetadata $metadata,
        ProjectSources $sources,
        UserId $createdBy,
        UserId $updatedBy,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        int $metadataRevision,
        int $sourceRevision,
        int $lifecycleRevision,
        int $checkoutRevision = 1,
        ProjectLifecycle $lifecycle = ProjectLifecycle::ACTIVE
    ): self {
        return new self(
            $projectId,
            $workspaceId,
            $metadata,
            $sources,
            $createdBy,
            $updatedBy,
            $createdAt,
            $updatedAt,
            $metadataRevision,
            $sourceRevision,
            $lifecycleRevision,
            $checkoutRevision,
            $lifecycle
        );
    }

    /**
     * Returns the Project identity
     */
    public function getId(): ProjectId
    {
        return $this->id;
    }

    /**
     * Returns the owning Workspace identity
     */
    public function getWorkspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    /**
     * Returns the registered display name
     */
    public function getDisplayName(): string
    {
        return $this->metadata->getDisplayName();
    }

    /**
     * Returns the canonical slug used for Workspace claims
     */
    public function getSlug(): string
    {
        return $this->metadata->getSlug();
    }

    /**
     * Returns the registered source descriptors for reads and current-state mapping
     */
    public function getSources(): ProjectSources
    {
        return $this->sources;
    }

    /**
     * Reports whether the Project claims any source
     */
    public function hasSourceClaims(): bool
    {
        return $this->sources->getPrimary() !== null;
    }

    /**
     * Reports whether the descriptor matches a primary or equivalent source claim
     */
    public function claimsSource(SourceDescriptor $source): bool
    {
        foreach ($this->sources->all() as $claim) {
            if ($claim->key() === $source->key()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reports whether the descriptor is the upstream, which is not a Project claim
     */
    public function matchesUpstream(SourceDescriptor $source): bool
    {
        return $this->sources->getUpstream()?->key() === $source->key();
    }

    /**
     * Returns the registration actor
     */
    public function getCreatedBy(): UserId
    {
        return $this->createdBy;
    }

    /**
     * Returns the actor who last updated the Project
     */
    public function getUpdatedBy(): UserId
    {
        return $this->updatedBy;
    }

    /**
     * Returns the registration time
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the last Project update time
     */
    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Returns the current metadata revision
     */
    public function getMetadataRevision(): int
    {
        return $this->metadataRevision;
    }

    /**
     * Returns the current source revision
     */
    public function getSourceRevision(): int
    {
        return $this->sourceRevision;
    }

    /**
     * Returns the current lifecycle revision
     */
    public function getLifecycleRevision(): int
    {
        return $this->lifecycleRevision;
    }

    /**
     * Returns the current checkout revision
     */
    public function getCheckoutRevision(): int
    {
        return $this->checkoutRevision;
    }

    /**
     * Returns the current lifecycle state
     */
    public function getLifecycle(): ProjectLifecycle
    {
        return $this->lifecycle;
    }

    /**
     * Reports whether this Project can admit new scoped work
     */
    public function isActive(): bool
    {
        return $this->lifecycle === ProjectLifecycle::ACTIVE;
    }

    /**
     * Records archival without discarding source or physical associations
     */
    public function archive(
        int $expectedRevision,
        bool $hasOpenReferences,
        UserId $actorId,
        DateTimeImmutable $now
    ): self {
        if ($hasOpenReferences) {
            throw new ProjectConflict('project_in_use');
        }

        return $this->transition(ProjectLifecycle::ARCHIVED, $expectedRevision, $actorId, $now);
    }

    /**
     * Restores the registration with its original claim set
     */
    public function restore(
        int $expectedRevision,
        int $expectedSourceRevision,
        UserId $actorId,
        DateTimeImmutable $now
    ): self {
        if ($expectedSourceRevision !== $this->sourceRevision) {
            throw new ProjectConflict('source_revision');
        }

        return $this->transition(ProjectLifecycle::ACTIVE, $expectedRevision, $actorId, $now);
    }

    /**
     * Replaces only the approved source descriptors
     */
    public function changeSource(
        ProjectSources $sources,
        int $expectedRevision,
        int $expectedLifecycleRevision,
        UserId $actorId,
        DateTimeImmutable $now
    ): self {
        if ($this->sourceRevision !== $expectedRevision || $this->lifecycleRevision !== $expectedLifecycleRevision) {
            throw new ProjectConflict('source_revision');
        }

        return new self(
            $this->id,
            $this->workspaceId,
            $this->metadata,
            $sources,
            $this->createdBy,
            $actorId,
            $this->createdAt,
            $now,
            $this->metadataRevision,
            $this->sourceRevision + 1,
            $this->lifecycleRevision,
            $this->checkoutRevision,
            $this->lifecycle
        );
    }

    /**
     * Checks expected state and advances only the lifecycle revision
     */
    private function transition(
        ProjectLifecycle $target,
        int $expectedRevision,
        UserId $actorId,
        DateTimeImmutable $now
    ): self {
        if ($expectedRevision !== $this->lifecycleRevision || $target === $this->lifecycle) {
            throw new ProjectConflict('lifecycle_revision');
        }

        return new self(
            $this->id,
            $this->workspaceId,
            $this->metadata,
            $this->sources,
            $this->createdBy,
            $actorId,
            $this->createdAt,
            $now,
            $this->metadataRevision,
            $this->sourceRevision,
            $this->lifecycleRevision + 1,
            $this->checkoutRevision,
            $target
        );
    }
}
