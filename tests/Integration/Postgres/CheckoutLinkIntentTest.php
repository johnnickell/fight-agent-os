<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutLinkJournal;
use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutLinks;
use App\Adapter\Persistence\Workspace\Host\PostgresHostRepository;
use App\Adapter\Persistence\Workspace\Project\PostgresProjectRepository;
use App\Application\Workspace\Checkout\CheckoutLinkCompletionAudit;
use App\Application\Workspace\Checkout\CheckoutLinkIntentAudit;
use App\Application\Workspace\Checkout\CheckoutLinkWriterBoundary;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\CommandHandler\FinalizeCheckoutLinkHandler;
use App\Application\Workspace\Checkout\CommandHandler\LinkCheckoutHandler;
use App\Application\Workspace\Checkout\CommandHandler\PrepareCheckoutLinkHandler;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkExecutorId;
use App\Domain\Workspace\Checkout\CheckoutLinkMarker;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkProposalId;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use App\Domain\Workspace\Checkout\Command\FinalizeCheckoutLink;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Command\PrepareCheckoutLink;
use App\Domain\Workspace\Checkout\Event\CheckoutLinked;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\Event\WorktreeLinked;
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
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Domain\Messaging\Event\Event;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\AccessClock;

/**
 * Exercises database-first checkout linking with injected Host evidence, not a live writer or external entry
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
        self::assertNull($journal->findAdmittedOperation(
            $request->workspaceId,
            $request->actorId,
            $request->operationId
        ));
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
            $journal = new PostgresCheckoutLinkJournal($second);
            $pending = $journal->findAdmittedOperation($request->workspaceId, $request->actorId, $request->operationId);
            self::assertNull($journal->findAdmittedOperation(
                $request->workspaceId,
                UserId::generate(),
                $request->operationId
            ));
            self::assertNull($journal->findAdmittedOperation(
                WorkspaceId::generate(),
                $request->actorId,
                $request->operationId
            ));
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
     * Preserves pending reservations on refusal or B rollback and commits the exact link and audit once
     */
    public function testFinalizeRollbackAndLostAcknowledgement(): void
    {
        $request = $this->request;
        $command = new FinalizeCheckoutLink($request);
        $bus = $this->bus($this->connection);
        $bus->execute(new PrepareCheckoutLink($request));
        $bus->execute(new LinkCheckout($request));
        $intent = $this->connection->fetchAssociative('SELECT * FROM checkout_link_intents');
        self::assertIsArray($intent);
        $journal = new PostgresCheckoutLinkJournal($this->connection);
        $executor = CheckoutLinkExecutorId::generate();
        $writer = $this->writer($intent['intended_marker'], $executor);
        $events = $this->createMock(EventDispatcher::class);
        $events->expects(self::never())->method('trigger');
        $this->connection->executeStatement('UPDATE projects SET source_revision = source_revision + 1');
        $this->refuses(fn() => $this->finalizer($this->connection, $writer, $events)->execute($command));
        $this->connection->executeStatement('UPDATE projects SET source_revision = source_revision - 1');
        $audit = $this->createMock(CheckoutLinkCompletionAudit::class);
        $audit->expects(self::once())->method('recordCompletion')->willThrowException(new RuntimeException('audit'));
        $broken = $this->finalizer($this->connection, $writer, $events, $audit);
        try {
            $broken->execute($command);
            self::fail('Transaction B returned without its audit.');
        } catch (RuntimeException $failure) {
            self::assertSame('audit', $failure->getMessage());
        }
        foreach (['checkouts', 'worktrees', 'checkout_link_results', 'checkout_link_completion_audit'] as $table) {
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.$table));
        }
        self::assertTrue($journal->find($request)?->pending);
        self::assertSame($intent, $this->connection->fetchAssociative('SELECT * FROM checkout_link_intents'));
        $second = $this->connection();
        try {
            $replyLost = $this->createMock(EventDispatcher::class);
            $replyLost->expects(self::once())->method('trigger')->willReturnCallback(function (Event $fact) use (
                $second,
                $request
            ): void {
                self::assertInstanceOf(CheckoutLinked::class, $fact);
                self::assertFalse($this->connection->isTransactionActive());
                self::assertNotNull((new PostgresCheckoutLinkJournal($second))->find($request)?->result);
                throw new RuntimeException('response lost after commit');
            });
            try {
                $this->finalizer($this->connection, $writer, $replyLost)->execute($command);
                self::fail('Did not exercise post-commit failure.');
            } catch (RuntimeException $failure) {
                self::assertSame('response lost after commit', $failure->getMessage());
            }
            $unusedWriter = $this->createMock(CheckoutLinkWriterBoundary::class);
            $unusedWriter->expects(self::never())->method('withReadback');
            $this->finalizer($second, $unusedWriter, $events)->execute($command);
            $original = (new PostgresCheckoutLinkJournal($second))->findAdmittedOperation(
                $request->workspaceId,
                $request->actorId,
                $request->operationId
            );
            self::assertFalse($original?->pending);
            self::assertEquals($request->operationId, $original->result?->operationId);
            self::assertEquals($request->checkoutId, $original->result?->checkoutId);
            self::assertEquals($request->worktreeId, $original->result?->worktreeId);
            self::assertSame(1, $original->result?->generation);
        } finally {
            $second->close();
        }
        $history = $this->connection->fetchAssociative('SELECT * FROM checkout_link_completion_audit');
        self::assertIsArray($history);
        self::assertSame($request->actorId->toString(), $history['actor_id']);
        self::assertSame($executor->toString(), $history['executor_id']);
        self::assertSame('/fixtures/project/.git', $history['common_directory']);
        self::assertSame('/fixtures/project', $history['worktree_path']);
        self::assertSame('/fixtures/project/.git', $history['admin_directory']);
        self::assertSame(1, (int) $history['checkout_revision']);
        self::assertSame(1, (int) $history['worktree_revision']);
        self::assertArrayNotHasKey('intended_marker', $history);
        $worktreeCheckout = $this->connection->fetchOne('SELECT checkout_id FROM worktrees');
        $checkoutProject = $this->connection->fetchOne('SELECT project_id FROM checkouts');
        self::assertSame($request->checkoutId->toString(), $worktreeCheckout);
        self::assertSame($request->projectId->toString(), $checkoutProject);
    }

    /**
     * Drives two overlapping exact-operation calls over separate connections without sleeps
     */
    public function testOnlyOneFinalizerWins(): void
    {
        $bus = $this->bus($this->connection);
        $bus->execute(new PrepareCheckoutLink($this->request));
        $bus->execute(new LinkCheckout($this->request));
        $command = new FinalizeCheckoutLink($this->request);
        $marker = $this->connection->fetchOne('SELECT intended_marker FROM checkout_link_intents');
        self::assertIsString($marker);
        $executor = CheckoutLinkExecutorId::generate();
        $second = $this->connection();
        try {
            $winningFacts = [];
            $winnerEvents = $this->createMock(EventDispatcher::class);
            $winnerEvents->expects(self::exactly(2))->method('trigger')->willReturnCallback(
                static function (Event $fact) use (&$winningFacts, $second): void {
                    self::assertFalse($second->isTransactionActive());
                    $winningFacts[] = $fact::class;
                }
            );
            $firstEvents = $this->createMock(EventDispatcher::class);
            $firstEvents->expects(self::never())->method('trigger');
            $winner = $this->finalizer($second, $this->writer($marker, $executor), $winnerEvents);
            $first = $this->finalizer($this->connection, $this->writer(
                $marker,
                $executor,
                static fn() => $winner->execute($command)
            ), $firstEvents);
            $first->execute($command);
            self::assertSame([CheckoutLinked::class, WorktreeLinked::class], $winningFacts);
            foreach (['checkouts', 'worktrees', 'checkout_link_results', 'checkout_link_completion_audit'] as $table) {
                self::assertSame(1, (int) $second->fetchOne('SELECT COUNT(*) FROM '.$table));
            }
        } finally {
            $second->close();
        }
    }

    /**
     * Supplies trusted readback fixtures without any actual marker or native-lock operation
     */
    private function writer(
        string $marker,
        CheckoutLinkExecutorId $executorId,
        ?Closure $beforeExclusion = null
    ): CheckoutLinkWriterBoundary {
        $writer = $this->createStub(CheckoutLinkWriterBoundary::class);
        $writer->method('withReadback')->willReturnCallback(function (
            CheckoutLinkRequest $request,
            string $commonDirectory,
            Closure $finalize
        ) use (
            $marker,
            $executorId,
            $beforeExclusion
): void {
            self::assertFalse($this->connection->isTransactionActive());
            self::assertEquals($this->request, $request);
            self::assertSame('/fixtures/project/.git', $commonDirectory);
            $beforeExclusion?->__invoke();
            $finalize($executorId, new CheckoutEvidence(
                'root:fixtures',
                '/fixtures',
                '/fixtures/project',
                '/fixtures/project/.git',
                '/fixtures/project/.git',
                $this->rootObservation,
                'file-objects-v1',
                true,
                [],
                [],
                [],
                nativeWriteObservation: $this->writeObservation
            ), [$marker], []);
        });

        return $writer;
    }

    /**
     * Composes the internal B handler on one guarded connection
     */
    private function finalizer(
        Connection $connection,
        CheckoutLinkWriterBoundary $writer,
        EventDispatcher $events,
        ?CheckoutLinkCompletionAudit $audit = null
    ): RoutingCommandBus {
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects(self::never())->method('observe');
        $links = new PostgresCheckoutLinks($connection);
        $router = new InMemoryCommandRouter();
        $router->registerHandler(FinalizeCheckoutLink::class, new FinalizeCheckoutLinkHandler(
            new PostgresCheckoutLinkJournal($connection),
            $writer,
            new InspectCheckoutLink(
                new PostgresProjectRepository($connection),
                new PostgresHostRepository($connection),
                $observer
            ),
            $links,
            $links,
            $audit ?? $links,
            new DbalTransactionalUnitOfWork($connection),
            $events,
            $this->clock
        ));

        return new RoutingCommandBus($router);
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
