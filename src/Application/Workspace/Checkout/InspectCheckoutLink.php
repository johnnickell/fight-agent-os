<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutContinuity;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Command\RelinkCheckout;
use App\Domain\Workspace\Checkout\Query\ExplainCheckoutMatch;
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
use App\Domain\Workspace\Worktree\WorktreeId;
use App\Domain\Workspace\Worktree\WorktreeRepository;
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
        private ?CheckoutLinkConfirmation $confirmation = null,
        private ?CheckoutRepository $checkoutRepository = null,
        private ?WorktreeRepository $worktreeRepository = null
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
        if (self::matchesSelected($reason) && $evidence?->continuity !== null && $host !== null) {
            if ($this->hasNewLinkClaimConflict($project, $host, $evidence->continuity)) {
                return new CheckoutLinkPreview('physical_claim_conflict');
            }
            if ($actorId !== null) {
                $token = $this->confirmation?->issue($actorId, $project, $host, $evidence);
            }
        }

        if (self::matchesSelected($reason) && $actorId !== null && $token === null) {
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
            !self::matchesSelected($reason) || $host === null
            || $evidence?->continuity === null || $this->confirmation === null
        ) {
            throw new ProjectConflict('checkout_confirmation');
        }
        $this->confirmation->require($proposal->confirmation, $proposal->actorId, $project, $host, $evidence);
        if ($this->hasNewLinkClaimConflict($project, $host, $evidence->continuity)) {
            throw new ProjectConflict('physical_claim_conflict');
        }

        return [$project, $host, $evidence];
    }

    /**
     * Returns a read-only decision without changing durable identity or operational authority
     */
    public function explain(ExplainCheckoutMatch $query): CheckoutMatchView
    {
        [$reason, $project, $host, $evidence] = $this->inspect(
            $query->workspaceId,
            $query->projectId,
            $query->hostId,
            $query->rootLocator,
            $query->relativePath
        );
        if ($host === null || $evidence?->continuity === null) {
            return new CheckoutMatchView(
                'refused',
                self::matchesSelected($reason) ? 'identity_unverified' : $reason,
                'inspect_approved_location',
                $project->checkoutRevision
            );
        }
        $revision = $project->checkoutRevision;
        if ($evidence->hasMarker) {
            return new CheckoutMatchView('refused', $reason, 'inspect_marker_conflict', $revision);
        }
        $worktrees = $this->worktreeRepository?->forProject($project->id) ?? [];
        $target = null;
        foreach ($worktrees as $worktree) {
            if ($worktree->matches($evidence) && self::matchesSelected($reason)) {
                if ($query->worktreeId === null || $worktree->id->equals($query->worktreeId)) {
                    return new CheckoutMatchView(
                        'automatic',
                        'existing_link_matches',
                        'use_existing_link',
                        $revision,
                        $worktree->checkout->id,
                        $worktree->id
                    );
                }

                return new CheckoutMatchView('refused', 'worktree_already_linked', 'inspect_existing_link', $revision);
            }
            if ($query->worktreeId !== null && $worktree->id->equals($query->worktreeId)) {
                $target = $worktree;
            }
        }
        if ($query->worktreeId !== null && $target === null) {
            throw new ResourceNotFound();
        }
        $continuity = $evidence->continuity;
        $claimed = $this->checkoutRepository?->at($host->id, $continuity->commonPath);
        $observed = null;
        if ($target === null && $claimed?->commonIdentity !== $continuity->commonIdentity) {
            $observed = $this->checkoutRepository?->observed($host->id, $continuity->commonIdentity);
        }
        if (
            ($claimed !== null && !$claimed->projectId->equals($project->id))
            || ($observed !== null && !$observed->projectId->equals($project->id))
            || ($target !== null && $this->hasRelinkClaimConflict($target, $host, $continuity, $claimed))
        ) {
            return new CheckoutMatchView('refused', 'physical_claim_conflict', 'inspect_registration', $revision);
        }
        if (!self::matchesSelected($reason)) {
            $missing = $evidence->sources === [];
            if ($target !== null || $claimed !== null || $observed !== null) {
                $reason = $missing ? 'linked_source_missing' : 'linked_source_changed_or_conflicting';
            } elseif ($missing) {
                $reason = 'source_missing';
            } elseif (
                $reason === CheckoutSourceMatch::OTHER_PROJECT->value
                && $this->projectRepository->countActiveSourceOwners($project->workspaceId, $evidence->sources) > 1
            ) {
                $reason = 'multiple_active_source_matches';
            }

            return new CheckoutMatchView('confirmation_required', $reason, 'review_source_and_selection', $revision);
        }
        if ($target !== null) {
            $replace = $target->checkout->hostId->equals($host->id) && $target->canBeReplacedBy($evidence);
            $reconfirmed = null;
            if ($replace) {
                $reason = 'replacement_checkout_candidate';
            } else {
                try {
                    $reconfirmed = $this->qualifyRelink($target, $evidence, $host);
                } catch (ProjectConflict) {
                    return new CheckoutMatchView(
                        'refused',
                        'relink_identity_unverified',
                        'inspect_locations',
                        $revision
                    );
                }
                $reason = 'mount_reconfirmation_required';
                if ($target->approvalIdentity === $evidence->approvalIdentity) {
                    $reason = 'moved_link';
                }
            }

            if ($this->hasRelinkObservationConflict($host, $continuity, $reconfirmed)) {
                return new CheckoutMatchView('refused', 'physical_claim_conflict', 'inspect_registration', $revision);
            }
            $impact = self::linkImpact($target, $reconfirmed, $worktrees);

            return new CheckoutMatchView(
                'confirmation_required',
                $reason,
                $replace ? 'confirm_replacement' : 'confirm_relink',
                $revision,
                $target->checkout->id,
                $target->id,
                $target->rootLocator,
                $target->relativePath,
                $evidence->rootLocator,
                $evidence->worktree,
                $this->confirmation?->issue($query->actorId, $project, $host, $evidence, $target, $impact),
                $replace ? $impact : [],
                $replace ? [] : $impact
            );
        }
        $claimant = $this->workingPathClaimant($host, $continuity);
        if ($claimed !== null && $claimed->commonIdentity === $continuity->commonIdentity) {
            $linked = $this->worktreeRepository?->observed($claimed->id, $continuity->worktreeIdentity);
            if ($linked === null && $claimant !== null) {
                foreach ($worktrees as $worktree) {
                    if ($claimant->equals($worktree->id) && $worktree->checkout->id->equals($claimed->id)) {
                        $linked = $worktree->id;
                        break;
                    }
                }
            }
            if ($linked !== null && ($claimant === null || $claimant->equals($linked))) {
                return new CheckoutMatchView(
                    'confirmation_required',
                    'existing_worktree_needs_reconciliation',
                    'select_worktree_to_reconcile',
                    $revision,
                    $claimed->id,
                    $linked
                );
            }

            if ($claimant === null) {
                return new CheckoutMatchView(
                    'automatic',
                    'shared_common_directory',
                    'confirm_new_worktree',
                    $revision,
                    $claimed->id
                );
            }
        }
        if ($claimant !== null) {
            return new CheckoutMatchView('refused', 'physical_claim_conflict', 'inspect_registration', $revision);
        }
        if ($claimed !== null) {
            return new CheckoutMatchView(
                'confirmation_required',
                'retained_location_needs_reconciliation',
                'select_worktree_to_reconcile',
                $revision,
                $claimed->id
            );
        }
        if ($observed !== null) {
            if ($observed->superseded) {
                return new CheckoutMatchView('refused', 'checkout_superseded', 'inspect_history', $revision);
            }

            return new CheckoutMatchView(
                'confirmation_required',
                'existing_checkout_observed_at_new_location',
                'select_worktree_to_reconcile',
                $revision,
                $observed->id
            );
        }

        $reason = $worktrees === [] ? 'unique_approved_source' : 'separate_checkout_candidate';
        if ($evidence->sources === []) {
            $reason = 'source_missing_explicit_selection';
        }

        return new CheckoutMatchView(
            'confirmation_required',
            $reason,
            'preview_new_link',
            $revision,
            candidateRoot: $evidence->rootLocator,
            candidatePath: $evidence->worktree
        );
    }

    /**
     * Requires fresh exact consent and revalidates old and candidate observations before a database-only write
     *
     * @return array{Project, Worktree, ?Worktree}
     */
    public function confirmRelink(RelinkCheckout $command): array
    {
        [$reason, $project, $host, $evidence] = $this->inspect(
            $command->workspaceId,
            $command->projectId,
            $command->hostId,
            $command->rootLocator,
            $command->relativePath
        );
        $continuity = $evidence?->continuity;
        if (
            !self::matchesSelected($reason) || $host === null || $evidence === null || $continuity === null
            || $this->confirmation === null || $project->checkoutRevision !== $command->expectedRevision
        ) {
            throw new ProjectConflict('checkout_confirmation');
        }
        $existing = $this->worktreeRepository?->get($project->id, $command->worktreeId) ?? throw new ResourceNotFound();
        $replace = $existing->checkout->hostId->equals($host->id) && $existing->canBeReplacedBy($evidence);
        $reconfirmed = $replace ? null : $this->qualifyRelink($existing, $evidence, $host);
        $impact = self::linkImpact($existing, $reconfirmed, $this->worktreeRepository->forProject($project->id));
        $this->confirmation->require(
            $command->confirmation,
            $command->actorId,
            $project,
            $host,
            $evidence,
            $existing,
            $impact
        );
        $claimed = $this->checkoutRepository?->at($host->id, $continuity->commonPath);
        if (
            $this->hasRelinkClaimConflict($existing, $host, $continuity, $claimed)
            || $this->hasRelinkObservationConflict($host, $continuity, $reconfirmed)
        ) {
            throw new ProjectConflict('physical_claim_conflict');
        }
        if ($reconfirmed !== null) {
            return [$project, $reconfirmed, null];
        }
        $checkout = new Checkout(
            $command->replacementCheckoutId,
            $project->workspaceId,
            $project->id,
            $host->id,
            $continuity->commonPath,
            $continuity->commonIdentity,
            commonDirectoryIdentity: $continuity->commonDirectoryIdentity
        );

        return [$project, new Worktree(
            $command->replacementWorktreeId,
            $checkout,
            $evidence->rootLocator,
            $evidence->worktree,
            $continuity->worktreePath,
            $continuity->worktreeIdentity,
            $evidence->approvalIdentity,
            directoryIdentity: $continuity->directoryIdentity
        ), $existing];
    }

    /**
     * Reports current access only when the link's drift guard and source still match
     */
    public function available(Worktree $worktree): ?CheckoutEvidence
    {
        if ($worktree->checkout->superseded) {
            return null;
        }
        [$reason, , , $evidence] = $this->inspect(
            $worktree->checkout->workspaceId,
            $worktree->checkout->projectId,
            $worktree->checkout->hostId,
            $worktree->rootLocator,
            $worktree->relativePath
        );

        if (!self::matchesSelected($reason) || !$worktree->matches($evidence)) {
            return null;
        }

        return $evidence;
    }

    /**
     * Describes the shared impact without transferring designation or claiming sibling access
     *
     * @phpstan-param list<Worktree> $worktrees
     *
     * @return list<CheckoutLinkImpact>
     */
    private static function linkImpact(Worktree $selected, ?Worktree $reconfirmed, array $worktrees): array
    {
        $impact = [];
        foreach ($worktrees as $worktree) {
            if (!$worktree->checkout->id->equals($selected->checkout->id)) {
                continue;
            }
            $isReconfirmed = $reconfirmed !== null && $worktree->id->equals($reconfirmed->id);
            $locator = $isReconfirmed ? $reconfirmed : $worktree;
            $availability = match (true) {
                $isReconfirmed => 'available',
                $reconfirmed === null => 'unavailable',
                $worktree->rootLocator === $reconfirmed->rootLocator
                    && $worktree->approvalIdentity !== $reconfirmed->approvalIdentity => 'unavailable',
                default => 'unverified'
            };
            $impact[] = new CheckoutLinkImpact(
                $worktree->id,
                $locator->rootLocator,
                $locator->relativePath,
                $availability,
                $worktree->designated
            );
        }

        return $impact;
    }

    /**
     * Checks whether the explicit Project selection permits an exact physical proposal
     */
    private static function matchesSelected(string $reason): bool
    {
        return $reason === CheckoutSourceMatch::SELECTED_PROJECT->value
            || $reason === CheckoutSourceMatch::SOURCE_FREE_SELECTION->value;
    }

    /**
     * Checks retained locations and the observations that can block a new link
     */
    private function hasNewLinkClaimConflict(Project $project, Host $host, CheckoutContinuity $candidate): bool
    {
        $claimed = $this->checkoutRepository?->at($host->id, $candidate->commonPath);
        try {
            $claimed?->requireMatches($project->id, $candidate);
        } catch (ProjectConflict) {
            return true;
        }

        if ($this->workingPathClaimant($host, $candidate) !== null) {
            return true;
        }

        if ($claimed === null) {
            return $this->checkoutRepository?->observed($host->id, $candidate->commonIdentity) !== null;
        }

        return $this->worktreeRepository?->observed($claimed->id, $candidate->worktreeIdentity) !== null;
    }

    /**
     * Checks both destination claims without disclosing other link identities
     */
    private function hasRelinkClaimConflict(
        Worktree $selected,
        Host $host,
        CheckoutContinuity $candidate,
        ?Checkout $claimedCheckout
    ): bool {
        if ($claimedCheckout !== null && !$claimedCheckout->id->equals($selected->checkout->id)) {
            return true;
        }
        $claimant = $this->workingPathClaimant($host, $candidate);

        return $claimant !== null && !$claimant->equals($selected->id);
    }

    /**
     * Checks observation claims for the actual write: a fresh Checkout or updates to the selected links
     */
    private function hasRelinkObservationConflict(
        Host $host,
        CheckoutContinuity $candidate,
        ?Worktree $reconfirmed
    ): bool {
        $observedCheckout = $this->checkoutRepository?->observed($host->id, $candidate->commonIdentity);
        if ($reconfirmed === null) {
            // Supersession releases paths, not the recorded common-directory observation.
            return $observedCheckout !== null;
        }
        $checkoutId = $reconfirmed->checkout->id;
        if ($observedCheckout !== null && !$observedCheckout->id->equals($checkoutId)) {
            return true;
        }
        $observedWorktree = $this->worktreeRepository?->observed($checkoutId, $candidate->worktreeIdentity);

        return $observedWorktree !== null && !$observedWorktree->equals($reconfirmed->id);
    }

    /**
     * Finds the retained working-directory claim independently of the Git common directory
     */
    private function workingPathClaimant(Host $host, CheckoutContinuity $candidate): ?WorktreeId
    {
        return $this->worktreeRepository?->locationClaimant($host->id, $candidate->worktreePath);
    }

    /**
     * Checks both locations and refuses a move if the prior location still gives evidence
     */
    private function qualifyRelink(Worktree $existing, CheckoutEvidence $candidate, Host $host): Worktree
    {
        if (!$existing->checkout->hostId->equals($host->id)) {
            throw new ProjectConflict('checkout_relink_refused');
        }
        $oldLocationUnavailable = false;
        if ($candidate->rootLocator !== $existing->rootLocator || $candidate->worktree !== $existing->relativePath) {
            [$reason] = $this->inspect(
                $existing->checkout->workspaceId,
                $existing->checkout->projectId,
                $host->id,
                $existing->rootLocator,
                $existing->relativePath
            );
            $oldLocationUnavailable = $reason === 'observation_unavailable';
        }

        return $existing->reconfirm($candidate, $oldLocationUnavailable);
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
        if (!$project->isActive()) {
            return ['project_archived', $project, null, null];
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
        if ($evidence->sources === [] && $project->sources->primary === null) {
            return CheckoutSourceMatch::SOURCE_FREE_SELECTION;
        }
        $sourceMatch = CheckoutSourceMatch::NO_MATCH;
        $selectedSources = array_map(
            static fn(SourceDescriptor $source): string => $source->key(),
            $project->sources->all()
        );
        foreach ($evidence->sources as $source) {
            if ($project->sources->upstream?->key() === $source->key()) {
                return CheckoutSourceMatch::FORK_UPSTREAM;
            }
        }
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
