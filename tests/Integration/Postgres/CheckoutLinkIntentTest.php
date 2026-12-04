<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutLinkJournal;
use App\Adapter\Persistence\Workspace\Host\PostgresHostRepository;
use App\Adapter\Persistence\Workspace\Project\PostgresProjectRepository;
use App\Application\Workspace\Checkout\CheckoutLinkIntentAudit;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\CommandHandler\LinkCheckoutHandler;
use App\Application\Workspace\Checkout\CommandHandler\PrepareCheckoutLinkHandler;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkMarker;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkProposalId;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Command\PrepareCheckoutLink;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\InMemoryCommandRouter;
use Fight\Common\Adapter\Messaging\Command\Sync\RoutingCommandBus;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTransactionalUnitOfWork;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\AccessClock;

/**
 * Exercises private preparation and database-first intent without a live writer or external entry
 */
final class CheckoutLinkIntentTest extends TestCase
{
    private Connection $connection;
    private CheckoutLinkRequest $request;
    private AccessClock $clock;
    private ?string $writeObservation = 'qualified-native-fixture';
    private string $rootObservation = 'root-mount-v1';

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->connection = $this->connection();
        $this->connection->executeStatement('TRUNCATE workspaces CASCADE');
        $this->clock = new AccessClock(new DateTimeImmutable('2026-11-07T12:00:00.654321Z'));
        $this->request = $this->request('link-key');
        $request = $this->request;
        $now = $this->clock->now();
        $this->connection->insert('workspaces', [
            'id'                => $request->workspaceId->toString(),
            'installation_slot' => 'initial',
            'created_at'        => $now->format('c')
        ]);
        $transactions = new DbalTransactionalUnitOfWork($this->connection);
        $transactions->commitTransactional(function () use ($request, $now): void {
            $host = new Host($request->hostId, $request->workspaceId, $now);
            (new PostgresHostRepository($this->connection))->addInitial($host);
            (new PostgresProjectRepository($this->connection))->add(Project::register(
                $request->projectId,
                $request->workspaceId,
                new ProjectMetadata('Project', 'project'),
                new ProjectSources(),
                $request->actorId,
                $now
            ));
        });
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->connection->close();
    }

    /**
     * Preserves exact evidence and the original pending identity after acknowledgement loss and expiry
     */
    public function testPreparationAndPendingRetry(): void
    {
        $request = $this->request;
        $bus = $this->bus($this->connection);
        $bus->execute(new PrepareCheckoutLink($request));
        $journal = new PostgresCheckoutLinkJournal($this->connection);
        $proposal = $journal->find($request);
        self::assertNotNull($proposal);
        self::assertFalse($proposal->pending);
        self::assertEquals($this->clock->now()->modify('+10 minutes'), $proposal->expiresAt);
        self::assertSame([], $this->connection->fetchAllAssociative('SELECT * FROM checkout_link_intents'));
        self::assertSame([], $this->connection->fetchAllAssociative('SELECT * FROM checkout_link_intent_audit'));
        $this->clock->time = $this->clock->time->modify('+30 seconds');
        $bus->execute(new PrepareCheckoutLink($request));
        self::assertEquals($proposal->expiresAt, $journal->find($request)?->expiresAt);
        $bus->execute(new LinkCheckout($request));
        $original = $this->connection->fetchAssociative('SELECT * FROM checkout_link_intents');
        self::assertIsArray($original);
        self::assertSame($request->operationId->toString(), $original['operation_id']);
        self::assertSame($request->checkoutId->toString(), $original['checkout_id']);
        self::assertSame($request->worktreeId->toString(), $original['worktree_id']);
        $marker = new CheckoutLinkMarker(
            $request->workspaceId,
            $request->projectId,
            $request->hostId,
            $request->checkoutId,
            1,
            $request->operationId
        );
        self::assertSame($marker->value(), $original['intended_marker']);
        self::assertSame('/fixtures/project/.git', $original['common_directory']);
        self::assertSame('/fixtures/project', $original['worktree_path']);
        self::assertSame(['checkout_link_intent_admitted'], $this->connection->fetchFirstColumn(
            'SELECT action FROM checkout_link_intent_audit'
        ));
        $this->clock->time = $this->clock->time->modify('+1 hour');
        $second = $this->connection();
        try {
            $this->bus($second, beforeObservation: self::fail(...))->execute(new LinkCheckout($request));
            $pending = (new PostgresCheckoutLinkJournal($second))->find($request);
            self::assertTrue($pending?->pending);
            self::assertSame($request->toArray(), $pending->request->toArray());
        } finally {
            $second->close();
        }
        self::assertSame([$original], $this->connection->fetchAllAssociative('SELECT * FROM checkout_link_intents'));
    }

    /**
     * Rolls the whole intent back when required audit fails, then arbitrates two overlapping requests
     */
    public function testAuditRollbackAndCompetingReservations(): void
    {
        $audit = $this->createMock(CheckoutLinkIntentAudit::class);
        $audit->expects(self::once())->method('recordIntentAudit')->willThrowException(new RuntimeException('audit'));
        $request = $this->request;
        $first = $this->bus($this->connection, $audit);
        $first->execute(new PrepareCheckoutLink($request));
        try {
            $first->execute(new LinkCheckout($request));
            self::fail('Transaction A returned without audit.');
        } catch (RuntimeException $actual) {
            self::assertSame('audit', $actual->getMessage());
        }
        self::assertFalse((new PostgresCheckoutLinkJournal($this->connection))->find($request)?->pending);
        self::assertSame([], $this->connection->fetchAllAssociative('SELECT * FROM checkout_link_intents'));
        $different = $this->request('competing-key');
        $winnerConnection = $this->connection();
        try {
            $winner = $this->bus($winnerConnection);
            $winner->execute(new PrepareCheckoutLink($different));
            $loser = $this->bus($this->connection, beforeObservation: static fn() => $winner->execute(
                new LinkCheckout($different)
            ));
            $this->expectException(CheckoutLinkConflict::class);
            $loser->execute(new LinkCheckout($request));
        } finally {
            $winnerConnection->close();
            self::assertSame([$different->operationId->toString()], $this->connection->fetchFirstColumn(
                'SELECT operation_id FROM checkout_link_intents'
            ));
            self::assertSame([$different->operationId->toString()], $this->connection->fetchFirstColumn(
                'SELECT operation_id FROM checkout_link_intent_audit'
            ));
            self::assertFalse((new PostgresCheckoutLinkJournal($this->connection))->find($request)?->pending);
        }
    }

    /**
     * Refuses read-only, changed, expired and wrong-human evidence without consuming a proposal
     */
    public function testRefusalLeavesNoIntent(): void
    {
        $bus = $this->bus($this->connection);
        $this->writeObservation = null;
        $this->refuses(fn() => $bus->execute(new PrepareCheckoutLink($this->request)));
        self::assertSame([], $this->connection->fetchAllAssociative('SELECT * FROM checkout_link_proposals'));
        $this->writeObservation = 'qualified-native-fixture';
        $bus->execute(new PrepareCheckoutLink($this->request));
        $changed = CheckoutLinkRequest::fromArray(array_replace($this->request->toArray(), [
            'actor_id' => UserId::generate()->toString()
        ]));
        $this->refuses(static fn() => $bus->execute(new LinkCheckout($changed)));
        $this->rootObservation = 'root-mount-v2';
        $this->refuses(fn() => $bus->execute(new LinkCheckout($this->request)));
        $this->rootObservation = 'root-mount-v1';
        $this->clock->time = $this->clock->time->modify('+10 minutes');
        $this->refuses(fn() => $bus->execute(new LinkCheckout($this->request)));
        $journal = new PostgresCheckoutLinkJournal($this->connection);
        self::assertFalse($journal->find($this->request)?->pending);
        $bus->execute(new PrepareCheckoutLink($this->request('fresh-key')));
        self::assertNull($journal->find($this->request));
        $this->refuses(fn() => $bus->execute(new PrepareCheckoutLink($this->request)));
        self::assertNull($journal->find($this->request));
        self::assertSame([], $this->connection->fetchAllAssociative('SELECT * FROM checkout_link_intents'));
    }

    /**
     * Checks refusal without swallowing an unexpected storage failure
     */
    private function refuses(Closure $operation): void
    {
        try {
            $operation();
            self::fail('Unexpected admission.');
        } catch (CheckoutLinkConflict $failure) {
            self::assertSame('The checkout link cannot be prepared or confirmed.', $failure->getMessage());
        }
    }

    /**
     * Composes registered internal handlers with exact synthetic Host evidence
     */
    private function bus(
        Connection $connection,
        ?CheckoutLinkIntentAudit $audit = null,
        ?Closure $beforeObservation = null
    ): RoutingCommandBus {
        $observer = $this->createStub(CheckoutObserver::class);
        $observer->method('observe')->willReturnCallback(function () use (
            $connection,
            $beforeObservation
        ): CheckoutEvidence {
            self::assertFalse($connection->isTransactionActive());
            $beforeObservation?->__invoke();

            return new CheckoutEvidence(
                'root:fixtures',
                '/fixtures',
                '/fixtures/project',
                '/fixtures/project/.git',
                '/fixtures/project/.git',
                $this->rootObservation,
                'file-objects-v1',
                false,
                [],
                [],
                [],
                nativeWriteObservation: $this->writeObservation
            );
        });
        $inspection = new InspectCheckoutLink(
            new PostgresProjectRepository($connection),
            new PostgresHostRepository($connection),
            $observer
        );
        $journal = new PostgresCheckoutLinkJournal($connection);
        $transactions = new DbalTransactionalUnitOfWork($connection);
        $router = new InMemoryCommandRouter();
        $router->registerHandler(PrepareCheckoutLink::class, new PrepareCheckoutLinkHandler(
            $inspection,
            $journal,
            $transactions,
            $this->clock
        ));
        $router->registerHandler(LinkCheckout::class, new LinkCheckoutHandler(
            $inspection,
            $journal,
            $audit ?? $journal,
            $transactions,
            $this->clock
        ));

        return new RoutingCommandBus($router);
    }

    /**
     * Generates fresh server-owned physical identities for one intended locator
     */
    private function request(string $key): CheckoutLinkRequest
    {
        return new CheckoutLinkRequest(
            $this->request->workspaceId ?? WorkspaceId::generate(),
            $this->request->projectId ?? ProjectId::generate(),
            $this->request->hostId ?? HostId::generate(),
            $this->request->actorId ?? UserId::generate(),
            'root:fixtures',
            'project',
            $key,
            CheckoutLinkProposalId::generate(),
            CheckoutLinkOperationId::generate(),
            CheckoutId::generate(),
            WorktreeId::generate(),
            $this->clock->now()
        );
    }

    /**
     * Connects only to the guarded disposable test database
     */
    private function connection(): Connection
    {
        $url = (string) getenv('TEST_DATABASE_URL');
        $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $connection = DriverManager::getConnection((new DsnParser([
            'postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'
        ]))->parse($url));
        $guard->assertConnected($connection, $expected);

        return $connection;
    }
}
