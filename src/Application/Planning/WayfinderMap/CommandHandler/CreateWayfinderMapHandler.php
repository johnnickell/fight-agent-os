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
        /** @var CreateWayfinderMap $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== CreateWayfinderMap::class) {
            throw new InvalidArgumentException('Unexpected Wayfinder map command.');
        }
        $commandId = $commandMessage->id();
        $workspaceId = $command->getWorkspaceId();
        $projectId = $command->getProjectId();
        $mapId = $command->getMapId();
        $slug = $command->getSlug();
        $content = $command->getContent();
        $actor = $command->getActor();
        $correlationId = $command->getCorrelationId();
        $requestCorrelationId = $command->getRequestCorrelationId();
        $committed = false;
        try {
            $event = $this->transactionalUnitOfWork->commitTransactional(function () use (
                $workspaceId,
                $projectId,
                $mapId,
                $slug,
                $content,
                $actor,
                $commandId,
                $correlationId,
                $requestCorrelationId
            ): EventMessage {
                $project = $this->projectRepository->lock($workspaceId, $projectId);
                if ($project === null || !$project->isActive()) {
                    throw new ResourceNotFound();
                }
                $map = WayfinderMap::create($mapId, $project->getId(), $slug, $content);
                $event = WayfinderCreationMessage::create(
                    $map->getCreation(),
                    $actor,
                    $commandId,
                    $this->clock->now(),
                    $correlationId,
                    $requestCorrelationId
                );
                $this->wayfinderMapRepository->addMap($map, $event);
                $this->wayfinderCreationAudit->record($workspaceId, $project->getId(), $event);

                return $event;
            });
            $committed = true;
            $this->eventDispatcher->dispatch($event);
        } catch (Throwable $failure) {
            $description = match ($committed) {
                true => 'Wayfinder creation committed; event delivery failed.',
                false => 'Wayfinder map creation failed.'
            };
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent(
                    new WayfinderCreationAttempt('create_wayfinder_map'),
                    $description
                ));
            } catch (Throwable) {
                // A failed notification must not replace the original failure.
            }

            throw $failure;
        }
    }
}
