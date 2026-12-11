<?php

declare(strict_types=1);

namespace App\Application\Workspace\CommandHandler\Project;

use App\Application\Workspace\Project\ProjectChangeAudit;
use App\Domain\Workspace\Project\Command\RestoreProject;
use App\Domain\Workspace\Project\Event\ProjectRestored;
use App\Domain\Workspace\Project\ProjectRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use InvalidArgumentException;

/**
 * Class RestoreProjectHandler
 *
 * Restore a Project and commits its required audit before announcing success
 */
final readonly class RestoreProjectHandler implements CommandHandler
{
    /**
     * Constructs RestoreProjectHandler
     *
     * Receives the shared transaction, audit and aggregate capabilities
     */
    public function __construct(
        private ProjectRepository $projectRepository,
        private ProjectChangeAudit $projectChangeAudit,
        private TransactionalUnitOfWork $transactionalUnitOfWork,
        private Clock $clock,
        private EventDispatcher $eventDispatcher
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function commandRegistration(): string
    {
        return RestoreProject::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        $command = $commandMessage->payload();
        if (!$command instanceof RestoreProject) {
            throw new InvalidArgumentException('Unexpected Project command.');
        }
        $this->transactionalUnitOfWork->commitTransactional(function () use ($command): void {
            $before = $this->projectRepository->lock($command->getWorkspaceId(), $command->getProjectId());
            if ($before === null) {
                throw new ResourceNotFound();
            }
            $after = $before->restore(
                $command->getExpectedRevision(),
                $command->getExpectedSourceRevision(),
                $command->getActorId(),
                $this->clock->now()
            );
            $this->projectRepository->saveTransition($before, $after);
            $this->projectChangeAudit->record($before, $after);
        });
        $this->eventDispatcher->trigger(new ProjectRestored($command->getWorkspaceId(), $command->getProjectId()));
    }
}
