<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence;

use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutLinkJournal;
use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutLinks;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkConfirmationSubject;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkExecutorId;
use App\Domain\Workspace\Checkout\CheckoutLinkMarker;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkProposalId;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use App\Domain\Workspace\Checkout\CheckoutLinkResult;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\FirstLinkConfirmation;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PgSQL\Exception as PgSqlException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Class PostgresCheckoutLinkJournalTest
 *
 * Protects exact proposal reconstruction and safe conflict classification
 */
final class PostgresCheckoutLinkJournalTest extends TestCase
{
    private CheckoutLinkRequest $request;
    private FirstLinkConfirmation $confirmation;
    /** @var array<string, mixed>|null */
    private ?array $nativeRow = null;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $now = new DateTimeImmutable('2026-12-04T12:00:00.123456+02:00');
        $request = new CheckoutLinkRequest(
            WorkspaceId::generate(),
            ProjectId::generate(),
            HostId::generate(),
            UserId::generate(),
            'root:fixtures',
            'worktree',
            'key',
            CheckoutLinkProposalId::generate(),
            CheckoutLinkOperationId::generate(),
            CheckoutId::generate(),
            WorktreeId::generate(),
            $now
        );
        $this->request = $request;
        $this->confirmation = new FirstLinkConfirmation(
            $request->operationId,
            $request->checkoutId,
            $request->worktreeId,
            $request->idempotencyKey,
            $request->actorId,
            Project::register(
                $request->projectId,
                $request->workspaceId,
                new ProjectMetadata('Project', 'project'),
                new ProjectSources(),
                $request->actorId,
                $now
            ),
            new Host($request->hostId, $request->workspaceId, $now),
            new CheckoutEvidence(
                'root:fixtures',
                '/fixtures',
                '/fixtures/worktree',
                '/fixtures/git',
                '/fixtures/git',
                'root-v1',
                'object-v1',
                false,
                [],
                [],
                [],
                nativeWriteObservation: 'write-mount-v1'
            ),
            CheckoutSourceMatch::NO_MATCH,
            $now
        );
    }

    /**
     * Reconstructs the private exact request after storage changes timestamp offsets and rejects corrupt binding
     */
    public function testPrivateRoundTrip(): void
    {
        $row = null;
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturn('0');
        $connection->method('insert')->willReturnCallback(static function (
            string $table,
            array $inserted
        ) use (&$row): int {
            $row = $inserted + ['operation_id' => null, 'result_id' => null];

            return 1;
        });
        $connection->method('fetchAssociative')->willReturnCallback(static function () use (&$row): array|false {
            return $row ?? false;
        });
        $journal = new PostgresCheckoutLinkJournal($connection);
        self::assertNull($journal->find($this->request));
        $journal->addProposal($this->request, $this->confirmation, $this->request->issuedAt);
        self::assertIsArray($row);
        $row['expires_at'] = '2026-12-04T10:10:00.123456Z';
        $retained = $journal->find($this->request);
        self::assertNotNull($retained);
        self::assertEquals($this->confirmation->expiresAt, $retained->expiresAt);
        self::assertSame($this->request->toArray(), $retained->request->toArray());
        self::assertTrue($retained->accepts($this->confirmation, $this->request->issuedAt));
        $request = $this->request;
        $row = array_replace($row, [
            'operation_id'     => $request->operationId->toString(),
            'checkout_id'      => $request->checkoutId->toString(),
            'worktree_id'      => $request->worktreeId->toString(),
            'common_directory' => '/fixtures/git',
            'worktree_path'    => '/fixtures/worktree',
            'generation'       => '1',
            'intended_marker'  => 'reserved bytes'
        ]);
        $pending = $journal->find($request);
        self::assertTrue($pending?->pending);
        self::assertSame('reserved bytes', $pending->reservation?->intendedMarker);
        self::assertEquals($request->operationId, $pending->reservation->operationId);
        $row = array_replace($row, [
            'result_id'         => $request->operationId->toString(),
            'result_project'    => $request->projectId->toString(),
            'result_host'       => $request->hostId->toString(),
            'result_checkout'   => $request->checkoutId->toString(),
            'result_worktree'   => $request->worktreeId->toString(),
            'result_generation' => '1'
        ]);
        $complete = $journal->findAdmittedOperation($request->workspaceId, $request->actorId, $request->operationId);
        self::assertFalse($complete?->pending);
        self::assertTrue($complete->admitted());
        self::assertEquals($request->checkoutId, $complete->result?->checkoutId);
        self::assertEquals($request->worktreeId, $complete->result?->worktreeId);
        self::assertSame(1, $complete->result?->generation);
        $row['binding'] = base64_encode('different exact bytes');
        $this->expectException(LogicException::class);
        $journal->find($this->request);
    }

    /**
     * Restores exact native proposal and human consent without making a legacy proposal confirmable
     */
    public function testNativeConfirmationRoundTrip(): void
    {
        $request = CheckoutLinkRequest::fromArray(array_replace($this->request->toArray(), [
            'idempotency_key' => $this->request->operationId->toString(),
            'native'          => [str_repeat('a', 32), str_repeat('b', 32), '/fixtures', [1, 2, 3],
                '/fixtures/worktree', '/fixtures/git', '/fixtures/git', str_repeat('c', 64), str_repeat('d', 64),
                'detached', [], [], []]
        ]));
        $subject = new CheckoutLinkConfirmationSubject(
            $request->workspaceId,
            $request->projectId,
            $request->actorId,
            $request->operationId
        );
        $confirmedAt = $request->issuedAt->modify('+1 minute');
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturnCallback(fn(): array|false => $this->nativeRow ?? false);
        $connection->method('insert')->willReturnCallback(function (string $table, array $values): int {
            $this->nativeRow = $values + ['operation_id' => null, 'result_id' => null];

            return 1;
        });
        $connection->method('executeStatement')->willReturnCallback(function (string $sql, array $params): int {
            if (str_starts_with($sql, 'UPDATE') && $this->nativeRow !== null && $this->nativeRow['id'] === $params[1]) {
                $this->nativeRow['confirmed_at'] ??= $params[0];
            }

            return 1;
        });
        $journal = new PostgresCheckoutLinkJournal($connection);
        self::assertNull($journal->findNativeProposal($subject));
        $journal->addProposal($this->request, $this->confirmation, $request->issuedAt);
        self::assertNull($journal->findNativeProposal($subject));
        $journal->addProposal($request, $this->confirmation, $request->issuedAt);
        $journal->recordConfirmation($request->proposalId, $confirmedAt);
        $recovered = $journal->findNativeProposal($subject);
        self::assertNotNull($recovered);
        self::assertEquals($confirmedAt, $recovered->confirmedAt);
        self::assertSame($request->native?->facts(), $recovered->request->native?->facts());
        self::assertNull($journal->findNativeProposal(new CheckoutLinkConfirmationSubject(
            $request->workspaceId,
            ProjectId::generate(),
            $request->actorId,
            $request->operationId
        )));
    }

    /**
     * Writes reserved identifiers and exact history without leaking marker data or remote configuration
     */
    public function testPersistExactFinalization(): void
    {
        $request = $this->request;
        $checkout = new Checkout(
            $request->checkoutId,
            $request->workspaceId,
            $request->projectId,
            $request->hostId,
            'root:fixtures',
            '/git'
        );
        $worktree = new Worktree($request->worktreeId, $checkout->id, '/worktree', '/git/worktrees/worktree');
        $result = new CheckoutLinkResult(
            $request->operationId,
            $request->projectId,
            $request->hostId,
            $checkout->id,
            $worktree->id,
            1
        );
        $executor = CheckoutLinkExecutorId::generate();
        $inserted = [];
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::exactly(4))->method('insert')->willReturnCallback(static function (
            string $table,
            array $data
        ) use (&$inserted): int {
            $inserted[$table] = $data;

            return 1;
        });
        $links = new PostgresCheckoutLinks($connection);
        $links->addCheckout($checkout, $result->operationId, $result->generation);
        $links->addWorktree($worktree, $result->operationId);
        (new PostgresCheckoutLinkJournal($connection))->recordResult($result);
        $links->recordCompletion($result, $request->actorId, $executor, $checkout, $worktree, $request->issuedAt);
        self::assertSame($checkout->id->toString(), $inserted['worktrees']['checkout_id']);
        self::assertSame($worktree->id->toString(), $inserted['checkout_link_results']['worktree_id']);
        self::assertSame($checkout->commonDirectory, $inserted['checkout_link_completion_audit']['common_directory']);
        self::assertSame($worktree->adminDirectory, $inserted['checkout_link_completion_audit']['admin_directory']);
        self::assertSame($executor->toString(), $inserted['checkout_link_completion_audit']['executor_id']);
        self::assertSame($request->actorId->toString(), $inserted['checkout_link_completion_audit']['actor_id']);
        self::assertSame(
            ['operation_id', 'project_id', 'host_id', 'checkout_id', 'worktree_id', 'generation'],
            array_keys($inserted['checkout_link_results'])
        );
    }

    /**
     * Refuses missing locked subjects and persistence outside the owning transaction
     *
     * @phpstan-param class-string<Throwable>|null $expectedFailure
     */
    #[DataProvider('lockCases')]
    public function testWorkspaceFence(bool $inTransaction, int|string|false $subject, ?string $expectedFailure): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn($inTransaction);
        $connection->method('fetchOne')->willReturn($subject);
        if ($expectedFailure !== null) {
            $this->expectException($expectedFailure);
        } else {
            $connection->expects(self::exactly(3))->method('fetchOne');
        }
        new PostgresCheckoutLinkJournal($connection)->lockSubjects($this->request);
    }

    /**
     * Supplies absence, valid scope and wrong transaction state
     *
     * @return iterable<array{bool, int|string|false, class-string|null}>
     */
    public static function lockCases(): iterable
    {
        yield [false, false, LogicException::class];
        yield [true, false, CheckoutLinkConflict::class];
        yield [true, 'present', null];
    }

    /**
     * Keeps concurrent pending work bounded without overwriting an existing proposal
     */
    public function testProposalLimit(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturn('32');
        $connection->expects(self::never())->method('insert');
        $this->expectException(CheckoutLinkConflict::class);
        new PostgresCheckoutLinkJournal($connection)->addProposal(
            $this->request,
            $this->confirmation,
            $this->request->issuedAt
        );
    }

    /**
     * Translates only the exact owned unique claim failures
     *
     * @phpstan-param class-string<Throwable> $expectedFailure
     */
    #[DataProvider('knownConstraint')]
    public function testClaimConflict(string $constraint, string $expectedFailure): void
    {
        $request = $this->request;
        $connection = $this->createStub(Connection::class);
        $connection->method('insert')->willThrowException(new UniqueConstraintViolationException(
            new PgSqlException('duplicate key value violates unique constraint "'.$constraint.'"', '23505'),
            null
        ));
        $marker = new CheckoutLinkMarker(
            $request->workspaceId,
            $request->projectId,
            $request->hostId,
            $request->checkoutId,
            1,
            $request->operationId
        );
        $this->expectException($expectedFailure);
        new PostgresCheckoutLinkJournal($connection)->addIntent(
            $request,
            $this->confirmation->evidence,
            $marker,
            $request->issuedAt
        );
    }

    /**
     * Supplies a named business conflict and an unexpected storage fault
     *
     * @return iterable<array{string, class-string}>
     */
    public static function knownConstraint(): iterable
    {
        yield ['uq_checkout_link_worktree_path', CheckoutLinkConflict::class];
        yield ['unexpected_constraint', UniqueConstraintViolationException::class];
    }

    /**
     * Records only operation, time and the audit fact, not paths or configuration bytes
     */
    public function testAuditRedaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('insert')->with('checkout_link_intent_audit', [
            'operation_id' => $this->request->operationId->toString(),
            'action'       => 'checkout_link_intent_admitted',
            'recorded_at'  => '2026-12-04 12:00:00.123456+02:00'
        ])->willReturn(1);
        new PostgresCheckoutLinkJournal($connection)->recordIntentAudit($this->request, $this->request->issuedAt);
    }
}
