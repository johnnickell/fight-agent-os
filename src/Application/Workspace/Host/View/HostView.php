<?php

declare(strict_types=1);

namespace App\Application\Workspace\Host\View;

use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;

/**
 * Class HostView
 *
 * Shows recorded enrollment, not actual filesystem availability
 */
final readonly class HostView
{
    /**
     * Constructs HostView
     */
    public function __construct(
        private HostId $id,
        private WorkspaceId $workspaceId,
        private DateTimeImmutable $enrolledAt,
        private int $revision
    ) {
    }

    /**
     * Returns the id
     */
    public function getId(): HostId
    {
        return $this->id;
    }

    /**
     * Returns the workspace id
     */
    public function getWorkspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    /**
     * Returns the enrolled at
     */
    public function getEnrolledAt(): DateTimeImmutable
    {
        return $this->enrolledAt;
    }

    /**
     * Returns the revision
     */
    public function getRevision(): int
    {
        return $this->revision;
    }
}
