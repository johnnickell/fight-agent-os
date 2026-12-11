<?php

declare(strict_types=1);

namespace App\Application\Workspace\Worktree\CommandHandler;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Worktree\Command\DesignateWorktree;
use App\Domain\Workspace\Worktree\Event\WorktreeDesignated;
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
        $project = $this->projectRepository->getById($command->workspaceId, $command->projectId);
        if ($project === null) {
            throw new ResourceNotFound();
        }
        if ($project->getCheckoutRevision() !== $command->expectedRevision) {
            throw new ProjectConflict('checkout_revision');
        }
        $worktree = $this->worktreeRepository->get(
            $project->getId(),
            $command->worktreeId
        ) ?? throw new ResourceNotFound();
        if ($this->inspectCheckoutLink->available($worktree) === null) {
            throw new ProjectConflict('worktree_unavailable');
        }
        $this->transactionalUnitOfWork->commitTransactional(function () use ($project, $worktree, $command): void {
            $this->checkoutRepository->advanceProjectRevision($project);
            $this->worktreeRepository->designate($worktree);
            $this->checkoutLinkAudit->designated($worktree, $command->actorId, $this->clock->now());
        });
        $this->eventDispatcher->trigger(new WorktreeDesignated($project->getId(), $worktree->id));
    }
}
