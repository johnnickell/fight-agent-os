<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderMap\CommandHandler;

use App\Application\Planning\WayfinderCreationAudit;
use App\Application\Planning\WayfinderCreationMessage;
use App\Domain\Planning\WayfinderCreationAttempt;
use App\Domain\Planning\WayfinderMap\Command\CreateWayfinderMap;
use App\Domain\Planning\WayfinderMap\WayfinderMap;
use App\Domain\Planning\WayfinderMap\WayfinderMapRepository;
use App\Domain\Workspace\Project\ProjectRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use InvalidArgumentException;
use Throwable;

/**
 * Class CreateWayfinderMapHandler
 */
final readonly class CreateWayfinderMapHandler implements CommandHandler
{
    /**
     * Constructs CreateWayfinderMapHandler
     */
    public function __construct(
        private ProjectRepository $projectRepository,
        private WayfinderMapRepository $wayfinderMapRepository,
        private WayfinderCreationAudit $wayfinderCreationAudit,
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
        return CreateWayfinderMap::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        if (!$commandMessage->payload() instanceof CreateWayfinderMap) {
            throw new InvalidArgumentException('Unexpected Wayfinder map command.');
        }
        /**
         * @var CreateWayfinderMap $command
         */
        $command = $commandMessage->payload();
        $commandId = $commandMessage->id();
        $persist = function () use ($command, $commandId): EventMessage {
            $project = $this->projectRepository->lock($command->getWorkspaceId(), $command->getProjectId());
            if ($project === null || !$project->isActive()) {
                throw new ResourceNotFound();
            }
            $map = WayfinderMap::create(
                $command->getMapId(),
                $project->getId(),
                $command->getSlug(),
                $command->getContent()
            );
            $event = WayfinderCreationMessage::create(
                $map->getCreation(),
                $command->getActor(),
                $commandId,
                $this->clock->now(),
                $command->getCorrelationId(),
                $command->getRequestCorrelationId()
            );
            $this->wayfinderMapRepository->addMap($map, $event);
            $this->wayfinderCreationAudit->record($command->getWorkspaceId(), $project->getId(), $event);

            return $event;
        };
        try {
            $event = $this->transactionalUnitOfWork->commitTransactional($persist);
        } catch (Throwable $failure) {
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent(
                    new WayfinderCreationAttempt('create_wayfinder_map'),
                    'Wayfinder map creation failed.'
                ));
            } catch (Throwable) {
                // A failed notification must not replace the original failure.
            }

            throw $failure;
        }

        $this->eventDispatcher->dispatch($event);
    }
}
