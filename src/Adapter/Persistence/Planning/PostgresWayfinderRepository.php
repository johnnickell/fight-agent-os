<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Planning;

use App\Domain\Planning\Exception\WayfinderCreationConflict;
use App\Domain\Planning\WayfinderMap\Event\WayfinderMapCreated;
use App\Domain\Planning\WayfinderMap\WayfinderMap;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapRepository;
use App\Domain\Planning\WayfinderTicket\Event\WayfinderTicketCreated;
use App\Domain\Planning\WayfinderTicket\WayfinderReference;
use App\Domain\Planning\WayfinderTicket\WayfinderTicket;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketRepository;
use App\Domain\Workspace\Project\ProjectId;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fight\Common\Domain\EventSourcing\EventStore;
use Fight\Common\Domain\EventSourcing\Exception\OptimisticConcurrencyException;
use Fight\Common\Domain\EventSourcing\StoredEvent;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use LogicException;
use UnexpectedValueException;

/**
 * Class PostgresWayfinderRepository
 *
 * Persists separate streams and current state on the handler's connection
 */
final readonly class PostgresWayfinderRepository implements WayfinderMapRepository, WayfinderTicketRepository
{
    /**
     * Constructs PostgresWayfinderRepository
     */
    public function __construct(
        private Connection $connection,
        private EventStore $eventStore,
        private EventStore $committedEventStore
    ) {
    }

    /**
     * @inheritDoc
     */
    public function addMap(WayfinderMap $map, EventMessage $creation): void
    {
        $fact = $map->getCreation();
        $streamId = new StreamId('wayfinder_map', $fact->getMapId()->toString());
        $this->append($creation, $fact, $streamId, $this->mapPayload($map));
        try {
            $this->projectMap($map);
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowConflict($exception, ['pk_wayfinder_maps', 'uq_wayfinder_map_project_slug']);
        }
    }

    /**
     * @inheritDoc
     */
    public function addTicket(WayfinderTicket $ticket, EventMessage $creation): void
    {
        $fact = $ticket->getCreation();
        $this->append(
            $creation,
            $fact,
            new StreamId('wayfinder_ticket', $fact->getTicketId()->toString()),
            $this->ticketPayload($ticket)
        );
        try {
            $this->projectTicket($ticket);
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowConflict($exception, ['pk_wayfinder_tickets', 'uq_wayfinder_ticket_project_reference']);
        }
    }

    /**
     * @inheritDoc
     */
    public function lockActiveMap(ProjectId $projectId, WayfinderMapId $mapId): ?WayfinderMap
    {
        $this->requireTransaction();
        if (
            $this->connection->fetchOne(
                'SELECT id FROM wayfinder_maps WHERE project_id = ? AND id = ? AND active FOR SHARE',
                [$projectId->toString(), $mapId->toString()]
            ) === false
        ) {
            return null;
        }
        $map = $this->replayMap($mapId);
        if (!$map->getProjectId()->equals($projectId)) {
            throw new UnexpectedValueException('Wayfinder map scope does not match its stream.');
        }

        return $map;
    }

    /**
     * @inheritDoc
     */
    public function nextReference(ProjectId $projectId): WayfinderReference
    {
        $this->requireTransaction();
        $number = $this->connection->fetchOne(<<<'SQL'
INSERT INTO wayfinder_ticket_counters (project_id, allocated) VALUES (?, 1)
ON CONFLICT (project_id) DO UPDATE SET allocated = wayfinder_ticket_counters.allocated + 1
RETURNING allocated
SQL, [$projectId->toString()]);
        if ($number === false) {
            throw new LogicException('Wayfinder reference allocation did not return a number.');
        }

        return new WayfinderReference((int) $number);
    }

    /**
     * Rebuilds one Project's current creation projections without changing authoritative history or audit
     *
     * Requires a caller-owned transaction. The Project row serializes this reconstruction with both create handlers.
     */
    public function rebuildProject(ProjectId $projectId): void
    {
        $this->requireTransaction();
        $scope = [$projectId->toString()];
        $project = $this->connection->fetchOne('SELECT id FROM projects WHERE id = ? FOR UPDATE', $scope);
        if ($project === false) {
            throw new UnexpectedValueException('Cannot rebuild projections for an absent Project.');
        }
        $head = (int) $this->connection->fetchOne(
            'SELECT position FROM event_store_global_position WHERE singleton = 1'
        );
        $this->connection->executeStatement('DELETE FROM wayfinder_tickets WHERE project_id = ?', $scope);
        $this->connection->executeStatement('DELETE FROM wayfinder_maps WHERE project_id = ?', $scope);
        $position = 0;
        $lastReference = 0;
        while ($position < $head) {
            $before = $position;
            foreach ($this->committedEventStore->readAllAfter($position, 200) as $stored) {
                $position = $stored->globalPosition();
                if ($position > $head) {
                    break;
                }
                $fact = $stored->message()->payload();
                if ($fact instanceof WayfinderMapCreated && $fact->getProjectId()->equals($projectId)) {
                    $this->projectMap($this->replayMap($fact->getMapId()));
                } elseif ($fact instanceof WayfinderTicketCreated && $fact->getProjectId()->equals($projectId)) {
                    $this->projectTicket($this->replayTicket($fact->getTicketId()));
                    $lastReference = max($lastReference, $fact->getReference()->getNumber());
                }
            }
            if ($position === $before) {
                throw new UnexpectedValueException('Event history ended before the recorded position.');
            }
        }
        if ($lastReference > 0) {
            $this->connection->executeStatement(<<<'SQL'
INSERT INTO wayfinder_ticket_counters (project_id, allocated) VALUES (?, ?)
ON CONFLICT (project_id) DO UPDATE SET allocated = GREATEST(wayfinder_ticket_counters.allocated, EXCLUDED.allocated)
SQL, [$projectId->toString(), $lastReference]);
        }
    }

    /**
     * Restores a map from its semantic stream and digest-checked payload
     */
    public function replayMap(WayfinderMapId $mapId): WayfinderMap
    {
        $event = $this->creation(new StreamId('wayfinder_map', $mapId->toString()));
        $fact = $event->message()->payload();
        if (!$fact instanceof WayfinderMapCreated || !$mapId->equals($fact->getMapId())) {
            throw new UnexpectedValueException('Invalid Wayfinder map creation event.');
        }
        $payload = $this->payload($fact->contentKey());

        return WayfinderMap::replay(
            $fact,
            new WayfinderMapContent($payload['destination'], $payload['done_condition'])
        );
    }

    /**
     * Restores a ticket from its semantic stream and digest-checked payload
     */
    public function replayTicket(WayfinderTicketId $ticketId): WayfinderTicket
    {
        $event = $this->creation(new StreamId('wayfinder_ticket', $ticketId->toString()));
        $fact = $event->message()->payload();
        if (!$fact instanceof WayfinderTicketCreated || !$ticketId->equals($fact->getTicketId())) {
            throw new UnexpectedValueException('Invalid Wayfinder ticket creation event.');
        }
        $payload = $this->payload($fact->contentKey());

        return WayfinderTicket::replay($fact, new WayfinderTicketContent($payload['question'], $payload['boundary']));
    }

    /**
     * Appends a new stream with expected version zero and writes its immutable payload
     *
     * @phpstan-param array<string, string> $payload
     */
    private function append(
        EventMessage $creation,
        WayfinderMapCreated|WayfinderTicketCreated $fact,
        StreamId $streamId,
        array $payload
    ): void {
        $this->requireTransaction();
        if ($creation->payload() !== $fact) {
            throw new LogicException('The event must match its Wayfinder aggregate.');
        }
        try {
            $this->eventStore->append($streamId, 0, [$creation]);
        } catch (OptimisticConcurrencyException) {
            throw new WayfinderCreationConflict('Wayfinder identity is already in use.');
        }
        $this->connection->insert('wayfinder_payloads', [
            'content_key' => $fact->contentKey(),
            'payload'     => json_encode($payload, JSON_THROW_ON_ERROR)
        ]);
    }

    /**
     * Reads the sole event type supported by this creation-only model
     */
    private function creation(StreamId $streamId): StoredEvent
    {
        $events = iterator_to_array($this->eventStore->readStream($streamId), false);
        if (count($events) !== 1 || $events[0]->streamVersion() !== 1) {
            throw new UnexpectedValueException('Invalid Wayfinder creation stream.');
        }

        return $events[0];
    }

    /**
     * Maps the version-one narrative fields of a map
     *
     * @return array{destination: string, done_condition: string}
     */
    private function mapPayload(WayfinderMap $map): array
    {
        $content = $map->getContent();

        return ['destination' => $content->getDestination(), 'done_condition' => $content->getDoneCondition()];
    }

    /**
     * Loads the separated payload or rejects incomplete authoritative state
     *
     * @return array<string, string>
     */
    private function payload(string $contentKey): array
    {
        $payload = $this->connection->fetchOne(
            'SELECT payload FROM wayfinder_payloads WHERE content_key = ?',
            [$contentKey]
        );
        if (!is_string($payload)) {
            throw new UnexpectedValueException('Missing Wayfinder creation payload.');
        }

        return json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
    }

    /**
     * Inserts the current map projection from verified root state
     */
    private function projectMap(WayfinderMap $map): void
    {
        $fact = $map->getCreation();
        $this->connection->insert('wayfinder_maps', $this->mapPayload($map) + [
            'id'             => $fact->getMapId()->toString(),
            'project_id'     => $fact->getProjectId()->toString(),
            'slug'           => $fact->getSlug()->toString(),
            'active'         => 'true',
            'stream_version' => 1
        ]);
    }

    /**
     * Inserts the current ticket projection from verified root state
     */
    private function projectTicket(WayfinderTicket $ticket): void
    {
        $fact = $ticket->getCreation();
        $this->connection->insert('wayfinder_tickets', $this->ticketPayload($ticket) + [
            'id'               => $fact->getTicketId()->toString(),
            'project_id'       => $fact->getProjectId()->toString(),
            'map_id'           => $fact->getMapId()->toString(),
            'reference_number' => $fact->getReference()->getNumber(),
            'stream_version'   => 1
        ]);
    }

    /**
     * Requires the shared unit of work before persistence
     */
    private function requireTransaction(): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Wayfinder persistence requires an enclosing transaction.');
        }
    }

    /**
     * Translates only named Wayfinder uniqueness failures
     *
     * @phpstan-param list<string> $constraints
     */
    private function rethrowConflict(UniqueConstraintViolationException $exception, array $constraints): never
    {
        foreach ($constraints as $constraint) {
            if (str_contains($exception->getMessage(), 'unique constraint "'.$constraint.'"')) {
                throw new WayfinderCreationConflict('Wayfinder identity, slug or reference is already in use.');
            }
        }

        throw $exception;
    }

    /**
     * Maps the version-one narrative fields of a ticket
     *
     * @return array{question: string, boundary: string}
     */
    private function ticketPayload(WayfinderTicket $ticket): array
    {
        return ['question' => $ticket->getContent()->getQuestion(), 'boundary' => $ticket->getContent()->getBoundary()];
    }
}
