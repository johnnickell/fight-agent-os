<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Persistence\AccessControl\PasswordResetGrant\PersistedPasswordResetGrant;
use App\Adapter\Persistence\AccessControl\PasswordResetGrant\PostgresPasswordResetGrantRepository;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryClaimToken;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryFailure;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDelivery;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantId;
use Fight\AccessControl\Domain\AccessControl\User\RecoveryAuthority;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTransactionalUnitOfWork;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class PasswordResetGrantRepositoryTest
 */
final class PasswordResetGrantRepositoryTest extends TestCase
{
    private Connection $connection;
    private PostgresPasswordResetGrantRepository $passwordResetGrantRepository;
    private DbalTransactionalUnitOfWork $unitOfWork;
    private UserId $userId;
    private DateTimeImmutable $now;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->connection = $this->connection();
        $this->connection->executeStatement(<<<'SQL'
TRUNCATE password_reset_grants, refresh_session_used_credentials, refresh_sessions,
    user_role_assignments, user_email_claims, users, role_permissions, roles, permissions CASCADE
SQL
        );
        $this->userId = UserId::generate();
        $this->now = new DateTimeImmutable('2026-10-01T12:00:00+00:00');
        $this->connection->insert('users', [
            'id'                                => $this->userId->toString(),
            'email'                             => 'reset@example.test',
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
        $this->passwordResetGrantRepository = new PostgresPasswordResetGrantRepository($this->connection);
        $this->unitOfWork = new DbalTransactionalUnitOfWork($this->connection);
    }

    /**
     * Releases the fixture connection independently of garbage collection
     */
    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    /**
     * Verifies round trip delivery lifecycle due order and secret absence
     */
    public function testRoundTripDeliveryLifecycleDueOrderAndSecretAbsence(): void
    {
        [$grant, $raw] = $this->grant();
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($grant)));
        self::assertFalse($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($grant)));
        self::assertNull($this->passwordResetGrantRepository->getById(PasswordResetGrantId::generate()));
        self::assertNull($this->passwordResetGrantRepository->getByDeliveryId(PasswordResetDeliveryId::generate()));
        self::assertNull($this->passwordResetGrantRepository->getLatestByUserId(UserId::generate()));
        $stored = $this->passwordResetGrantRepository->getById($grant->getId());
        self::assertNotNull($stored);
        self::assertSame($grant->getCredentialHash(), $stored->getCredentialHash());
        self::assertTrue($stored->matchesCredential($raw));
        self::assertSame(
            $grant->getId()->toString(),
            $this->passwordResetGrantRepository->getByDeliveryId($grant->getDelivery()->getId())?->getId()->toString()
        );
        self::assertSame('password_reset', $stored->purpose());
        self::assertSame(0, $stored->getRevision());
        self::assertSame('encrypted-material', $stored->getDelivery()->getEncryptedMaterial()?->reveal());
        self::assertSame([], $this->passwordResetGrantRepository->findDue($this->now->modify('-1 second'), 10));
        self::assertSame([], $this->passwordResetGrantRepository->findDue($this->now, 0));
        self::assertCount(1, $this->passwordResetGrantRepository->findDue($this->now, 10));
        self::assertSame(
            $grant->getDelivery()->getId()->toString(),
            $this->passwordResetGrantRepository->findDue($this->now, 10)[0]->getDeliveryId()->toString()
        );

        $claim = CredentialDeliveryClaimToken::generate();
        $claimed = $stored->claimDelivery($claim, $this->now, $this->now->modify('+5 minutes'));
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($stored, $claimed)));
        $rehydrated = $this->passwordResetGrantRepository->getById($grant->getId());
        self::assertNotNull($rehydrated);
        self::assertSame(CredentialDeliveryStatus::CLAIMED, $rehydrated->getDelivery()->getStatus());
        self::assertSame($claim->toString(), $rehydrated->getDelivery()->getClaimToken()?->toString());
        self::assertSame([], $this->passwordResetGrantRepository->findDue($this->now, 10));
        self::assertSame(
            1,
            $this->passwordResetGrantRepository->findDue($this->now->modify('+5 minutes'), 10)[0]->getRevision()
        );

        $failed = $rehydrated->failDelivery(
            $claim,
            $this->now->modify('+1 minute'),
            CredentialDeliveryFailure::UNEXPECTED_PROVIDER
        );
        self::assertTrue(
            $this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($rehydrated, $failed))
        );
        $retry = $this->passwordResetGrantRepository->getById($grant->getId());
        self::assertNotNull($retry);
        self::assertSame(CredentialDeliveryStatus::RETRY_PENDING, $retry->getDelivery()->getStatus());
        self::assertSame(1, $retry->getDelivery()->getAttemptCount());
        self::assertSame(CredentialDeliveryFailure::UNEXPECTED_PROVIDER, $retry->getDelivery()->getLastFailure());
        self::assertSame([], $this->passwordResetGrantRepository->findDue($this->now, 10));
        self::assertCount(1, $this->passwordResetGrantRepository->findDue($retry->getDelivery()->getDueAt(), 10));
        self::assertTrue($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replace($retry, $retry->requestDeliveryRetry())
        ));
        $current = $this->passwordResetGrantRepository->getLatestByUserId($this->userId);
        self::assertNotNull($current);
        self::assertSame(CredentialDeliveryStatus::PENDING, $current->getDelivery()->getStatus());
        self::assertSame(3, $current->getRevision());
        $nextToken = CredentialDeliveryClaimToken::generate();
        $nextClaim = $current->claimDelivery(
            $nextToken,
            $current->getDelivery()->getDueAt(),
            $current->getDelivery()->getDueAt()->modify('+5 minutes')
        );
        self::assertTrue(
            $this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($current, $nextClaim))
        );
        $delivered = $nextClaim->confirmDelivery($nextToken, $nextClaim->getDelivery()->getClaimedAt());
        self::assertTrue(
            $this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($nextClaim, $delivered))
        );
        self::assertNull(
            $this->passwordResetGrantRepository->getById($grant->getId())?->getDelivery()->getEncryptedMaterial()
        );
        self::assertSame(
            CredentialDeliveryStatus::DELIVERED,
            $this->passwordResetGrantRepository->getById($grant->getId())?->getDelivery()->getStatus()
        );
        self::assertSame([], $this->passwordResetGrantRepository->findDue($this->now->modify('+10 minutes'), 10));
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM password_reset_grants WHERE id = ?',
            [$grant->getId()->toString()]
        );
        self::assertIsArray($row);
        self::assertNotContains($raw->toString(), array_values($row));
    }

    /**
     * Verifies due discovery is bounded ordered and excludes old generations
     */
    public function testDueDiscoveryIsBoundedOrderedAndExcludesOldGenerations(): void
    {
        $otherUser = UserId::generate();
        $this->connection->executeStatement(<<<'SQL'
INSERT INTO users (id, email, state, password_hash, authentication_version,
    authentication_authority_revision, authorization_assignment_revision, pending_email_change,
    email_change_reservation_revision, canonical_email_revision, created_at, updated_at)
SELECT ?, 'other-reset@example.test', state, password_hash, authentication_version,
    authentication_authority_revision, authorization_assignment_revision, pending_email_change,
    email_change_reservation_revision, canonical_email_revision, created_at, updated_at
FROM users WHERE id = ?
SQL, [$otherUser->toString(), $this->userId->toString()]);
        [$first] = $this->grant();
        [$second] = $this->grant(userId: $otherUser);
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($first)));
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($second)));
        $expected = [$first->getDelivery()->getId()->toString(), $second->getDelivery()->getId()->toString()];
        sort($expected);
        $due = $this->passwordResetGrantRepository->findDue($this->now, 1);
        self::assertCount(1, $due);
        self::assertSame($expected[0], $due[0]->getDeliveryId()->toString());
        self::assertSame($expected, array_map(
            static fn($item): string => $item->getDeliveryId()->toString(),
            $this->passwordResetGrantRepository->findDue($this->now, 10)
        ));
        $terminal = $first->revoke($this->now->modify('+1 minute'));
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($first, $terminal)));
        [$successor] = $this->grant();
        self::assertTrue(
            $this->commit(fn(): bool => $this->passwordResetGrantRepository->appendAfterTerminal($terminal, $successor))
        );
        $dueIds = array_map(
            static fn($item): string => $item->getDeliveryId()->toString(),
            $this->passwordResetGrantRepository->findDue($this->now, 10)
        );
        self::assertNotContains($first->getDelivery()->getId()->toString(), $dueIds);
        self::assertContains($successor->getDelivery()->getId()->toString(), $dueIds);
        self::assertCount(2, $dueIds);
    }

    /**
     * Verifies terminal append and successor fence historical digests
     */
    public function testTerminalAppendAndSuccessorFenceHistoricalDigests(): void
    {
        [$first, $raw] = $this->grant();
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($first)));
        [$candidate] = $this->grant();
        self::assertFalse(
            $this->commit(fn(): bool => $this->passwordResetGrantRepository->appendAfterTerminal($first, $candidate))
        );
        $terminal = $first->consume($this->now->modify('+1 minute'));
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($first, $terminal)));
        self::assertFalse($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replace($first, $first->revoke($this->now))
        ));
        self::assertTrue(
            $this->commit(fn(): bool => $this->passwordResetGrantRepository->appendAfterTerminal($terminal, $candidate))
        );
        self::assertFalse($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->appendAfterTerminal($terminal, $this->grant()[0])
        ));
        self::assertSame(
            $candidate->getId()->toString(),
            $this->passwordResetGrantRepository->getLatestByUserId($this->userId)?->getId()->toString()
        );
        self::assertEquals(
            $terminal->getConsumedAt(),
            $this->passwordResetGrantRepository->getById($first->getId())?->getConsumedAt()
        );
        [$reused] = $this->grant($raw);
        $terminalCandidate = $candidate->revoke($this->now->modify('+2 minutes'));
        self::assertFalse($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replaceWithSuccessor(
                $candidate,
                $terminalCandidate,
                $reused
            )
        ));
        self::assertTrue($this->passwordResetGrantRepository->getLatestByUserId($this->userId)?->isIssued());
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM password_reset_grants'));
    }

    /**
     * Verifies succession rejects stale completion and rolls back after second write failure
     */
    public function testSuccessionRejectsStaleCompletionAndRollsBackAfterSecondWriteFailure(): void
    {
        [$first] = $this->grant();
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($first)));
        [$successor] = $this->grant();
        $terminal = $first->revoke($this->now->modify('+1 minute'));
        try {
            $this->commit(function () use ($first, $terminal, $successor): void {
                self::assertTrue(
                    $this->passwordResetGrantRepository->replaceWithSuccessor($first, $terminal, $successor)
                );
                throw new RuntimeException('Injected caller failure');
            });
            self::fail('The caller failure must roll back both writes.');
        } catch (RuntimeException $exception) {
            self::assertSame('Injected caller failure', $exception->getMessage());
        }
        self::assertSame(0, $this->passwordResetGrantRepository->getById($first->getId())?->getRevision());
        self::assertNull($this->passwordResetGrantRepository->getById($successor->getId()));
        // An FK failure after the predecessor update rolls back the repository savepoint.
        $missingUser = UserId::generate();
        [$other] = $this->grant(userId: $missingUser);
        self::assertFalse($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replaceWithSuccessor($first, $terminal, $other)
        ));
        self::assertSame(0, $this->passwordResetGrantRepository->getById($first->getId())?->getRevision());
        self::assertTrue($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replaceWithSuccessor($first, $terminal, $successor)
        ));
        self::assertFalse($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replace($first, $first->consume($this->now))
        ));
        self::assertFalse($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replaceWithSuccessor(
                $first,
                $terminal,
                $this->grant()[0]
            )
        ));
        self::assertEquals(
            $terminal->getRevokedAt(),
            $this->passwordResetGrantRepository->getById($first->getId())?->getRevokedAt()
        );
    }

    /**
     * Verifies missing user and cross purpose are isolated
     */
    public function testMissingUserAndCrossPurposeAreIsolated(): void
    {
        [$missing] = $this->grant(userId: UserId::generate());
        self::assertFalse($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($missing)));
        self::assertNull($this->passwordResetGrantRepository->getById($missing->getId()));
        [$reset] = $this->grant();
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($reset)));
        self::assertFalse($this->connection->fetchOne(
            'SELECT id FROM password_reset_grants WHERE id = ?',
            [PasswordResetGrantId::generate()->toString()]
        ));
        self::assertSame(0, (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM password_reset_grants WHERE user_id != ?',
            [$this->userId->toString()]
        ));
    }

    /**
     * Verifies second write constraint failure rolls back terminalization
     */
    public function testSecondWriteConstraintFailureRollsBackTerminalization(): void
    {
        [$first] = $this->grant();
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($first)));
        $terminal = $first->revoke($this->now->modify('+1 minute'));
        [$middle] = $this->grant();
        self::assertTrue($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replaceWithSuccessor($first, $terminal, $middle)
        ));
        [$fresh] = $this->grant();
        $duplicateDelivery = PasswordResetDelivery::create(
            $first->getDelivery()->getId(),
            $this->userId,
            $fresh->getDelivery()->getEmail(),
            'encrypted-material',
            $fresh->getExpiresAt(),
            $this->now
        );
        $duplicate = PersistedPasswordResetGrant::reconstitute(
            $fresh->getId(),
            $this->userId,
            $fresh->getCredentialHash(),
            $fresh->getExpiresAt(),
            $duplicateDelivery,
            $fresh->getAuthority(),
            null,
            null,
            0
        );
        $nextTerminal = $middle->revoke($this->now->modify('+2 minutes'));
        self::assertFalse($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replaceWithSuccessor($middle, $nextTerminal, $duplicate)
        ));
        self::assertSame(0, $this->passwordResetGrantRepository->getById($middle->getId())?->getRevision());
        self::assertNull($this->passwordResetGrantRepository->getById($duplicate->getId()));
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM password_reset_grants'));
        self::assertTrue($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replaceWithSuccessor($middle, $nextTerminal, $fresh)
        ));
    }

    /**
     * Verifies fabricated predecessor and duplicate completion do not write
     */
    public function testFabricatedPredecessorAndDuplicateCompletionDoNotWrite(): void
    {
        [$first] = $this->grant();
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($first)));
        $fake = PersistedPasswordResetGrant::reconstitute(
            $first->getId(),
            $this->userId,
            $first->getCredentialHash(),
            $first->getExpiresAt(),
            PasswordResetDelivery::create(
                $first->getDelivery()->getId(),
                $this->userId,
                $first->getDelivery()->getEmail(),
                'different-encrypted-material',
                $first->getExpiresAt(),
                $this->now
            ),
            $first->getAuthority(),
            null,
            null,
            0
        );
        self::assertFalse(
            $this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($fake, $fake->consume($this->now)))
        );
        $consumed = $first->consume($this->now->modify('+1 minute'));
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($first, $consumed)));
        self::assertFalse($this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($first, $consumed)));
        self::assertSame(1, $this->passwordResetGrantRepository->getLatestByUserId($this->userId)?->getRevision());
    }

    /**
     * Verifies competing completions allow one terminal revision
     */
    public function testCompetingCompletionsAllowOneTerminalRevision(): void
    {
        [$first] = $this->grant();
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($first)));
        $consumed = $first->consume($this->now->modify('+1 minute'));
        $revoked = $first->revoke($this->now->modify('+2 minutes'));
        $other = $this->connection();
        $competingPasswordResetGrantRepository = new PostgresPasswordResetGrantRepository($other);
        $this->connection->beginTransaction();
        $other->beginTransaction();
        $other->executeStatement("SET LOCAL lock_timeout = '100ms'");
        try {
            self::assertTrue($this->passwordResetGrantRepository->replace($first, $consumed));
            try {
                $competingPasswordResetGrantRepository->replace($first, $revoked);
                self::fail('The competing completion must wait for the per-user lock.');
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
        self::assertFalse($this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($first, $revoked)));
        self::assertTrue($this->passwordResetGrantRepository->getById($first->getId())?->isConsumed());
        self::assertFalse($this->passwordResetGrantRepository->getById($first->getId())->isRevoked());
    }

    /**
     * Verifies competing terminal append waits and rejects stale predecessor
     */
    public function testCompetingTerminalAppendWaitsAndRejectsStalePredecessor(): void
    {
        [$first] = $this->grant();
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($first)));
        $terminal = $first->consume($this->now->modify('+1 minute'));
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($first, $terminal)));
        [$winner] = $this->grant();
        [$loser] = $this->grant();
        $other = $this->connection();
        $competingPasswordResetGrantRepository = new PostgresPasswordResetGrantRepository($other);
        $this->connection->beginTransaction();
        $other->beginTransaction();
        $other->executeStatement("SET LOCAL lock_timeout = '100ms'");
        try {
            self::assertTrue($this->passwordResetGrantRepository->appendAfterTerminal($terminal, $winner));
            try {
                $competingPasswordResetGrantRepository->appendAfterTerminal($terminal, $loser);
                self::fail('The competing append must wait for the per-user lock.');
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
        self::assertFalse(
            $this->commit(fn(): bool => $this->passwordResetGrantRepository->appendAfterTerminal($terminal, $loser))
        );
        self::assertSame(
            $winner->getId()->toString(),
            $this->passwordResetGrantRepository->getLatestByUserId($this->userId)?->getId()->toString()
        );
    }

    /**
     * Verifies competing terminal operations wait and only one successor wins
     */
    public function testCompetingTerminalOperationsWaitAndOnlyOneSuccessorWins(): void
    {
        [$first] = $this->grant();
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($first)));
        [$winner] = $this->grant();
        [$loser] = $this->grant();
        $terminal = $first->revoke($this->now->modify('+1 minute'));
        $other = $this->connection();
        $competingPasswordResetGrantRepository = new PostgresPasswordResetGrantRepository($other);
        $this->connection->beginTransaction();
        $other->beginTransaction();
        $other->executeStatement("SET LOCAL lock_timeout = '100ms'");
        try {
            self::assertTrue($this->passwordResetGrantRepository->replaceWithSuccessor($first, $terminal, $winner));
            try {
                $competingPasswordResetGrantRepository->replaceWithSuccessor($first, $terminal, $loser);
                self::fail('The competing reset write must wait for the per-user lock.');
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
        self::assertFalse($this->commit(
            fn(): bool => $this->passwordResetGrantRepository->replaceWithSuccessor($first, $terminal, $loser)
        ));
        self::assertSame(
            $winner->getId()->toString(),
            $this->passwordResetGrantRepository->getLatestByUserId($this->userId)?->getId()->toString()
        );
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM password_reset_grants'));
    }

    /**
     * Persists invalidation without admitting a non-pristine grant as initial authority
     */
    public function testInvalidatedMaterialRoundTripsAndCannotBeInsertedAsNew(): void
    {
        [$grant] = $this->grant();
        $invalidated = $grant->invalidateDelivery();
        self::assertFalse($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($invalidated)));
        self::assertNull($this->passwordResetGrantRepository->getById($grant->getId()));
        self::assertTrue($this->commit(fn(): bool => $this->passwordResetGrantRepository->add($grant)));
        self::assertTrue(
            $this->commit(fn(): bool => $this->passwordResetGrantRepository->replace($grant, $invalidated))
        );
        $stored = $this->passwordResetGrantRepository->getById($grant->getId());
        self::assertNotNull($stored);
        self::assertSame(CredentialDeliveryStatus::INVALIDATED, $stored->getDelivery()->getStatus());
        self::assertFalse($stored->getDelivery()->hasRecoverableMaterial());
        $this->expectException(LogicException::class);
        $this->passwordResetGrantRepository->replace($grant, $invalidated);
    }

    /**
     * @return array{PasswordResetGrant, PasswordResetCredential}
     */
    private function grant(?PasswordResetCredential $credential = null, ?UserId $userId = null): array
    {
        $credential ??= PasswordResetCredential::fromString(bin2hex(random_bytes(32)));

        $other = $userId !== null && !$userId->equals($this->userId);
        $email = $other ? 'other-reset@example.test' : 'reset@example.test';

        return [PasswordResetGrant::issue(
            $userId ?? $this->userId,
            $credential,
            $this->now,
            $this->now->modify('+1 hour'),
            EmailAddress::fromString($email),
            'encrypted-material',
            new RecoveryAuthority(1, 0)
        ), $credential];
    }

    /**
     * Runs the operation within a test transaction
     */
    private function commit(callable $work): mixed
    {
        return $this->unitOfWork->commitTransactional($work);
    }

    /**
     * Opens a guarded PostgreSQL test connection
     */
    private function connection(): Connection
    {
        $url = getenv('TEST_DATABASE_URL');
        $host = getenv('TEST_DATABASE_ALLOWED_HOST');
        self::assertIsString($url);
        self::assertIsString($host);
        $guard = new DatabaseTargetGuard(array_values(array_filter(array_map('trim', explode(',', $host)))));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $connection = DriverManager::getConnection((new DsnParser([
            'postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'
        ]))->parse($url));
        $guard->assertConnected($connection, $expected);

        return $connection;
    }
}
