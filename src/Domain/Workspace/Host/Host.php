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
        public HostId $id,
        public WorkspaceId $workspaceId,
        public DateTimeImmutable $enrolledAt,
        public int $revision = 1
    ) {
    }
}
