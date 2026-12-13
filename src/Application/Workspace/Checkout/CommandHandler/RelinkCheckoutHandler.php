<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\CommandHandler;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\CheckoutLinkConfirmation;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\View\CheckoutLinkImpact;
use App\Domain\Messaging\RedactedCommandAttempt;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutContinuity;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\Command\RelinkCheckout;
use App\Domain\Workspace\Checkout\Event\CheckoutRelinked;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeId;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use InvalidArgumentException;
use Throwable;

/**
 * Class RelinkCheckoutHandler
 *
 * Commits a confirmed move, remount or replacement without changing Git
 */
final readonly class RelinkCheckoutHandler implements CommandHandler
{
    /**
     * Constructs RelinkCheckoutHandler
     *
     * Receives proof, aggregate and transaction capabilities
     */
    public function __construct(
        private InspectCheckoutLink $inspectCheckoutLink,
        private ProjectRepository $projectRepository,
        private HostRepository $hostRepository,
        private CheckoutLinkConfirmation $checkoutLinkConfirmation,
        private CheckoutRepository $checkoutRepository,
        private WorktreeRepository $worktreeRepository,
        private CheckoutLinkAudit $checkoutLinkAudit,
        private TransactionalUnitOfWork $transactionalUnitOfWork,
        private EventDispatcher $eventDispatcher,
        private Clock $clock
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function commandRegistration(): string
    {
        return RelinkCheckout::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var RelinkCheckout $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== RelinkCheckout::class) {
            throw new InvalidArgumentException('Unexpected Checkout command.');
        }
        $workspaceId = $command->getWorkspaceId();
        $projectId = $command->getProjectId();
        $hostId = $command->getHostId();
        $rootLocator = $command->getRootLocator();
        $relativePath = $command->getRelativePath();
        $expectedRevision = $command->getExpectedRevision();
        $worktreeId = $command->getWorktreeId();
        $confirmation = $command->getConfirmation();
        $actorId = $command->getActorId();
        $replacementCheckoutId = $command->getReplacementCheckoutId();
        $replacementWorktreeId = $command->getReplacementWorktreeId();
        $committed = false;
        try {
            [$project, $replacement, $superseded] = $this->confirm(
                $workspaceId,
                $projectId,
                $hostId,
                $rootLocator,
                $relativePath,
                $expectedRevision,
                $worktreeId,
                $confirmation,
                $actorId,
                $replacementCheckoutId,
                $replacementWorktreeId
            );
            $this->transactionalUnitOfWork->commitTransactional(function () use (
                $project,
                $replacement,
                $actorId,
                $superseded
            ): void {
                $this->checkoutRepository->advanceProjectRevision($project);
                $timestamp = $this->clock->now();
                if ($superseded === null) {
                    $this->checkoutRepository->relink($replacement->getCheckout());
                    $this->worktreeRepository->relink($replacement);
                    $this->checkoutLinkAudit->relinked($replacement, $actorId, $timestamp);

                    return;
                }
                $this->checkoutRepository->supersede($superseded->getCheckout());
                $this->worktreeRepository->releaseLocations($superseded->getCheckout()->getId());
                $this->checkoutRepository->add($replacement->getCheckout());
                $this->worktreeRepository->add($replacement);
                $this->checkoutLinkAudit->superseded($superseded, $actorId, $timestamp);
                $this->checkoutLinkAudit->linked($replacement, true, $actorId, $timestamp);
            });
            $committed = true;
            $this->eventDispatcher->trigger(new CheckoutRelinked(
                $project->getId(),
                $replacement->getCheckout()->getId()
            ));
        } catch (Throwable $failure) {
            $description = $committed ? 'Checkout relink committed; event delivery failed.' : 'Checkout relink failed.';
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent(
                    new RedactedCommandAttempt('relink_checkout'),
                    $description
                ));
            } catch (Throwable) {
                // Do not replace the original failure.
            }
            throw $failure;
        }
    }

    /**
     * Requires fresh exact consent and revalidates old and candidate observations before a database-only write
     *
     * @return array{Project, Worktree, ?Worktree}
     */
    private function confirm(
        WorkspaceId $workspaceId,
        ProjectId $projectId,
        HostId $hostId,
        string $rootLocator,
        string $relativePath,
        int $expectedRevision,
        WorktreeId $worktreeId,
        string $confirmation,
        UserId $actorId,
        CheckoutId $replacementCheckoutId,
        WorktreeId $replacementWorktreeId
    ): array {
        $project = $this->projectRepository->getById($workspaceId, $projectId) ?? throw new ResourceNotFound();
        $host = $project->isActive() ? $this->hostRepository->findInitial() : null;
        [$reason, $evidence] = $this->inspectCheckoutLink->observe(
            $project,
            $host,
            $hostId,
            $rootLocator,
            $relativePath
        );
        $reason ??= CheckoutSourceMatch::decide(
            $project,
            $evidence->getSources(),
            $this->projectRepository->countActiveSourceOwners(
                $project->getWorkspaceId(),
                CheckoutSourceMatch::unclaimedSources($project, $evidence->getSources())
            ) > 0
        )->value;
        $continuity = $evidence?->getContinuity();
        if (
            !CheckoutSourceMatch::allowsLink($reason) || $host === null || $continuity === null
            || $project->getCheckoutRevision() !== $expectedRevision
        ) {
            throw new ProjectConflict('checkout_confirmation');
        }
        $existing = $this->worktreeRepository->get($project->getId(), $worktreeId) ?? throw new ResourceNotFound();
        $replace = $existing->getCheckout()->getHostId()->equals($host->getId())
            && $existing->canBeReplacedBy($evidence);
        $reconfirmed = null;
        if (!$replace) {
            $existing->requireHost($host->getId());
            $reconfirmed = $existing->reconfirm(
                $evidence,
                $this->isPriorLocationUnavailable($existing, $evidence)
            );
        }
        $impact = CheckoutLinkImpact::forTransition(
            $existing,
            $reconfirmed,
            $this->worktreeRepository->forProject($project->getId())
        );
        $this->checkoutLinkConfirmation->require(
            $confirmation,
            $actorId,
            $project,
            $host,
            $evidence,
            $existing,
            $impact
        );
        $claimed = $this->checkoutRepository->at($host->getId(), $continuity->getCommonPath());
        if (
            !$existing->acceptsCheckoutClaim($claimed?->getId())
            || !$existing->acceptsWorktreeClaim($this->worktreeRepository->locationClaimant(
                $host->getId(),
                $continuity->getWorktreePath()
            ))
            || $this->hasRelinkObservationConflict($host, $continuity, $reconfirmed)
        ) {
            throw new ProjectConflict('physical_claim_conflict');
        }
        if ($reconfirmed !== null) {
            return [$project, $reconfirmed, null];
        }
        $checkout = new Checkout(
            $replacementCheckoutId,
            $project->getWorkspaceId(),
            $project->getId(),
            $host->getId(),
            $continuity->getCommonPath(),
            $continuity->getCommonIdentity(),
            commonDirectoryIdentity: $continuity->getCommonDirectoryIdentity()
        );

        return [$project, new Worktree(
            $replacementWorktreeId,
            $checkout,
            $evidence->getRootLocator(),
            $evidence->getWorktree(),
            $continuity->getWorktreePath(),
            $continuity->getWorktreeIdentity(),
            $evidence->getApprovalIdentity(),
            directoryIdentity: $continuity->getDirectoryIdentity()
        ), $existing];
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
