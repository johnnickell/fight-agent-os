<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Worktree;

use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;

/**
 * Interface WorktreeRepository
 *
 * Collects linked Worktrees in the caller's transaction
 */
interface WorktreeRepository
{
    /**
     * Adds a Worktree belonging to the linked Checkout and reserved operation
     */
    public function addWorktree(Worktree $worktree, CheckoutLinkOperationId $operationId): void;
}
