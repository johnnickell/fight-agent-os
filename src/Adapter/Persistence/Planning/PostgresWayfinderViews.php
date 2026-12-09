<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Planning;

use App\Application\Planning\WayfinderCreationPreview;
use App\Application\Planning\WayfinderHistoryEntry;
use App\Application\Planning\WayfinderMap\View\WayfinderMapPage;
use App\Application\Planning\WayfinderMap\View\WayfinderMapSummary;
use App\Application\Planning\WayfinderMap\View\WayfinderMapView;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketSummary;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketView;
use App\Application\Planning\WayfinderViews;
use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use App\Domain\Planning\WayfinderMap\Query\ListWayfinderMaps;
use App\Domain\Planning\WayfinderMap\Query\PreviewWayfinderMapCreation;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Query\PreviewWayfinderTicketCreation;
use App\Domain\Planning\WayfinderTicket\WayfinderReference;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Fight\Common\Domain\EventSourcing\EventStore;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\MessageId;

/**
 * Class PostgresWayfinderViews
 */
final readonly class PostgresWayfinderViews implements WayfinderViews
{
    private const int PAGE_SIZE = 50;

    /**
     * Constructs PostgresWayfinderViews
     */
    public function __construct(private Connection $connection, private EventStore $eventStore)
    {
    }

    /**
     * @inheritDoc
     */
    public function map(GetWayfinderMap $query): ?WayfinderMapView
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
SELECT m.id, m.slug, m.destination, m.done_condition, m.stream_version
FROM wayfinder_maps m JOIN projects p ON p.id = m.project_id
WHERE p.workspace_id = ? AND p.id = ? AND p.lifecycle = 'active' AND m.id = ? AND m.active
SQL, [$query->workspaceId->toString(), $query->projectId->toString(), $query->mapId->toString()]);
        if ($row === false) {
            return null;
        }
        $tickets = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT id, reference_number, stream_version FROM wayfinder_tickets
WHERE project_id = ? AND map_id = ? ORDER BY reference_number LIMIT 51 OFFSET ?
SQL, [$query->projectId->toString(), $query->mapId->toString(), $query->offset], [
            ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER
        ]);

        return new WayfinderMapView(
            $this->mapSummary($row),
            $row['destination'],
            $row['done_condition'],
            array_map($this->ticketSummary(...), array_slice($tickets, 0, self::PAGE_SIZE)),
            count($tickets) > self::PAGE_SIZE ? $query->offset + self::PAGE_SIZE : null,
            $this->history(new StreamId('wayfinder_map', $query->mapId->toString()))
        );
    }

    /**
     * @inheritDoc
     */
    public function maps(ListWayfinderMaps $query): ?WayfinderMapPage
    {
        $scope = [$query->workspaceId->toString(), $query->projectId->toString()];
        if (
            $this->connection->fetchOne(
                "SELECT id FROM projects WHERE workspace_id = ? AND id = ? AND lifecycle = 'active'",
                $scope
            ) === false
        ) {
            return null;
        }
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT m.id, m.slug, m.stream_version FROM wayfinder_maps m JOIN projects p ON p.id = m.project_id
WHERE p.workspace_id = ? AND p.id = ? AND p.lifecycle = 'active' AND m.active
ORDER BY m.slug LIMIT 51 OFFSET ?
SQL, [...$scope, $query->offset], [ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER]);

        return new WayfinderMapPage(
            array_map($this->mapSummary(...), array_slice($rows, 0, self::PAGE_SIZE)),
            count($rows) > self::PAGE_SIZE ? $query->offset + self::PAGE_SIZE : null
        );
    }

    /**
     * @inheritDoc
     */
    public function ticket(GetWayfinderTicket $query): ?WayfinderTicketView
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
SELECT t.id, t.map_id, t.reference_number, t.stream_version, t.question, t.boundary
FROM wayfinder_tickets t JOIN projects p ON p.id = t.project_id
JOIN wayfinder_maps m ON m.id = t.map_id AND m.project_id = t.project_id
WHERE p.workspace_id = ? AND p.id = ? AND p.lifecycle = 'active' AND m.active AND t.id = ?
SQL, [$query->workspaceId->toString(), $query->projectId->toString(), $query->ticketId->toString()]);
        if ($row === false) {
            return null;
        }

        return new WayfinderTicketView(
            $this->ticketSummary($row),
            WayfinderMapId::fromString($row['map_id']),
            $row['question'],
            $row['boundary'],
            $this->history(new StreamId('wayfinder_ticket', $query->ticketId->toString()))
        );
    }

    /**
     * @inheritDoc
     */
    public function previewMapCreation(PreviewWayfinderMapCreation $query): ?WayfinderCreationPreview
    {
        $eligible = $this->connection->fetchOne(<<<'SQL'
SELECT CASE WHEN EXISTS (SELECT 1 FROM wayfinder_maps m WHERE m.project_id = p.id AND m.slug = ?) THEN 0 ELSE 1 END
FROM projects p WHERE p.workspace_id = ? AND p.id = ? AND p.lifecycle = 'active'
SQL, [$query->slug->value, $query->workspaceId->toString(), $query->projectId->toString()]);

        return $eligible === false ? null : new WayfinderCreationPreview((bool) $eligible);
    }

    /**
     * @inheritDoc
     */
    public function previewTicketCreation(PreviewWayfinderTicketCreation $query): ?WayfinderCreationPreview
    {
        $eligible = $this->connection->fetchOne(<<<'SQL'
SELECT CASE WHEN c.allocated = 9223372036854775807 THEN 0 ELSE 1 END
FROM projects p JOIN wayfinder_maps m ON m.project_id = p.id
LEFT JOIN wayfinder_ticket_counters c ON c.project_id = p.id
WHERE p.workspace_id = ? AND p.id = ? AND p.lifecycle = 'active' AND m.id = ? AND m.active
SQL, [$query->workspaceId->toString(), $query->projectId->toString(), $query->mapId->toString()]);

        return $eligible === false ? null : new WayfinderCreationPreview((bool) $eligible);
    }

    /**
     * Projects semantic history without returning event data or raw metadata
     *
     * @return list<WayfinderHistoryEntry>
     */
    private function history(StreamId $streamId): array
    {
        $history = [];
        foreach ($this->eventStore->readStream($streamId) as $stored) {
            $message = $stored->message();
            $meta = $message->meta()->toArray();
            $history[] = new WayfinderHistoryEntry(
                $stored->eventName(),
                $stored->streamVersion(),
                $stored->schemaVersion(),
                $message->id(),
                MessageId::fromString($meta['command_id']),
                MessageId::fromString($meta['causation_id']),
                isset($meta['correlation_id']) ? MessageId::fromString($meta['correlation_id']) : null,
                $message->timestamp(),
                PlanningActor::fromArray($meta),
                $meta['request_correlation_id'] ?? null
            );
        }

        return $history;
    }

    /**
     * Maps the explicit map summary projection
     *
     * @phpstan-param array<string, mixed> $row
     */
    private function mapSummary(array $row): WayfinderMapSummary
    {
        return new WayfinderMapSummary(
            WayfinderMapId::fromString($row['id']),
            $row['slug'],
            (int) $row['stream_version']
        );
    }

    /**
     * Maps the explicit ticket summary projection
     *
     * @phpstan-param array<string, mixed> $row
     */
    private function ticketSummary(array $row): WayfinderTicketSummary
    {
        return new WayfinderTicketSummary(
            WayfinderTicketId::fromString($row['id']),
            new WayfinderReference((int) $row['reference_number']),
            (int) $row['stream_version']
        );
    }
}
