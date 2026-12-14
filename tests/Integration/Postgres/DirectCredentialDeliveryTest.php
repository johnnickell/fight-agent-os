<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Console\SafeConsoleApplication;
use App\Adapter\CredentialDelivery\CanonicalCredentialLink;
use App\Adapter\CredentialDelivery\InMemoryCredentialDeliveryProvider;
use App\Adapter\CredentialDelivery\InvitationMailProvider;
use App\Adapter\CredentialDelivery\NullCredentialDeliveryProvider;
use App\Adapter\CredentialDelivery\PasswordResetMailProvider;
use App\Adapter\CredentialDelivery\SodiumCredentialDeliveryCipher;
use App\Adapter\Mail\MailDelivery;
use App\Adapter\Mail\MailMessage;
use App\Adapter\Persistence\AccessControl\ActivationGrant\PostgresActivationGrantRepository;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Application\CredentialDelivery\CredentialExpiryRunner;
use App\Application\CredentialDelivery\CredentialRecoveryRunner;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\DeliverUserInvitationHandler;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\InvitationDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\Audit\AnonymousId;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditAction;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidence;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditGrantOutcome;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryClaimToken;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryFailure;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\CredentialDeliveryAbsent;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\FindCredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\FindDueCredentialDeliveries;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\FindExpiredCredentialDeliveries;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\DeliverPasswordReset;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;
use Fight\AccessControl\Domain\AccessControl\User\Event\UserInvited;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;
use Fight\Common\Application\Templating\TemplateEngine;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\AccessClock;

/**
 * Proves direct package delivery against guarded PostgreSQL
 */
