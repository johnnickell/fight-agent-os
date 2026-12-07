<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project;

use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\SourceChangeReason;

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
}
