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
        private UserId $actorId,
        private DateTimeImmutable $at,
        private int $beforeRevision,
        private int $afterRevision,
        private ProjectLifecycle|ProjectSources $before,
        private ProjectLifecycle|ProjectSources $after,
        private ?SourceChangeReason $reason = null
    ) {
    }

    /**
     * Returns the actor ID
     */
    public function getActorId(): UserId
    {
        return $this->actorId;
    }

    /**
     * Returns when the change happened
     */
    public function getAt(): DateTimeImmutable
    {
        return $this->at;
    }

    /**
     * Returns the before revision
     */
    public function getBeforeRevision(): int
    {
        return $this->beforeRevision;
    }

    /**
     * Returns the after revision
     */
    public function getAfterRevision(): int
    {
        return $this->afterRevision;
    }

    /**
     * Returns the state before the change
     */
    public function getBefore(): ProjectLifecycle|ProjectSources
    {
        return $this->before;
    }

    /**
     * Returns the state after the change
     */
    public function getAfter(): ProjectLifecycle|ProjectSources
    {
        return $this->after;
    }

    /**
     * Returns the reason
     */
    public function getReason(): ?SourceChangeReason
    {
        return $this->reason;
    }
}
