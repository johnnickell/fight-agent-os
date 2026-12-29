<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence;

use App\Adapter\Persistence\Planning\PostgresWayfinderCreationAudit;
use App\Adapter\Persistence\Planning\PostgresWayfinderRepository;
use App\Domain\Planning\Exception\WayfinderCreationConflict;
use App\Domain\Planning\WayfinderMap\Event\WayfinderMapCreated;
use App\Domain\Planning\WayfinderMap\WayfinderMap;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Planning\WayfinderTicket\Event\WayfinderTicketCreated;
use App\Domain\Planning\WayfinderTicket\WayfinderReference;
use App\Domain\Planning\WayfinderTicket\WayfinderTicket;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PgSQL\Exception as PgSqlException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fight\AccessControl\Domain\AccessControl\Agent\AgentId;
use Fight\Common\Domain\EventSourcing\EventStore;
use Fight\Common\Domain\EventSourcing\Exception\OptimisticConcurrencyException;
use Fight\Common\Domain\EventSourcing\StoredEvent;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\Event\Event;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;
use UnexpectedValueException;

/**
 * Protects Wayfinder stream persistence and reconstruction without a database
 */
final class PostgresWayfinderRepositoryTest extends TestCase
{
    private WayfinderMap $map;
    private WayfinderTicket $ticket;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->map = WayfinderMap::create(
            WayfinderMapId::generate(),
            ProjectId::generate(),
            new WayfinderMapSlug('Plan'),
            new WayfinderMapContent('Decide', 'One decision')
        );
        $this->ticket = WayfinderTicket::create(
            WayfinderTicketId::generate(),
            $this->map,
            new WayfinderReference(7),
            new WayfinderTicketContent('Which path?', 'This month')
        );
    }

    /**
     * Persists an exact envelope at version zero and separates narrative from the event
     */
    #[DataProvider('kinds')]
    public function testWritesStreamPayloadAndProjection(string $kind): void
    {
        $stored = $this->stored($kind);
        $event = $stored->message();
        $fact = $this->fact($kind);
        $projection = $this->projection($kind);
        $contentKey = $fact->contentKey();
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $next = 0;
        $database->expects(self::exactly(2))->method('insert')->willReturnCallback(function (
            string $table,
            array $row
        ) use (
            $kind,
            $contentKey,
            $projection,
            &$next
        ): int {
            if ($next++ === 0) {
                self::assertSame('wayfinder_payloads', $table);
                self::assertSame($contentKey, $row['content_key']);
                self::assertSame($this->narrative($kind), json_decode($row['payload'], true, 8, JSON_THROW_ON_ERROR));
            } else {
                self::assertSame('wayfinder_'.$kind.'s', $table);
                self::assertSame($projection, $row);
            }

            return 1;
        });
        $eventStore = $this->createMock(EventStore::class);
        $eventStore->expects(self::once())->method('append')->with($stored->streamId(), 0, [$event]);

        $this->add($kind, new PostgresWayfinderRepository($database, $eventStore, $eventStore), $event);
    }

    /**
     * Keeps complete attribution in required audit without copying narrative
     */
    #[DataProvider('kinds')]
    public function testAuditRecordsTheOriginalActorAndEvent(string $kind): void
    {
        $workspace = WorkspaceId::generate();
        $project = $this->map->getCreation()->getProjectId();
        $command = MessageId::generate()->toString();
        $agent = AgentId::generate()->toString();
        $event = new EventMessage(
            MessageId::generate(),
            new DateTimeImmutable('2026-12-01T11:05:06.123456+01:00'),
            $this->fact($kind),
            Meta::create(['command_id' => $command, 'actor_kind' => 'agent', 'actor_id' => $agent])
        );
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->expects(self::once())->method('insert')->with('wayfinder_creation_audit', [
            'event_id'     => $event->id()->toString(),
            'workspace_id' => $workspace->toString(),
            'project_id'   => $project->toString(),
            'action'       => 'wayfinder_'.$kind.'_created',
            'aggregate_id' => $this->projection($kind)['id'],
            'command_id'   => $command,
            'actor_type'   => 'agent',
            'actor_id'     => $agent,
            'created_at'   => '2026-12-01 11:05:06.123456+01:00'
        ]);

        new PostgresWayfinderCreationAudit($database)->record($workspace, $project, $event);
    }

    /**
     * Refuses either missing transaction ownership or an unrelated event before audit writes
     */
    #[DataProvider('transactionStates')]
    public function testAuditRejectsInvalidContext(bool $inTransaction): void
    {
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn($inTransaction);
        $database->expects(self::never())->method('insert');
        $event = EventMessage::create($this->createStub(Event::class));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($inTransaction ? 'Unsupported Wayfinder audit action' : 'enclosing transaction');
        new PostgresWayfinderCreationAudit($database)->record(WorkspaceId::generate(), ProjectId::generate(), $event);
    }

    /**
     * Supplies present and absent transaction state
     *
     * @return iterable<array{bool}>
     */
    public static function transactionStates(): iterable
    {
        yield [false];
        yield [true];
    }

    /**
     * Rejects an independent write or another aggregate's envelope before appending
     */
    #[DataProvider('transactionStates')]
    public function testAppendRequiresBothTransactionAndMatchingFact(bool $inTransaction): void
    {
        $database = $this->createStub(Connection::class);
        $database->method('isTransactionActive')->willReturn($inTransaction);
        $eventStore = $this->createMock(EventStore::class);
        $eventStore->expects(self::never())->method('append');
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($inTransaction ? 'must match its Wayfinder aggregate' : 'enclosing transaction');
        $this->add(
            'map',
            new PostgresWayfinderRepository($database, $eventStore, $eventStore),
            $this->stored('ticket')->message()
        );
    }

    /**
     * Reports a stale create as a conflict without inserting a second payload
     */
    public function testExpectedVersionConflictDoesNotWritePayload(): void
    {
        $stored = $this->stored('map');
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->expects(self::never())->method('insert');
        $eventStore = $this->createStub(EventStore::class);
        $eventStore->method(
            'append'
        )->willThrowException(new OptimisticConcurrencyException($stored->streamId(), 0, 1));

        $this->expectException(WayfinderCreationConflict::class);
        $this->add('map', new PostgresWayfinderRepository($database, $eventStore, $eventStore), $stored->message());
    }

    /**
     * Translates known uniqueness claims but does not disguise an unrelated storage failure
     *
     * @phpstan-param class-string<Throwable> $failure
     */
    #[DataProvider('violations')]
    public function testClassifiesProjectionUniqueness(string $kind, string $constraint, string $failure): void
    {
        $exception = new UniqueConstraintViolationException(
            new PgSqlException('duplicate key violates unique constraint "'.$constraint.'"', '23505'),
            null
        );
        $database = $this->createStub(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->method('insert')->willReturnCallback(
            static fn (string $table): int => $table === 'wayfinder_payloads' ? 1 : throw $exception
        );
        $this->expectException($failure);
        $eventStore = $this->createStub(EventStore::class);
        $this->add(
            $kind,
            new PostgresWayfinderRepository($database, $eventStore, $eventStore),
            $this->stored($kind)->message()
        );
    }

    /**
     * Distinguishes map slugs and ticket references from unknown database claims
     *
     * @return iterable<array{string, string, class-string<Throwable>}>
     */
    public static function violations(): iterable
    {
        yield ['map', 'uq_wayfinder_map_project_slug', WayfinderCreationConflict::class];
        yield ['ticket', 'uq_wayfinder_ticket_project_reference', WayfinderCreationConflict::class];
        yield ['ticket', 'some_other_claim', UniqueConstraintViolationException::class];
    }

    /**
     * Requires both the locked projection and its authoritative same-Project stream
     */
    #[DataProvider('parentStates')]
    public function testLocksAndChecksParent(string $state): void
    {
        $project = $state === 'different' ? ProjectId::generate() : $this->map->getCreation()->getProjectId();
        $mapId = $this->map->getCreation()->getMapId();
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->expects(self::exactly($state === 'missing' ? 1 : 2))->method('fetchOne')->willReturnMap([
            ['SELECT id FROM wayfinder_maps WHERE project_id = ? AND id = ? AND active FOR SHARE',
                [$project->toString(), $mapId->toString()], [], $state === 'missing' ? false : $mapId->toString()],
            ['SELECT payload FROM wayfinder_payloads WHERE content_key = ?',
                [$this->map->getCreation()->contentKey()], [],
                json_encode($this->narrative('map'), JSON_THROW_ON_ERROR)]
        ]);
        $eventStore = $this->createMock(EventStore::class);
        $eventStore->expects($state === 'missing' ? self::never() : self::once())->method('readStream')
            ->willReturn([$this->stored('map')]);
        if ($state === 'different') {
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessage('scope does not match');
        }
        self::assertEquals(
            $state === 'missing' ? null : $this->map,
            new PostgresWayfinderRepository($database, $eventStore, $eventStore)->lockActiveMap($project, $mapId)
        );
    }

    /**
     * Supplies absent, mismatched and valid locked parent states
     *
     * @return iterable<array{string}>
     */
    public static function parentStates(): iterable
    {
        yield ['missing'];
        yield ['different'];
        yield ['valid'];
    }

    /**
     * Uses the allocated Project number and refuses a missing allocation result
     */
    #[DataProvider('allocations')]
    public function testReferenceAllocation(string|false $result): void
    {
        $project = ProjectId::generate();
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->expects(self::once())->method('fetchOne')->with(self::anything(), [$project->toString()])
            ->willReturn($result);
        if ($result === false) {
            $this->expectException(LogicException::class);
            $this->expectExceptionMessage('did not return a number');
        }
        $eventStore = $this->createStub(EventStore::class);
        $reference = new PostgresWayfinderRepository($database, $eventStore, $eventStore)
            ->nextReference($project);
        self::assertSame('WF-107', $reference->toString());
    }

    /**
     * Supplies database allocation outcomes
     *
     * @return iterable<array{string|false}>
     */
    public static function allocations(): iterable
    {
        yield ['107'];
        yield [false];
    }

    /**
     * Refuses to reconstruct a root from an absent stream, unrelated fact or missing narrative
     */
    #[DataProvider('replayFailures')]
    public function testRejectsIncompleteAuthoritativeState(string $kind, string $state, string $failure): void
    {
        $database = $this->createStub(Connection::class);
        $database->method('fetchOne')->willReturn(false);
        $eventStore = $this->createStub(EventStore::class);
        $eventStore->method('readStream')->willReturn(match ($state) {
            'empty' => [],
            'different' => [$this->stored($kind === 'map' ? 'ticket' : 'map')],
            default => [$this->stored($kind)]
        });
        $repository = new PostgresWayfinderRepository($database, $eventStore, $eventStore);
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage($failure);
        if ($kind === 'map') {
            $repository->replayMap($this->map->getCreation()->getMapId());
        } else {
            $repository->replayTicket($this->ticket->getCreation()->getTicketId());
        }
    }

    /**
     * Supplies failure modes that must not create a current view from partial history
     *
     * @return iterable<array{string, string, string}>
     */
    public static function replayFailures(): iterable
    {
        yield ['map', 'empty', 'Invalid Wayfinder creation stream'];
        yield ['map', 'different', 'Invalid Wayfinder map creation event'];
        yield ['ticket', 'different', 'Invalid Wayfinder ticket creation event'];
        yield ['ticket', 'missing', 'Missing Wayfinder creation payload'];
    }

    /**
     * Reconstructs the selected Project's current views without changing history or audit
     */
    public function testRebuildUsesOnlyCommittedEventsThroughTheCapturedHead(): void
    {
        $map = $this->stored('map');
        $ticket = $this->stored('ticket');
        $project = $this->map->getCreation()->getProjectId();
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->method('fetchOne')->willReturnOnConsecutiveCalls(
            $project->toString(),
            2,
            json_encode($this->narrative('map'), JSON_THROW_ON_ERROR),
            json_encode($this->narrative('ticket'), JSON_THROW_ON_ERROR)
        );
        $mutations = [];
        $database->expects(self::exactly(3))->method('executeStatement')->willReturnCallback(
            static function (string $sql, array $parameters) use (&$mutations): int {
                $mutations[] = [strtok($sql, "\n"), $parameters];

                return 1;
            }
        );
        $database->expects(self::exactly(2))->method('insert')->willReturnMap([
            ['wayfinder_maps', $this->projection('map'), [], 1],
            ['wayfinder_tickets', $this->projection('ticket'), [], 1]
        ]);
        $eventStore = $this->createMock(EventStore::class);
        $eventStore->expects(self::never())->method('append');
        $eventStore->expects(self::exactly(2))->method('readStream')->willReturnCallback(
            static function (StreamId $stream) use ($map, $ticket): array {
                $stored = $stream->aggregateName() === 'wayfinder_map' ? $map : $ticket;
                self::assertEquals($stored->streamId(), $stream);

                return [$stored];
            }
        );
        $committedEventStore = $this->createMock(EventStore::class);
        $committedEventStore->expects(self::once())->method('readAllAfter')->with(0, 200)
            ->willReturn([$map, $ticket, $this->stored('ticket', 3)]);

        new PostgresWayfinderRepository($database, $eventStore, $committedEventStore)->rebuildProject($project);

        $scope = [$project->toString()];
        self::assertSame([
            ['DELETE FROM wayfinder_tickets WHERE project_id = ?', $scope],
            ['DELETE FROM wayfinder_maps WHERE project_id = ?', $scope],
            ['INSERT INTO wayfinder_ticket_counters (project_id, allocated) VALUES (?, ?)', [...$scope, 7]]
        ], $mutations);
    }

    /**
     * Fails when the target is absent or committed history has an unexplained gap
     */
    #[DataProvider('transactionStates')]
    public function testCannotRebuildIncompleteState(bool $hasProject): void
    {
        $database = $this->createStub(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->method('fetchOne')->willReturnOnConsecutiveCalls($hasProject ? 'present' : false, 1);
        $eventStore = $this->createStub(EventStore::class);
        $eventStore->method('readAllAfter')->willReturn([]);
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage($hasProject ? 'ended before the recorded position' : 'absent Project');
        new PostgresWayfinderRepository($database, $eventStore, $eventStore)->rebuildProject(ProjectId::generate());
    }

    /**
     * Supplies both independent aggregate types
     *
     * @return iterable<array{string}>
     */
    public static function kinds(): iterable
    {
        yield ['map'];
        yield ['ticket'];
    }

    /**
     * Builds a stored creation event at its supplied committed position
     */
    private function stored(string $kind, ?int $position = null): StoredEvent
    {
        return new StoredEvent(
            new StreamId('wayfinder_'.$kind, $this->id($kind)),
            'planning.wayfinder_'.$kind.'_created',
            1,
            1,
            $position ?? ($kind === 'map' ? 1 : 2),
            EventMessage::create($this->fact($kind))
        );
    }

    /**
     * Supplies the aggregate's exact semantic fact
     */
    private function fact(string $kind): WayfinderMapCreated|WayfinderTicketCreated
    {
        return $kind === 'map' ? $this->map->getCreation() : $this->ticket->getCreation();
    }

    /**
     * Returns the corresponding aggregate identity
     */
    private function id(string $kind): string
    {
        $id = $kind === 'map' ? $this->map->getCreation()->getMapId() : $this->ticket->getCreation()->getTicketId();

        return $id->toString();
    }

    /**
     * Calls the aggregate-specific repository operation
     */
    private function add(string $kind, PostgresWayfinderRepository $repository, EventMessage $message): void
    {
        if ($kind === 'map') {
            $repository->addMap($this->map, $message);
        } else {
            $repository->addTicket($this->ticket, $message);
        }
    }

    /**
     * Supplies expected persisted narrative independent of database output
     *
     * @return array<string, string>
     */
    private function narrative(string $kind): array
    {
        if ($kind === 'map') {
            return ['destination' => 'Decide', 'done_condition' => 'One decision'];
        }

        return ['question' => 'Which path?', 'boundary' => 'This month'];
    }

    /**
     * Supplies expected projection and natural key fields
     *
     * @return array<string, int|string>
     */
    private function projection(string $kind): array
    {
        return $this->narrative($kind) + [
            'id' => $this->id($kind), 'project_id' => $this->map->getCreation()->getProjectId()->toString()
        ] + ($kind === 'map' ? ['slug' => 'plan', 'active' => 'true'] : [
            'map_id' => $this->map->getCreation()->getMapId()->toString(), 'reference_number' => 7
        ]) + ['stream_version' => 1];
    }
}
