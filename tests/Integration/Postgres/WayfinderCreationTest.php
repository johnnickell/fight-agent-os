<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\Planning\PostgresWayfinderRepository;
use App\Adapter\Persistence\PostgresConnection;
use App\Domain\Planning\Exception\WayfinderCreationConflict;
use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderMap\Command\CreateWayfinderMap;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Planning\WayfinderTicket\Command\CreateWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Event\WayfinderTicketCreated;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\EventSourcing\EventStore;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Utility\ClassName;
use PHPUnit\Framework\TestCase;

/**
 * Class WayfinderCreationTest
 */
final class WayfinderCreationTest extends TestCase
{
    private Container $container;
    private Connection $observer;
    private WorkspaceId $workspaceId;
    private UserId $userId;
    private ProjectId $projectId;
    private CommandBus $commandBus;

    /**
     * Uses the configured bus and two separate guarded PostgreSQL sessions
     */
    protected function setUp(): void
    {
        $url = (string) getenv('TEST_DATABASE_URL');
        $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
        $target = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $this->observer = PostgresConnection::fromUrl($url);
        $guard->assertConnected($this->observer, $target);
        $this->container = require dirname(__DIR__, 3).'/config/services.php';
        $connection = PostgresConnection::fromUrl($url);
        $guard->assertConnected($connection, $target);
        $this->container->set(Connection::class, static fn(): Connection => $connection);
        $this->clearOwnedFixtures();
        $this->commandBus = $this->container->get(CommandBus::class);
        $this->workspaceId = WorkspaceId::generate();
        $this->userId = UserId::generate();
        $this->observer->insert('workspaces', [
            'id'                => $this->workspaceId->toString(),
            'installation_slot' => 'initial',
            'created_at'        => '2026-12-01T00:00:00Z'
        ]);
        $this->projectId = $this->addProject('primary');
    }

    /**
     * Clears isolated test state after the owning fixtures settle
     */
    protected function tearDown(): void
    {
        $this->clearOwnedFixtures();
        $this->observer->close();
    }

    /**
     * Proves committed provenance, payload separation, projection and post-commit visibility
     */
    public function testCommittedTicketHasAuthoritativeReplayAndSafePersistentFacts(): void
    {
        $mapId = $this->createMap();
        $ticketId = WayfinderTicketId::generate();
        $correlationId = MessageId::generate();
        $published = [];
        $this->container->get(EventDispatcher::class)->addHandler(
            ClassName::underscore(WayfinderTicketCreated::class),
            function (EventMessage $message) use (&$published): void {
                $published[] = $message;
                self::assertSame(1, (int) $this->observer->fetchOne('SELECT count(*) FROM wayfinder_tickets'));
                self::assertSame(2, (int) $this->observer->fetchOne('SELECT count(*) FROM wayfinder_creation_audit'));
            }
        );
        $this->commandBus->execute($this->ticket($mapId, $ticketId, $correlationId));
        $eventStore = $this->container->get(EventStore::class);
        $streamId = new StreamId('wayfinder_ticket', $ticketId->toString());
        $stored = iterator_to_array($eventStore->readStream($streamId))[0];
        self::assertCount(1, $published);
        self::assertSame($published[0]->id()->toString(), $stored->message()->id()->toString());
        self::assertSame(1, $stored->streamVersion());
        self::assertSame(1, $stored->schemaVersion());
        self::assertSame('planning.wayfinder_ticket_created', $stored->eventName());
        $metadata = $stored->message()->meta()->toArray();
        self::assertSame('user', $metadata['actor_kind']);
        self::assertSame($this->userId->toString(), $metadata['actor_id']);
        self::assertSame($metadata['command_id'], $metadata['causation_id']);
        self::assertSame($correlationId->toString(), $metadata['correlation_id']);
        $repository = $this->container->get(PostgresWayfinderRepository::class);
        $ticket = $repository->replayTicket($ticketId);
        self::assertSame('WF-001', $ticket->getCreation()->getReference()->toString());
        self::assertSame('Synthetic content marker', $ticket->getContent()->getQuestion());
        self::assertStringNotContainsString('Synthetic content marker', (string) $this->observer->fetchOne(
            'SELECT payload FROM event_store_events WHERE message_id = ?',
            [$stored->message()->id()->toString()]
        ));
        $question = $this->observer->fetchOne('SELECT question FROM wayfinder_tickets');
        self::assertSame($ticket->getContent()->getQuestion(), $question);
    }

