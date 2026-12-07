<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Worktree\Worktree;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Interface CheckoutLinkAudit
 *
 * Records required audit and initial locator history within the caller's transaction
 */
interface CheckoutLinkAudit
{
    /**
     * Records creation of the Worktree and, on first use, its Checkout
     */
    public function linked(Worktree $worktree, bool $newCheckout, UserId $actorId, DateTimeImmutable $at): void;

    /**
     * Records the explicit Dashboard selection
     */
    public function designated(Worktree $worktree, UserId $actorId, DateTimeImmutable $at): void;

    /**
     * Records the newly confirmed locators without replacing the old history
     */
    public function relinked(Worktree $worktree, UserId $actorId, DateTimeImmutable $at): void;
}
