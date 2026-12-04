<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutLinkExecutorId;
use App\Domain\Workspace\Checkout\CheckoutLinkResult;
use App\Domain\Workspace\Worktree\Worktree;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Interface CheckoutLinkCompletionAudit
 *
 * Retains exact first locators, actor attribution and linked revisions in append-only owned history
 */
interface CheckoutLinkCompletionAudit
{
    /**
     * Records first-link history in the same transaction as the linked state and original result
     */
    public function recordCompletion(
        CheckoutLinkResult $result,
        UserId $humanId,
        CheckoutLinkExecutorId $executorId,
        Checkout $checkout,
        Worktree $worktree,
        DateTimeImmutable $now
    ): void;
}
