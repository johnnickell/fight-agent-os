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
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use InvalidArgumentException;
use Throwable;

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
        /** @var ChangeProjectSource $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== ChangeProjectSource::class) {
            throw new InvalidArgumentException('Unexpected Project command.');
        }
        $workspaceId = $command->getWorkspaceId();
        $projectId = $command->getProjectId();
        $actorId = $command->getActorId();
        $expectedRevision = $command->getExpectedRevision();
        $expectedLifecycleRevision = $command->getExpectedLifecycleRevision();
        $sources = $command->getSources();
        $reason = $command->getReason();
        $committed = false;
        try {
            $this->transactionalUnitOfWork->commitTransactional(function () use (
                $workspaceId,
                $projectId,
                $actorId,
                $expectedRevision,
                $expectedLifecycleRevision,
                $sources,
                $reason
            ): void {
                $before = $this->projectRepository->lock($workspaceId, $projectId);
                if ($before === null) {
                    throw new ResourceNotFound();
                }
                $after = $before->changeSource(
                    $sources,
                    $expectedRevision,
                    $expectedLifecycleRevision,
                    $actorId,
                    $this->clock->now()
                );
                $this->projectRepository->saveTransition($before, $after);
                $this->projectChangeAudit->record($before, $after, $reason);
            });
            $committed = true;
            $this->eventDispatcher->trigger(new ProjectSourceChanged($workspaceId, $projectId));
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
