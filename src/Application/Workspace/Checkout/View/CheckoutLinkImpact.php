<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\View;

use App\Domain\Workspace\Worktree\Worktree;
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
        private WorktreeId $worktreeId,
        private string $rootLocator,
        private string $relativePath,
        private string $availabilityAfter,
        private bool $designated
    ) {
    }

    /**
     * Describes the shared impact without transferring designation or claiming sibling access
     *
     * @phpstan-param list<Worktree> $worktrees
     *
     * @return list<self>
     */
    public static function forTransition(Worktree $selected, ?Worktree $reconfirmed, array $worktrees): array
    {
        $impact = [];
        foreach ($worktrees as $worktree) {
            if (!$worktree->getCheckout()->getId()->equals($selected->getCheckout()->getId())) {
                continue;
            }
            $isReconfirmed = $reconfirmed !== null && $worktree->getId()->equals($reconfirmed->getId());
            $locator = $isReconfirmed ? $reconfirmed : $worktree;
            $availability = match (true) {
                $isReconfirmed => 'available',
                $reconfirmed === null => 'unavailable',
                $worktree->getRootLocator() === $reconfirmed->getRootLocator()
                    && $worktree->getApprovalIdentity() !== $reconfirmed->getApprovalIdentity() => 'unavailable',
                default => 'unverified'
            };
            $impact[] = new self(
                $worktree->getId(),
                $locator->getRootLocator(),
                $locator->getRelativePath(),
                $availability,
                $worktree->isDesignated()
            );
        }

        return $impact;
    }

    /**
     * Returns the worktree id
     */
    public function getWorktreeId(): WorktreeId
    {
        return $this->worktreeId;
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
     * Returns the availability after
     */
    public function getAvailabilityAfter(): string
    {
        return $this->availabilityAfter;
    }

    /**
     * Returns the designated
     */
    public function isDesignated(): bool
    {
        return $this->designated;
    }
}
