<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Worktree;

use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Project\ProjectConflict;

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
        public bool $designated = false,
        public ?string $directoryIdentity = null
    ) {
    }

    /**
     * Checks for independent objects at the retained primary location during the same verified activation
     */
    public function canBeReplacedBy(CheckoutEvidence $evidence): bool
    {
        $current = $evidence->continuity;

        return !$this->checkout->superseded && $current !== null && !$evidence->hasMarker
            && $this->rootLocator === $evidence->rootLocator && $this->relativePath === $evidence->worktree
            && $this->approvalIdentity === $evidence->approvalIdentity
            && $this->worktreePath === $current->worktreePath && $this->checkout->commonPath === $current->commonPath
            && $this->checkout->commonPath === $this->worktreePath.'/.git'
            && $evidence->canonicalCommonDirectory === $evidence->adminDirectory
            && $this->checkout->commonIdentity !== $current->commonIdentity
            && $this->worktreeIdentity !== $current->worktreeIdentity;
    }

    /**
     * Updates an observed move or the same location in a newly verified activation
     */
    public function reconfirm(CheckoutEvidence $evidence, bool $oldLocationUnavailable): self
    {
        $current = $evidence->continuity;
        if ($this->checkout->superseded || $current === null || $evidence->hasMarker || $this->matches($evidence)) {
            throw new ProjectConflict('checkout_relink_refused');
        }
        $sameActivation = $this->approvalIdentity === $evidence->approvalIdentity;
        $sameLocations = $this->checkout->commonPath === $current->commonPath
            && $this->worktreePath === $current->worktreePath;
        $sameCheckout = $this->checkout->commonIdentity === $current->commonIdentity;
        $sameWorktree = $this->worktreeIdentity === $current->worktreeIdentity
            || ($this->checkout->commonPath === $this->worktreePath.'/.git'
                && $current->commonPath === $current->worktreePath.'/.git'
                && $evidence->canonicalCommonDirectory === $evidence->adminDirectory);
        $qualifiedMove = $sameActivation && !$sameLocations && $sameCheckout && $sameWorktree
            && $oldLocationUnavailable && $this->directoryIdentity !== null
            && $this->directoryIdentity === $current->directoryIdentity;
        // For a primary Worktree, the composite observation already covers the common directory.
        $qualifiedRemount = !$sameActivation && $sameLocations
            && $this->worktreeIdentity === $current->worktreeIdentity
            && ($evidence->canonicalCommonDirectory === $evidence->adminDirectory
                || ($this->checkout->commonDirectoryIdentity !== null
                    && $this->checkout->commonDirectoryIdentity === $current->commonDirectoryIdentity));
        if (!$qualifiedMove && !$qualifiedRemount) {
            throw new ProjectConflict('checkout_relink_refused');
        }

        return new self(
            $this->id,
            $this->checkout->reconfirm($current),
            $evidence->rootLocator,
            $evidence->worktree,
            $current->worktreePath,
            $current->worktreeIdentity,
            $evidence->approvalIdentity,
            $this->designated,
            $current->directoryIdentity
        );
    }

    /**
     * Checks current access and refuses observable drift from the confirmed link
     */
    public function matches(?CheckoutEvidence $evidence): bool
    {
        return !$this->checkout->superseded && $evidence?->continuity !== null && !$evidence->hasMarker
            && $evidence->rootLocator === $this->rootLocator && $evidence->worktree === $this->relativePath
            && $evidence->approvalIdentity === $this->approvalIdentity
            && $evidence->continuity->commonPath === $this->checkout->commonPath
            && $evidence->continuity->commonIdentity === $this->checkout->commonIdentity
            && $evidence->continuity->worktreePath === $this->worktreePath
            && $evidence->continuity->worktreeIdentity === $this->worktreeIdentity;
    }
}
