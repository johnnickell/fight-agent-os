<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project;

use App\Application\Workspace\Project\View\ProjectChange;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\SourceChangeReason;
use App\Domain\Workspace\Workspace\WorkspaceId;

/**
 * Interface ProjectChangeAudit
 *
 * Records retained Project changes on the same transaction as the new facts
 */
interface ProjectChangeAudit
{
    /**
     * Records a lifecycle or source change with revisions and actor attribution
     */
    public function record(Project $before, Project $after, ?SourceChangeReason $reason = null): void;

    /**
     * Reads the retained source and lifecycle transitions in reverse chronological order
     *
     * @return list<ProjectChange>
     */
    public function slice(WorkspaceId $workspaceId, ProjectId $projectId, int $offset, int $limit): array;
}
