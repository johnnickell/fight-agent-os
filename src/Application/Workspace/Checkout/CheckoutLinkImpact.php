<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Worktree\WorktreeId;

/**
 * Class CheckoutLinkImpact
 *
 * Describes what the proposal does to one Worktree on the selected Checkout
 */
final readonly class CheckoutLinkImpact
{
    /**
     * Constructs CheckoutLinkImpact
     *
     * @phpstan-param 'available'|'unavailable'|'unverified' $availabilityAfter
     */
    public function __construct(
        public WorktreeId $worktreeId,
        public string $rootLocator,
        public string $relativePath,
        public string $availabilityAfter,
        public bool $designated
    ) {
    }
}
