<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;

/**
 * Class InspectCheckoutLink
 *
 * Observes approved locations and compares source claims for an admitted Project
 */
final readonly class InspectCheckoutLink
{
    /**
     * Constructs InspectCheckoutLink
     */
    public function __construct(
        private ProjectRepository $projectRepository,
        private HostRepository $hostRepository,
        private CheckoutObserver $checkoutObserver
    ) {
    }

    /**
     * Returns approved-root-relative evidence without changing registration or Git
     */
    public function preview(
        WorkspaceId $workspaceId,
        ProjectId $projectId,
        HostId $hostId,
        string $rootLocator,
        string $relativePath
    ): CheckoutLinkPreview {
        $project = $this->projectRepository->getById($workspaceId, $projectId);
        if ($project === null) {
            throw new ResourceNotFound();
        }
        $host = $this->hostRepository->findInitial();
        if ($host === null || !$host->id->equals($hostId) || !$host->workspaceId->equals($workspaceId)) {
            return new CheckoutLinkPreview('host_unavailable');
        }
        if (
            !preg_match('/\Aroot:[a-z][a-z0-9-]{0,31}\z/', $rootLocator) || strlen($relativePath) > 4096
            || preg_match('/[\p{C}\\\\]/u', $relativePath) !== 0
            || ($relativePath !== '' && array_intersect(explode('/', $relativePath), ['', '.', '..']) !== [])
        ) {
            return new CheckoutLinkPreview('invalid_location');
        }
        try {
            $evidence = $this->checkoutObserver->observe($hostId, $rootLocator, $relativePath);
        } catch (ProjectInputRejected) {
            return new CheckoutLinkPreview('unsupported_evidence');
        }
        if ($evidence === null || $evidence->rootLocator !== $rootLocator || $evidence->worktree !== $relativePath) {
            return new CheckoutLinkPreview('observation_unavailable');
        }

        $reason = 'existing_marker_requires_reconciliation';
        if (!$evidence->hasMarker) {
            $reason = $this->matchSources($project, $evidence)->value;
        }

        return new CheckoutLinkPreview(
            $reason,
            $evidence->rootLocator,
            $evidence->worktree,
            $evidence->commonDirectory,
            $evidence->availableLinkedWorktrees,
            $evidence->unavailableLinkedWorktrees,
            $evidence->headKind
        );
    }

    /**
     * Checks current source claims without exposing the other claimant
     */
    private function matchSources(Project $project, CheckoutEvidence $evidence): CheckoutSourceMatch
    {
        $sourceMatch = CheckoutSourceMatch::NO_MATCH;
        $selectedSources = array_map(
            static fn(SourceDescriptor $source): string => $source->key(),
            $project->sources->all()
        );
        foreach ($evidence->sources as $source) {
            if (in_array($source->key(), $selectedSources, true)) {
                $sourceMatch = CheckoutSourceMatch::SELECTED_PROJECT;
            } elseif ($this->projectRepository->hasActiveSource($project->workspaceId, $source)) {
                return CheckoutSourceMatch::OTHER_PROJECT;
            }
        }

        return $sourceMatch;
    }
}
