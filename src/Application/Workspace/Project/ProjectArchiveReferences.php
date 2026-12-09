<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project;

use App\Domain\Workspace\Project\ProjectId;

/**
 * Class ProjectArchiveReferences
 *
 * Checks the installed owners for nonterminal references while the Project row is locked
 */
final readonly class ProjectArchiveReferences
{
    /**
     * Constructs ProjectArchiveReferences
     *
     * Accepts reference checks from installed owners only
     *
     * @phpstan-param list<ProjectReferenceOwner> $owners
     */
    public function __construct(private array $owners)
    {
    }

    /**
     * Reports whether an owner must quiesce retained work before archival
     */
    public function hasOpen(ProjectId $id): bool
    {
        foreach ($this->owners as $owner) {
            if ($owner->hasNonterminalReferences($id)) {
                return true;
            }
        }

        return false;
    }
}
