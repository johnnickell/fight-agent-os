<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Worktree\WorktreeId;

/**
 * Class CheckoutLinkResult
 *
 * Carries the original linked identities without exposing paths, marker data or current availability
 */
final readonly class CheckoutLinkResult
{
    /**
     * Constructs CheckoutLinkResult
     *
     * Restores the original typed outcome rather than deriving it from current locators
     */
    public function __construct(
        public CheckoutLinkOperationId $operationId,
        public ProjectId $projectId,
        public HostId $hostId,
        public CheckoutId $checkoutId,
        public WorktreeId $worktreeId,
        public int $generation
    ) {
    }
}
