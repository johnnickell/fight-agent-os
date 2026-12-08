<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Worktree;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;

/**
 * Interface WorktreeRepository
 *
 * Collects Worktree roots without owning transactions
 */
interface WorktreeRepository
{
    /**
     * Finds the exact linked Worktree for the Project
     */
    public function get(ProjectId $projectId, WorktreeId $worktreeId): ?Worktree;

    /**
     * Finds the retained working-directory claim on the Host, excluding released history
     */
    public function locationClaimant(HostId $hostId, string $worktreePath): ?WorktreeId;

    /**
     * Finds a retained working-directory observation within one Checkout
     */
    public function observed(CheckoutId $checkoutId, string $worktreeIdentity): ?WorktreeId;

    /**
     * Lists the Project's linked Worktrees and their parent Checkouts
     *
     * @return list<Worktree>
     */
    public function forProject(ProjectId $projectId): array;

    /**
     * Adds a Worktree only when its location and observation are not already claimed
     *
     * The caller advances the Project revision and verifies the Checkout in the same transaction.
     */
    public function add(Worktree $worktree): void;

    /**
     * Updates the designated Worktree, replacing any prior choice in the same transaction
     */
    public function designate(Worktree $worktree): void;

    /**
     * Updates one confirmed locator without changing designation or identity
     */
    public function relink(Worktree $worktree): void;

    /**
     * Releases live location claims without removing the superseded Checkout's Worktrees or designation
     */
    public function releaseLocations(CheckoutId $checkoutId): void;
}
