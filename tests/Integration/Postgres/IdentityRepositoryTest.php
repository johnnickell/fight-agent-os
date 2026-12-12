<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Persistence\AccessControl\Role\PostgresRoleRepository;
use App\Adapter\Persistence\AccessControl\User\PersistedUser;
use App\Adapter\Persistence\AccessControl\User\PostgresUserRepository;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\Locking\AuthenticationAuthorityFences;
use App\Adapter\Persistence\Locking\AuthorizationReferenceFences;
use App\Adapter\Persistence\PersistenceConflict;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\Exception\DuplicateEmailException;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTransactionalUnitOfWork;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class IdentityRepositoryTest
 */
final class IdentityRepositoryTest extends TestCase
{
    private Connection $connection;
    private DbalTransactionalUnitOfWork $unitOfWork;
    private PostgresUserRepository $userRepository;
    private PostgresRoleRepository $roleRepository;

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
        $this->userRepository = new PostgresUserRepository(
            $this->connection,
            new AuthorizationReferenceFences($this->connection),
            new AuthenticationAuthorityFences($this->connection)
        );
        $this->roleRepository = new PostgresRoleRepository(
            $this->connection,
            new AuthorizationReferenceFences($this->connection)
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
     * Verifies add and resolve round trips pending identity with roles
     */
    public function testAddAndResolveRoundTripsPendingIdentityWithRoles(): void
    {
        $roleId = $this->role('ROLE_VIEWER');
        $user = $this->pendingUser('pending@example.test');
        $user->assignRole($roleId, $this->clock('2026-10-01T12:00:01+00:00'));
        $this->commitAdd($user);

        self::assertUserEquals($user, $this->userRepository->getById($user->getId()));
        self::assertUserEquals($user, $this->userRepository->getByEmail($user->getEmail()));
        self::assertNull($this->userRepository->getById(UserId::generate()));
        self::assertTrue($this->userRepository->hasRoleAssignment($roleId));
        self::assertSame(1, $this->userRepository->getAll(new Pagination())->totalRecords());
    }

    /**
     * Verifies transactional lifecycle reads wait for an unrelated email writer before taking their snapshot
     */
    #[DataProvider('emailWriterOperations')]
    public function testLifecycleSnapshotWaitsForConcurrentEmailChange(bool $confirm): void
    {
        $user = $this->activeUser('lifecycle-email@example.test');
        $this->commitAdd($user);
        $emailChange = clone $user;
        $emailChange->requestEmailChange(
            EmailAddress::fromString('lifecycle-destination@example.test'),
            $this->clock('2026-10-01T12:00:05+00:00')
        );
        if ($confirm) {
            self::assertTrue($this->unitOfWork->commitTransactional(
                fn(): bool => $this->userRepository->replaceEmailChangeReservation($user, $emailChange)
            ));
            $user = clone $emailChange;
            $emailChange->confirmEmailChange($this->clock('2026-10-01T12:00:05+00:00'));
        }
        $other = $this->connection();
        $otherUserRepository = new PostgresUserRepository(
            $other,
            new AuthorizationReferenceFences($other),
            new AuthenticationAuthorityFences($other),
            lockLifecycleSnapshot: true
        );
        try {
            $this->connection->beginTransaction();
            if ($confirm) {
                $replaced = $this->userRepository->replaceEmailChangeConfirmation($user, $emailChange);
            } else {
                $replaced = $this->userRepository->replaceEmailChangeReservation($user, $emailChange);
            }
            self::assertTrue($replaced);
            $other->beginTransaction();
            $other->executeStatement("SET LOCAL lock_timeout = '100ms'");
            try {
                $otherUserRepository->getById($user->getId());
                self::fail('A lifecycle snapshot must wait for the in-flight email writer.');
            } catch (DriverException $exception) {
                self::assertSame('55P03', $exception->getSQLState());
            }
            $other->rollBack();
            $this->connection->commit();
            $other->transactional(function () use ($otherUserRepository, $user, $emailChange): void {
                $current = $otherUserRepository->getById($user->getId());
                self::assertNotNull($current);
                self::assertEquals($emailChange->getPendingEmailChange(), $current->getPendingEmailChange());
                $disabled = clone $current;
                $disabled->disable($this->clock('2026-10-01T12:00:06+00:00'));
                self::assertTrue($otherUserRepository->replaceLifecycleState($current, $disabled));
            });
            $stored = $this->userRepository->getById($user->getId());
            self::assertNotNull($stored);
            self::assertSame(UserState::DISABLED, $stored->getState());
            self::assertEquals($emailChange->getPendingEmailChange(), $stored->getPendingEmailChange());
            self::assertEquals($emailChange->getEmail(), $stored->getEmail());
            self::assertSame($emailChange->getCanonicalEmailRevision(), $stored->getCanonicalEmailRevision());
            self::assertSame($emailChange->getAuthenticationVersion() + 1, $stored->getAuthenticationVersion());
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            if ($other->isTransactionActive()) {
                $other->rollBack();
            }
            $other->close();
        }
    }

    /**
     * Supplies reservation and canonical-email promotion writers
     *
     * @return iterable<array{bool}>
     */
    public static function emailWriterOperations(): iterable
    {
        yield 'reservation' => [false];
        yield 'canonical promotion' => [true];
    }

    /**
     * Verifies add rejects canonical and live reservation email claims
     */
    public function testAddRejectsCanonicalAndLiveReservationEmailClaims(): void
    {
        $this->commitAdd($this->pendingUser('claimed@example.test'));

        try {
            $this->commitAdd($this->pendingUser('CLAIMED@example.test'));
            self::fail('A canonical email claim must be rejected.');
        } catch (DuplicateEmailException $exception) {
            self::assertSame('The email address is already reserved.', $exception->getMessage());
            self::assertFalse($this->connection->isTransactionActive());
        }

        $reserving = $this->activeUser('reserving@example.test');
        $this->commitAdd($reserving);
        $current = $this->userRepository->getById($reserving->getId());
        $replacement = clone $current;
        $replacement->requestEmailChange(
            EmailAddress::fromString('reserved@example.test'),
            $this->clock('2026-10-01T12:00:05+00:00')
        );
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceEmailChangeReservation($current, $replacement)
        ));

