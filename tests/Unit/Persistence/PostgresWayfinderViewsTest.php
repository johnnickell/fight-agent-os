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
            100000
        );
        $scope = [$query->workspaceId->toString(), $query->projectId->toString(), $query->mapId->toString()];
        $rows = [];
        for ($number = 51; $number <= 101; $number++) {
            $rows[] = [
                'id'               => WayfinderTicketId::generate()->toString(),
                'reference_number' => (string) $number,
                'stream_version'   => '1'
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
            ->with(self::anything(), [$scope[1], $scope[2], 100000])->willReturn($rows);
        $events = $this->createStub(EventStore::class);
        $events->method('readStream')->willReturn([]);

        $result = new PostgresWayfinderViews($database, $events)->map($query);

        self::assertNotNull($result);
        self::assertEquals($query->mapId, $result->map->id);
        self::assertSame(['path', 'A decision', 'One answer', 1], [
            $result->map->slug, $result->destination, $result->doneCondition, $result->map->version
        ]);
        self::assertSame(100050, $result->nextOffset);
        self::assertCount(50, $result->tickets);
        self::assertSame('WF-051', $result->tickets[0]->reference->toString());
        self::assertSame($rows[49]['id'], $result->tickets[49]->id->toString());
    }

    /**
     * Scopes the root page to the requested Workspace and Project and marks the last page
     */
    public function testListsScopedMapsWithoutAFollowingPage(): void
    {
        $query = new ListWayfinderMaps(WorkspaceId::generate(), ProjectId::generate(), 10);
        $scope = [$query->workspaceId->toString(), $query->projectId->toString()];
        $mapId = WayfinderMapId::generate();
        $database = $this->createMock(Connection::class);
        $database->expects(self::once())->method('fetchOne')->with(self::anything(), $scope)->willReturn($scope[1]);
        $database->expects(self::once())->method('fetchAllAssociative')->with(self::anything(), [...$scope, 10])
            ->willReturn([['id' => $mapId->toString(), 'slug' => 'path', 'stream_version' => '1']]);
        $events = $this->createMock(EventStore::class);
        $events->expects(self::never())->method('readStream');

        $page = new PostgresWayfinderViews($database, $events)->maps($query);

        self::assertNotNull($page);
        self::assertNull($page->nextOffset);
        self::assertCount(1, $page->maps);
        self::assertEquals($mapId, $page->maps[0]->id);
    }

    /**
     * Offers a continuation for a full root page at the former HTTP offset cap
     */
    public function testListsMapContinuationBeyondFormerOffsetCap(): void
    {
        $query = new ListWayfinderMaps(WorkspaceId::generate(), ProjectId::generate(), 100000);
        $rows = [];
        for ($index = 0; $index < 51; ++$index) {
            $rows[] = ['id' => WayfinderMapId::generate()->toString(), 'slug' => 'path-'.$index, 'stream_version' => 1];
        }
        $database = $this->createStub(Connection::class);
        $database->method('fetchOne')->willReturn($query->projectId->toString());
        $database->method('fetchAllAssociative')->willReturn($rows);

        $page = new PostgresWayfinderViews($database, $this->createStub(EventStore::class))->maps($query);

        self::assertNotNull($page);
        self::assertCount(50, $page->maps);
        self::assertSame(100050, $page->nextOffset);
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
            static fn(string $sql, array $params): int => match ($params) {
                ['path', ...$scope] => 0,
                [...$scope, $map->toString()] => 1,
                default => throw new \LogicException('Unexpected scope')
            }
        );
        $database->expects(self::never())->method('executeStatement');
        $events = $this->createMock(EventStore::class);
        $events->expects(self::never())->method('readStream');
        $views = new PostgresWayfinderViews($database, $events);

        self::assertFalse($views->previewMapCreation($mapQuery)?->eligible);
        self::assertTrue($views->previewTicketCreation($ticketQuery)?->eligible);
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
            $query->workspaceId->toString(), $query->projectId->toString(), $query->ticketId->toString()
        ])->willReturn([
            'id'               => $query->ticketId->toString(),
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
        $meta = $actor->toArray() + [
            'command_id'      => $command->toString(),
            'causation_id'    => $cause->toString(),
            'internal_marker' => 'not public'
        ];
        if ($correlation !== null) {
            $meta['correlation_id'] = $correlation->toString();
            $meta['request_correlation_id'] = str_repeat('b', 32);
        }
        $fact = $this->createStub(Event::class);
        $message = new EventMessage(MessageId::generate(), $occurred, $fact, Meta::create($meta));
        $stream = new StreamId('wayfinder_ticket', $query->ticketId->toString());
        $events = $this->createMock(EventStore::class);
        $events->expects(self::once())->method('readStream')->with($stream)->willReturn([
            new StoredEvent($stream, 'planning.wayfinder_ticket_created', 1, 1, 9, $message)
        ]);

        $view = new PostgresWayfinderViews($database, $events)->ticket($query);

        self::assertNotNull($view);
        self::assertEquals($parent, $view->mapId);
        self::assertEquals($query->ticketId, $view->ticket->id);
        self::assertSame('WF-101', $view->ticket->reference->toString());
        self::assertSame(['Which path?', 'This month'], [$view->question, $view->boundary]);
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
        )], $view->history);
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
        $events = $this->createMock(EventStore::class);
        $events->expects(self::never())->method('readStream');
        $views = new PostgresWayfinderViews($database, $events);

        self::assertNull($views->map(new GetWayfinderMap($workspace, $project, WayfinderMapId::generate())));
        self::assertNull($views->maps(new ListWayfinderMaps($workspace, $project)));
        self::assertNull($views->ticket(new GetWayfinderTicket($workspace, $project, WayfinderTicketId::generate())));
    }
}
