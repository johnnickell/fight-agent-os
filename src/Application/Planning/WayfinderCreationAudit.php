<?php

declare(strict_types=1);

namespace App\Application\Planning;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Domain\Messaging\Event\EventMessage;

/**
 * Interface WayfinderCreationAudit
 */
interface WayfinderCreationAudit
{
    /**
     * Records the accepted action in the same transaction as its event and constraints
     */
    public function record(WorkspaceId $workspaceId, ProjectId $projectId, EventMessage $creation): void;
}
