<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Worktree\Worktree;

/**
 * Class InspectCheckoutLink
 *
 * Checks approved locations without loading or changing registrations
 */
final readonly class InspectCheckoutLink
{
    /**
     * Constructs InspectCheckoutLink
     */
    public function __construct(private CheckoutObserver $checkoutObserver)
    {
    }

    /**
     * Reads approved evidence or explains why it cannot enter source matching
     *
     * @return array{string, ?CheckoutEvidence}|array{null, CheckoutEvidence}
     */
    public function observe(
        Project $project,
        ?Host $host,
        HostId $hostId,
        string $rootLocator,
        string $relativePath
    ): array {
        if (!$project->isActive()) {
            return ['project_archived', null];
        }
        if (
            $host === null || !$host->getId()->equals($hostId)
            || !$host->getWorkspaceId()->equals($project->getWorkspaceId())
        ) {
            return ['host_unavailable', null];
        }
        if (
            !preg_match('/\Aroot:[a-z][a-z0-9-]{0,31}\z/', $rootLocator) || strlen($relativePath) > 4096
            || preg_match('/[\p{C}\\\\]/u', $relativePath) !== 0
            || ($relativePath !== '' && array_intersect(explode('/', $relativePath), ['', '.', '..']) !== [])
        ) {
            return ['invalid_location', null];
        }
        try {
            $evidence = $this->checkoutObserver->observe($hostId, $rootLocator, $relativePath);
        } catch (ProjectInputRejected) {
            return ['unsupported_evidence', null];
        }
        if (
            $evidence === null || $evidence->getRootLocator() !== $rootLocator
            || $evidence->getWorktree() !== $relativePath
        ) {
            return ['observation_unavailable', null];
        }

        return [$evidence->hasMarker() ? 'existing_marker_requires_reconciliation' : null, $evidence];
    }

    /**
     * Checks whether an observed move leaves its prior location unavailable
     */
    public function priorLocationUnavailable(
        Project $project,
        Worktree $existing,
        CheckoutEvidence $candidate,
        Host $host
    ): bool {
        $oldLocationUnavailable = false;
        if (
            $candidate->getRootLocator() !== $existing->getRootLocator()
            || $candidate->getWorktree() !== $existing->getRelativePath()
        ) {
            [$reason] = $this->observe(
                $project,
                $host,
                $host->getId(),
                $existing->getRootLocator(),
                $existing->getRelativePath()
            );
            $oldLocationUnavailable = $reason === 'observation_unavailable';
        }

        return $oldLocationUnavailable;
    }
}
