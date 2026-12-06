<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Host\HostId;

/**
 * Interface CheckoutObserver
 *
 * Observes physical checkout evidence without writing, discovering authority or running repository code
 */
interface CheckoutObserver
{
    /**
     * Returns qualified checkout evidence or an unavailable result
     *
     * Verify the actual approved mount, canonical containment and ownership of the selected worktree,
     * Git admin/common directories, config targets and reported available worktrees. Refuse unqualified
     * shapes, includes, alternate object stores, ambiguous paths or incomplete reads.
     * Resolve relative paths only beneath the named approved mount; never open out-of-root worktrees.
     */
    public function observe(HostId $hostId, string $rootLocator, string $relativePath): ?CheckoutEvidence;
}
