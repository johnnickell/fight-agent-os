<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Persistence\AccessControl\User\PostgresUserRepository;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\Locking\AuthenticationAuthorityFences;
use App\Adapter\Persistence\Locking\AuthorizationReferenceFences;
use App\Adapter\Persistence\Repository\PostgresRefreshSessionRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTransactionalUnitOfWork;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Class RefreshSessionRepositoryTest
 */
final class RefreshSessionRepositoryTest extends TestCase
{
    private Connection $connection;
    private DbalTransactionalUnitOfWork $unitOfWork;
    private PostgresRefreshSessionRepository $refreshSessionRepository;
    private PostgresUserRepository $userRepository;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->connection = $this->connection();
        $this->connection->executeStatement(<<<'SQL'
TRUNCATE refresh_session_used_credentials, refresh_sessions, user_role_assignments,
    user_email_claims, users, role_permissions, roles, permissions CASCADE
SQL
        );
        $this->refreshSessionRepository = new PostgresRefreshSessionRepository(
            $this->connection,
            new \App\Adapter\Persistence\Locking\AuthenticationAuthorityFences($this->connection)
        );
        $this->userRepository = new PostgresUserRepository(
            $this->connection,
            new AuthorizationReferenceFences($this->connection),
            new AuthenticationAuthorityFences($this->connection)
        );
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
     * Verifies session round trip and active pagination
     */
    public function testSessionRoundTripAndActivePagination(): void
    {
        $base = $this->clock('2026-10-01T13:00:00+00:00');
        [$user, $pairs] = $this->userWithSessions(3, $base);

        self::assertSessionEquals($pairs[0][0], $this->refreshSessionRepository->getById($pairs[0][0]->getId()));
        self::assertNull($this->refreshSessionRepository->getById(RefreshSessionId::generate()));

        $page = $this->refreshSessionRepository->getByUserId(
            $user->getId(),
            $base->modify('+1 minute'),
            new Pagination(1, 2)
        );
        self::assertSame(3, $page->totalRecords());
        self::assertCount(2, $page->records());

        $all = $this->refreshSessionRepository->getAllActiveByUserId($user->getId(), $base->modify('+1 minute'));
        self::assertCount(3, $all);
        self::assertSame($pairs[1][0]->getId()->toString(), $all[1]->getId()->toString());
    }

