<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Worktree;

use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Host\HostId;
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
        private WorktreeId $id,
        private Checkout $checkout,
        private string $rootLocator,
        private string $relativePath,
        private string $worktreePath,
        private string $worktreeIdentity,
        private string $approvalIdentity,
        private bool $designated = false,
        private ?string $directoryIdentity = null
    ) {
    }

    /**
     * Allows an unclaimed Checkout observation or reuse by the link being reconfirmed
     */
    public static function canReuseCheckoutObservation(?self $reconfirmed, ?CheckoutId $recorded): bool
    {
        // Supersession releases paths, not the recorded common-directory observation.
        return $recorded === null || ($reconfirmed !== null && $recorded->equals($reconfirmed->checkout->getId()));
    }

    /**
     * Checks for independent objects at the retained primary location during the same verified activation
     */
    public function canBeReplacedBy(CheckoutEvidence $evidence): bool
    {
        $current = $evidence->getContinuity();

        return !$this->checkout->isSuperseded() && $current !== null && !$evidence->hasMarker()
            && $this->rootLocator === $evidence->getRootLocator() && $this->relativePath === $evidence->getWorktree()
            && $this->approvalIdentity === $evidence->getApprovalIdentity()
            && $this->worktreePath === $current->getWorktreePath()
            && $this->checkout->getCommonPath() === $current->getCommonPath()
            && $this->checkout->getCommonPath() === $this->worktreePath.'/.git'
            && $evidence->getCanonicalCommonDirectory() === $evidence->getAdminDirectory()
            && $this->checkout->getCommonIdentity() !== $current->getCommonIdentity()
            && $this->worktreeIdentity !== $current->getWorktreeIdentity();
    }

    /**
     * Checks that the retained Worktree belongs to the candidate Host
     */
    public function requireHost(HostId $hostId): void
    {
        if (!$this->checkout->getHostId()->equals($hostId)) {
            throw new ProjectConflict('checkout_relink_refused');
        }
    }

    /**
     * Updates an observed move or the same location in a newly verified activation
     */
    public function reconfirm(CheckoutEvidence $evidence, bool $oldLocationUnavailable): self
    {
        $current = $evidence->getContinuity();
        if (
            $this->checkout->isSuperseded() || $current === null || $evidence->hasMarker()
            || $this->matches($evidence)
        ) {
            throw new ProjectConflict('checkout_relink_refused');
        }
        $sameActivation = $this->approvalIdentity === $evidence->getApprovalIdentity();
        $sameLocations = $this->checkout->getCommonPath() === $current->getCommonPath()
            && $this->worktreePath === $current->getWorktreePath();
        $sameCheckout = $this->checkout->getCommonIdentity() === $current->getCommonIdentity();
        $sameWorktree = $this->worktreeIdentity === $current->getWorktreeIdentity()
            || ($this->checkout->getCommonPath() === $this->worktreePath.'/.git'
                && $current->getCommonPath() === $current->getWorktreePath().'/.git'
                && $evidence->getCanonicalCommonDirectory() === $evidence->getAdminDirectory());
        $qualifiedMove = $sameActivation && !$sameLocations && $sameCheckout && $sameWorktree
            && $oldLocationUnavailable && $this->directoryIdentity !== null
            && $this->directoryIdentity === $current->getDirectoryIdentity();
        // For a primary Worktree, the composite observation already covers the common directory.
        $qualifiedRemount = !$sameActivation && $sameLocations
            && $this->worktreeIdentity === $current->getWorktreeIdentity()
            && ($evidence->getCanonicalCommonDirectory() === $evidence->getAdminDirectory()
                || ($this->checkout->getCommonDirectoryIdentity() !== null
                    && $this->checkout->getCommonDirectoryIdentity() === $current->getCommonDirectoryIdentity()));
        if (!$qualifiedMove && !$qualifiedRemount) {
            throw new ProjectConflict('checkout_relink_refused');
        }

        return new self(
            $this->id,
            $this->checkout->reconfirm($current),
            $evidence->getRootLocator(),
            $evidence->getWorktree(),
            $current->getWorktreePath(),
            $current->getWorktreeIdentity(),
            $evidence->getApprovalIdentity(),
            $this->designated,
            $current->getDirectoryIdentity()
        );
    }

    /**
     * Allows an unclaimed Worktree observation or reuse by this same Worktree
     */
    public function canReuseWorktreeObservation(?WorktreeId $recorded): bool
    {
        return $recorded === null || $recorded->equals($this->id);
    }

    /**
     * Checks current access and refuses observable drift from the confirmed link
     */
    public function matches(?CheckoutEvidence $evidence): bool
    {
        return !$this->checkout->isSuperseded() && $evidence?->getContinuity() !== null && !$evidence->hasMarker()
            && $evidence->getRootLocator() === $this->rootLocator && $evidence->getWorktree() === $this->relativePath
            && $evidence->getApprovalIdentity() === $this->approvalIdentity
            && $evidence->getContinuity()->getCommonPath() === $this->checkout->getCommonPath()
            && $evidence->getContinuity()->getCommonIdentity() === $this->checkout->getCommonIdentity()
            && $evidence->getContinuity()->getWorktreePath() === $this->worktreePath
            && $evidence->getContinuity()->getWorktreeIdentity() === $this->worktreeIdentity;
    }

    /**
     * Returns the id
     */
    public function getId(): WorktreeId
    {
        return $this->id;
    }

    /**
     * Returns the checkout
     */
    public function getCheckout(): Checkout
    {
        return $this->checkout;
    }

    /**
     * Returns the root locator
     */
    public function getRootLocator(): string
    {
        return $this->rootLocator;
    }

    /**
     * Returns the relative path
     */
    public function getRelativePath(): string
    {
        return $this->relativePath;
    }

    /**
     * Returns the worktree path
     */
    public function getWorktreePath(): string
    {
        return $this->worktreePath;
    }

    /**
     * Returns the worktree identity
     */
    public function getWorktreeIdentity(): string
    {
        return $this->worktreeIdentity;
    }

    /**
     * Returns the approval identity
     */
    public function getApprovalIdentity(): string
    {
        return $this->approvalIdentity;
    }

    /**
     * Returns the designated
     */
    public function isDesignated(): bool
    {
        return $this->designated;
    }

    /**
     * Returns the directory identity
     */
    public function getDirectoryIdentity(): ?string
    {
        return $this->directoryIdentity;
    }

    /**
     * Returns the ordered facts used in v1 relink confirmation signatures
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return [
            'id'                => $this->id,
            'checkout'          => $this->checkout,
            'rootLocator'       => $this->rootLocator,
            'relativePath'      => $this->relativePath,
            'worktreePath'      => $this->worktreePath,
            'worktreeIdentity'  => $this->worktreeIdentity,
            'approvalIdentity'  => $this->approvalIdentity,
            'designated'        => $this->designated,
            'directoryIdentity' => $this->directoryIdentity
        ];
    }
}
