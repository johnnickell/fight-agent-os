<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Worktree\WorktreeId;

/**
 * Class ProjectWorktreeView
 *
 * Reports a retained Worktree and only its safe current observations
 */
final readonly class ProjectWorktreeView
{
    /**
     * Constructs ProjectWorktreeView
     */
    public function __construct(
        public CheckoutId $checkoutId,
        public WorktreeId $worktreeId,
        public HostId $hostId,
        public string $rootLocator,
        public string $relativePath,
        public bool $available,
        public bool $superseded,
        public bool $designated,
        public ?string $headKind,
        public ?string $branch
    ) {
    }
}