    /**
     * Rebuilds the same map and ticket Views and allocator without rewriting event or audit rows
     */
    public function testRebuildRestoresViewsFromAuthoritativeStreams(): void
    {
        $mapId = $this->createMap();
        $ticketId = WayfinderTicketId::generate();
        $this->commandBus->execute($this->ticket($mapId, $ticketId));
        $queryBus = $this->container->get(QueryBus::class);
        $mapQuery = new GetWayfinderMap($this->workspaceId, $this->projectId, $mapId, Pagination::strict());
        $ticketQuery = new GetWayfinderTicket($this->workspaceId, $this->projectId, $ticketId);
        $map = $queryBus->fetch($mapQuery);
        $ticket = $queryBus->fetch($ticketQuery);
        $events = $this->observer->fetchAllAssociative('SELECT * FROM event_store_events ORDER BY global_position');
        $audit = $this->observer->fetchAllAssociative('SELECT * FROM wayfinder_creation_audit ORDER BY event_id');
        $this->observer->executeStatement('TRUNCATE wayfinder_maps, wayfinder_tickets, wayfinder_ticket_counters');
        $this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
            fn() => $this->container->get(PostgresWayfinderRepository::class)->rebuildProject($this->projectId)
        );
        self::assertEquals($map, $queryBus->fetch($mapQuery));
        self::assertEquals($ticket, $queryBus->fetch($ticketQuery));
        self::assertSame($events, $this->observer->fetchAllAssociative(
            'SELECT * FROM event_store_events ORDER BY global_position'
        ));
        self::assertSame($audit, $this->observer->fetchAllAssociative(
            'SELECT * FROM wayfinder_creation_audit ORDER BY event_id'
        ));
        self::assertSame(1, (int) $this->observer->fetchOne('SELECT allocated FROM wayfinder_ticket_counters'));
    }

    /**
     * Hides a map and ticket when their IDs are read through another active Project
     */
    public function testReadsDoNotCrossProjectScope(): void
    {
        $mapId = $this->createMap();
        $ticketId = WayfinderTicketId::generate();
        $this->commandBus->execute($this->ticket($mapId, $ticketId));
        $otherProjectId = $this->addProject('other');
        $queryBus = $this->container->get(QueryBus::class);
        $queries = [
            new GetWayfinderMap($this->workspaceId, $otherProjectId, $mapId, Pagination::strict()),
            new GetWayfinderTicket($this->workspaceId, $otherProjectId, $ticketId)
        ];
        foreach ($queries as $query) {
            try {
                $queryBus->fetch($query);
                self::fail('Expected the resource to be unavailable through another Project');
            } catch (ResourceNotFound $failure) {
                self::assertSame(ResourceNotFound::class, $failure::class);
            }
        }
    }

    /**
     * Rolls back append, audit, payload, projection and allocation if required audit fails
     */
    public function testAuditFailureRollsBackAndTentativeReferenceMayBeSelectedAgain(): void
    {
        $mapId = $this->createMap();
        $this->observer->executeStatement(<<<'SQL'
ALTER TABLE wayfinder_creation_audit ADD CONSTRAINT wayfinder_fixture_reject_ticket
CHECK (action <> 'wayfinder_ticket_created')
SQL);
        try {
            $this->commandBus->execute($this->ticket($mapId, WayfinderTicketId::generate()));
            self::fail('Expected rollback when the required audit insert is rejected');
        } catch (DriverException $exception) {
            self::assertSame('23514', $exception->getSQLState());
        } finally {
            $this->observer->executeStatement(
                'ALTER TABLE wayfinder_creation_audit DROP CONSTRAINT wayfinder_fixture_reject_ticket'
            );
        }
        self::assertSame([1, 1, 1, 1, 0, 0], $this->counts());
        $second = WayfinderTicketId::generate();
        $this->commandBus->execute($this->ticket($mapId, $second));
        self::assertSame([2, 2, 2, 1, 1, 1], $this->counts());
        self::assertSame(1, (int) $this->observer->fetchOne('SELECT reference_number FROM wayfinder_tickets'));
        self::assertSame($second->toString(), $this->observer->fetchOne('SELECT id FROM wayfinder_tickets'));
    }

    /**
     * Refuses both identity and same-Project slug conflicts without partial appends
     */
    public function testMapUniquenessRollsBackDistinctAttempt(): void
    {
        $mapId = $this->createMap();
        foreach ([$mapId, WayfinderMapId::generate()] as $duplicate) {
            try {
                $this->createMap($duplicate);
                self::fail('Expected committed identity or slug to conflict');
            } catch (WayfinderCreationConflict) {
                self::assertSame([1, 1, 1, 1, 0, 0], $this->counts());
            }
        }
    }

    /**
     * Rejects missing, cross-Project and inactive parents without consuming a reference
     */
    public function testRejectsIneligibleParents(): void
    {
        $mapId = $this->createMap();
        $otherProjectId = $this->addProject('other');
        $this->assertRejectedParent(new CreateWayfinderTicket(
            $this->workspaceId,
            $otherProjectId,
            $mapId,
            WayfinderTicketId::generate(),
            new PlanningActor($this->userId),
            new WayfinderTicketContent('Question', 'Boundary')
        ));
        $this->assertRejectedParent($this->ticket(WayfinderMapId::generate(), WayfinderTicketId::generate()));
        $this->observer->executeStatement(
            'UPDATE wayfinder_maps SET active = false WHERE id = ?',
            [$mapId->toString()]
        );
        $this->assertRejectedParent($this->ticket($mapId, WayfinderTicketId::generate()));
    }

    /**
     * Registers an active Project fixture through its actual repository
     */
    private function addProject(string $slug): ProjectId
    {
        $project = Project::register(
            ProjectId::generate(),
            $this->workspaceId,
            new ProjectMetadata('Synthetic Project', $slug),
            new ProjectSources(null, []),
            $this->userId,
            new DateTimeImmutable('2026-12-01T00:00:00Z')
        );
        $this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
            fn() => $this->container->get(ProjectRepository::class)->add($project)
        );

        return $project->getId();
    }

    /**
     * Checks that parent rejection leaves every persisted creation effect untouched
     */
    private function assertRejectedParent(CreateWayfinderTicket $command): void
    {
        try {
            $this->commandBus->execute($command);
            self::fail('Expected unavailable parent');
        } catch (ResourceNotFound) {
            self::assertSame([1, 1, 1, 1, 0, 0], $this->counts());
        }
    }

    /**
     * Clears Wayfinder and owning Workspace test rows in the guarded database
     */
    private function clearOwnedFixtures(): void
    {
        $this->observer->executeStatement('TRUNCATE wayfinder_payloads, event_store_events, workspaces CASCADE');
        $this->observer->executeStatement('UPDATE event_store_global_position SET position = 0 WHERE singleton = 1');
    }

    /**
     * Takes a committed row count for each required creation effect
     *
     * @return list<int>
     */
    private function counts(): array
    {
        $row = $this->observer->fetchNumeric(<<<'SQL'
SELECT (SELECT count(*) FROM event_store_events), (SELECT count(*) FROM wayfinder_creation_audit),
       (SELECT count(*) FROM wayfinder_payloads), (SELECT count(*) FROM wayfinder_maps),
       (SELECT count(*) FROM wayfinder_tickets), (SELECT count(*) FROM wayfinder_ticket_counters)
SQL);
        self::assertIsArray($row);

        return array_map(intval(...), $row);
    }

    /**
     * Creates a map through the registered command bus
     */
    private function createMap(?WayfinderMapId $mapId = null): WayfinderMapId
    {
        $mapId ??= WayfinderMapId::generate();
        $this->commandBus->execute(new CreateWayfinderMap(
            $this->workspaceId,
            $this->projectId,
            $mapId,
            new PlanningActor($this->userId),
            new WayfinderMapSlug('decision'),
            new WayfinderMapContent('Decide', 'One accepted choice')
        ));

        return $mapId;
    }

    /**
     * Creates a synthetic ticket command with no preallocated human reference
     */
    private function ticket(
        WayfinderMapId $mapId,
        WayfinderTicketId $ticketId,
        ?MessageId $correlation = null
    ): CreateWayfinderTicket {
        return new CreateWayfinderTicket(
            $this->workspaceId,
            $this->projectId,
            $mapId,
            $ticketId,
            new PlanningActor($this->userId),
            new WayfinderTicketContent('Synthetic content marker', 'Bounded to the fixture'),
            $correlation
        );
    }
}
