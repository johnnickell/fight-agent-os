<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project;

use App\Domain\Workspace\Workspace\WorkspaceId;

/**
 * Interface ProjectRepository
 *
 * Collects Project roots and answers bounded active-claim membership without transaction ownership
 */
interface ProjectRepository
{
    /**
     * Adds a Project and its source claims inside the caller's transaction
     */
    public function add(Project $project): void;

    /**
     * Finds a Project only within the declared Workspace
     */
    public function getById(WorkspaceId $workspaceId, ProjectId $projectId): ?Project;

    /**
     * Reads and locks the Project before changing lifecycle, source or admitting downstream references
     */
    public function lock(WorkspaceId $workspaceId, ProjectId $projectId): ?Project;

    /**
     * Persists a source or lifecycle transition and updates exactly its corresponding claims
     */
    public function saveTransition(Project $before, Project $after): void;

    /**
     * Returns a deterministic bounded slice ordered by creation time then identity
     *
     * @return list<Project>
     */
    public function slice(WorkspaceId $workspaceId, int $offset, int $limit): array;

    /**
     * Checks active slug membership without reserving it
     */
    public function hasActiveSlug(WorkspaceId $workspaceId, string $slug): bool;

    /**
     * Checks canonical active source membership without disclosing the owning Project
     */
    public function hasActiveSource(WorkspaceId $workspaceId, SourceDescriptor $source): bool;

    /**
     * Counts distinct active sources' owners without disclosing their identities
     *
     * @phpstan-param list<SourceDescriptor> $sources
     */
    public function countActiveSourceOwners(
        WorkspaceId $workspaceId,
        array $sources,
        ?ProjectId $excludeProject = null
    ): int;
}
