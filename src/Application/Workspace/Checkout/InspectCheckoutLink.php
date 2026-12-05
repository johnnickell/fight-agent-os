<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\Worktree;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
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
        private CheckoutObserver $checkoutObserver,
        private ?CheckoutLinkConfirmation $confirmation = null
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
        string $relativePath,
        ?UserId $actorId = null
    ): CheckoutLinkPreview {
        [$reason, $project, $host, $evidence] = $this->inspect(
            $workspaceId,
            $projectId,
            $hostId,
            $rootLocator,
            $relativePath
        );
        $token = null;
        if (
            $reason === CheckoutSourceMatch::SELECTED_PROJECT->value
            && $evidence?->continuity !== null && $host !== null && $actorId !== null
        ) {
            $token = $this->confirmation?->issue($actorId, $project, $host, $evidence);
        }

        if ($reason === CheckoutSourceMatch::SELECTED_PROJECT->value && $actorId !== null && $token === null) {
            $reason = 'identity_unverified';
        }

        return new CheckoutLinkPreview(
            $reason,
            $evidence?->rootLocator,
            $evidence?->worktree,
            $evidence?->commonDirectory,
            $evidence->availableLinkedWorktrees ?? 0,
            $evidence->unavailableLinkedWorktrees ?? 0,
            $evidence?->headKind,
            $token
        );
    }

    /**
     * Checks a fresh observation of an admitted proposal and compares its exact consent
     *
     * @return array{Project, Host, CheckoutEvidence}
     */
    public function confirm(LinkCheckout $proposal): array
    {
        [$reason, $project, $host, $evidence] = $this->inspect(
            $proposal->workspaceId,
            $proposal->projectId,
            $proposal->hostId,
            $proposal->rootLocator,
            $proposal->relativePath
        );
        if (
            $reason !== CheckoutSourceMatch::SELECTED_PROJECT->value || $host === null
            || $evidence?->continuity === null || $this->confirmation === null
        ) {
            throw new ProjectConflict('checkout_confirmation');
        }
        $this->confirmation->require($proposal->confirmation, $proposal->actorId, $project, $host, $evidence);

        return [$project, $host, $evidence];
    }

    /**
     * Reports current access only when the same linked object and acceptable source are observed
     */
    public function available(Worktree $worktree): ?CheckoutEvidence
    {
        [$reason, , , $evidence] = $this->inspect(
            $worktree->checkout->workspaceId,
            $worktree->checkout->projectId,
            $worktree->checkout->hostId,
            $worktree->rootLocator,
            $worktree->relativePath
        );

        if ($reason !== CheckoutSourceMatch::SELECTED_PROJECT->value || !$worktree->matches($evidence)) {
            return null;
        }

        return $evidence;
    }

    /**
     * Reads evidence without issuing or refreshing consent
     *
     * @return array{string, Project, ?Host, ?CheckoutEvidence}
     */
    private function inspect(
        WorkspaceId $workspaceId,
        ProjectId $projectId,
        HostId $hostId,
        string $rootLocator,
        string $relativePath
    ): array {
        $project = $this->projectRepository->getById($workspaceId, $projectId);
        if ($project === null) {
            throw new ResourceNotFound();
        }
        $host = $this->hostRepository->findInitial();
        if ($host === null || !$host->id->equals($hostId) || !$host->workspaceId->equals($workspaceId)) {
            return ['host_unavailable', $project, null, null];
        }
        if (
            !preg_match('/\Aroot:[a-z][a-z0-9-]{0,31}\z/', $rootLocator) || strlen($relativePath) > 4096
            || preg_match('/[\p{C}\\\\]/u', $relativePath) !== 0
            || ($relativePath !== '' && array_intersect(explode('/', $relativePath), ['', '.', '..']) !== [])
        ) {
            return ['invalid_location', $project, $host, null];
        }
        try {
            $evidence = $this->checkoutObserver->observe($hostId, $rootLocator, $relativePath);
        } catch (ProjectInputRejected) {
            return ['unsupported_evidence', $project, $host, null];
        }
        if ($evidence === null || $evidence->rootLocator !== $rootLocator || $evidence->worktree !== $relativePath) {
            return ['observation_unavailable', $project, $host, null];
        }

        $reason = 'existing_marker_requires_reconciliation';
        if (!$evidence->hasMarker) {
            $reason = $this->matchSources($project, $evidence)->value;
        }

        return [$reason, $project, $host, $evidence];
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