        try {
            $this->commitAdd($this->pendingUser('reserved@example.test'));
            self::fail('A live reservation claim must be rejected.');
        } catch (DuplicateEmailException $exception) {
            self::assertSame('The email address is already reserved.', $exception->getMessage());
            self::assertFalse($this->connection->isTransactionActive());
        }
    }

    /**
     * Verifies replace authentication authority compares expected state
     */
    public function testReplaceAuthenticationAuthorityComparesExpectedState(): void
    {
        $user = $this->activeUser('authority@example.test');
        $this->commitAdd($user);
        $expected = $this->userRepository->getById($user->getId());
        $replacement = clone $expected;
        $replacement->changePassword($this->passwordHash('new-secret'), $this->clock('2026-10-01T12:01:00+00:00'));

        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceAuthenticationAuthority($expected, $replacement)
        ));
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceAuthenticationAuthority($expected, $replacement)
        ));
        self::assertUserEquals($replacement, $this->userRepository->getById($user->getId()));

        $stale = clone $expected;
        $stale->changePassword($this->passwordHash('stale-secret'), $this->clock('2026-10-01T12:02:00+00:00'));
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceAuthenticationAuthority($expected, $stale)
        ));

        // The released password transition now advances the revision itself. Reconstitute an invalid
        // replacement explicitly to exercise the repository's rejection of the missing increment.
        $missingRevision = PersistedUser::reconstitute(
            $replacement->getId(),
            $replacement->getEmail(),
            $replacement->getState(),
            $replacement->getCreatedAt(),
            $this->clock('2026-10-01T12:03:00+00:00'),
            $this->passwordHash('other-secret'),
            $replacement->getAuthenticationVersion() + 1,
            $replacement->getAuthenticationAuthorityRevision(),
            $replacement->getRoleIds(),
            $replacement->getAuthorizationAssignmentRevision(),
            $replacement->getPendingEmailChange(),
            $replacement->getEmailChangeReservationRevision(),
            $replacement->getCanonicalEmailRevision()
        );
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceAuthenticationAuthority($replacement, $missingRevision)
        ));
        self::assertUserEquals($replacement, $this->userRepository->getById($user->getId()));
    }

    /**
     * Verifies replace authentication authority and add refresh session is indivisible
     */
    public function testReplaceAuthenticationAuthorityAndAddRefreshSessionIsIndivisible(): void
    {
        $user = $this->activeUser('coupled@example.test');
        $this->commitAdd($user);
        $expected = $this->userRepository->getById($user->getId());
        $replacement = clone $expected;
        $replacement->recordSuccessfulLogin($this->clock('2026-10-01T12:05:00+00:00'));
        $session = $this->session($replacement, $this->clock('2026-10-01T12:05:00+00:00'));

        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                $expected,
                $replacement,
                $session
            )
        ));
        self::assertUserEquals($replacement, $this->userRepository->getById($user->getId()));
        self::assertSame(
            1,
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM refresh_sessions')
        );

        $foreignSession = $this->session($replacement, $this->clock('2026-10-01T12:06:00+00:00'), UserId::generate());
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                $replacement,
                $this->withAdvancedAuthority($replacement),
                $foreignSession
            )
        ));
        self::assertSame(
            1,
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM refresh_sessions')
        );
    }

    /**
     * Verifies coupled session insert failure and caller rollback leave no partial authority
     */
    public function testCoupledSessionInsertFailureAndCallerRollbackLeaveNoPartialAuthority(): void
    {
        $user = $this->activeUser('coupled-rollback@example.test');
        $this->commitAdd($user);
        $expected = $this->userRepository->getById($user->getId());
        self::assertNotNull($expected);
        $replacement = $this->withAdvancedAuthority($expected);
        $existingSession = $this->session($replacement, $this->clock('2026-10-01T12:05:00+00:00'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                $expected,
                $replacement,
                $existingSession
            )
        ));

        $afterFirst = $this->userRepository->getById($user->getId());
        self::assertNotNull($afterFirst);
        $afterSecond = $this->withAdvancedAuthority($afterFirst);
        // The duplicate ID fails only after the conditional authority update has succeeded.
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                $afterFirst,
                $afterSecond,
                $existingSession
            )
        ));
        self::assertUserEquals($afterFirst, $this->userRepository->getById($user->getId()));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM refresh_sessions'));

        $newSession = $this->session($afterSecond, $this->clock('2026-10-01T12:06:00+00:00'));
        try {
            $this->unitOfWork->commitTransactional(function () use ($afterFirst, $afterSecond, $newSession): never {
                self::assertTrue($this->userRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                    $afterFirst,
                    $afterSecond,
                    $newSession
                ));
                throw new RuntimeException('Injected failure after session insertion');
            });
            self::fail('The caller transaction must roll back after a downstream failure.');
        } catch (RuntimeException $exception) {
            self::assertSame('Injected failure after session insertion', $exception->getMessage());
        }

        self::assertUserEquals($afterFirst, $this->userRepository->getById($user->getId()));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM refresh_sessions'));
        self::assertSame(
            1,
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM refresh_session_credential_claims')
        );
    }

    /**
     * Verifies reset and coupled login serialize in both orders
     */
    public function testResetAndCoupledLoginSerializeInBothOrders(): void
    {
        $user = $this->activeUser('reset-login-race@example.test');
        $this->commitAdd($user);
        $expected = $this->userRepository->getById($user->getId());
        self::assertNotNull($expected);
        $reset = clone $expected;
        $reset->resetPassword($this->passwordHash('reset'), $this->clock('2026-10-01T12:15:00+00:00'));
        $login = $this->withAdvancedAuthority($expected);
        $firstSession = $this->session($login, $this->clock('2026-10-01T12:16:00+00:00'));

        $competingConnection = $this->connection();
        $competingUserRepository = new PostgresUserRepository(
            $competingConnection,
            new AuthorizationReferenceFences($competingConnection),
            new AuthenticationAuthorityFences($competingConnection)
        );
        try {
            $this->connection->beginTransaction();
            $competingConnection->beginTransaction();
            $competingConnection->executeStatement("SET LOCAL lock_timeout = '100ms'");
            self::assertTrue($this->userRepository->replaceAuthenticationAuthority($expected, $reset));
            try {
                $competingUserRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                    $expected,
                    $login,
                    $firstSession
                );
                self::fail('Login must wait for the reset authority fence.');
            } catch (DriverException $exception) {
                self::assertSame('55P03', $exception->getSQLState());
            }
            $this->connection->commit();
            $competingConnection->rollBack();

            self::assertFalse($this->unitOfWork->commitTransactional(
                fn(): bool => $this->userRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                    $expected,
                    $login,
                    $firstSession
                )
            ));
            self::assertUserEquals($reset, $this->userRepository->getById($user->getId()));
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM refresh_sessions'));

            $postReset = $this->userRepository->getById($user->getId());
            self::assertNotNull($postReset);
            $secondLogin = $this->withAdvancedAuthority($postReset);
            $secondSession = $this->session($secondLogin, $this->clock('2026-10-01T12:17:00+00:00'));
            $laterReset = clone $postReset;
            $laterReset->resetPassword($this->passwordHash('later-reset'), $this->clock('2026-10-01T12:18:00+00:00'));

            $this->connection->beginTransaction();
            $competingConnection->beginTransaction();
            $competingConnection->executeStatement("SET LOCAL lock_timeout = '100ms'");
            self::assertTrue($this->userRepository->replaceAuthenticationAuthorityAndAddRefreshSession(
                $postReset,
                $secondLogin,
                $secondSession
            ));
            try {
                $competingUserRepository->replaceAuthenticationAuthority($postReset, $laterReset);
                self::fail('Reset must wait for the coupled login authority fence.');
            } catch (DriverException $exception) {
                self::assertSame('55P03', $exception->getSQLState());
            }
            $this->connection->commit();
            $competingConnection->rollBack();

            self::assertFalse($this->unitOfWork->commitTransactional(
                fn(): bool => $this->userRepository->replaceAuthenticationAuthority($postReset, $laterReset)
            ));
            self::assertUserEquals($secondLogin, $this->userRepository->getById($user->getId()));
            self::assertSame(
                $secondSession->getId()->toString(),
                $this->connection->fetchOne('SELECT id FROM refresh_sessions')
            );
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            if ($competingConnection->isTransactionActive()) {
                $competingConnection->rollBack();
            }
            $competingConnection->close();
        }
    }

    /**
     * Verifies replace role assignments handles roles and stale state
     */
    public function testReplaceRoleAssignmentsHandlesRolesAndStaleState(): void
    {
        $first = $this->role('ROLE_EDITOR');
        $second = $this->role('ROLE_REVIEWER');
        $user = $this->activeUser('assignments@example.test');
        $user->assignRole($first, $this->clock('2026-10-01T12:00:01+00:00'));
        $this->commitAdd($user);
        $expected = $this->userRepository->getById($user->getId());
        $replacement = clone $expected;
        $replacement->assignRole($second, $this->clock('2026-10-01T12:07:00+00:00'));

        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceRoleAssignments($expected, $replacement)
        ));
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceRoleAssignments($expected, $replacement)
        ));
        self::assertUserEquals($replacement, $this->userRepository->getById($user->getId()));

        $removal = clone $this->userRepository->getById($user->getId());
        $removal->removeRole($first, $this->clock('2026-10-01T12:08:00+00:00'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceRoleAssignments(
                $this->userRepository->getById($user->getId()),
                $removal
            )
        ));

        $unknown = clone $this->userRepository->getById($user->getId());
        $unknown->assignRole(RoleId::generate(), $this->clock('2026-10-01T12:09:00+00:00'));
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceRoleAssignments(
                $this->userRepository->getById($user->getId()),
                $unknown
            )
        ));
    }

    /**
     * Verifies live reservation conflicts are atomically rejected
     */
    public function testLiveReservationConflictsAreAtomicallyRejected(): void
    {
        $first = $this->activeUser('first-reserver@example.test');
        $second = $this->activeUser('second-reserver@example.test');
        $this->commitAdd($first);
        $this->commitAdd($second);
        $destination = EmailAddress::fromString('shared-destination@example.test');

        $firstExpected = $this->userRepository->getById($first->getId());
        $firstReplacement = clone $firstExpected;
        $firstReplacement->requestEmailChange($destination, $this->clock('2026-10-01T12:20:00+00:00'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceEmailChangeReservation($firstExpected, $firstReplacement)
        ));

        $secondExpected = $this->userRepository->getById($second->getId());
        $secondReplacement = clone $secondExpected;
        $secondReplacement->requestEmailChange($destination, $this->clock('2026-10-01T12:21:00+00:00'));
        self::assertFalse($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceEmailChangeReservation($secondExpected, $secondReplacement)
        ));
        self::assertSame(
            $destination->toString(),
            $this->userRepository->getById($first->getId())?->getPendingEmailChange()?->toString()
        );
        self::assertNull($this->userRepository->getById($second->getId())?->getPendingEmailChange());
    }

    /**
     * Verifies email change reservation confirmation and correction
     */
    public function testEmailChangeReservationConfirmationAndCorrection(): void
    {
        $user = $this->activeUser('emailchange@example.test');
        $this->commitAdd($user);
        $expected = $this->userRepository->getById($user->getId());
        $reserving = clone $expected;
        $reserving->requestEmailChange(
            EmailAddress::fromString('destination@example.test'),
            $this->clock('2026-10-01T12:10:00+00:00')
        );
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceEmailChangeReservation($expected, $reserving)
        ));
        self::assertUserEquals($reserving, $this->userRepository->getById($user->getId()));

        $confirming = clone $reserving;
        $confirming->confirmEmailChange($this->clock('2026-10-01T12:11:00+00:00'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceEmailChangeConfirmation($reserving, $confirming)
        ));
        self::assertUserEquals($confirming, $this->userRepository->getById($user->getId()));
        self::assertUserEquals($confirming, $this->userRepository->getByEmail($confirming->getEmail()));

        $pending = $this->pendingUser('correct@pending.example.test');
        $this->commitAdd($pending);
        $pendingExpected = $this->userRepository->getById($pending->getId());
        $corrected = clone $pendingExpected;
        $corrected->correctPendingInvitationEmail(
            EmailAddress::fromString('corrected@pending.example.test'),
            $this->clock('2026-10-01T12:12:00+00:00')
        );
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replacePendingInvitationEmail($pendingExpected, $corrected)
        ));
        self::assertUserEquals($corrected, $this->userRepository->getById($pending->getId()));
    }

    /**
     * Verifies lifecycle transitions and coupled rollback
     */
    public function testLifecycleTransitionsAndCoupledRollback(): void
    {
        $user = $this->activeUser('lifecycle@example.test');
        $this->commitAdd($user);

        $disabled = clone $this->userRepository->getById($user->getId());
        $disabled->disable($this->clock('2026-10-01T12:13:00+00:00'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceLifecycleState(
                $this->userRepository->getById($user->getId()),
                $disabled
            )
        ));

        $enabled = clone $this->userRepository->getById($user->getId());
        $enabled->enable($this->clock('2026-10-01T12:13:30+00:00'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceLifecycleState(
                $this->userRepository->getById($user->getId()),
                $enabled
            )
        ));

        $deleted = clone $this->userRepository->getById($user->getId());
        $deleted->delete($this->clock('2026-10-01T12:13:45+00:00'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceLifecycleState(
                $this->userRepository->getById($user->getId()),
                $deleted
            )
        ));

        $restored = clone $this->userRepository->getById($user->getId());
        $restored->restore(UserState::PENDING_ACTIVATION, $this->clock('2026-10-01T12:14:00+00:00'));
        self::assertTrue($this->unitOfWork->commitTransactional(
            fn(): bool => $this->userRepository->replaceLifecycleState(
                $this->userRepository->getById($user->getId()),
                $restored
            )
        ));
        self::assertNull($this->userRepository->getById($user->getId())?->getPasswordHash());

        $rollback = $this->activeUser('rollback@example.test');

        try {
            $this->unitOfWork->commitTransactional(function () use ($rollback): never {
                $this->userRepository->add($rollback);
                throw new RuntimeException('Injected failure');
            });
        } catch (RuntimeException $exception) {
            self::assertSame('Injected failure', $exception->getMessage());
        }

        self::assertNull($this->userRepository->getById($rollback->getId()));
    }

    /**
     * Verifies competing authentication authority replacements serialize
     */
    public function testCompetingAuthenticationAuthorityReplacementsSerialize(): void
    {
        $user = $this->activeUser('race@example.test');
        $this->commitAdd($user);
        $expected = $this->userRepository->getById($user->getId());
        $winner = clone $expected;
        $winner->changePassword($this->passwordHash('winner'), $this->clock('2026-10-01T12:15:00+00:00'));
        $loser = clone $expected;
        $loser->changePassword($this->passwordHash('loser'), $this->clock('2026-10-01T12:15:01+00:00'));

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
            self::assertTrue($this->userRepository->replaceAuthenticationAuthority($expected, $winner));
            try {
                $competingUserRepository->replaceAuthenticationAuthority($expected, $loser);
                self::fail('A competing authority replacement must wait on the per-user fence.');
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

        self::assertUserEquals($winner, $this->userRepository->getById($user->getId()));
    }

    /**
     * Verifies role reference fence serializes competing role removal
     */
    public function testRoleReferenceFenceSerializesCompetingRoleRemoval(): void
    {
        $roleId = $this->role('ROLE_FENCED');
        $user = $this->activeUser('fenced@example.test');
        $this->commitAdd($user);
        $expected = $this->userRepository->getById($user->getId());
        $replacement = clone $expected;
        $replacement->assignRole($roleId, $this->clock('2026-10-01T12:16:00+00:00'));

        $competingConnection = $this->connection();
        $competingRoleRepository = new PostgresRoleRepository(
            $competingConnection,
            new AuthorizationReferenceFences($competingConnection)
        );

        $this->connection->beginTransaction();
        $competingConnection->beginTransaction();
        $competingConnection->executeStatement("SET LOCAL lock_timeout = '100ms'");

        try {
            self::assertTrue($this->userRepository->replaceRoleAssignments($expected, $replacement));
            $role = $this->roleRepository->getById($roleId);
            self::assertNotNull($role);
            try {
                $competingRoleRepository->remove($role);
                self::fail('A competing role removal must wait on the role-reference fence.');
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

        self::assertTrue($this->userRepository->hasRoleAssignment($roleId));
    }

    /**
     * Maps duplicate identity and missing role failures without retaining partial users or claims
     */
    public function testRejectedIdentityInsertsLeaveNoPartialClaims(): void
    {
        $user = $this->pendingUser('original@example.test');
        $this->commitAdd($user);
        try {
            $this->connection->transactional(fn() => $this->userRepository->add($user));
            self::fail('A duplicate identity must fail.');
        } catch (\App\Adapter\Persistence\PersistenceConflict $exception) {
            self::assertSame('The user identity is already in use.', $exception->getMessage());
        }
        $invalid = $this->pendingUser('invalid-role@example.test');
        $invalid->assignRole(RoleId::generate(), $this->clock('2026-10-01T12:01:00Z'));
        try {
            $this->connection->transactional(fn() => $this->userRepository->add($invalid));
            self::fail('A missing role must fail.');
        } catch (\App\Adapter\Persistence\PersistenceConflict $exception) {
            self::assertSame('The user identity or role reference is invalid.', $exception->getMessage());
        }
        self::assertNull($this->userRepository->getById($invalid->getId()));
        self::assertNull($this->userRepository->getByEmail($invalid->getEmail()));
        self::assertUserEquals($user, $this->userRepository->getById($user->getId()));
    }

    /**
     * Checks authoritative role references without inventing a role assignment
     */
    public function testRoleReferenceValidationDistinguishesAbsentRoles(): void
    {
        $role = $this->role('ROLE_PRESENT');
        self::assertTrue($this->connection->transactional(
            fn(): bool => $this->userRepository->validateRoleAssignmentReference($role)
        ));
        self::assertFalse($this->connection->transactional(
            fn(): bool => $this->userRepository->validateRoleAssignmentReference(RoleId::generate())
        ));
        self::assertFalse($this->userRepository->hasRoleAssignment($role));
    }

    /**
     * Rejects stale or wrong-purpose identity transitions without modifying authority
     */
    public function testInvalidAndStaleTransitionsDoNotMutateIdentity(): void
    {
        $user = $this->activeUser('stale-email@example.test');
        $this->commitAdd($user);
        foreach (
            ['replaceRoleAssignments', 'replaceEmailChangeReservation', 'replaceEmailChangeConfirmation',
            'replacePendingInvitationEmail', 'replaceLifecycleState'] as $method
        ) {
            self::assertFalse(
                $this->connection->transactional(fn(): bool => $this->userRepository->{$method}($user, $user))
            );
        }
        $reserved = clone $user;
        $reserved->requestEmailChange(
            EmailAddress::fromString('destination@example.test'),
            $this->clock('2026-10-01T12:01:00Z')
        );
        self::assertTrue($this->connection->transactional(
            fn(): bool => $this->userRepository->replaceEmailChangeReservation($user, $reserved)
        ));
        self::assertFalse($this->connection->transactional(
            fn(): bool => $this->userRepository->replaceEmailChangeReservation($user, $reserved)
        ));
        $confirmed = clone $reserved;
        $confirmed->confirmEmailChange($this->clock('2026-10-01T12:02:00Z'));
        self::assertTrue($this->connection->transactional(
            fn(): bool => $this->userRepository->replaceEmailChangeConfirmation($reserved, $confirmed)
        ));
        self::assertFalse($this->connection->transactional(
            fn(): bool => $this->userRepository->replaceEmailChangeConfirmation($reserved, $confirmed)
        ));
        self::assertUserEquals($confirmed, $this->userRepository->getById($user->getId()));
        self::assertNull($this->userRepository->getByEmail($user->getEmail()));
    }

    /**
     * Preserves invitation state when an email correction conflicts or repeats
     */
    public function testInvitationCorrectionCannotStealAnEmailClaim(): void
    {
        $taken = $this->pendingUser('taken@example.test');
        $pending = $this->pendingUser('pending@example.test');
        $this->commitAdd($taken);
        $this->commitAdd($pending);
        $conflicting = clone $pending;
        $conflicting->correctPendingInvitationEmail($taken->getEmail(), $this->clock('2026-10-01T12:01:00Z'));
        self::assertFalse($this->connection->transactional(
            fn(): bool => $this->userRepository->replacePendingInvitationEmail($pending, $conflicting)
        ));
        self::assertUserEquals($pending, $this->userRepository->getById($pending->getId()));
        $corrected = clone $pending;
        $corrected->correctPendingInvitationEmail(
            EmailAddress::fromString('available@example.test'),
            $this->clock('2026-10-01T12:01:00Z')
        );
        self::assertTrue($this->connection->transactional(
            fn(): bool => $this->userRepository->replacePendingInvitationEmail($pending, $corrected)
        ));
        self::assertFalse($this->connection->transactional(
            fn(): bool => $this->userRepository->replacePendingInvitationEmail($pending, $corrected)
        ));
        self::assertUserEquals($corrected, $this->userRepository->getById($pending->getId()));
        self::assertUserEquals($taken, $this->userRepository->getByEmail($taken->getEmail()));
    }

    /**
     * Persists both canonical and pending claims when importing an already reserved identity
     */
    public function testAddReservedUserRetainsBothClaims(): void
    {
        $user = $this->activeUser('canonical@example.test');
        $destination = EmailAddress::fromString('reserved@example.test');
        $user->requestEmailChange($destination, $this->clock('2026-10-01T12:01:00Z'));
        $this->commitAdd($user);
        self::assertUserEquals($user, $this->userRepository->getById($user->getId()));
        self::assertNull($this->userRepository->getByEmail($destination));
        $this->expectException(DuplicateEmailException::class);
        $this->connection->transactional(
            fn() => $this->userRepository->add($this->pendingUser($destination->toString()))
        );
    }

    /**
     * Verifies add fails closed without an enclosing transaction
     */
    public function testAddFailsClosedWithoutAnEnclosingTransaction(): void
    {
        $this->expectException(\LogicException::class);
        $this->userRepository->add($this->pendingUser('no-transaction@example.test'));
    }

    /**
     * Persists a user inside a test transaction
     */
    private function commitAdd(User $user): void
    {
        $this->unitOfWork->commitTransactional(fn() => $this->userRepository->add($user));
    }

    /**
     * Creates a role for repository checks
     */
    private function role(string $name): RoleId
    {
        $roleId = RoleId::generate();
        $role = Role::define(
            $roleId,
            RoleName::fromString($name),
            [],
            $this->clock('2026-10-01T11:00:00+00:00')
        );
        $this->unitOfWork->commitTransactional(fn() => $this->roleRepository->add($role));

        return $roleId;
    }

    /**
     * Creates a pending user for repository checks
     */
    private function pendingUser(string $email): User
    {
        return User::invite(
            UserId::generate(),
            EmailAddress::fromString($email),
            $this->clock('2026-10-01T12:00:00+00:00')
        );
    }

    /**
     * Creates an active user for repository checks
     */
    private function activeUser(string $email): User
    {
        $user = $this->pendingUser($email);
        $user->activate($this->passwordHash('initial-secret'), $this->clock('2026-10-01T12:00:01+00:00'));

        return $user;
    }

    /**
     * Advances user authority for replacement checks
     */
    private function withAdvancedAuthority(User $user): User
    {
        $replacement = clone $user;
        $replacement->recordSuccessfulLogin($user->getUpdatedAt());

        return $replacement;
    }

    /**
     * Creates a refresh session for repository checks
     */
    private function session(
        User $user,
        DateTimeImmutable $createdAt,
        ?UserId $userId = null
    ): RefreshSession {
        return RefreshSession::start(
            RefreshSessionId::generate(),
            $userId ?? $user->getId(),
            RefreshCredential::fromString(bin2hex(random_bytes(32))),
            $createdAt,
            $createdAt->modify('+1 hour'),
            $createdAt->modify('+1 day'),
            $user->getAuthenticationVersion(),
            false
        );
    }

    /**
     * Creates a password hash for repository checks
     */
    private function passwordHash(string $plain): PasswordHash
    {
        return PasswordHash::fromString((string) password_hash($plain, PASSWORD_BCRYPT));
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
     * Verifies the persisted user matches the expected state
     */
    private static function assertUserEquals(User $expected, ?User $actual): void
    {
        self::assertNotNull($actual);
        self::assertSame($expected->getId()->toString(), $actual->getId()->toString());
        self::assertSame($expected->getEmail()->toString(), $actual->getEmail()->toString());
        self::assertSame($expected->getState(), $actual->getState());
        self::assertSame($expected->getPasswordHash()?->toString(), $actual->getPasswordHash()?->toString());
        self::assertSame($expected->getAuthenticationVersion(), $actual->getAuthenticationVersion());
        self::assertSame(
            $expected->getAuthenticationAuthorityRevision(),
            $actual->getAuthenticationAuthorityRevision()
        );
        self::assertSame(
            $expected->getAuthorizationAssignmentRevision(),
            $actual->getAuthorizationAssignmentRevision()
        );
        self::assertSame(
            $expected->getPendingEmailChange()?->toString(),
            $actual->getPendingEmailChange()?->toString()
        );
        self::assertSame(
            $expected->getEmailChangeReservationRevision(),
            $actual->getEmailChangeReservationRevision()
        );
        self::assertSame($expected->getCanonicalEmailRevision(), $actual->getCanonicalEmailRevision());
        self::assertEquals($expected->getCreatedAt(), $actual->getCreatedAt());
        self::assertEquals($expected->getUpdatedAt(), $actual->getUpdatedAt());

        $expectedRoles = array_map(
            static fn(RoleId $id): string => $id->toString(),
            $expected->getRoleIds()
        );
        $actualRoles = array_map(
            static fn(RoleId $id): string => $id->toString(),
            $actual->getRoleIds()
        );
        sort($expectedRoles);
        sort($actualRoles);
        self::assertSame($expectedRoles, $actualRoles);
    }
}
