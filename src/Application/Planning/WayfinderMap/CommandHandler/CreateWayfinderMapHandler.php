<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderMap\CommandHandler;

use App\Application\Planning\WayfinderCreationAudit;
use App\Application\Planning\WayfinderCreationMessage;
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
use Fight\Common\Domain\Messaging\Event\EventMessage;
use InvalidArgumentException;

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
        $command = $commandMessage->payload();
        if (!$command instanceof CreateWayfinderMap) {
            throw new InvalidArgumentException('Unexpected Wayfinder map command.');
        }
        $commandId = $commandMessage->id();
        $persist = function () use ($command, $commandId): EventMessage {
            $project = $this->projectRepository->lock($command->workspaceId, $command->projectId);
            if ($project === null || !$project->isActive()) {
                throw new ResourceNotFound();
            }
            $map = WayfinderMap::create($command->mapId, $project->id, $command->slug, $command->content);
            $event = WayfinderCreationMessage::create(
                $map->creation,
                $command->actor,
                $commandId,
                $this->clock->now(),
                $command->correlationId,
                $command->requestCorrelationId
            );
            $this->wayfinderMapRepository->addMap($map, $event);
            $this->wayfinderCreationAudit->record($command->workspaceId, $project->id, $event);

            return $event;
        };
        $this->eventDispatcher->dispatch($this->transactionalUnitOfWork->commitTransactional($persist));
    }
}
