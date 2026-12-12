<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\CommandHandler;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\CheckoutLinkConfirmation;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Messaging\RedactedCommandAttempt;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Event\CheckoutLinked;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\Event\WorktreeLinked;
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
 * Class LinkCheckoutHandler
 *
 * Creates the confirmed database link and audit without changing the observed repository
 */
final readonly class LinkCheckoutHandler implements CommandHandler
{
    /**
     * Constructs LinkCheckoutHandler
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
        return LinkCheckout::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var LinkCheckout $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== LinkCheckout::class) {
            throw new InvalidArgumentException('Unexpected Checkout command.');
        }
        $workspaceId = $command->getWorkspaceId();
        $projectId = $command->getProjectId();
        $hostId = $command->getHostId();
        $rootLocator = $command->getRootLocator();
        $relativePath = $command->getRelativePath();
        $confirmation = $command->getConfirmation();
        $actorId = $command->getActorId();
        $checkoutId = $command->getCheckoutId();
        $worktreeId = $command->getWorktreeId();
        $committed = false;
        try {
            [$project, $checkout, $isNew] = $this->link(
                $workspaceId,
                $projectId,
                $hostId,
                $rootLocator,
                $relativePath,
                $confirmation,
                $actorId,
                $checkoutId,
                $worktreeId
            );
            $committed = true;
            if ($isNew) {
                $this->eventDispatcher->trigger(new CheckoutLinked($project->getId(), $checkout->getId()));
            }
            $this->eventDispatcher->trigger(new WorktreeLinked($checkout->getId(), $worktreeId));
        } catch (Throwable $failure) {
            $description = $committed ? 'Checkout link committed; event delivery failed.' : 'Checkout link failed.';
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent(
                    new RedactedCommandAttempt('link_checkout'),
                    $description
                ));
            } catch (Throwable) {
                // Do not replace the original failure.
            }
            throw $failure;
        }
    }

    /**
     * Stores the Checkout link and required audit after confirming physical evidence
     *
     * @return array{Project, Checkout, bool}
     */
    private function link(
        WorkspaceId $workspaceId,
        ProjectId $projectId,
        HostId $hostId,
        string $rootLocator,
        string $relativePath,
        string $confirmation,
        UserId $actorId,
        CheckoutId $checkoutId,
        WorktreeId $worktreeId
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
        if (
            !CheckoutSourceMatch::allowsLink($reason) || $host === null
            || $evidence?->getContinuity() === null
        ) {
            throw new ProjectConflict('checkout_confirmation');
        }
        $this->checkoutLinkConfirmation->require(
            $confirmation,
            $actorId,
            $project,
            $host,
            $evidence
        );
        $continuity = $evidence->getContinuity();
        $claimed = $this->checkoutRepository->at($host->getId(), $continuity->getCommonPath());
        try {
            $claimed?->requireMatches($project->getId(), $continuity);
        } catch (ProjectConflict) {
            throw new ProjectConflict('physical_claim_conflict');
        }
        if ($this->worktreeRepository->locationClaimant($host->getId(), $continuity->getWorktreePath()) !== null) {
            throw new ProjectConflict('physical_claim_conflict');
        }
        $observed = $claimed === null ? $this->checkoutRepository->observed(
            $host->getId(),
            $continuity->getCommonIdentity()
        ) : $this->worktreeRepository->observed($claimed->getId(), $continuity->getWorktreeIdentity());
        if ($observed !== null) {
            throw new ProjectConflict('physical_claim_conflict');
        }
        [$checkout, $isNew] = $this->transactionalUnitOfWork->commitTransactional(function () use (
            $project,
            $host,
            $continuity,
            $evidence,
            $checkoutId,
            $worktreeId,
            $rootLocator,
            $relativePath,
            $actorId
        ): array {
            $this->checkoutRepository->advanceProjectRevision($project);
            $checkout = $this->checkoutRepository->at($host->getId(), $continuity->getCommonPath());
            $isNew = $checkout === null;
            if ($checkout === null) {
                $checkout = new Checkout(
                    $checkoutId,
                    $project->getWorkspaceId(),
                    $project->getId(),
                    $host->getId(),
                    $continuity->getCommonPath(),
                    $continuity->getCommonIdentity(),
                    commonDirectoryIdentity: $continuity->getCommonDirectoryIdentity()
                );
                $this->checkoutRepository->add($checkout);
            } else {
                $checkout->requireMatches($project->getId(), $continuity);
            }
            $worktree = new Worktree(
                $worktreeId,
                $checkout,
                $rootLocator,
                $relativePath,
                $continuity->getWorktreePath(),
                $continuity->getWorktreeIdentity(),
                $evidence->getApprovalIdentity(),
                directoryIdentity: $continuity->getDirectoryIdentity()
            );
            $this->worktreeRepository->add($worktree);
            $this->checkoutLinkAudit->linked($worktree, $isNew, $actorId, $this->clock->now());

            return [$checkout, $isNew];
        });

        return [$project, $checkout, $isNew];
    }
}
