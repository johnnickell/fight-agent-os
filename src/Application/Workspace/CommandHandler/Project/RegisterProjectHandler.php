<?php

declare(strict_types=1);

namespace App\Application\Workspace\CommandHandler\Project;

use App\Application\Workspace\Project\ProjectRegistrationAudit;
use App\Domain\Workspace\Project\Command\RegisterProject;
use App\Domain\Workspace\Project\Event\ProjectRegistered;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use InvalidArgumentException;
use Throwable;

/**
 * Class RegisterProjectHandler
 *
 * Coordinates atomic state, claims and required audit, then publishes the committed fact
 */
final readonly class RegisterProjectHandler implements CommandHandler
{
    /**
     * Constructs RegisterProjectHandler
     */
    public function __construct(
        private ProjectRepository $projectRepository,
        private ProjectRegistrationAudit $projectRegistrationAudit,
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
        return RegisterProject::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var RegisterProject $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== RegisterProject::class) {
            throw new InvalidArgumentException('Unexpected Project command.');
        }
        $projectId = $command->getProjectId();
        $workspaceId = $command->getWorkspaceId();
        $metadata = $command->getMetadata();
        $sources = $command->getSources();
        $actorId = $command->getActorId();
        $committed = false;
        try {
            $this->transactionalUnitOfWork->commitTransactional(function () use (
                $projectId,
                $workspaceId,
                $metadata,
                $sources,
                $actorId
            ): void {
                $project = Project::register(
                    $projectId,
                    $workspaceId,
                    $metadata,
                    $sources,
                    $actorId,
                    $this->clock->now()
                );
                $this->projectRepository->add($project);
                $this->projectRegistrationAudit->record($project);
            });
            $committed = true;
            $this->eventDispatcher->trigger(new ProjectRegistered($workspaceId, $projectId));
        } catch (Throwable $failure) {
            $failureMessage = match ($committed) {
                true => 'Project registration committed; event delivery failed.',
                false => 'Project registration failed.'
            };
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent($command, $failureMessage));
            } catch (Throwable) {
                // Failure reporting must not replace the original error.
            }

            throw $failure;
        }
    }
}
