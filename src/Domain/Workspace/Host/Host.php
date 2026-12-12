<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Host;

use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;

/**
 * Class Host
 *
 * Represents an enrolled installation identity, not proof of current physical access
 */
final readonly class Host
{
    /**
     * Constructs Host
     */
    public function __construct(
        private HostId $id,
        private WorkspaceId $workspaceId,
        private DateTimeImmutable $enrolledAt,
        private int $revision = 1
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
