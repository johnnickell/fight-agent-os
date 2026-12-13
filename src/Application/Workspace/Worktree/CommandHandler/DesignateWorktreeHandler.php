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
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use InvalidArgumentException;
use Throwable;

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
        /** @var DesignateWorktree $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== DesignateWorktree::class) {
            throw new InvalidArgumentException('Unexpected Worktree command.');
        }
        $workspaceId = $command->getWorkspaceId();
        $projectId = $command->getProjectId();
        $worktreeId = $command->getWorktreeId();
        $actorId = $command->getActorId();
        $expectedRevision = $command->getExpectedRevision();
        $committed = false;
        try {
            $project = $this->projectRepository->getById($workspaceId, $projectId) ?? throw new ResourceNotFound();
            if ($project->getCheckoutRevision() !== $expectedRevision) {
                throw new ProjectConflict('checkout_revision');
            }
            $worktree = $this->worktreeRepository->get($project->getId(), $worktreeId) ?? throw new ResourceNotFound();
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
            $this->transactionalUnitOfWork->commitTransactional(function () use ($project, $worktree, $actorId): void {
                $this->checkoutRepository->advanceProjectRevision($project);
                $this->worktreeRepository->designate($worktree);
                $this->checkoutLinkAudit->designated($worktree, $actorId, $this->clock->now());
            });
            $committed = true;
            $this->eventDispatcher->trigger(new WorktreeDesignated($project->getId(), $worktree->getId()));
        } catch (Throwable $failure) {
            $description = match ($committed) {
                true => 'Worktree designation committed; event delivery failed.',
                false => 'Worktree designation failed.'
            };
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent($command, $description));
            } catch (Throwable) {
                // Do not replace the original failure.
            }
            throw $failure;
        }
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
