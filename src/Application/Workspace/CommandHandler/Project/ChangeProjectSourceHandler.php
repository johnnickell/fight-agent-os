<?php

declare(strict_types=1);

namespace App\Application\Workspace\CommandHandler\Project;

use App\Application\Workspace\Project\ProjectChangeAudit;
use App\Domain\Workspace\Project\Command\ChangeProjectSource;
use App\Domain\Workspace\Project\Event\ProjectSourceChanged;
use App\Domain\Workspace\Project\ProjectRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use InvalidArgumentException;

/**
 * Class ChangeProjectSourceHandler
 *
 * Change Project source evidence and commits its required audit before announcing success
 */
final readonly class ChangeProjectSourceHandler implements CommandHandler
{
    /**
     * Constructs ChangeProjectSourceHandler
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
        return ChangeProjectSource::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        $command = $commandMessage->payload();
        if (!$command instanceof ChangeProjectSource) {
            throw new InvalidArgumentException('Unexpected Project command.');
        }
        $this->transactionalUnitOfWork->commitTransactional(function () use ($command): void {
            $before = $this->projectRepository->lock($command->getWorkspaceId(), $command->getProjectId());
            if ($before === null) {
                throw new ResourceNotFound();
            }
            $after = $before->changeSource(
                $command->getSources(),
                $command->getExpectedRevision(),
                $command->getExpectedLifecycleRevision(),
                $command->getActorId(),
                $this->clock->now()
            );
            $this->projectRepository->saveTransition($before, $after);
            $this->projectChangeAudit->record($before, $after, $command->getReason());
        });
        $this->eventDispatcher->trigger(new ProjectSourceChanged($command->getWorkspaceId(), $command->getProjectId()));
    }
}
