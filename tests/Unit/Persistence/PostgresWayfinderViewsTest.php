<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence;

use App\Adapter\Persistence\Planning\PostgresWayfinderViews;
use App\Application\Planning\WayfinderHistoryEntry;
use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use App\Domain\Planning\WayfinderMap\Query\ListWayfinderMaps;
use App\Domain\Planning\WayfinderMap\Query\PreviewWayfinderMapCreation;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Query\PreviewWayfinderTicketCreation;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Agent\AgentId;
use Fight\Common\Domain\EventSourcing\EventStore;
use Fight\Common\Domain\EventSourcing\StoredEvent;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\Event\Event;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;
use Fight\Common\Domain\Repository\Pagination;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Protects the scope, pagination and safe provenance of Wayfinder read projections
 */
final class PostgresWayfinderViewsTest extends TestCase
{
    /**
     * Preserves a scoped map's child ordering and continuation from the requested offset
     */
    public function testMapsImmediateHierarchyWithoutIncludingTheLookaheadTicket(): void
    {
        $query = new GetWayfinderMap(
            WorkspaceId::generate(),
            ProjectId::generate(),
            WayfinderMapId::generate(),
            Pagination::strict(2001, 50)
        );
        $scope = [
            $query->getWorkspaceId()->toString(), $query->getProjectId()->toString(), $query->getMapId()->toString()
        ];
        $rows = [];
        for ($number = 51; $number <= 100; $number++) {
            $rows[] = [
                'id'               => WayfinderTicketId::generate()->toString(),
                'reference_number' => (string) $number,
                'stream_version'   => '1',
                'total_records'    => '100051'
            ];
        }
        $database = $this->createMock(Connection::class);
        $database->expects(self::once())->method('fetchAssociative')->with(self::anything(), $scope)->willReturn([
            'id'             => $scope[2],
            'slug'           => 'path',
            'destination'    => 'A decision',
            'done_condition' => 'One answer',
            'stream_version' => '1'
        ]);
        $database->expects(self::once())->method('fetchAllAssociative')
            ->with(self::anything(), [$scope[1], $scope[2], 50, 100000])->willReturn($rows);
        $eventStore = $this->createStub(EventStore::class);
        $eventStore->method('readStream')->willReturn([]);

        $result = new PostgresWayfinderViews($database, $eventStore)->map($query);

        self::assertNotNull($result);
        $map = $result->getMap();
        self::assertEquals($query->getMapId(), $map->getId());
        self::assertSame(['path', 'A decision', 'One answer', 1], [
            $map->getSlug(), $result->getDestination(), $result->getDoneCondition(), $map->getVersion()
        ]);
        $page = $result->getTickets();
        self::assertSame(2001, $page->page());
        self::assertSame(2002, $page->totalPages());
        self::assertCount(50, $page);
        $tickets = $page->records()->toArray();
        self::assertSame('WF-051', $tickets[0]->getReference()->toString());
        self::assertSame($rows[49]['id'], $tickets[49]->getId()->toString());
    }

    /**
     * Scopes the root page to the requested Workspace and Project and marks the last page
     */
    public function testListsScopedMapsWithoutAFollowingPage(): void
    {
        $query = new ListWayfinderMaps(WorkspaceId::generate(), ProjectId::generate(), Pagination::strict(2, 10));
        $scope = [$query->getWorkspaceId()->toString(), $query->getProjectId()->toString()];
        $mapId = WayfinderMapId::generate();
        $database = $this->createMock(Connection::class);
        $database->expects(self::once())->method('fetchOne')->with(self::anything(), $scope)->willReturn($scope[1]);
        $database->expects(self::once())->method('fetchAllAssociative')->with(self::anything(), [...$scope, 10, 10])
            ->willReturn([
                ['id' => $mapId->toString(), 'slug' => 'path', 'stream_version' => '1', 'total_records' => '11']
            ]);
        $eventStore = $this->createMock(EventStore::class);
        $eventStore->expects(self::never())->method('readStream');

        $page = new PostgresWayfinderViews($database, $eventStore)->maps($query);

        self::assertNotNull($page);
        self::assertSame(2, $page->totalPages());
        self::assertCount(1, $page);
        self::assertEquals($mapId, $page->records()->toArray()[0]->getId());
    }

    /**
     * Preserves the total when a sorted page has no records
     */
    public function testEmptyMapPageKeepsTotal(): void
    {
        $query = new ListWayfinderMaps(WorkspaceId::generate(), ProjectId::generate(), Pagination::strict(1001, 1, [
            'ID' => 'DESC'
        ]));
        $database = $this->createStub(Connection::class);
        $database->method('fetchOne')->willReturn($query->getProjectId()->toString());
        $database->method('fetchAllAssociative')->willReturn([['id' => null, 'total_records' => '1']]);

        $page = new PostgresWayfinderViews($database, $this->createStub(EventStore::class))->maps($query);

        self::assertNotNull($page);
        self::assertCount(0, $page);
        self::assertSame(1001, $page->page());
        self::assertSame(1, $page->totalRecords());
    }

