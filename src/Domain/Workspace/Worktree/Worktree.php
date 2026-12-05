<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Worktree;

use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutEvidence;

/**
 * Class Worktree
 *
 * Records one confirmed Worktree and its ordinary Dashboard selection state
 */
final readonly class Worktree
{
    /**
     * Constructs Worktree
     *
     * Receives an identity separate from its current locator and the shared Checkout
     */
    public function __construct(
        public WorktreeId $id,
        public Checkout $checkout,
        public string $rootLocator,
        public string $relativePath,
        public string $worktreePath,
        public string $worktreeIdentity,
        public string $approvalIdentity,
        public bool $designated = false
    ) {
    }

    /**
     * Checks current access to the exact confirmed object, never to a replacement
     */
    public function matches(?CheckoutEvidence $evidence): bool
    {
        return $evidence?->continuity !== null && !$evidence->hasMarker
            && $evidence->rootLocator === $this->rootLocator && $evidence->worktree === $this->relativePath
            && $evidence->approvalIdentity === $this->approvalIdentity
            && $evidence->continuity->commonPath === $this->checkout->commonPath
            && $evidence->continuity->commonIdentity === $this->checkout->commonIdentity
            && $evidence->continuity->worktreePath === $this->worktreePath
            && $evidence->continuity->worktreeIdentity === $this->worktreeIdentity;
    }
}
