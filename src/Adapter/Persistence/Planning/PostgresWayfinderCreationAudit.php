<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Planning;

use App\Application\Planning\WayfinderCreationAudit;
use App\Domain\Planning\WayfinderMap\Event\WayfinderMapCreated;
use App\Domain\Planning\WayfinderTicket\Event\WayfinderTicketCreated;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Doctrine\DBAL\Connection;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use LogicException;

/**
 * Class PostgresWayfinderCreationAudit
 */
final readonly class PostgresWayfinderCreationAudit implements WayfinderCreationAudit
{
    /**
     * Constructs PostgresWayfinderCreationAudit
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function record(WorkspaceId $workspaceId, ProjectId $projectId, EventMessage $creation): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Wayfinder audit requires an enclosing transaction.');
        }
        $fact = $creation->payload();
        [$action, $aggregateId] = match (true) {
            $fact instanceof WayfinderMapCreated    => ['wayfinder_map_created', $fact->getMapId()],
            $fact instanceof WayfinderTicketCreated => ['wayfinder_ticket_created', $fact->getTicketId()],
            default => throw new LogicException('Unsupported Wayfinder audit action.')
        };
        $eventMetadata = $creation->meta()->toArray();
        $this->connection->insert('wayfinder_creation_audit', [
            'event_id'     => $creation->id()->toString(),
            'workspace_id' => $workspaceId->toString(),
            'project_id'   => $projectId->toString(),
            'action'       => $action,
            'aggregate_id' => $aggregateId->toString(),
            'command_id'   => $eventMetadata['command_id'],
            'actor_type'   => $eventMetadata['actor_kind'],
            'actor_id'     => $eventMetadata['actor_id'],
            'created_at'   => $creation->timestamp()->format('Y-m-d H:i:s.uP')
        ]);
    }
}
