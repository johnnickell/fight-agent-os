<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderTicket\CommandHandler;

use App\Application\Planning\WayfinderCreationAudit;
use App\Application\Planning\WayfinderCreationMessage;
use App\Domain\Planning\WayfinderCreationAttempt;
use App\Domain\Planning\WayfinderMap\WayfinderMapRepository;
use App\Domain\Planning\WayfinderTicket\Command\CreateWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\WayfinderTicket;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketRepository;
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
 * Class CreateWayfinderTicketHandler
 */
final readonly class CreateWayfinderTicketHandler implements CommandHandler
{
    /**
     * Constructs CreateWayfinderTicketHandler
     */
    public function __construct(
        private ProjectRepository $projectRepository,
        private WayfinderMapRepository $wayfinderMapRepository,
        private WayfinderTicketRepository $wayfinderTicketRepository,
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
        return CreateWayfinderTicket::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var CreateWayfinderTicket $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== CreateWayfinderTicket::class) {
            throw new InvalidArgumentException('Unexpected Wayfinder ticket command.');
        }
        $commandId = $commandMessage->id();
        $workspaceId = $command->getWorkspaceId();
        $projectId = $command->getProjectId();
        $mapId = $command->getMapId();
        $ticketId = $command->getTicketId();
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
                $ticketId,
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
                $map = $this->wayfinderMapRepository->lockActiveMap($project->getId(), $mapId);
                if ($map === null) {
                    throw new ResourceNotFound();
                }
                $ticket = WayfinderTicket::create(
                    $ticketId,
                    $map,
                    $this->wayfinderTicketRepository->nextReference($project->getId()),
                    $content
                );
                $event = WayfinderCreationMessage::create(
                    $ticket->getCreation(),
                    $actor,
                    $commandId,
                    $this->clock->now(),
                    $correlationId,
                    $requestCorrelationId
                );
                $this->wayfinderTicketRepository->addTicket($ticket, $event);
                $this->wayfinderCreationAudit->record($workspaceId, $project->getId(), $event);

                return $event;
            });
            $committed = true;
            $this->eventDispatcher->dispatch($event);
        } catch (Throwable $failure) {
            $description = match ($committed) {
                true => 'Wayfinder creation committed; event delivery failed.',
                false => 'Wayfinder ticket creation failed.'
            };
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent(
                    new WayfinderCreationAttempt('create_wayfinder_ticket'),
                    $description
                ));
            } catch (Throwable) {
                // A failed notification must not replace the original failure.
            }

            throw $failure;
        }
    }
}
