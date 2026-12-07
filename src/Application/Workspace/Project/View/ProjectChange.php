<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project\View;

use App\Domain\Workspace\Project\ProjectLifecycle;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceChangeReason;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class ProjectChange
 *
 * Projects an audited source or lifecycle transition without exposing storage details
 */
final readonly class ProjectChange
{
    /**
     * Constructs ProjectChange
     *
     * Carries the before and after facts, attribution, and relevant revisions
     */
    public function __construct(
        public UserId $actorId,
        public DateTimeImmutable $at,
        public int $beforeRevision,
        public int $afterRevision,
        public ProjectLifecycle|ProjectSources $before,
        public ProjectLifecycle|ProjectSources $after,
        public ?SourceChangeReason $reason = null
    ) {
    }
}