    /**
     * Distinguishes unavailable scope from present but ineligible input, without event reads or writes
     */
    public function testPreviewsMapAndTicketEligibility(): void
    {
        $workspace = WorkspaceId::generate();
        $project = ProjectId::generate();
        $map = WayfinderMapId::generate();
        $mapQuery = new PreviewWayfinderMapCreation(
            $workspace,
            $project,
            new WayfinderMapSlug('Path'),
            new WayfinderMapContent('Decide', 'One answer')
        );
        $ticketQuery = new PreviewWayfinderTicketCreation(
            $workspace,
            $project,
            $map,
            new WayfinderTicketContent('Which path?', 'This Project')
        );
        $database = $this->createMock(Connection::class);
        $scope = [$workspace->toString(), $project->toString()];
        $database->expects(self::exactly(2))->method('fetchOne')->willReturnCallback(
            static fn(string $sql, array $parameters): int => match ($parameters) {
                ['path', ...$scope] => 0,
                [...$scope, $map->toString()] => 1,
                default => throw new LogicException('Unexpected scope')
            }
        );
        $database->expects(self::never())->method('executeStatement');
        $eventStore = $this->createMock(EventStore::class);
        $eventStore->expects(self::never())->method('readStream');
        $wayfinderViews = new PostgresWayfinderViews($database, $eventStore);

        self::assertFalse($wayfinderViews->previewMapCreation($mapQuery)?->isEligible());
        self::assertTrue($wayfinderViews->previewTicketCreation($ticketQuery)?->isEligible());
    }

    /**
     * Preserves typed ticket history and optional correlation without leaking raw event metadata
     */
    #[DataProvider('correlationStates')]
    public function testTicketHistoryWithOptionalCorrelation(bool $hasCorrelation): void
    {
        $query = new GetWayfinderTicket(WorkspaceId::generate(), ProjectId::generate(), WayfinderTicketId::generate());
        $parent = WayfinderMapId::generate();
        $database = $this->createMock(Connection::class);
        $database->expects(self::once())->method('fetchAssociative')->with(self::anything(), [
            $query->getWorkspaceId()->toString(), $query->getProjectId()->toString(), $query->getTicketId()->toString()
        ])->willReturn([
            'id'               => $query->getTicketId()->toString(),
            'map_id'           => $parent->toString(),
            'reference_number' => '101',
            'stream_version'   => '1',
            'question'         => 'Which path?',
            'boundary'         => 'This month'
        ]);
        $actor = new PlanningActor(AgentId::generate());
        $command = MessageId::generate();
        $cause = MessageId::generate();
        $correlation = $hasCorrelation ? MessageId::generate() : null;
        $occurred = new DateTimeImmutable('2026-12-01T17:10:00.654321+01:00');
        $eventMetadata = $actor->toArray() + [
            'command_id'      => $command->toString(),
            'causation_id'    => $cause->toString(),
            'internal_marker' => 'not public'
        ];
        if ($correlation !== null) {
            $eventMetadata['correlation_id'] = $correlation->toString();
            $eventMetadata['request_correlation_id'] = str_repeat('b', 32);
        }
        $fact = $this->createStub(Event::class);
        $message = new EventMessage(MessageId::generate(), $occurred, $fact, Meta::create($eventMetadata));
        $stream = new StreamId('wayfinder_ticket', $query->getTicketId()->toString());
        $eventStore = $this->createMock(EventStore::class);
        $eventStore->expects(self::once())->method('readStream')->with($stream)->willReturn([
            new StoredEvent($stream, 'planning.wayfinder_ticket_created', 1, 1, 9, $message)
        ]);

        $view = new PostgresWayfinderViews($database, $eventStore)->ticket($query);

        self::assertNotNull($view);
        self::assertEquals($parent, $view->getMapId());
        $ticket = $view->getTicket();
        self::assertEquals($query->getTicketId(), $ticket->getId());
        self::assertSame('WF-101', $ticket->getReference()->toString());
        self::assertSame(['Which path?', 'This month'], [$view->getQuestion(), $view->getBoundary()]);
        self::assertEquals([new WayfinderHistoryEntry(
            'planning.wayfinder_ticket_created',
            1,
            1,
            $message->id(),
            $command,
            $cause,
            $correlation,
            $occurred,
            $actor,
            $hasCorrelation ? str_repeat('b', 32) : null
        )], $view->getHistory());
    }

    /**
     * Supplies correlated and uncorrelated creation cases
     *
     * @return iterable<array{bool}>
     */
    public static function correlationStates(): iterable
    {
        yield [true];
        yield [false];
    }

    /**
     * Does not read children or history for an unavailable resource
     */
    public function testUnavailableScopeDoesNotDiscloseHistoryOrChildren(): void
    {
        $workspace = WorkspaceId::generate();
        $project = ProjectId::generate();
        $database = $this->createMock(Connection::class);
        $database->method('fetchOne')->willReturn(false);
        $database->method('fetchAssociative')->willReturn(false);
        $database->expects(self::never())->method('fetchAllAssociative');
        $eventStore = $this->createMock(EventStore::class);
        $eventStore->expects(self::never())->method('readStream');
        $wayfinderViews = new PostgresWayfinderViews($database, $eventStore);

        $map = new GetWayfinderMap($workspace, $project, WayfinderMapId::generate(), Pagination::strict());
        self::assertNull($wayfinderViews->map($map));
        self::assertNull($wayfinderViews->maps(new ListWayfinderMaps($workspace, $project, Pagination::strict())));
        self::assertNull(
            $wayfinderViews->ticket(new GetWayfinderTicket($workspace, $project, WayfinderTicketId::generate()))
        );
    }
}