final class DirectCredentialDeliveryTest extends TestCase
{
    private Connection $connection;
    /** @var list<Connection> */
    private array $workerConnections = [];
    private Container $container;
    private UserId $userId;
    private DateTimeImmutable $now;
    private SodiumCredentialDeliveryCipher $activationCipher;
    private SodiumCredentialDeliveryCipher $resetCipher;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $url = getenv('TEST_DATABASE_URL');
        $host = getenv('TEST_DATABASE_ALLOWED_HOST');
        self::assertIsString($url);
        self::assertIsString($host);
        $guard = new DatabaseTargetGuard(array_map('trim', explode(',', $host)));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $this->connection = DriverManager::getConnection((new DsnParser([
            'postgres'   => 'pdo_pgsql',
            'postgresql' => 'pdo_pgsql'
        ]))->parse($url));
        $guard->assertConnected($this->connection, $expected);
        $this->connection->executeStatement('ALTER TABLE audit_evidence DROP CONSTRAINT IF EXISTS delivery_test_abort');
        $this->connection->executeStatement(
            'TRUNCATE audit_evidence, activation_grants, password_reset_grants, users CASCADE'
        );
        $this->now = new DateTimeImmutable('2026-10-02T12:00:00+00:00');
        $this->userId = UserId::generate();
        $this->connection->insert('users', [
            'id'                                => $this->userId->toString(),
            'email'                             => 'delivery@example.test',
            'state'                             => 'active',
            'password_hash'                     => password_hash('fixture-password', PASSWORD_BCRYPT, ['cost' => 4]),
            'authentication_version'            => 1,
            'authentication_authority_revision' => 0,
            'authorization_assignment_revision' => 0,
            'pending_email_change'              => null,
            'email_change_reservation_revision' => 0,
            'canonical_email_revision'          => 0,
            'created_at'                        => $this->now->format('Y-m-d H:i:s.uP'),
            'updated_at'                        => $this->now->format('Y-m-d H:i:s.uP')
        ]);
        $key = bin2hex(random_bytes(32));
        $this->activationCipher = new SodiumCredentialDeliveryCipher($key, 'activation');
        $this->resetCipher = new SodiumCredentialDeliveryCipher($key, 'password_reset');
        $this->container = require dirname(__DIR__, 3).'/config/services.php';
        $this->container->set(Connection::class, fn(): Connection => $this->connection);
        $this->container->set(
            InvitationDeliveryCipher::class,
            fn(): InvitationDeliveryCipher => $this->activationCipher
        );
        $this->container->set(
            PasswordResetDeliveryCipher::class,
            fn(): PasswordResetDeliveryCipher => $this->resetCipher
        );
        $this->container->set(Clock::class, fn(): Clock => new class ($this->now) implements Clock {
            /**
             * Constructs the controllable clock
             */
            public function __construct(public DateTimeImmutable $time)
            {
            }

            /**
             * @inheritDoc
             */
            public function now(): DateTimeImmutable
            {
                return $this->time;
            }
        });
    }

    /**
     * Releases owned database sessions even when container closures retain the fixture
     */
    protected function tearDown(): void
    {
        foreach ($this->workerConnections as $connection) {
            $connection->close();
        }
        $this->workerConnections = [];
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    /**
     * Distinguishes explicit status absence from a safe found result at the real entry
     */
    public function testConsoleStatusReportsExplicitAbsenceAndFoundWork(): void
    {
        $application = $this->container->get(SafeConsoleApplication::class);
        $grant = $this->seed('activation');
        $absentId = ActivationDeliveryId::generate()->toString();
        $foundId = $grant->getDelivery()->getId()->toString();
        foreach ([[$absentId, 3], [$foundId, 0]] as [$id, $expectedExit]) {
            $output = new BufferedOutput();
            $exit = $application->run(
                new ArgvInput(['console', 'credential:delivery', 'status', 'activation', $id, '--internal']),
                $output
            );
            self::assertSame($expectedExit, $exit);
            $status = json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR);
            if ($expectedExit === 3) {
                self::assertSame(['found' => false, 'delivery' => null], $status);
            } else {
                self::assertTrue($status['found']);
                self::assertSame($foundId, $status['delivery']['delivery_id']);
                self::assertArrayNotHasKey('ciphertext', $status['delivery']);
            }
        }
    }

    /**
     * Proves claim commit, transaction-free invocation, typed outcomes and safe status for both families
     */
    public function testDirectHandlersCommitClaimsBeforeProviderAndRecordOutcomes(): void
    {
        $this->seed('activation');
        $reset = $this->seed('password_reset');
        $seen = [];
        $this->provider(function (CredentialDeliveryInvocation $invocation) use (&$seen): CredentialDeliveryOutcome {
            self::assertFalse($this->connection->isTransactionActive());
            $row = $this->row($invocation->getPurpose());
            self::assertSame('claimed', $row['delivery_status']);
            self::assertSame(1, (int) $row['delivery_attempt_count']);
            $seen[] = [$invocation->getPurpose(), $invocation->getIdempotencyId(), $invocation->getCredential()];

            if ($invocation->getPurpose() === 'activation') {
                return CredentialDeliveryOutcome::DELIVERED;
            }

            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        });
        self::assertCount(2, $this->queryBus()->fetch(new FindDueCredentialDeliveries($this->now, 10)));
        $this->dispatch('activation');
        $this->dispatch('password_reset');
        self::assertCount(2, $seen);
        self::assertSame('delivered', $this->row('activation')['delivery_status']);
        self::assertNull($this->row('activation')['delivery_ciphertext']);
        self::assertSame('retry_pending', $this->row('password_reset')['delivery_status']);
        self::assertSame($reset->getDelivery()->getId()->toString(), $seen[1][1]);
        $due = $this->queryBus()->fetch(new FindDueCredentialDeliveries($this->now->modify('+1 minute'), 10));
        self::assertSame($seen[1][1], $due[0]->getDeliveryId()->toString());
        $status = $this->queryBus()->fetch(new FindCredentialDeliveryStatus('password_reset', $seen[1][1]));
        self::assertSame(CredentialDeliveryStatus::RETRY_PENDING, $status->getStatus());
        self::assertSame(CredentialDeliveryFailure::RETRYABLE_PROVIDER, $status->getLastFailure());
        self::assertStringNotContainsString($seen[1][2], var_export($status, true));
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
    }

    /**
     * Proves a post-commit package event routes to its direct handler
     */
    public function testImmediateEventCoordinatesCommittedWork(): void
    {
        $grant = $this->seed('activation');
        self::assertInstanceOf(ActivationGrant::class, $grant);
        $calls = 0;
        $this->provider(function (CredentialDeliveryInvocation $invocation) use (&$calls): CredentialDeliveryOutcome {
            self::assertFalse($this->connection->isTransactionActive());
            self::assertSame('claimed', $this->row('activation')['delivery_status']);
            $calls++;

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $this->container->get(EventDispatcher::class)->trigger(new UserInvited(
            $this->userId,
            $this->userId,
            $grant->getDelivery()->getId(),
            EmailAddress::fromString('delivery@example.test'),
            $this->now
        ));
        self::assertSame(1, $calls);
        self::assertSame('delivered', $this->row('activation')['delivery_status']);
    }

    /**
     * Proves terminal work cannot reach a provider again
     */
    public function testTerminalWorkCannotInvokeProvider(): void
    {
        $this->seed('activation');
        $calls = 0;
        $this->provider(function () use (&$calls): CredentialDeliveryOutcome {
            $calls++;

            return CredentialDeliveryOutcome::PERMANENT_FAILURE;
        });
        $this->dispatch('activation');
        self::assertSame('permanent_failure', $this->row('activation')['delivery_status']);
        self::assertNull($this->row('activation')['delivery_ciphertext']);
        self::assertSame([], $this->queryBus()->fetch(new FindDueCredentialDeliveries($this->now, 10)));
        $this->expectException(StateConflict::class);
        try {
            $this->dispatch('activation');
        } finally {
            self::assertSame(1, $calls);
        }
    }

    /**
     * Rejects a retry before its due time without changing the committed failure
     */
    #[DataProvider('purposes')]
    public function testPrematureRetryCannotInvokeProvider(string $purpose): void
    {
        $this->seed($purpose);
        $calls = 0;
        $this->provider(function () use (&$calls): CredentialDeliveryOutcome {
            $calls++;

            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        });
        $this->dispatch($purpose);
        $before = $this->row($purpose);
        self::assertSame('retry_pending', $before['delivery_status']);
        self::assertSame(1, (int) $before['delivery_attempt_count']);
        self::assertSame([], $this->queryBus()->fetch(new FindDueCredentialDeliveries($this->now, 10)));
        $this->expectException(StateConflict::class);
        try {
            $this->dispatch($purpose);
        } finally {
            self::assertSame(1, $calls);
            self::assertSame($before, $this->row($purpose));
            self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
        }
    }

    /**
     * Rejects duplicate delivery after a committed success without another provider call
     */
    #[DataProvider('purposes')]
    public function testDeliveredDuplicateCannotInvokeProvider(string $purpose): void
    {
        $this->seed($purpose);
        $calls = 0;
        $this->provider(function () use (&$calls): CredentialDeliveryOutcome {
            $calls++;

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $this->dispatch($purpose);
        $before = $this->row($purpose);
        self::assertSame('delivered', $before['delivery_status']);
        self::assertNull($before['delivery_ciphertext']);
        $this->expectException(StateConflict::class);
        try {
            $this->dispatch($purpose);
        } finally {
            self::assertSame(1, $calls);
            self::assertSame($before, $this->row($purpose));
            self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
        }
    }

    /**
     * Rejects the old delivery ID after a newer grant generation is committed
     */
    #[DataProvider('purposes')]
    public function testReplacedGenerationCannotInvokeProvider(string $purpose): void
    {
        $old = $this->seed($purpose);
        $new = $this->issue($purpose);
        if ($purpose === 'activation') {
            $grantRepository = $this->container->get(ActivationGrantRepository::class);
        } else {
            $grantRepository = $this->container->get(PasswordResetGrantRepository::class);
        }
        $terminal = $old->revoke($this->now);
        self::assertTrue($this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
            fn(): bool => $grantRepository->replaceWithSuccessor($old, $terminal, $new)
        ));
        $oldId = $old->getDelivery()->getId()->toString();
        $newId = $new->getDelivery()->getId()->toString();
        $oldRow = $this->rowForDelivery($purpose, $oldId);
        $newRow = $this->rowForDelivery($purpose, $newId);
        self::assertSame('invalidated', $oldRow['delivery_status']);
        self::assertNull($oldRow['delivery_ciphertext']);
        self::assertSame('pending', $newRow['delivery_status']);
        self::assertSame(0, (int) $newRow['delivery_attempt_count']);
        $auditCount = (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence');
        $calls = 0;
        $this->provider(function () use (&$calls): CredentialDeliveryOutcome {
            $calls++;

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $this->expectException(StateConflict::class);
        try {
            $this->dispatchGrant($old);
        } finally {
            self::assertSame(0, $calls);
            self::assertSame($oldRow, $this->rowForDelivery($purpose, $oldId));
            self::assertSame($newRow, $this->rowForDelivery($purpose, $newId));
            self::assertSame($auditCount, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
        }
    }

    /**
     * Supplies the two directly registered package delivery families
     *
     * @return iterable<string, array{string}>
     */
    public static function purposes(): iterable
    {
        yield 'invitation' => ['activation'];
        yield 'password reset' => ['password_reset'];
    }

    /**
     * Proves absent work cannot reach a provider
     */
    public function testAbsentWorkCannotInvokeProvider(): void
    {
        $calls = 0;
        $this->provider(function () use (&$calls): CredentialDeliveryOutcome {
            $calls++;

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $this->expectException(StateConflict::class);
        try {
            $this->container->get(CommandBus::class)->execute(new DeliverUserInvitation(
                $this->userId,
                $this->userId,
                ActivationDeliveryId::generate()
            ));
        } finally {
            self::assertSame(0, $calls);
        }
    }

    /**
     * Proves an originating rollback leaves no invocable delivery
     */
    public function testRolledBackGrantCannotInvokeProvider(): void
    {
        $raw = bin2hex(random_bytes(32));
        $grant = ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION,
            $this->userId,
            ActivationCredential::fromString($raw),
            $this->now,
            $this->now->modify('+1 hour'),
            EmailAddress::fromString('delivery@example.test'),
            $this->activationCipher->encrypt($raw)
        );
        $this->connection->beginTransaction();
        self::assertTrue($this->container->get(ActivationGrantRepository::class)->add($grant));
        $this->connection->rollBack();
        $calls = 0;
        $this->provider(function () use (&$calls): CredentialDeliveryOutcome {
            $calls++;

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $this->expectException(StateConflict::class);
        try {
            $this->container->get(CommandBus::class)->execute(new DeliverUserInvitation(
                $this->userId,
                $this->userId,
                $grant->getDelivery()->getId()
            ));
        } finally {
            self::assertSame(0, $calls);
            self::assertSame([], $this->queryBus()->fetch(new FindDueCredentialDeliveries($this->now, 10)));
        }
    }

    /**
     * Proves a superseded claim cannot commit its provider outcome
     */
    public function testStaleOutcomeCannotOverwriteRevocation(): void
    {
        $this->seed('activation');
        $this->provider(function (): CredentialDeliveryOutcome {
            self::assertFalse($this->connection->isTransactionActive());
            $grantRepository = $this->container->get(ActivationGrantRepository::class);
            $claimed = $grantRepository->getLatestByUserId($this->userId);
            $this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
                fn(): bool => $grantRepository->replace($claimed, $claimed->revoke($this->now->modify('+1 minute')))
            );

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $this->expectException(StateConflict::class);
        try {
            $this->dispatch('activation');
        } finally {
            self::assertSame('invalidated', $this->row('activation')['delivery_status']);
            self::assertNull($this->row('activation')['delivery_ciphertext']);
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
        }
    }

    /**
     * Proves unexpected provider failure persists only the package safe classification
     */
    #[DataProvider('purposes')]
    public function testUnexpectedProviderExceptionRemainsRetryableWithoutErrorDisclosure(string $purpose): void
    {
        $grant = $this->seed($purpose);
        $before = $this->row($purpose);
        $markers = [
            'password'     => bin2hex(random_bytes(32)),
            'provider_key' => bin2hex(random_bytes(32)),
            'sql'          => 'SELECT private_'.bin2hex(random_bytes(16)),
            'stack'        => '/private/'.bin2hex(random_bytes(16)).'.php',
            'digest'       => $before['credential_digest'],
            'ciphertext'   => $before['delivery_ciphertext']
        ];
        $rawCredential = null;
        $this->provider(static function (CredentialDeliveryInvocation $invocation) use (
            $markers,
            &$rawCredential
        ): CredentialDeliveryOutcome {
            $rawCredential = $invocation->getCredential();
            throw new RuntimeException(json_encode(
                [...$markers, 'grant' => $rawCredential],
                JSON_THROW_ON_ERROR
            ));
        });
        $this->dispatch($purpose);
        self::assertIsString($rawCredential);
        $row = $this->row($purpose);
        self::assertSame('retry_pending', $row['delivery_status']);
        self::assertSame('unexpected_provider', $row['delivery_last_failure']);
        self::assertSame($before['credential_digest'], $row['credential_digest']);
        self::assertSame($before['delivery_ciphertext'], $row['delivery_ciphertext']);
        $status = $this->queryBus()->fetch(new FindCredentialDeliveryStatus(
            $purpose,
            $grant->getDelivery()->getId()->toString()
        ));
        $surfaces = [
            var_export($status, true),
            json_encode($this->connection->fetchAllAssociative('SELECT * FROM audit_evidence'), JSON_THROW_ON_ERROR)
        ];
        foreach ([...$markers, 'grant' => $rawCredential] as $family => $marker) {
            foreach ($surfaces as $surface) {
                self::assertFalse(str_contains($surface, $marker), $family.' reached status or audit');
            }
        }
        // Protected digest/ciphertext storage is intentional; provider diagnostics are not.
        foreach (['password', 'provider_key', 'sql', 'stack'] as $family) {
            self::assertFalse(str_contains(json_encode($row, JSON_THROW_ON_ERROR), $markers[$family]));
        }
        self::assertFalse(str_contains(json_encode($row, JSON_THROW_ON_ERROR), $rawCredential));
    }

    /**
     * Proves a claim that expires during invocation cannot confirm a stale outcome
     */
    public function testExpiredClaimRemainsDiscoverableWithStableIdentity(): void
    {
        $grant = $this->seed('activation');
        self::assertInstanceOf(ActivationGrant::class, $grant);
        $clock = $this->container->get(Clock::class);
        $seen = [];
        $probe = function (CredentialDeliveryInvocation $invocation) use ($clock, &$seen): CredentialDeliveryOutcome {
            $seen[] = $invocation->getIdempotencyId();
            $clock->time = $this->now->modify('+5 minutes');

            return CredentialDeliveryOutcome::DELIVERED;
        };
        $this->provider($probe);
        $this->expectException(StateConflict::class);
        try {
            $this->dispatch('activation');
        } finally {
            self::assertSame([$grant->getDelivery()->getId()->toString()], $seen);
            self::assertSame('claimed', $this->row('activation')['delivery_status']);
            $due = $this->queryBus()->fetch(new FindDueCredentialDeliveries($clock->time, 10));
            self::assertSame($seen[0], $due[0]->getDeliveryId()->toString());
        }
    }

    /**
     * Confirms outcomes only before the exact fractional grant-capped lease deadline
     */
    #[DataProvider('fractionalOutcomeTimes')]
    public function testFractionalDeliveryDeadlineCannotCommitLateOutcome(string $purpose, int $offset): void
    {
        $this->now = new DateTimeImmutable('2026-10-02T12:00:00.500000Z');
        $grant = $this->seed($purpose);
        $expiry = $grant->getExpiresAt();
        $clock = new AccessClock($expiry->modify('-400000 microseconds'));
        $this->container->set(Clock::class, static fn(): Clock => $clock);
        $calls = 0;
        $claimed = null;
        $this->provider(function () use (
            $clock,
            $expiry,
            $offset,
            $purpose,
            &$calls,
            &$claimed
        ): CredentialDeliveryOutcome {
            ++$calls;
            $claimed = $this->row($purpose);
            $clock->time = $expiry->modify(sprintf('%+d microseconds', $offset));

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $denied = false;
        try {
            $this->dispatch($purpose);
        } catch (StateConflict) {
            $denied = true;
        }

        self::assertSame(1, $calls);
        self::assertIsArray($claimed);
        self::assertEquals($expiry, new DateTimeImmutable($claimed['delivery_lease_until']));
        self::assertSame($offset >= 0, $denied, 'No grace at or after a precise grant-capped lease deadline');
        $after = $this->row($purpose);
        if ($offset >= 0) {
            self::assertSame($claimed, $after);
            self::assertSame('claimed', $after['delivery_status']);
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
        } else {
            self::assertSame('delivered', $after['delivery_status']);
            self::assertNull($after['delivery_ciphertext']);
            self::assertEquals($clock->time, new DateTimeImmutable($after['delivery_last_outcome_at']));
        }
    }

    /**
     * Supplies both families immediately before, at and after fractional expiry
     *
     * @return iterable<string, array{string, int}>
     */
    public static function fractionalOutcomeTimes(): iterable
    {
        foreach (['activation', 'password_reset'] as $purpose) {
            foreach ([-1, 0, 1, 400000] as $offset) {
                yield $purpose.' '.$offset => [$purpose, $offset];
            }
        }
    }

    /**
     * Recovers loss after transient link rendering but before an external mail effect or outcome commit
     */
    public function testRecoveryAfterDecryptionBeforeExternalMailEffect(): void
    {
        $grant = $this->seed('activation');
        $ids = [];
        $digests = [];
        $mail = $this->createMock(MailDelivery::class);
        $mail->method('deliver')->willReturnCallback(static function (MailMessage $message) use (
            &$ids,
            &$digests
        ): CredentialDeliveryOutcome {
            $ids[] = $message->idempotencyId;
            [, , $text, $html] = $message->content();
            $digests[] = hash('sha256', $text.$html);
            if (count($ids) === 1) {
                // Materialized content is never retained and no external effect has occurred.
                throw new RuntimeException('Controlled interruption before SMTP.');
            }

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $provider = new InvitationMailProvider(
            new CanonicalCredentialLink('https://example.test', '/activate'),
            $this->container->get(TemplateEngine::class),
            $mail,
            $this->queryBus()
        );
        $worker = $this->freshWorker($provider);
        $innerUnitOfWork = $worker->get(TransactionalUnitOfWork::class);
        $interrupted = new class ($innerUnitOfWork) implements TransactionalUnitOfWork {
            private int $commits = 0;

            /**
             * Constructs the controlled outcome-persistence interruption
             */
            public function __construct(private readonly TransactionalUnitOfWork $innerUnitOfWork)
            {
            }

            /**
             * @inheritDoc
             */
            public function commitTransactional(callable $operation): mixed
            {
                if (++$this->commits === 2) {
                    throw new RuntimeException('Controlled loss before outcome persistence.');
                }

                return $this->innerUnitOfWork->commitTransactional($operation);
            }

            /**
             * @inheritDoc
             */
            public function isClosed(): bool
            {
                return $this->innerUnitOfWork->isClosed();
            }
        };
        $worker->set(TransactionalUnitOfWork::class, static fn(): TransactionalUnitOfWork => $interrupted);
        try {
            $this->recover($worker)->run(1, 1);
            self::fail('The controlled loss must leave the committed claim recoverable.');
        } catch (RuntimeException $exception) {
            self::assertSame('Controlled loss before outcome persistence.', $exception->getMessage());
        }
        self::assertCount(1, $ids);
        self::assertSame('claimed', $this->row('activation')['delivery_status']);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
        $this->container->get(Clock::class)->time = $this->now->modify('+5 minutes');
        self::assertSame(1, $this->recover($this->freshWorker($provider))->run(1, 1)['dispatched']);
        self::assertSame(array_fill(0, 2, $grant->getDelivery()->getId()->toString()), $ids);
        self::assertCount(2, $digests);
        self::assertSame($digests[0], $digests[1]);
        self::assertSame('delivered', $this->row('activation')['delivery_status']);
        self::assertNull($this->row('activation')['delivery_ciphertext']);
        self::assertSame(2, (int) $this->row('activation')['delivery_attempt_count']);
    }

    /**
     * Proves provider acceptance followed by a failed outcome commit retains the generation identity
     */
    public function testProviderSuccessThenOutcomeRollbackReusesIdempotencyIdentity(): void
    {
        $grant = $this->seed('activation');
        $ids = [];
        $digests = [];
        $mail = $this->createMock(MailDelivery::class);
        $mail->method('deliver')->willReturnCallback(function (MailMessage $message) use (
            &$ids,
            &$digests
        ): CredentialDeliveryOutcome {
            $ids[] = $message->idempotencyId;
            [, , $text, $html] = $message->content();
            $digests[] = hash('sha256', $text.$html);
            if (count($ids) === 1) {
                // Reject the outcome audit write after the mapped mail effect without changing claim persistence.
                $this->connection->executeStatement(
                    'ALTER TABLE audit_evidence ADD CONSTRAINT delivery_test_abort CHECK (false) NOT VALID'
                );
            }

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $provider = new InvitationMailProvider(
            new CanonicalCredentialLink('https://example.test', '/activate'),
            $this->container->get(TemplateEngine::class),
            $mail,
            $this->queryBus()
        );
        $this->container->set(CredentialDeliveryProvider::class, static fn(): CredentialDeliveryProvider => $provider);
        try {
            $this->dispatch('activation');
            self::fail('Outcome transaction must roll back.');
        } catch (DriverException) {
            self::assertSame('claimed', $this->row('activation')['delivery_status']);
        } finally {
            $this->connection->executeStatement('ALTER TABLE audit_evidence DROP CONSTRAINT delivery_test_abort');
        }
        // A confirmed rollback leaves the shared DBAL boundary usable for recovery.
        $clock = $this->container->get(Clock::class);
        $clock->time = $this->now->modify('+5 minutes');
        $this->container->set(DeliverUserInvitationHandler::class, fn(): DeliverUserInvitationHandler =>
            new DeliverUserInvitationHandler(
                $this->container->get(ActivationGrantRepository::class),
                $this->container->get(TransactionalUnitOfWork::class),
                $this->activationCipher,
                $this->container->get(CredentialDeliveryProvider::class),
                $clock,
                $this->container->get(EventDispatcher::class),
                $this->container->get(AuditEvidenceRepository::class)
            ));
        $this->dispatch('activation');
        self::assertSame(array_fill(0, 2, $grant->getDelivery()->getId()->toString()), $ids);
        self::assertCount(2, $digests);
        self::assertSame($digests[0], $digests[1]);
        self::assertSame('delivered', $this->row('activation')['delivery_status']);
    }

    /**
     * Proves a competing live claim is fenced before provider invocation
     */
    public function testCompetingClaimCannotInvokeProvider(): void
    {
        $this->seed('activation');
        $this->connection->beginTransaction();
        $other = DriverManager::getConnection($this->connection->getParams());
        try {
            $grantRepository = $this->container->get(ActivationGrantRepository::class);
            $grant = $grantRepository->getLatestByUserId($this->userId);
            $claim = fn() => $grant->claimDelivery(
                CredentialDeliveryClaimToken::generate(),
                $this->now,
                $this->now->modify('+5 minutes')
            );
            self::assertTrue($grantRepository->replace($grant, $claim()));
            $other->beginTransaction();
            $other->executeStatement("SET LOCAL lock_timeout = '100ms'");
            try {
                (new PostgresActivationGrantRepository($other))
                    ->replace($grant, $claim());
                self::fail('Competing claim must not pass the live lock.');
            } catch (DriverException $exception) {
                self::assertSame('55P03', $exception->getSQLState());
            }
            $this->connection->commit();
            $other->rollBack();
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            if ($other->isTransactionActive()) {
                $other->rollBack();
            }
            $other->close();
        }
        $calls = 0;
        $this->provider(function () use (&$calls): CredentialDeliveryOutcome {
            $calls++;

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $this->expectException(StateConflict::class);
        try {
            $this->dispatch('activation');
        } finally {
            self::assertSame(0, $calls);
        }
    }

    /**
     * Proves originating rollback leaves no discoverable recovery effect
     */
    #[DataProvider('purposes')]
    public function testRecoveryAfterOriginatingRollback(string $purpose): void
    {
        $grant = $this->issue($purpose);
        $repository = match ($purpose) {
            'activation' => ActivationGrantRepository::class,
            default => PasswordResetGrantRepository::class
        };
        $this->connection->beginTransaction();
        self::assertTrue($this->container->get($repository)->add($grant));
        $this->connection->rollBack();
        $provider = new InMemoryCredentialDeliveryProvider();
        $worker = $this->freshWorker($provider);
        self::assertSame(0, $this->recover($worker)->run(10, 10)['discovered']);
        self::assertSame([], $provider->attempts());
    }

    /**
     * Proves a restarted bounded worker recovers committed generations without originating events
     */
    public function testRestartRecoversLostImmediateDispatchInBoundedOrder(): void
    {
        $activation = $this->seed('activation');
        $reset = $this->seed('password_reset');
        $ids = [$activation->getDelivery()->getId()->toString(), $reset->getDelivery()->getId()->toString()];
        sort($ids, SORT_STRING);
        $provider = new InMemoryCredentialDeliveryProvider([
            'activation'     => CredentialDeliveryOutcome::DELIVERED,
            'password_reset' => CredentialDeliveryOutcome::DELIVERED
        ]);
        // Each invocation owns a distinct connection and manager, not the originating event dispatcher.
        self::assertSame(1, $this->recover($this->freshWorker($provider))->run(10, 1)['dispatched']);
        self::assertSame([$ids[0]], array_column($provider->attempts(), 'idempotency_id'));
        self::assertSame(1, $this->recover($this->freshWorker($provider))->run(1, 10)['dispatched']);
        self::assertSame($ids, array_column($provider->attempts(), 'idempotency_id'));
        self::assertSame(0, $this->recover($this->freshWorker($provider))->run(10, 10)['discovered']);
    }

    /**
     * Proves a process lost after claim commit is recoverable after the fixed package lease
     */
    #[DataProvider('purposes')]
    public function testRecoveryAfterClaimCommitCrash(string $purpose): void
    {
        $grant = $this->seed($purpose);
        $provider = new InMemoryCredentialDeliveryProvider([$purpose => CredentialDeliveryOutcome::DELIVERED]);
        $worker = $this->freshWorker($provider);
        $innerUnitOfWork = $worker->get(TransactionalUnitOfWork::class);
        $crashProbe = new class ($innerUnitOfWork) implements TransactionalUnitOfWork {
            /**
             * Constructs the post-commit crash probe
             */
            public function __construct(private readonly TransactionalUnitOfWork $innerUnitOfWork)
            {
            }

            /**
             * @inheritDoc
             */
            public function commitTransactional(callable $operation): mixed
            {
                $this->innerUnitOfWork->commitTransactional($operation);
                throw new RuntimeException('Controlled loss after claim commit.');
            }

            /**
             * @inheritDoc
             */
            public function isClosed(): bool
            {
                return $this->innerUnitOfWork->isClosed();
            }
        };
        $worker->set(TransactionalUnitOfWork::class, static fn(): TransactionalUnitOfWork => $crashProbe);
        try {
            $this->recover($worker)->run(1, 1);
            self::fail('Claim commit crash must stop this worker.');
        } catch (RuntimeException $exception) {
            self::assertSame('Controlled loss after claim commit.', $exception->getMessage());
        }
        self::assertSame([], $provider->attempts());
        self::assertSame('claimed', $this->row($purpose)['delivery_status']);
        self::assertSame(1, (int) $this->row($purpose)['delivery_attempt_count']);
        self::assertSame(0, $this->recover($this->freshWorker($provider))->run(1, 1)['discovered']);
        $this->container->get(Clock::class)->time = $this->now->modify('+5 minutes');
        self::assertSame(1, $this->recover($this->freshWorker($provider))->run(1, 1)['dispatched']);
        self::assertSame(
            [$grant->getDelivery()->getId()->toString()],
            array_column($provider->attempts(), 'idempotency_id')
        );
        self::assertSame('delivered', $this->row($purpose)['delivery_status']);
        self::assertSame(2, (int) $this->row($purpose)['delivery_attempt_count']);
    }

    /**
     * Proves provider acceptance followed by outcome rollback restarts with stable duplicate identity
     */
    #[DataProvider('purposes')]
    public function testRecoveryAfterProviderSuccessOutcomeCommitCrash(string $purpose): void
    {
        $grant = $this->seed($purpose);
        $memory = new InMemoryCredentialDeliveryProvider([$purpose => CredentialDeliveryOutcome::DELIVERED]);
        $sensitive = [];
        $this->provider(function (CredentialDeliveryInvocation $invocation) use (
            $memory,
            &$sensitive
        ): CredentialDeliveryOutcome {
            self::assertFalse($this->connection->isTransactionActive());
            $sensitive[] = $invocation->getCredential();
            $outcome = $memory->deliver($invocation);
            $this->connection->executeStatement(
                'ALTER TABLE audit_evidence ADD CONSTRAINT delivery_test_abort CHECK (false) NOT VALID'
            );

            return $outcome;
        });
        try {
            $this->recover($this->container)->run(1, 1);
            self::fail('Outcome commit must fail after accepted effect.');
        } catch (DriverException) {
            self::assertSame('claimed', $this->row($purpose)['delivery_status']);
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
        } finally {
            $this->connection->executeStatement('ALTER TABLE audit_evidence DROP CONSTRAINT delivery_test_abort');
        }
        $this->container->get(Clock::class)->time = $this->now->modify('+5 minutes');
        $worker = $this->freshWorker($memory);
        self::assertSame(1, $this->recover($worker)->run(1, 1)['dispatched']);
        self::assertSame(
            array_fill(0, 2, $grant->getDelivery()->getId()->toString()),
            array_column($memory->attempts(), 'idempotency_id')
        );
        $view = $worker->get(QueryBus::class)->fetch(new FindCredentialDeliveryStatus(
            $purpose,
            $grant->getDelivery()->getId()->toString()
        ));
        self::assertSame('delivered', $view->toArray()['status']);
        self::assertSame(2, $view->getAttemptCount());
        self::assertNull($this->row($purpose)['delivery_ciphertext']);
        $safe = json_encode([$view->toArray(), $memory->attempts()], JSON_THROW_ON_ERROR);
        foreach ($sensitive as $credential) {
            self::assertStringNotContainsString($credential, $safe);
        }
        foreach (['delivery@example.test', 'ciphertext', 'claim_token', 'password_hash', 'https://'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $safe);
        }
    }

    /**
     * Proves competing discovery snapshots cannot duplicate a live claim or overwrite its successor
     */
    #[DataProvider('purposes')]
    public function testRecoveryWorkersFenceLiveAndStaleOutcomes(string $purpose): void
    {
        $grant = $this->seed($purpose);
        $snapshot = $this->queryBus()->fetch(new FindDueCredentialDeliveries($this->now, 1));
        $memory = new InMemoryCredentialDeliveryProvider([$purpose => CredentialDeliveryOutcome::DELIVERED]);
        $competing = $this->freshWorker($memory);
        $pausedQueryBus = $this->createMock(QueryBus::class);
        $pausedQueryBus->method('fetch')->willReturn($snapshot);
        $observations = [];
        $this->provider(function (CredentialDeliveryInvocation $invocation) use (
            $competing,
            $pausedQueryBus,
            $memory,
            &$observations
        ): CredentialDeliveryOutcome {
            $observations['transaction_active'] = $this->connection->isTransactionActive();
            // Worker B discovered before A claimed but resumes only after A's claim commits.
            $runner = new CredentialRecoveryRunner(
                $pausedQueryBus,
                $competing->get(CommandBus::class),
                $competing->get(Clock::class)
            );
            $observations['competing'] = $runner->run(1, 1)['contended'];
            $observations['attempts_before'] = $memory->attempts();
            $memory->deliver($invocation);
            // Worker C reclaims A's lease and records its outcome before A resumes.
            $this->container->get(Clock::class)->time = $this->now->modify('+5 minutes');
            $observations['reclaimed'] = $this->recover($this->freshWorker($memory))->run(1, 1)['dispatched'];

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $result = $this->recover($this->container)->run(1, 1);
        // Assertions stay outside provider callbacks because package invocation catches all Throwables.
        self::assertFalse($observations['transaction_active']);
        self::assertSame(1, $observations['competing']);
        self::assertSame([], $observations['attempts_before']);
        self::assertSame(1, $observations['reclaimed']);
        self::assertSame(1, $result['contended']);
        self::assertTrue($result['stopped']);
        self::assertSame('delivered', $this->row($purpose)['delivery_status']);
        self::assertSame(2, (int) $this->row($purpose)['delivery_attempt_count']);
        self::assertSame(
            array_fill(0, 2, $grant->getDelivery()->getId()->toString()),
            array_column($memory->attempts(), 'idempotency_id')
        );
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
    }

    /**
     * Proves deterministic null-provider recovery follows package backoff until terminal expiry
     */
    #[DataProvider('purposes')]
    public function testRecoveryRetriesUntilPackageExpiry(string $purpose): void
    {
        $grant = $this->seed($purpose);
        $starts = [0, 60, 180, 420, 900, 1860];
        foreach ($starts as $index => $seconds) {
            $this->container->get(Clock::class)->time = $this->now->modify('+'.$seconds.' seconds');
            $worker = $this->freshWorker(new NullCredentialDeliveryProvider());
            self::assertSame(1, $this->recover($worker)->run(1, 1)['dispatched']);
            $row = $this->row($purpose);
            self::assertSame($index + 1, (int) $row['delivery_attempt_count']);
            if ($index < 5) {
                self::assertSame('retry_pending', $row['delivery_status']);
                self::assertEquals(
                    $this->now->modify('+'.$starts[$index + 1].' seconds'),
                    new DateTimeImmutable($row['delivery_due_at'])
                );
                self::assertSame(0, $this->recover($worker)->run(1, 1)['discovered']);
            }
        }
        $expired = $this->row($purpose);
        self::assertSame('expired', $expired['delivery_status']);
        self::assertNull($expired['delivery_ciphertext']);
        $runner = $this->recover($this->freshWorker(new NullCredentialDeliveryProvider()));
        self::assertSame(0, $runner->run(1, 1)['discovered']);

        $action = $purpose === 'activation' ? AuditAction::INVITATION_DELIVERY_FAILED : (
            AuditAction::PASSWORD_RESET_DELIVERY_FAILED
        );
        $terminalRows = $this->connection->fetchFirstColumn(
            "SELECT context FROM audit_evidence WHERE action = ? AND subject_type = 'user' AND subject_id = ?
              AND context->'facts'->>'delivery_status' = 'expired'",
            [$action->value, $this->userId->toString()]
        );
        self::assertCount(1, $terminalRows);
        self::assertIsString($terminalRows[0]);
        $payload = json_decode($terminalRows[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        $evidence = AuditEvidence::fromArray($payload);
        self::assertInstanceOf(SystemId::class, $evidence->actorId());
        $facts = $evidence->getFacts();
        self::assertInstanceOf(AuditGrantOutcome::class, $facts);
        self::assertSame(CredentialDeliveryStatus::EXPIRED, $facts->getDeliveryStatus());
        self::assertSame(CredentialDeliveryFailure::RETRYABLE_PROVIDER, $facts->getFailure());
        self::assertSame([
            'kind'        => $purpose,
            'id'          => $grant->getId()->toString(),
            'revision'    => (int) $expired['revision'],
            'delivery_id' => $grant->getDelivery()->getId()->toString()
        ], $facts->getAfter()->toArray());
    }

    /**
     * Proves recovery respects cancellation, replacement and permanent provider terminal state
     */
    #[DataProvider('purposes')]
    public function testRecoveryHonorsReplacementAndPermanentFailure(string $purpose): void
    {
        $old = $this->seed($purpose);
        $repository = match ($purpose) {
            'activation' => $this->container->get(ActivationGrantRepository::class),
            default => $this->container->get(PasswordResetGrantRepository::class)
        };
        $cancelled = $old->revoke($this->now);
        self::assertTrue($this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
            fn(): bool => $repository->replace($old, $cancelled)
        ));
        $provider = new InMemoryCredentialDeliveryProvider([$purpose => CredentialDeliveryOutcome::PERMANENT_FAILURE]);
        self::assertSame(0, $this->recover($this->freshWorker($provider))->run(10, 10)['discovered']);
        self::assertSame([], $provider->attempts());
        $new = $this->issue($purpose);
        self::assertTrue($this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
            fn(): bool => match ($purpose) {
                'activation' => $repository->addSuccessor($new),
                default => $repository->appendAfterTerminal($cancelled, $new)
            }
        ));
        $worker = $this->freshWorker($provider);
        self::assertSame(1, $this->recover($worker)->run(10, 10)['dispatched']);
        self::assertSame(
            [$new->getDelivery()->getId()->toString()],
            array_column($provider->attempts(), 'idempotency_id')
        );
        foreach ([$old, $new] as $grant) {
            $status = $worker->get(QueryBus::class)->fetch(new FindCredentialDeliveryStatus(
                $purpose,
                $grant->getDelivery()->getId()->toString()
            ));
            self::assertSame($grant === $old ? 'invalidated' : 'permanent_failure', $status->toArray()['status']);
            $row = $this->rowForDelivery($purpose, $grant->getDelivery()->getId()->toString());
            self::assertNull($row['delivery_ciphertext']);
        }
        self::assertSame(0, $this->recover($worker)->run(10, 10)['discovered']);
        self::assertCount(1, $provider->attempts());
        self::assertSame([], $worker->get(QueryBus::class)->fetch(
            new FindExpiredCredentialDeliveries($this->now->modify('+2 hours'), 1)
        ));
        self::assertSame(
            SystemId::generate()->toString(),
            $this->connection->fetchOne('SELECT actor_id FROM audit_evidence')
        );
    }

    /**
     * Proves downtime cleanup destroys bytes and claim state without inventing another provider outcome
     */
    #[DataProvider('expiredStates')]
    public function testDowntimeExpiryPreservesHistoryAndDestroysMaterial(string $purpose, string $state): void
    {
        $grant = $this->seed($purpose);
        $repositoryType = match ($purpose) {
            'activation' => ActivationGrantRepository::class,
            default => PasswordResetGrantRepository::class
        };
        $repository = $this->container->get($repositoryType);
        $this->provider(static fn(): CredentialDeliveryOutcome => CredentialDeliveryOutcome::RETRYABLE_FAILURE);
        if (in_array($state, ['retry_pending', 'reclaimed'], true)) {
            $this->dispatch($purpose);
            $grant = $repository->getLatestByUserId($this->userId);
        }
        if (in_array($state, ['claimed', 'reclaimed'], true)) {
            $at = $this->now->modify('+2 minutes');
            $claimed = $grant->claimDelivery(CredentialDeliveryClaimToken::generate(), $at, $at->modify('+5 minutes'));
            self::assertTrue($this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
                fn(): bool => $repository->replace($grant, $claimed)
            ));
        }
        $before = $this->row($purpose);
        $expiry = $this->now->modify('+1 hour');
        self::assertSame([], $this->queryBus()->fetch(
            new FindExpiredCredentialDeliveries($expiry->modify('-1 microsecond'), 1)
        ));
        $work = $this->queryBus()->fetch(new FindExpiredCredentialDeliveries($expiry, 1));
        self::assertCount(1, $work);
        self::assertSame($grant->getDelivery()->getId()->toString(), $work[0]->getDeliveryId()->toString());
        self::assertSame([], $this->queryBus()->fetch(new FindDueCredentialDeliveries($expiry, 1)));
        $this->container->get(Clock::class)->time = $expiry;
        $provider = new InMemoryCredentialDeliveryProvider();
        $worker = $this->freshWorker($provider);
        $cleanup = new CredentialExpiryRunner(
            $worker->get(QueryBus::class),
            $worker->get(SynchronousCommandBus::class),
            $worker->get(Clock::class)
        );
        self::assertSame([
            'pages' => 1, 'dispatched' => 1, 'remaining' => 0, 'stalled' => false, 'budget_exhausted' => false
        ], $cleanup->run(1, 1));
        $after = $this->row($purpose);
        self::assertSame('expired', $after['delivery_status']);
        $cleared = ['delivery_ciphertext', 'delivery_claim_token', 'delivery_claimed_at', 'delivery_lease_until'];
        foreach ($cleared as $field) {
            self::assertNull($after[$field]);
        }
        $retained = [
            'delivery_attempt_count', 'delivery_last_attempt_at', 'delivery_last_outcome_at', 'delivery_last_failure'
        ];
        foreach ($retained as $field) {
            self::assertSame($before[$field], $after[$field]);
        }
        self::assertSame((int) $before['revision'] + 1, (int) $after['revision']);
        self::assertSame(0, $cleanup->run()['dispatched']);
        self::assertSame([], $provider->attempts());
        self::assertSame($after, $this->row($purpose));
    }

    /**
     * Recovers rolled-back cleanup from a fresh connection and tolerates an already committed competing cleanup
     */
    #[DataProvider('purposes')]
    public function testExpiryRollbackRestartAndDuplicateSnapshots(string $purpose): void
    {
        $grant = $this->seed($purpose);
        $before = $this->row($purpose);
        $this->container->get(Clock::class)->time = $this->now->modify('+1 hour');
        $table = $purpose === 'activation' ? 'activation_grants' : 'password_reset_grants';
        $this->connection->executeStatement(<<<SQL
ALTER TABLE {$table} ADD CONSTRAINT expiry_test_abort CHECK (delivery_status <> 'expired') NOT VALID
SQL);

        try {
            $this->expire($this->container)->run();
            self::fail('An expiry write failure must abort cleanup.');
        } catch (DriverException) {
            self::assertSame($before, $this->row($purpose));
        } finally {
            $this->connection->executeStatement('ALTER TABLE '.$table.' DROP CONSTRAINT expiry_test_abort');
        }
        $worker = $this->freshWorker(new InMemoryCredentialDeliveryProvider());
        $snapshot = $worker->get(QueryBus::class)->fetch(
            new FindExpiredCredentialDeliveries($this->now->modify('+1 hour'), 1)
        );
        self::assertCount(1, $snapshot);
        self::assertSame($grant->getDelivery()->getId()->toString(), $snapshot[0]->getDeliveryId()->toString());
        self::assertSame(1, $this->expire($worker)->run()['dispatched']);
        $after = $this->row($purpose);
        $other = $this->freshWorker(new InMemoryCredentialDeliveryProvider());
        $pausedQueryBus = $this->createMock(QueryBus::class);
        $pausedQueryBus->expects(self::exactly(2))->method('fetch')->willReturnOnConsecutiveCalls($snapshot, []);
        $runner = new CredentialExpiryRunner(
            $pausedQueryBus,
            $other->get(SynchronousCommandBus::class),
            $other->get(Clock::class)
        );
        self::assertSame(0, $runner->run()['remaining']);
        self::assertSame($after, $this->row($purpose));
        self::assertNull($after['delivery_ciphertext']);
    }

    /**
     * Fences an outside-transaction provider result when another worker expires its claim
     */
    #[DataProvider('purposes')]
    public function testExpiryCannotBeOverwrittenByAStaleProviderOutcome(string $purpose): void
    {
        $grant = $this->seed($purpose);
        $cleanup = null;
        $expired = null;
        $claim = null;
        $this->provider(function () use ($purpose, &$cleanup, &$expired, &$claim): CredentialDeliveryOutcome {
            $claim = $this->row($purpose);
            $this->container->get(Clock::class)->time = $this->now->modify('+1 hour');
            $cleanup = $this->expire($this->freshWorker(new InMemoryCredentialDeliveryProvider()))->run();
            $expired = $this->row($purpose);

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $delivery = $this->recover($this->container)->run(1, 1);
        self::assertNotNull($cleanup);
        self::assertSame(0, $cleanup['remaining']);
        self::assertSame(1, $delivery['contended']);
        self::assertNotNull($claim);
        self::assertNotNull($expired);
        self::assertSame('expired', $expired['delivery_status']);
        self::assertNull($expired['delivery_ciphertext']);
        self::assertSame(1, (int) $expired['delivery_attempt_count']);
        self::assertSame((int) $claim['revision'] + 1, (int) $expired['revision']);
        self::assertSame($expired, $this->row($purpose));

        $rows = $this->connection->fetchAllAssociative(
            'SELECT action, subject_type, subject_id, context FROM audit_evidence'
        );
        self::assertCount(1, $rows);
        $action = $purpose === 'activation' ? AuditAction::INVITATION_DELIVERY_EXPIRED : (
            AuditAction::PASSWORD_RESET_DELIVERY_EXPIRED
        );
        self::assertSame($action->value, $rows[0]['action']);
        self::assertSame('user', $rows[0]['subject_type']);
        self::assertSame($this->userId->toString(), $rows[0]['subject_id']);
        self::assertIsString($rows[0]['context']);
        $payload = json_decode($rows[0]['context'], true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        $evidence = AuditEvidence::fromArray($payload);
        self::assertSame($action, $evidence->action());
        self::assertInstanceOf(SystemId::class, $evidence->actorId());
        self::assertSame(['kind' => 'user', 'id' => $this->userId->toString()], $evidence->getSubject()->toArray());
        $facts = $evidence->getFacts();
        self::assertInstanceOf(AuditGrantOutcome::class, $facts);
        self::assertSame(CredentialDeliveryStatus::EXPIRED, $facts->getDeliveryStatus());
        self::assertNull($facts->getFailure());
        $prior = [
            'kind'        => $purpose,
            'id'          => $grant->getId()->toString(),
            'revision'    => (int) $claim['revision'],
            'delivery_id' => $grant->getDelivery()->getId()->toString()
        ];
        self::assertSame($prior, $facts->getBefore()?->toArray());
        self::assertSame(
            array_replace($prior, ['revision' => (int) $expired['revision']]),
            $facts->getAfter()->toArray()
        );
        self::assertNull($facts->getReplacedPredecessor());
    }

    /**
     * Preserves global expiry order and finite dispatch bounds across restarts
     */
    public function testExpiryDiscoveryAndRestartPageOrder(): void
    {
        $invitation = $this->seed('activation');
        $reset = $this->seed('password_reset');
        $at = $this->now->modify('+1 hour');
        $this->container->get(Clock::class)->time = $at;
        $ids = [$invitation->getDelivery()->getId()->toString(), $reset->getDelivery()->getId()->toString()];
        sort($ids);
        $work = $this->queryBus()->fetch(new FindExpiredCredentialDeliveries($at, 1));
        self::assertCount(1, $work);
        self::assertSame($ids[0], $work[0]->getDeliveryId()->toString());
        self::assertSame(
            ['purpose', 'delivery_id', 'user_id', 'email_change_grant_id', 'expires_at', 'revision', 'status'],
            array_keys($work[0]->toArray())
        );
        $first = $this->expire($this->container)->run(1, 1);
        self::assertTrue($first['budget_exhausted']);
        self::assertSame(1, $first['remaining']);
        $work = $this->queryBus()->fetch(new FindExpiredCredentialDeliveries($at, 1));
        self::assertSame($ids[1], $work[0]->getDeliveryId()->toString());
        $second = $this->expire($this->freshWorker(new InMemoryCredentialDeliveryProvider()))->run(1, 1);
        self::assertSame(0, $second['remaining']);
        self::assertFalse($second['budget_exhausted']);
    }

    /**
     * Filters material-free terminal rows before the SQL page limit
     */
    #[DataProvider('purposes')]
    public function testExpiredDiscoverySkipsTerminalHistoryBeforeLimiting(string $purpose): void
    {
        $this->seed($purpose);
        $this->provider(static fn(): CredentialDeliveryOutcome => CredentialDeliveryOutcome::DELIVERED);
        $this->dispatch($purpose);
        $user = $this->connection->fetchAssociative('SELECT * FROM users WHERE id = ?', [$this->userId->toString()]);
        self::assertIsArray($user);
        $this->userId = UserId::generate();
        $user['id'] = $this->userId->toString();
        $user['email'] = 'next-delivery@example.test';
        $this->connection->insert('users', $user);
        $this->now = $this->now->modify('+1 minute');
        $eligible = $this->seed($purpose);
        $work = $this->queryBus()->fetch(new FindExpiredCredentialDeliveries($this->now->modify('+2 hours'), 1));
        self::assertCount(1, $work);
        self::assertSame($eligible->getDelivery()->getId()->toString(), $work[0]->getDeliveryId()->toString());
        self::assertSame($this->userId->toString(), $work[0]->getUserId()->toString());
    }

    /**
     * Qualifies exact public reset routing across terminal history without destination or latest-user inference
     */
    public function testResetRoutingQueryPreservesExactHistoricalIdentity(): void
    {
        $old = $this->seed('password_reset');
        $oldId = $old->getDelivery()->getId()->toString();
        $query = new FindCredentialDeliveryStatus('password_reset', $oldId);
        $before = $this->queryBus()->fetch($query);
        self::assertSame('password_reset', $before->getPurpose());
        self::assertSame($oldId, $before->getDeliveryId());
        self::assertTrue($this->userId->equals($before->getUserId()));
        $grantRepository = $this->container->get(PasswordResetGrantRepository::class);
        $new = $this->issue('password_reset');
        self::assertTrue($this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
            fn(): bool => $grantRepository->replaceWithSuccessor($old, $old->revoke($this->now), $new)
        ));
        $after = $this->queryBus()->fetch($query);
        self::assertSame($oldId, $after->getDeliveryId());
        self::assertTrue($before->getUserId()->equals($after->getUserId()));
        self::assertSame('invalidated', $after->getStatus()->value);
        $latestId = $grantRepository->getLatestByUserId($this->userId)->getDelivery()->getId()->toString();
        self::assertSame($new->getDelivery()->getId()->toString(), $latestId);
        self::assertInstanceOf(CredentialDeliveryAbsent::class, $this->queryBus()->fetch(
            new FindCredentialDeliveryStatus('activation', $oldId)
        ));
        self::assertInstanceOf(CredentialDeliveryAbsent::class, $this->queryBus()->fetch(
            new FindCredentialDeliveryStatus('password_reset', PasswordResetDeliveryId::generate()->toString())
        ));
        $safe = json_encode($after->toArray(), JSON_THROW_ON_ERROR);
        $markers = [
            $old->getCredentialHash(), $old->getDelivery()->getEncryptedMaterial()->reveal(),
            'delivery@example.test', 'https://', 'claim_token'
        ];
        foreach ($markers as $marker) {
            self::assertFalse(str_contains($safe, $marker));
        }
    }

    /**
     * Recovers mapped reset mail after transient materialization or provider-success outcome failure
     */
    #[DataProvider('resetMailCrashPoints')]
    public function testResetMailRecoveryRetainsIdentityAndDestroysCiphertext(bool $beforeMail): void
    {
        $grant = $this->seed('password_reset');
        $ids = [];
        $digests = [];
        $routingChecks = [];
        $mail = $this->createMock(MailDelivery::class);
        $mail->method('deliver')->willReturnCallback(function (MailMessage $message) use (
            $beforeMail,
            &$ids,
            &$digests,
            &$routingChecks
        ): CredentialDeliveryOutcome {
            $ids[] = $message->idempotencyId;
            [$destination, , $text, $html] = $message->content();
            $routingChecks[] = !$this->connection->isTransactionActive()
                && $destination->toString() === 'delivery@example.test'
                && str_contains($text, '#user_id='.$this->userId->toString().'&credential=')
                && str_contains($html, '#user_id='.$this->userId->toString().'&amp;credential=');
            $digests[] = hash('sha256', $text.$html);
            if (count($ids) === 1) {
                $this->connection->executeStatement(
                    'ALTER TABLE audit_evidence ADD CONSTRAINT delivery_test_abort CHECK (false) NOT VALID'
                );
                if ($beforeMail) {
                    throw new RuntimeException('Controlled interruption before external effect.');
                }
            }

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $provider = new PasswordResetMailProvider(
            $this->queryBus(),
            new CanonicalCredentialLink('https://example.test', '/reset-password'),
            $this->container->get(TemplateEngine::class),
            $mail
        );
        try {
            $this->recover($this->freshWorker($provider))->run(1, 1);
            self::fail('Outcome transaction must fail after the controlled interruption.');
        } catch (DriverException) {
            self::assertSame('claimed', $this->row('password_reset')['delivery_status']);
            self::assertNotNull($this->row('password_reset')['delivery_ciphertext']);
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
        } finally {
            $this->connection->executeStatement('ALTER TABLE audit_evidence DROP CONSTRAINT delivery_test_abort');
        }
        $this->container->get(Clock::class)->time = $this->now->modify('+5 minutes');
        self::assertSame(1, $this->recover($this->freshWorker($provider))->run(1, 1)['dispatched']);
        self::assertSame([true, true], $routingChecks);
        self::assertSame(array_fill(0, 2, $grant->getDelivery()->getId()->toString()), $ids);
        self::assertSame($digests[0], $digests[1]);
        self::assertSame('delivered', $this->row('password_reset')['delivery_status']);
        self::assertNull($this->row('password_reset')['delivery_ciphertext']);
        self::assertSame(2, (int) $this->row('password_reset')['delivery_attempt_count']);
    }

    /**
     * Supplies the two accepted at-least-once interruption windows
     *
     * @return iterable<string, array{bool}>
     */
    public static function resetMailCrashPoints(): iterable
    {
        yield 'after rendering before mail' => [true];
        yield 'provider success before outcome commit' => [false];
    }

    /**
     * Keeps immutable historical routing during succession without mistaking status for a claim fence
     */
    #[DataProvider('resetRoutingRacePoints')]
    public function testResetSuccessorAroundRoutingCannotRedirectMailOrCommitStaleOutcome(bool $beforeLookup): void
    {
        $old = $this->seed('password_reset');
        $new = $this->issue('password_reset');
        $realQueryBus = $this->queryBus();
        $other = $this->freshWorker(new NullCredentialDeliveryProvider());
        $grantRepository = $other->get(PasswordResetGrantRepository::class);
        $replace = function () use ($grantRepository, $other, $new): bool {
            $claimed = $grantRepository->getLatestByUserId($this->userId);

            return $other->get(TransactionalUnitOfWork::class)->commitTransactional(
                fn(): bool => $grantRepository->replaceWithSuccessor($claimed, $claimed->revoke($this->now), $new)
            );
        };
        $queryBus = $this->createMock(QueryBus::class);
        $replaced = false;
        $queryBus->method('fetch')->willReturnCallback(static function (FindCredentialDeliveryStatus $query) use (
            $realQueryBus,
            $replace,
            $beforeLookup,
            &$replaced
        ) {
            if ($beforeLookup) {
                $replaced = $replace();
            }
            $view = $realQueryBus->fetch($query);
            if (!$beforeLookup) {
                $replaced = $replace();
            }

            return $view;
        });
        $observations = [];
        $mail = $this->createMock(MailDelivery::class);
        $mail->method('deliver')->willReturnCallback(function (MailMessage $message) use (
            $old,
            &$observations
        ): CredentialDeliveryOutcome {
            [$destination, , $text] = $message->content();
            $observations[] = [
                $message->idempotencyId === $old->getDelivery()->getId()->toString(),
                $destination->toString() === 'delivery@example.test',
                str_contains($text, '#user_id='.$this->userId->toString().'&credential=')
            ];

            return CredentialDeliveryOutcome::DELIVERED;
        });
        $provider = new PasswordResetMailProvider(
            $queryBus,
            new CanonicalCredentialLink('https://example.test', '/reset-password'),
            $this->container->get(TemplateEngine::class),
            $mail
        );
        $result = $this->recover($this->freshWorker($provider))->run(1, 1);
        self::assertTrue($replaced);
        self::assertSame([[true, true, true]], $observations);
        self::assertSame(1, $result['contended']);
        $oldRow = $this->rowForDelivery('password_reset', $old->getDelivery()->getId()->toString());
        self::assertSame('invalidated', $oldRow['delivery_status']);
        $successor = $this->rowForDelivery('password_reset', $new->getDelivery()->getId()->toString());
        self::assertSame('pending', $successor['delivery_status']);
        self::assertSame(0, (int) $successor['delivery_attempt_count']);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
    }

    /**
     * Supplies succession immediately before and after the secret-free lookup
     *
     * @return iterable<string, array{bool}>
     */
    public static function resetRoutingRacePoints(): iterable
    {
        yield 'before lookup' => [true];
        yield 'after lookup' => [false];
    }

    /**
     * Creates cleanup without resolving any provider or cipher
     */
    private function expire(Container $worker): CredentialExpiryRunner
    {
        return new CredentialExpiryRunner(
            $worker->get(QueryBus::class),
            $worker->get(SynchronousCommandBus::class),
            $worker->get(Clock::class)
        );
    }

    /**
     * Supplies live states stranded by downtime for both delivery families
     *
     * @return iterable<string, array{string, string}>
     */
    public static function expiredStates(): iterable
    {
        foreach (['activation', 'password_reset'] as $purpose) {
            foreach (['pending', 'retry_pending', 'claimed', 'reclaimed'] as $state) {
                yield $purpose.' '.$state => [$purpose, $state];
            }
        }
    }

    /**
     * Opens a restarted worker on a separate PostgreSQL connection
     */
    private function freshWorker(CredentialDeliveryProvider $provider): Container
    {
        $connection = DriverManager::getConnection($this->connection->getParams());
        $this->workerConnections[] = $connection;
        $worker = require dirname(__DIR__, 3).'/config/services.php';
        $worker->set(Connection::class, static fn(): Connection => $connection);
        $worker->set(Clock::class, fn(): Clock => $this->container->get(Clock::class));
        $worker->set(InvitationDeliveryCipher::class, fn(): InvitationDeliveryCipher => $this->activationCipher);
        $worker->set(PasswordResetDeliveryCipher::class, fn(): PasswordResetDeliveryCipher => $this->resetCipher);
        $worker->set(CredentialDeliveryProvider::class, static fn(): CredentialDeliveryProvider => $provider);

        return $worker;
    }

    /**
     * Creates the actual bounded application runner using a worker's direct package buses
     */
    private function recover(Container $worker): CredentialRecoveryRunner
    {
        return new CredentialRecoveryRunner(
            $worker->get(QueryBus::class),
            $worker->get(CommandBus::class),
            $worker->get(Clock::class)
        );
    }

    /**
     * Configures a synchronous provider probe
     *
     * @param callable(CredentialDeliveryInvocation): CredentialDeliveryOutcome $deliver
     */
    private function provider(callable $deliver): void
    {
        $this->container->set(CredentialDeliveryProvider::class, static function () use (
            $deliver
        ): CredentialDeliveryProvider {
            return new class (Closure::fromCallable($deliver)) implements CredentialDeliveryProvider {
                /**
                 * Constructs the provider probe
                 *
                 * @param Closure $deliver Invocation probe
                 */
                public function __construct(private Closure $deliver)
                {
                }

                /**
                 * @inheritDoc
                 */
                public function deliver(CredentialDeliveryInvocation $invocation): CredentialDeliveryOutcome
                {
                    return ($this->deliver)($invocation);
                }
            };
        });
    }

    /**
     * Commits one package grant with encrypted recoverable material
     */
    private function seed(string $purpose): ActivationGrant|PasswordResetGrant
    {
        $grant = $this->issue($purpose);
        $repository = match ($purpose) {
            'activation' => ActivationGrantRepository::class,
            default => PasswordResetGrantRepository::class
        };
        $this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
            fn(): bool => $this->container->get($repository)->add($grant)
        );

        return $grant;
    }

    /**
     * Issues one new package generation with encrypted recoverable material
     */
    private function issue(string $purpose): ActivationGrant|PasswordResetGrant
    {
        $raw = bin2hex(random_bytes(32));
        if ($purpose === 'activation') {
            $grant = ActivationGrant::issue(
                ActivationOrigin::PRIVATE_INVITATION,
                $this->userId,
                ActivationCredential::fromString($raw),
                $this->now,
                $this->now->modify('+1 hour'),
                EmailAddress::fromString('delivery@example.test'),
                $this->activationCipher->encrypt($raw)
            );
        } else {
            $user = $this->container->get(
                UserRepository::class
            )->getById($this->userId);
            self::assertNotNull($user);
            $grant = PasswordResetGrant::issue(
                $this->userId,
                PasswordResetCredential::fromString($raw),
                $this->now,
                $this->now->modify('+1 hour'),
                $user->getEmail(),
                $this->resetCipher->encrypt($raw),
                $user->getRecoveryAuthority()
            );
        }

        return $grant;
    }

    /**
     * Invokes the exact package command through the registered bus
     */
    private function dispatch(string $purpose): void
    {
        $repository = match ($purpose) {
            'activation' => ActivationGrantRepository::class,
            default => PasswordResetGrantRepository::class
        };
        $grant = $this->container->get($repository)->getLatestByUserId($this->userId);
        self::assertNotNull($grant);
        $this->dispatchGrant($grant);
    }

    /**
     * Invokes the package command for an exact generation, even after replacement
     */
    private function dispatchGrant(ActivationGrant|PasswordResetGrant $grant): void
    {
        if ($grant instanceof ActivationGrant) {
            $command = new DeliverUserInvitation(
                $this->userId,
                $this->userId,
                $grant->getDelivery()->getId()
            );
        } else {
            $command = new DeliverPasswordReset(AnonymousId::generate(), $this->userId, $grant->getDelivery()->getId());
        }
        $this->container->get(CommandBus::class)->execute($command);
    }

    /**
     * Returns the registered package query bus
     */
    private function queryBus(): QueryBus
    {
        return $this->container->get(QueryBus::class);
    }

    /**
     * Reads persisted state at the PostgreSQL boundary
     *
     * @return array<string, mixed>
     */
    private function row(string $purpose): array
    {
        $table = $purpose === 'activation' ? 'activation_grants' : 'password_reset_grants';
        $row = $this->connection->fetchAssociative('SELECT * FROM '.$table.' WHERE user_id = ?', [
            $this->userId->toString()
        ]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * Reads one exact persisted generation after a replacement
     *
     * @return array<string, mixed>
     */
    private function rowForDelivery(string $purpose, string $deliveryId): array
    {
        $table = $purpose === 'activation' ? 'activation_grants' : 'password_reset_grants';
        $row = $this->connection->fetchAssociative('SELECT * FROM '.$table.' WHERE delivery_id = ?', [$deliveryId]);
        self::assertIsArray($row);

        return $row;
    }
}
