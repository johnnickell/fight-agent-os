<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\QueryHandler;

use App\Application\Workspace\Checkout\CheckoutLinkConfirmation;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\View\CheckoutLinkImpact;
use App\Application\Workspace\Checkout\View\CheckoutMatchView;
use App\Domain\Workspace\Checkout\CheckoutContinuity;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\Query\ExplainCheckoutMatch;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class ExplainCheckoutMatchHandler
 */
final readonly class ExplainCheckoutMatchHandler implements QueryHandler
{
    /**
     * Constructs ExplainCheckoutMatchHandler
     */
    public function __construct(
        private InspectCheckoutLink $inspectCheckoutLink,
        private ProjectRepository $projectRepository,
        private HostRepository $hostRepository,
        private CheckoutLinkConfirmation $checkoutLinkConfirmation,
        private CheckoutRepository $checkoutRepository,
        private WorktreeRepository $worktreeRepository
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return ExplainCheckoutMatch::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): CheckoutMatchView
    {
        /** @var ExplainCheckoutMatch $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== ExplainCheckoutMatch::class) {
            throw new InvalidArgumentException('Unexpected checkout preview query.');
        }

        $project = $this->projectRepository->getById(
            $query->getWorkspaceId(),
            $query->getProjectId()
        ) ?? throw new ResourceNotFound();
        $host = $project->isActive() ? $this->hostRepository->findInitial() : null;
        [$reason, $evidence] = $this->inspectCheckoutLink->observe(
            $project,
            $host,
            $query->getHostId(),
            $query->getRootLocator(),
            $query->getRelativePath()
        );
        $reason ??= CheckoutSourceMatch::decide(
            $project,
            $evidence->getSources(),
            $this->projectRepository->countActiveSourceOwners(
                $project->getWorkspaceId(),
                CheckoutSourceMatch::unclaimedSources($project, $evidence->getSources())
            ) > 0
        )->value;
        if ($host === null || $evidence?->getContinuity() === null) {
            return new CheckoutMatchView(
                'refused',
                CheckoutSourceMatch::allowsLink($reason) ? 'identity_unverified' : $reason,
                'inspect_approved_location',
                $project->getCheckoutRevision()
            );
        }
        $revision = $project->getCheckoutRevision();
        if ($evidence->hasMarker()) {
            return new CheckoutMatchView('refused', $reason, 'inspect_marker_conflict', $revision);
        }
        $worktrees = $this->worktreeRepository->forProject($project->getId());
        $target = null;
        foreach ($worktrees as $worktree) {
            if ($worktree->matches($evidence) && CheckoutSourceMatch::allowsLink($reason)) {
                if ($query->getWorktreeId() === null || $worktree->getId()->equals($query->getWorktreeId())) {
                    return new CheckoutMatchView(
                        'automatic',
                        'existing_link_matches',
                        'use_existing_link',
                        $revision,
                        $worktree->getCheckout()->getId(),
                        $worktree->getId()
                    );
                }

                return new CheckoutMatchView('refused', 'worktree_already_linked', 'inspect_existing_link', $revision);
            }
            if ($query->getWorktreeId() !== null && $worktree->getId()->equals($query->getWorktreeId())) {
                $target = $worktree;
            }
        }
        if ($query->getWorktreeId() !== null && $target === null) {
            throw new ResourceNotFound();
        }
        $continuity = $evidence->getContinuity();
        $claimed = $this->checkoutRepository->at($host->getId(), $continuity->getCommonPath());
        $observed = null;
        if ($target === null && $claimed?->getCommonIdentity() !== $continuity->getCommonIdentity()) {
            $observed = $this->checkoutRepository->observed($host->getId(), $continuity->getCommonIdentity());
        }
        if (
            ($claimed !== null && !$claimed->getProjectId()->equals($project->getId()))
            || ($observed !== null && !$observed->getProjectId()->equals($project->getId()))
            || ($target !== null && (
                !$target->acceptsCheckoutClaim($claimed?->getId())
                || !$target->acceptsWorktreeClaim($this->worktreeRepository->locationClaimant(
                    $host->getId(),
                    $continuity->getWorktreePath()
                ))
            ))
        ) {
            return new CheckoutMatchView('refused', 'physical_claim_conflict', 'inspect_registration', $revision);
        }
        if (!CheckoutSourceMatch::allowsLink($reason)) {
            $missing = $evidence->getSources() === [];
            if ($target !== null || $claimed !== null || $observed !== null) {
                $reason = $missing ? 'linked_source_missing' : 'linked_source_changed_or_conflicting';
            } elseif ($missing) {
                $reason = 'source_missing';
            } elseif (
                $reason === CheckoutSourceMatch::OTHER_PROJECT->value
                && $this->projectRepository->countActiveSourceOwners(
                    $project->getWorkspaceId(),
                    $evidence->getSources()
                ) > 1
            ) {
                $reason = 'multiple_active_source_matches';
            }

            return new CheckoutMatchView('confirmation_required', $reason, 'review_source_and_selection', $revision);
        }
        if ($target !== null) {
            $replace = $target->getCheckout()->getHostId()->equals($host->getId())
                && $target->canBeReplacedBy($evidence);
            $reconfirmed = null;
            if ($replace) {
                $reason = 'replacement_checkout_candidate';
            } else {
                try {
                    $target->requireHost($host->getId());
                    $reconfirmed = $target->reconfirm(
                        $evidence,
                        $this->isPriorLocationUnavailable($target, $evidence)
                    );
                } catch (ProjectConflict) {
                    return new CheckoutMatchView(
                        'refused',
                        'relink_identity_unverified',
                        'inspect_locations',
                        $revision
                    );
                }
                $reason = 'mount_reconfirmation_required';
                if ($target->getApprovalIdentity() === $evidence->getApprovalIdentity()) {
                    $reason = 'moved_link';
                }
            }

            if ($this->hasRelinkObservationConflict($host, $continuity, $reconfirmed)) {
                return new CheckoutMatchView('refused', 'physical_claim_conflict', 'inspect_registration', $revision);
            }
            $impact = CheckoutLinkImpact::forTransition($target, $reconfirmed, $worktrees);

            return new CheckoutMatchView(
                'confirmation_required',
                $reason,
                $replace ? 'confirm_replacement' : 'confirm_relink',
                $revision,
                $target->getCheckout()->getId(),
                $target->getId(),
                $target->getRootLocator(),
                $target->getRelativePath(),
                $evidence->getRootLocator(),
                $evidence->getWorktree(),
                $this->checkoutLinkConfirmation->issue(
                    $query->getActorId(),
                    $project,
                    $host,
                    $evidence,
                    $target,
                    $impact
                ),
                $replace ? $impact : [],
                $replace ? [] : $impact
            );
        }
        $claimant = $this->worktreeRepository->locationClaimant($host->getId(), $continuity->getWorktreePath());
        if ($claimed !== null && $claimed->getCommonIdentity() === $continuity->getCommonIdentity()) {
            $linked = $this->worktreeRepository->observed($claimed->getId(), $continuity->getWorktreeIdentity());
            if ($linked === null && $claimant !== null) {
                foreach ($worktrees as $worktree) {
                    if (
                        $claimant->equals($worktree->getId())
                        && $worktree->getCheckout()->getId()->equals($claimed->getId())
                    ) {
                        $linked = $worktree->getId();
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
                    $claimed->getId(),
                    $linked
                );
            }

            if ($claimant === null) {
                return new CheckoutMatchView(
                    'automatic',
                    'shared_common_directory',
                    'confirm_new_worktree',
                    $revision,
                    $claimed->getId()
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
                $claimed->getId()
            );
        }
        if ($observed !== null) {
            if ($observed->isSuperseded()) {
                return new CheckoutMatchView('refused', 'checkout_superseded', 'inspect_history', $revision);
            }

            return new CheckoutMatchView(
                'confirmation_required',
                'existing_checkout_observed_at_new_location',
                'select_worktree_to_reconcile',
                $revision,
                $observed->getId()
            );
        }

        $reason = $worktrees === [] ? 'unique_approved_source' : 'separate_checkout_candidate';
        if ($evidence->getSources() === []) {
            $reason = 'source_missing_explicit_selection';
        }

        return new CheckoutMatchView(
            'confirmation_required',
            $reason,
            'preview_new_link',
            $revision,
            candidateRoot: $evidence->getRootLocator(),
            candidatePath: $evidence->getWorktree()
        );
    }

    /**
     * Checks the prior approved location against current registrations only for a changed location
     */
    private function isPriorLocationUnavailable(Worktree $existing, CheckoutEvidence $candidate): bool
    {
        if ($existing->isAtLocation($candidate->getRootLocator(), $candidate->getWorktree())) {
            return false;
        }
        $checkout = $existing->getCheckout();
        $currentProject = $this->projectRepository->getById(
            $checkout->getWorkspaceId(),
            $checkout->getProjectId()
        ) ?? throw new ResourceNotFound();
        [$reason] = $this->inspectCheckoutLink->observe(
            $currentProject,
            $currentProject->isActive() ? $this->hostRepository->findInitial() : null,
            $checkout->getHostId(),
            $existing->getRootLocator(),
            $existing->getRelativePath()
        );

        return $reason === 'observation_unavailable';
    }

    /**
     * Loads observation claims needed for the link transition
     */
    private function hasRelinkObservationConflict(
        Host $host,
        CheckoutContinuity $candidate,
        ?Worktree $reconfirmed
    ): bool {
        $observedCheckout = $this->checkoutRepository->observed($host->getId(), $candidate->getCommonIdentity());
        if (!Worktree::canReuseCheckoutObservation($reconfirmed, $observedCheckout?->getId())) {
            return true;
        }

        return $reconfirmed !== null && !$reconfirmed->acceptsWorktreeClaim($this->worktreeRepository->observed(
            $reconfirmed->getCheckout()->getId(),
            $candidate->getWorktreeIdentity()
        ));
    }
}
