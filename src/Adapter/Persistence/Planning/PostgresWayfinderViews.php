<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Planning;

use App\Application\Planning\WayfinderCreationPreview;
use App\Application\Planning\WayfinderHistoryEntry;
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
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\EventSourcing\EventStore;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;

/**
 * Class PostgresWayfinderViews
 */
final readonly class PostgresWayfinderViews implements WayfinderViews
{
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
SQL, [$query->getWorkspaceId()->toString(), $query->getProjectId()->toString(), $query->getMapId()->toString()]);
        if ($row === false) {
            return null;
        }
        $tickets = $this->page(
            <<<'SQL'
SELECT id, reference_number, stream_version FROM wayfinder_tickets WHERE project_id = ? AND map_id = ?
SQL,
            [$query->getProjectId()->toString(), $query->getMapId()->toString()],
            $query->getPagination(),
            'Reference',
            'reference_number',
            $this->ticketSummary(...)
        );

        return new WayfinderMapView(
            $this->mapSummary($row),
            $row['destination'],
            $row['done_condition'],
            $tickets,
            $this->history(new StreamId('wayfinder_map', $query->getMapId()->toString()))
        );
    }

    /**
     * @inheritDoc
     */
    public function maps(ListWayfinderMaps $query): ?ResultSet
    {
        $scope = [$query->getWorkspaceId()->toString(), $query->getProjectId()->toString()];
        if (
            $this->connection->fetchOne(
                "SELECT id FROM projects WHERE workspace_id = ? AND id = ? AND lifecycle = 'active'",
                $scope
            ) === false
        ) {
            return null;
        }

        return $this->page(<<<'SQL'
SELECT m.id, m.slug, m.stream_version FROM wayfinder_maps m JOIN projects p ON p.id = m.project_id
WHERE p.workspace_id = ? AND p.id = ? AND p.lifecycle = 'active' AND m.active
SQL, $scope, $query->getPagination(), 'Slug', 'slug', $this->mapSummary(...));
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
SQL, [$query->getWorkspaceId()->toString(), $query->getProjectId()->toString(), $query->getTicketId()->toString()]);
        if ($row === false) {
            return null;
        }

        return new WayfinderTicketView(
            $this->ticketSummary($row),
            WayfinderMapId::fromString($row['map_id']),
            $row['question'],
            $row['boundary'],
            $this->history(new StreamId('wayfinder_ticket', $query->getTicketId()->toString()))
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
SQL, [$query->getSlug()->toString(), $query->getWorkspaceId()->toString(), $query->getProjectId()->toString()]);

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
SQL, [$query->getWorkspaceId()->toString(), $query->getProjectId()->toString(), $query->getMapId()->toString()]);

        return $eligible === false ? null : new WayfinderCreationPreview((bool) $eligible);
    }

    /**
     * Reads the total and selected rows in the same PostgreSQL statement snapshot
     *
     * @template T of WayfinderMapSummary|WayfinderTicketSummary
     * @phpstan-param list<string> $scope
     * @phpstan-param callable(array<string, mixed>): T $summary
     * @return ResultSet<T>
     */
    private function page(
        string $scopeSql,
        array $scope,
        Pagination $pagination,
        string $defaultField,
        string $defaultColumn,
        callable $summary
    ): ResultSet {
        $orderings = $pagination->orderings();
        if (isset($orderings['ID'])) {
            $sort = 'id '.($orderings['ID'] === Pagination::DESC ? 'DESC' : 'ASC');
        } else {
            $direction = ($orderings[$defaultField] ?? Pagination::ASC) === Pagination::DESC ? 'DESC' : 'ASC';
            $sort = $defaultColumn.' '.$direction.', id ASC';
        }
        $rows = $this->connection->fetchAllAssociative(<<<SQL
WITH scoped AS NOT MATERIALIZED ($scopeSql)
SELECT total_records, page_rows.*
FROM (SELECT COUNT(*) AS total_records FROM scoped) totals
LEFT JOIN LATERAL (SELECT * FROM scoped ORDER BY $sort LIMIT ? OFFSET ?) page_rows ON true
ORDER BY $sort
SQL, [...$scope, $pagination->limit(), $pagination->offset()], [
            ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER, ParameterType::INTEGER
        ]);
        /** @var ArrayList<T> $records */
        $records = new ArrayList();
        foreach ($rows as $row) {
            if ($row['id'] !== null) {
                $records->add($summary($row));
            }
        }

        return ResultSet::strict(
            $pagination->page(),
            $pagination->perPage(),
            (int) $rows[0]['total_records'],
            $records
        );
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
            $eventMetadata = $message->meta()->toArray();
            $history[] = new WayfinderHistoryEntry(
                $stored->eventName(),
                $stored->streamVersion(),
                $stored->schemaVersion(),
                $message->id(),
                MessageId::fromString($eventMetadata['command_id']),
                MessageId::fromString($eventMetadata['causation_id']),
                isset($eventMetadata['correlation_id']) ? MessageId::fromString(
                    $eventMetadata['correlation_id']
                ) : null,
                $message->timestamp(),
                PlanningActor::fromArray($eventMetadata),
                $eventMetadata['request_correlation_id'] ?? null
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
