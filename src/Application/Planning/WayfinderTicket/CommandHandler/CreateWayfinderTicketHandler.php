<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderTicket\CommandHandler;

use App\Application\Planning\WayfinderCreationAudit;
use App\Application\Planning\WayfinderCreationMessage;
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
use Fight\Common\Domain\Messaging\Event\EventMessage;
use InvalidArgumentException;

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
        $command = $commandMessage->payload();
        if (!$command instanceof CreateWayfinderTicket) {
            throw new InvalidArgumentException('Unexpected Wayfinder ticket command.');
        }
        $commandId = $commandMessage->id();
        $persist = function () use ($command, $commandId): EventMessage {
            $project = $this->projectRepository->lock($command->workspaceId, $command->projectId);
            if ($project === null || !$project->isActive()) {
                throw new ResourceNotFound();
            }
            $parent = $this->wayfinderMapRepository->lockActiveMap($project->id, $command->mapId);
            if ($parent === null) {
                throw new ResourceNotFound();
            }
            $ticket = WayfinderTicket::create(
                $command->ticketId,
                $parent,
                $this->wayfinderTicketRepository->nextReference($project->id),
                $command->content
            );
            $event = WayfinderCreationMessage::create(
                $ticket->creation,
                $command->actor,
                $commandId,
                $this->clock->now(),
                $command->correlationId,
                $command->requestCorrelationId
            );
            $this->wayfinderTicketRepository->addTicket($ticket, $event);
            $this->wayfinderCreationAudit->record($command->workspaceId, $project->id, $event);

            return $event;
        };
        $this->eventDispatcher->dispatch($this->transactionalUnitOfWork->commitTransactional($persist));
    }
}
