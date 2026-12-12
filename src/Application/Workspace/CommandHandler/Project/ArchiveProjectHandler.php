<?php

declare(strict_types=1);

namespace App\Application\Workspace\CommandHandler\Project;

use App\Application\Workspace\Project\ProjectArchiveReferences;
use App\Application\Workspace\Project\ProjectChangeAudit;
use App\Domain\Workspace\Project\Command\ArchiveProject;
use App\Domain\Workspace\Project\Event\ProjectArchived;
use App\Domain\Workspace\Project\ProjectRepository;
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
 * Class ArchiveProjectHandler
 *
 * Archive a Project and commits its required audit before announcing success
 */
final readonly class ArchiveProjectHandler implements CommandHandler
{
    /**
     * Constructs ArchiveProjectHandler
     *
     * Receives the shared transaction, audit and aggregate capabilities
     */
    public function __construct(
        private ProjectRepository $projectRepository,
        private ProjectChangeAudit $projectChangeAudit,
        private TransactionalUnitOfWork $transactionalUnitOfWork,
        private Clock $clock,
        private EventDispatcher $eventDispatcher,
        private ProjectArchiveReferences $projectArchiveReferences
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function commandRegistration(): string
    {
        return ArchiveProject::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var ArchiveProject $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== ArchiveProject::class) {
            throw new InvalidArgumentException('Unexpected Project command.');
        }
        $workspaceId = $command->getWorkspaceId();
        $projectId = $command->getProjectId();
        $actorId = $command->getActorId();
        $expectedRevision = $command->getExpectedRevision();
        $committed = false;
        try {
            $this->transactionalUnitOfWork->commitTransactional(function () use (
                $workspaceId,
                $projectId,
                $actorId,
                $expectedRevision
            ): void {
                $before = $this->projectRepository->lock($workspaceId, $projectId);
                if ($before === null) {
                    throw new ResourceNotFound();
                }
                $after = $before->archive(
                    $expectedRevision,
                    $this->projectArchiveReferences->hasOpen($before->getId()),
                    $actorId,
                    $this->clock->now()
                );
                $this->projectRepository->saveTransition($before, $after);
                $this->projectChangeAudit->record($before, $after);
            });
            $committed = true;
            $this->eventDispatcher->trigger(new ProjectArchived($workspaceId, $projectId));
        } catch (Throwable $failure) {
            $failureMessage = $committed ? 'Project committed; event delivery failed.' : 'Project change failed.';
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent($command, $failureMessage));
            } catch (Throwable) {
                // Failure reporting must not replace the original error.
            }
            throw $failure;
        }
    }
}
