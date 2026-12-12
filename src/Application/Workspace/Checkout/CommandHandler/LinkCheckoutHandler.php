<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\CommandHandler;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\CheckoutLinkConfirmation;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Event\CheckoutLinked;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Worktree\Event\WorktreeLinked;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use InvalidArgumentException;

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
        $command = $commandMessage->payload();
        if (!$command instanceof LinkCheckout) {
            throw new InvalidArgumentException('Unexpected Checkout command.');
        }
        $project = $this->projectRepository->getById(
            $command->getWorkspaceId(),
            $command->getProjectId()
        ) ?? throw new ResourceNotFound();
        $host = $project->isActive() ? $this->hostRepository->findInitial() : null;
        [$reason, $evidence] = $this->inspectCheckoutLink->observe(
            $project,
            $host,
            $command->getHostId(),
            $command->getRootLocator(),
            $command->getRelativePath()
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
            $command->getConfirmation(),
            $command->getActorId(),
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
            $command,
            $continuity,
            $evidence
        ): array {
            $this->checkoutRepository->advanceProjectRevision($project);
            $checkout = $this->checkoutRepository->at($host->getId(), $continuity->getCommonPath());
            $isNew = $checkout === null;
            if ($checkout === null) {
                $checkout = new Checkout(
                    $command->getCheckoutId(),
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
                $command->getWorktreeId(),
                $checkout,
                $command->getRootLocator(),
                $command->getRelativePath(),
                $continuity->getWorktreePath(),
                $continuity->getWorktreeIdentity(),
                $evidence->getApprovalIdentity(),
                directoryIdentity: $continuity->getDirectoryIdentity()
            );
            $this->worktreeRepository->add($worktree);
            $this->checkoutLinkAudit->linked($worktree, $isNew, $command->getActorId(), $this->clock->now());

            return [$checkout, $isNew];
        });
        if ($isNew) {
            $this->eventDispatcher->trigger(new CheckoutLinked($project->getId(), $checkout->getId()));
        }
        $this->eventDispatcher->trigger(new WorktreeLinked($checkout->getId(), $command->getWorktreeId()));
    }
}
