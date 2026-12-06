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
        public HostId $id,
        public WorkspaceId $workspaceId,
        public DateTimeImmutable $enrolledAt,
        public int $revision
    ) {
    }
}
