<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project;

use App\Domain\Workspace\Project\ProjectId;

/**
 * Interface ProjectReferenceOwner
 *
 * Supplies a Project reference check from an installed downstream owner
 */
interface ProjectReferenceOwner
{
    /**
     * Checks authoritative nonterminal state; new references must lock the Project before checking active state
     */
    public function hasNonterminalReferences(ProjectId $id): bool;
}
