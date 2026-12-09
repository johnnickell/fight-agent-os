<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\Project;

/**
 * Interface CheckoutRepository
 *
 * Collects Checkout roots and guards concurrent changes to a Project's physical links
 */
interface CheckoutRepository
{
    /**
     * Finds the current claim at a Host common-directory locator
     */
    public function at(HostId $hostId, string $commonPath): ?Checkout;

    /**
     * Finds a retained common-directory observation on the Host, including superseded history
     */
    public function observed(HostId $hostId, string $commonIdentity): ?Checkout;

    /**
     * Adds a Checkout with a unique Host locator and activation-bound common-directory observation
     */
    public function add(Checkout $checkout): void;

    /**
     * Advances the physical revision only for the exact current active Project
     */
    public function advanceProjectRevision(Project $project): void;

    /**
     * Updates one confirmed common-directory locator without releasing the Checkout identity
     */
    public function relink(Checkout $checkout): void;

    /**
     * Releases the superseded common-directory location while retaining its identity and locator
     */
    public function supersede(Checkout $checkout): void;
}