    /**
     * Verifies current and used credential lookup after rotation
     */
    public function testCurrentAndUsedCredentialLookupAfterRotation(): void
    {
        $base = $this->clock('2026-10-01T13:00:00+00:00');
        [, $pairs] = $this->userWithSessions(1, $base);
        $original = $pairs[0][0];
        $originalCredential = $pairs[0][1];
        $newCredential = $this->credential();
        $replacement = $original->rotate($newCredential, $base->modify('+10 minutes'), $base->modify('+70 minutes'));

        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($original, $replacement)
        ));

        $currentCredential = $this->credential();
        $rotatedAt = $base->modify('+20 minutes');
        $current = $replacement->rotate($currentCredential, $rotatedAt, $base->modify('+80 minutes'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($replacement, $current)
        ));

        self::assertNull($this->refreshSessionRepository->getByCredential($originalCredential));
        self::assertNull($this->refreshSessionRepository->getByCredential($newCredential));
        self::assertNull($this->refreshSessionRepository->getByUsedCredential($currentCredential));

        $window = new DateInterval('PT5S');
        $sessions = [
            $this->refreshSessionRepository->getById($original->getId()),
            $this->refreshSessionRepository->getByCredential($currentCredential),
            $this->refreshSessionRepository->getByUsedCredential($originalCredential),
            $this->refreshSessionRepository->getByUsedCredential($newCredential)
        ];
        foreach ($sessions as $rehydrated) {
            self::assertNotNull($rehydrated);
            self::assertTrue($original->getId()->equals($rehydrated->getId()));
            self::assertSame($current->getRevision(), $rehydrated->getRevision());
            self::assertTrue($rehydrated->matchesCredential($currentCredential));
            self::assertTrue($rehydrated->matchesUsedCredential($originalCredential));
            self::assertTrue($rehydrated->matchesMostRecentlyUsedCredentialWithin($newCredential, $rotatedAt, $window));
            self::assertFalse(
                $rehydrated->matchesMostRecentlyUsedCredentialWithin($originalCredential, $rotatedAt, $window)
            );
        }
    }

    /**
     * Verifies revocation is stored and excluded from active queries
     */
    public function testRevocationIsStoredAndExcludedFromActiveQueries(): void
    {
        $base = $this->clock('2026-10-01T13:00:00+00:00');
        [$user, $pairs] = $this->userWithSessions(2, $base);
        $revoked = $pairs[0][0]->revoke();

        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($pairs[0][0], $revoked)
        ));

        self::assertTrue($this->refreshSessionRepository->getById($pairs[0][0]->getId())?->isRevoked());
        self::assertCount(
            1,
            $this->refreshSessionRepository->getAllActiveByUserId($user->getId(), $base->modify('+1 minute'))
        );
        self::assertSame(
            1,
            $this->refreshSessionRepository->getByUserId($user->getId(), $base->modify('+1 minute'), new Pagination())
                ->totalRecords()
        );
    }

    /**
     * Verifies expired sessions are excluded from active queries
     */
    public function testExpiredSessionsAreExcludedFromActiveQueries(): void
    {
        $base = $this->clock('2026-10-01T13:00:00+00:00');
        [$user, $pairs] = $this->userWithSessions(1, $base);

        self::assertCount(
            1,
            $this->refreshSessionRepository->getAllActiveByUserId($user->getId(), $base->modify('+30 minutes'))
        );
        self::assertCount(
            0,
            $this->refreshSessionRepository->getAllActiveByUserId($user->getId(), $base->modify('+2 hours'))
        );
        self::assertNotNull($this->refreshSessionRepository->getById($pairs[0][0]->getId()));
    }

    /**
     * Verifies replace rejects stale revision and advances used history
     */
    public function testReplaceRejectsStaleRevisionAndAdvancesUsedHistory(): void
    {
        $base = $this->clock('2026-10-01T13:00:00+00:00');
        [, $pairs] = $this->userWithSessions(1, $base);
        $original = $pairs[0][0];
        $replacement = $original->rotate(
            $this->credential(),
            $base->modify('+10 minutes'),
            $base->modify('+70 minutes')
        );

        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($original, $replacement)
        ));
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($original, $replacement)
        ));

        $rotatedAgain = $replacement->rotate(
            $this->credential(),
            $base->modify('+20 minutes'),
            $base->modify('+80 minutes')
        );
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($replacement, $rotatedAgain)
        ));
        self::assertSame(
            2,
            (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM refresh_session_used_credentials WHERE refresh_session_id = ?',
                [$original->getId()->toString()]
            )
        );
    }

    /**
     * Verifies reused credential digest is rejected
     */
    public function testReusedCredentialDigestIsRejected(): void
    {
        $base = $this->clock('2026-10-01T13:00:00+00:00');
        [, $pairs] = $this->userWithSessions(2, $base);
        $sharedCredential = $this->credential();
        $first = $pairs[0][0]->rotate(
            $sharedCredential,
            $base->modify('+10 minutes'),
            $base->modify('+70 minutes')
        );
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($pairs[0][0], $first)
        ));

        $second = $pairs[1][0]->rotate(
            $sharedCredential,
            $base->modify('+11 minutes'),
            $base->modify('+71 minutes')
        );
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($pairs[1][0], $second)
        ));
    }

    /**
     * Verifies spent credential cannot become current on coupled insert or rotation
     */
    public function testSpentCredentialCannotBecomeCurrentOnCoupledInsertOrRotation(): void
    {
        $base = $this->clock('2026-10-01T13:00:00+00:00');
        [$user, $pairs] = $this->userWithSessions(2, $base);
        [$first, $spent] = $pairs[0];
        [$second] = $pairs[1];
        $rotated = $first->rotate($this->credential(), $base->modify('+10 minutes'), $base->modify('+70 minutes'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($first, $rotated)
        ));

        $expectedUser = $this->userRepository->getById($user->getId());
        self::assertNotNull($expectedUser);
        $replacementUser = clone $expectedUser;
        $replacementUser->recordSuccessfulLogin($base->modify('+20 minutes'));
        $newSession = RefreshSession::start(
            RefreshSessionId::generate(),
            $user->getId(),
            $spent,
            $base->modify('+20 minutes'),
            $base->modify('+80 minutes'),
            $base->modify('+1 day'),
            $replacementUser->getAuthenticationVersion(),
            false
        );
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                $expectedUser,
                $replacementUser,
                $newSession
            )
        ));
        self::assertSame(
            $expectedUser->getAuthenticationAuthorityRevision(),
            $this->userRepository->getById($user->getId())?->getAuthenticationAuthorityRevision()
        );
        self::assertNull($this->refreshSessionRepository->getById($newSession->getId()));

        $otherRotation = $second->rotate($spent, $base->modify('+21 minutes'), $base->modify('+81 minutes'));
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($second, $otherRotation)
        ));
        self::assertSame(
            $second->getCredentialDigest(),
            $this->refreshSessionRepository->getById($second->getId())?->getCredentialDigest()
        );
        self::assertNull($this->refreshSessionRepository->getByCredential($spent));
        self::assertSame(
            $first->getId()->toString(),
            $this->refreshSessionRepository->getByUsedCredential($spent)?->getId()->toString()
        );
    }

    /**
     * Verifies session cannot rotate back to its own spent credential
     */
    public function testSessionCannotRotateBackToItsOwnSpentCredential(): void
    {
        $base = $this->clock('2026-10-01T13:00:00+00:00');
        [, $pairs] = $this->userWithSessions(1, $base);
        [$original, $spent] = $pairs[0];
        $rotated = $original->rotate($this->credential(), $base->modify('+10 minutes'), $base->modify('+70 minutes'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->refreshSessionRepository->replace($original, $rotated)
        ));
        try {
            $rotated->rotate($spent, $base->modify('+20 minutes'), $base->modify('+80 minutes'));
            self::fail('The aggregate must reject returning to its own spent credential.');
        } catch (InvalidArgumentException $failure) {
            self::assertSame('Refresh-session credential history is invalid.', $failure->getMessage());
        }
        $stored = $this->refreshSessionRepository->getById($original->getId());
        self::assertNotNull($stored);
        self::assertSame($rotated->getCredentialDigest(), $stored->getCredentialDigest());
        self::assertSame($rotated->getRevision(), $stored->getRevision());
        self::assertNull($this->refreshSessionRepository->getByCredential($spent));
        self::assertSame(
            $original->getId()->toString(),
            $this->refreshSessionRepository->getByUsedCredential($spent)?->getId()->toString()
        );
    }

    /**
     * Verifies competing digest claims wait and preserve single owner
     */
    public function testCompetingDigestClaimsWaitAndPreserveSingleOwner(): void
    {
        $base = $this->clock('2026-10-01T13:00:00+00:00');
        [$user, $pairs] = $this->userWithSessions(1, $base);
        [$original, $oldCredential] = $pairs[0];
        $shared = $this->credential();
        $rotated = $original->rotate($shared, $base->modify('+10 minutes'), $base->modify('+70 minutes'));

        $expectedUser = $this->userRepository->getById($user->getId());
        self::assertNotNull($expectedUser);
        $replacementUser = clone $expectedUser;
        $replacementUser->recordSuccessfulLogin($base->modify('+11 minutes'));
        $newSession = RefreshSession::start(
            RefreshSessionId::generate(),
            $user->getId(),
            $shared,
            $base->modify('+11 minutes'),
            $base->modify('+71 minutes'),
            $base->modify('+1 day'),
            $replacementUser->getAuthenticationVersion(),
            false
        );
        $competingConnection = $this->connection();
        $competingUserRepository = new PostgresUserRepository(
            $competingConnection,
            new AuthorizationReferenceFences($competingConnection),
            new AuthenticationAuthorityFences($competingConnection)
        );

        $this->connection->beginTransaction();
        $competingConnection->beginTransaction();
        $competingConnection->executeStatement("SET LOCAL lock_timeout = '100ms'");
        try {
            self::assertTrue($this->refreshSessionRepository->replace($original, $rotated));
            try {
                $competingUserRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                    $expectedUser,
                    $replacementUser,
                    $newSession
                );
                self::fail('A competing digest claim must wait for the first transaction.');
            } catch (DriverException $exception) {
                self::assertSame('55P03', $exception->getSQLState());
            }
            $this->connection->commit();
            $competingConnection->rollBack();
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            if ($competingConnection->isTransactionActive()) {
                $competingConnection->rollBack();
            }
            $competingConnection->close();
        }

        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                $expectedUser,
                $replacementUser,
                $newSession
            )
        ));
        self::assertSame(
            $expectedUser->getAuthenticationAuthorityRevision(),
            $this->userRepository->getById($user->getId())?->getAuthenticationAuthorityRevision()
        );
        self::assertNull($this->refreshSessionRepository->getById($newSession->getId()));
        self::assertSame(
            $original->getId()->toString(),
            $this->refreshSessionRepository->getByCredential($shared)?->getId()->toString()
        );
        self::assertNull($this->refreshSessionRepository->getByUsedCredential($shared));
        self::assertNull($this->refreshSessionRepository->getByCredential($oldCredential));
        self::assertSame(
            $original->getId()->toString(),
            $this->refreshSessionRepository->getByUsedCredential($oldCredential)?->getId()->toString()
        );
    }

    /**
     * Verifies competing rotations allow one winner
     */
    public function testCompetingRotationsAllowOneWinner(): void
    {
        $base = $this->clock('2026-10-01T13:00:00+00:00');
        [, $pairs] = $this->userWithSessions(1, $base);
        $expected = $pairs[0][0];
        $winnerCredential = $this->credential();
        $winner = $expected->rotate($winnerCredential, $base->modify('+10 minutes'), $base->modify('+70 minutes'));
        $loser = $expected->rotate($this->credential(), $base->modify('+11 minutes'), $base->modify('+71 minutes'));

        $competingConnection = $this->connection();
        $competingRefreshSessionRepository = new PostgresRefreshSessionRepository(
            $competingConnection,
            new \App\Adapter\Persistence\Locking\AuthenticationAuthorityFences($competingConnection)
        );

        $this->connection->beginTransaction();
        $competingConnection->beginTransaction();
        $competingConnection->executeStatement("SET LOCAL lock_timeout = '100ms'");

        try {
            self::assertTrue($this->refreshSessionRepository->replace($expected, $winner));
            try {
                $competingRefreshSessionRepository->replace($expected, $loser);
                self::fail('A competing rotation must wait on the authoritative session row.');
            } catch (DriverException $exception) {
                self::assertSame('55P03', $exception->getSQLState());
            }
            $this->connection->commit();
            $competingConnection->rollBack();
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            if ($competingConnection->isTransactionActive()) {
                $competingConnection->rollBack();
            }
            $competingConnection->close();
        }

        $stored = $this->refreshSessionRepository->getById($expected->getId());
        self::assertNotNull($stored);
        self::assertTrue($stored->matchesCredential($winnerCredential));
        self::assertSame(1, $stored->getRevision());
    }

    /**
     * @return array{User, list<array{0: RefreshSession, 1: RefreshCredential}>}
     */
    private function userWithSessions(
        int $count,
        DateTimeImmutable $base,
        bool $remembered = false
    ): array {
        $user = $this->activeUser('session-owner@example.test');
        $this->unitOfWork->commitTransactional(fn() => $this->userRepository->add($user));
        $pairs = [];

        for ($index = 0; $index < $count; $index++) {
            $expected = $this->userRepository->getById($user->getId());
            self::assertNotNull($expected);
            $replacement = clone $expected;
            $createdAt = $base->modify(sprintf('+%d minutes', $index));
            $replacement->recordSuccessfulLogin($createdAt);
            $credential = $this->credential();
            $session = RefreshSession::start(
                RefreshSessionId::generate(),
                $replacement->getId(),
                $credential,
                $createdAt,
                $createdAt->modify('+1 hour'),
                $createdAt->modify('+1 day'),
                $replacement->getAuthenticationVersion(),
                $remembered
            );
            self::assertTrue($this->unitOfWork->commitTransactional(
                fn(): bool => $this->userRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                    $expected,
                    $replacement,
                    $session
                )
            ));
            $pairs[] = [$session, $credential];
        }

        return [$user, $pairs];
    }

    /**
     * Creates an active user for repository checks
     */
    private function activeUser(string $email): User
    {
        $now = $this->clock('2026-10-01T12:30:00+00:00');
        $user = User::invite(UserId::generate(), EmailAddress::fromString($email), $now);
        $user->activate(
            PasswordHash::fromString((string) password_hash('session-secret', PASSWORD_BCRYPT)),
            $now
        );

        return $user;
    }

    /**
     * Generates a refresh credential for repository checks
     */
    private function credential(): RefreshCredential
    {
        return RefreshCredential::fromString(bin2hex(random_bytes(32)));
    }

    /**
     * Returns a deterministic clock for repository checks
     */
    private function clock(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value);
    }

    /**
     * Opens a guarded PostgreSQL test connection
     */
    private function connection(): Connection
    {
        $databaseUrl = getenv('TEST_DATABASE_URL');
        $allowedHost = getenv('TEST_DATABASE_ALLOWED_HOST');
        self::assertIsString($databaseUrl);
        self::assertNotSame('', $databaseUrl);
        self::assertIsString($allowedHost);
        self::assertNotSame('', $allowedHost);

        $guard = new DatabaseTargetGuard(array_values(array_filter(array_map(
            'trim',
            explode(',', $allowedHost)
        ))));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $databaseUrl);
        $connection = DriverManager::getConnection((new DsnParser([
            'postgres'   => 'pdo_pgsql',
            'postgresql' => 'pdo_pgsql'
        ]))->parse($databaseUrl));
        $guard->assertConnected($connection, $expected);

        return $connection;
    }

    /**
     * Verifies the persisted session matches the expected state
     */
    private static function assertSessionEquals(RefreshSession $expected, ?RefreshSession $actual): void
    {
        self::assertNotNull($actual);
        self::assertSame($expected->getId()->toString(), $actual->getId()->toString());
        self::assertSame($expected->getUserId()->toString(), $actual->getUserId()->toString());
        self::assertSame($expected->getCredentialDigest(), $actual->getCredentialDigest());
        self::assertSame($expected->getAuthenticationVersion(), $actual->getAuthenticationVersion());
        self::assertSame($expected->isRemembered(), $actual->isRemembered());
        self::assertSame($expected->getRevision(), $actual->getRevision());
        self::assertSame($expected->isRevoked(), $actual->isRevoked());
        self::assertEquals($expected->getCreatedAt(), $actual->getCreatedAt());
        self::assertEquals($expected->getLastActivityAt(), $actual->getLastActivityAt());
        self::assertEquals($expected->getIdleExpiresAt(), $actual->getIdleExpiresAt());
        self::assertEquals($expected->getAbsoluteExpiresAt(), $actual->getAbsoluteExpiresAt());
    }
}
