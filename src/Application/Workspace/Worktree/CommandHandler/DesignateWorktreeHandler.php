<?php

declare(strict_types=1);

namespace App\Application\Workspace\Worktree\CommandHandler;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Worktree\Command\DesignateWorktree;
use App\Domain\Workspace\Worktree\Event\WorktreeDesignated;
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
 * Class DesignateWorktreeHandler
 *
 * Selects an available Worktree without touching Git or its files
 */
final readonly class DesignateWorktreeHandler implements CommandHandler
{
    /**
     * Constructs DesignateWorktreeHandler
     *
     * Receives the shared observation, transaction and persistence capabilities
     */
    public function __construct(
        private ProjectRepository $projectRepository,
        private InspectCheckoutLink $inspectCheckoutLink,
        private HostRepository $hostRepository,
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
        return DesignateWorktree::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        $command = $commandMessage->payload();
        if (!$command instanceof DesignateWorktree) {
            throw new InvalidArgumentException('Unexpected Worktree command.');
        }
        $project = $this->projectRepository->getById($command->getWorkspaceId(), $command->getProjectId());
        if ($project === null) {
            throw new ResourceNotFound();
        }
        if ($project->getCheckoutRevision() !== $command->getExpectedRevision()) {
            throw new ProjectConflict('checkout_revision');
        }
        $worktree = $this->worktreeRepository->get(
            $project->getId(),
            $command->getWorktreeId()
        ) ?? throw new ResourceNotFound();
        $checkout = $worktree->getCheckout();
        if ($checkout->isSuperseded()) {
            throw new ProjectConflict('worktree_unavailable');
        }
        // Read current availability without refreshing the expected state for the write.
        $currentProject = $this->projectRepository->getById(
            $checkout->getWorkspaceId(),
            $checkout->getProjectId()
        ) ?? throw new ResourceNotFound();
        if (!$worktree->matches($this->eligibleEvidence($currentProject, $worktree))) {
            throw new ProjectConflict('worktree_unavailable');
        }
        $this->transactionalUnitOfWork->commitTransactional(function () use ($project, $worktree, $command): void {
            $this->checkoutRepository->advanceProjectRevision($project);
            $this->worktreeRepository->designate($worktree);
            $this->checkoutLinkAudit->designated($worktree, $command->getActorId(), $this->clock->now());
        });
        $this->eventDispatcher->trigger(new WorktreeDesignated($project->getId(), $worktree->getId()));
    }

    /**
     * Reads fresh evidence and checks it against active source claims
     */
    private function eligibleEvidence(Project $project, Worktree $worktree): ?CheckoutEvidence
    {
        [$reason, $evidence] = $this->inspectCheckoutLink->observe(
            $project,
            $project->isActive() ? $this->hostRepository->findInitial() : null,
            $worktree->getCheckout()->getHostId(),
            $worktree->getRootLocator(),
            $worktree->getRelativePath()
        );
        if ($reason !== null) {
            return null;
        }

        return CheckoutSourceMatch::decide(
            $project,
            $evidence->getSources(),
            $this->projectRepository->countActiveSourceOwners(
                $project->getWorkspaceId(),
                CheckoutSourceMatch::unclaimedSources($project, $evidence->getSources())
            ) > 0
        )->allowsLinkSelection() ? $evidence : null;
    }
}
