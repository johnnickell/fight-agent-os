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
        if (!$commandMessage->payload() instanceof CreateWayfinderTicket) {
            throw new InvalidArgumentException('Unexpected Wayfinder ticket command.');
        }
        /**
         * @var CreateWayfinderTicket $command
         */
        $command = $commandMessage->payload();
        $commandId = $commandMessage->id();
        $persist = function () use ($command, $commandId): EventMessage {
            $project = $this->projectRepository->lock($command->getWorkspaceId(), $command->getProjectId());
            if ($project === null || !$project->isActive()) {
                throw new ResourceNotFound();
            }
            $parent = $this->wayfinderMapRepository->lockActiveMap($project->getId(), $command->getMapId());
            if ($parent === null) {
                throw new ResourceNotFound();
            }
            $ticket = WayfinderTicket::create(
                $command->getTicketId(),
                $parent,
                $this->wayfinderTicketRepository->nextReference($project->getId()),
                $command->getContent()
            );
            $event = WayfinderCreationMessage::create(
                $ticket->getCreation(),
                $command->getActor(),
                $commandId,
                $this->clock->now(),
                $command->getCorrelationId(),
                $command->getRequestCorrelationId()
            );
            $this->wayfinderTicketRepository->addTicket($ticket, $event);
            $this->wayfinderCreationAudit->record($command->getWorkspaceId(), $project->getId(), $event);

            return $event;
        };
        try {
            $event = $this->transactionalUnitOfWork->commitTransactional($persist);
        } catch (Throwable $failure) {
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent(
                    new WayfinderCreationAttempt('create_wayfinder_ticket'),
                    'Wayfinder ticket creation failed.'
                ));
            } catch (Throwable) {
                // A failed notification must not replace the original failure.
            }

            throw $failure;
        }

        $this->eventDispatcher->dispatch($event);
    }
}
