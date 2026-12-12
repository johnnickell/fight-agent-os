<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Repository;

use App\Adapter\Persistence\Locking\AuthenticationAuthorityFences;
use App\Adapter\Persistence\PostgresAtomicOperation;
use App\Adapter\Persistence\RefreshSessionRecords;
use App\Domain\Security\Session\BrowserSessionOwnership;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Exception\RefreshSessionNotFoundException;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;
use SensitiveParameter;

/**
 * Class PostgresRefreshSessionRepository
 *
 * Implements the stable Fight Access Control refresh-session repository on the shared PostgreSQL connection
 *
 * Sessions claim current and historical one-way digests in a single PostgreSQL namespace. Active scans evaluate
 * revocation and both expiries at the supplied time. Replacement compares complete expected state and the exact
 * next revision before appending the superseded digest.
 */
final readonly class PostgresRefreshSessionRepository implements RefreshSessionRepository, BrowserSessionOwnership
{
    /**
     * Constructs PostgresRefreshSessionRepository
     */
    public function __construct(
        private Connection $connection,
        private AuthenticationAuthorityFences $authenticationFences
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getById(RefreshSessionId $id): ?RefreshSession
    {
        $row = $this->sessionSnapshot()
            ->where('id = :id')
            ->setParameter('id', $id->toString())
            ->fetchAssociative();

        return $row === false ? null : RefreshSessionRecords::hydrate($row);
    }

    /**
     * @inheritDoc
     */
    public function getByUserId(UserId $userId, DateTimeImmutable $at, Pagination $pagination): ResultSet
    {
        $builder = $this->sessionSnapshot();
        $this->applyActiveFilter($builder, $userId, $at);
        $rows = $builder
            ->orderBy('created_at')
            ->addOrderBy('id')
            ->setMaxResults($pagination->limit())
            ->setFirstResult($pagination->offset())
            ->fetchAllAssociative();
        $records = ArrayList::of(RefreshSession::class)->replace(array_map(RefreshSessionRecords::hydrate(...), $rows));

        $countBuilder = $this->connection->createQueryBuilder()
            ->select('COUNT(*)')
            ->from('refresh_sessions');
        $this->applyActiveFilter($countBuilder, $userId, $at);

        return new ResultSet(
            $pagination->page(),
            $pagination->perPage(),
            (int) $countBuilder->fetchOne(),
            $records
        );
    }

    /**
     * @inheritDoc
     */
    public function getAllActiveByUserId(UserId $userId, DateTimeImmutable $at): array
    {
        $builder = $this->sessionSnapshot();
        $this->applyActiveFilter($builder, $userId, $at);
        $rows = $builder
            ->orderBy('created_at')
            ->addOrderBy('id')
            ->fetchAllAssociative();

        return array_values(array_map(RefreshSessionRecords::hydrate(...), $rows));
    }

    /**
     * @inheritDoc
     */
    public function getByCredential(#[SensitiveParameter] RefreshCredential $refreshCredential): ?RefreshSession
    {
        $row = $this->sessionSnapshot()
            ->where('credential_digest = :digest')
            ->setParameter('digest', $refreshCredential->digest())
            ->fetchAssociative();

        return $row === false ? null : RefreshSessionRecords::hydrate($row);
    }

    /**
     * @inheritDoc
     */
    public function getByUsedCredential(#[SensitiveParameter] RefreshCredential $refreshCredential): ?RefreshSession
    {
        $row = $this->sessionSnapshot()
            ->where(<<<'SQL'
                id = (SELECT refresh_session_id FROM refresh_session_used_credentials WHERE credential_digest = :digest)
                SQL)
            ->setParameter('digest', $refreshCredential->digest())
            ->fetchAssociative();

        return $row === false ? null : RefreshSessionRecords::hydrate($row);
    }

    /**
     * @inheritDoc
     */
    public function matchesBrowserSession(#[SensitiveParameter] RefreshCredential $credential, UserId $userId): bool
    {
        $session = $this->getByCredential($credential) ?? $this->getByUsedCredential($credential);

        return $session !== null && $session->getUserId()->equals($userId);
    }

    /**
     * @inheritDoc
     */
    public function replace(RefreshSession $expected, RefreshSession $replacement): bool
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Refresh-session persistence requires an enclosing transaction.');
        }

        if (!$this->replacementIsValid($expected, $replacement)) {
            return false;
        }

        try {
            return PostgresAtomicOperation::execute(
                $this->connection,
                function () use ($expected, $replacement): bool {
                    $isRotation = $replacement->getCredentialDigest() !== $expected->getCredentialDigest();
                    if ($isRotation) {
                        // Share the lifecycle/password mutation fence and recheck authority at the
                        // persistence boundary, not merely the package's earlier captured snapshot.
                        $this->authenticationFences->hold($expected->getUserId());
                        if (
                            !(bool) $this->connection->fetchOne(
                                <<<'SQL'
SELECT EXISTS (SELECT 1 FROM users WHERE id = ? AND state = 'active' AND authentication_version = ?)
SQL,
                                [$expected->getUserId()->toString(), $expected->getAuthenticationVersion()]
                            )
                        ) {
                            throw new RefreshSessionNotFoundException('The refresh session is not authoritative.');
                        }
                    }
                    $builder = $this->connection->createQueryBuilder()->update('refresh_sessions');
                    $builder
                        ->set('credential_digest', ':replacement_credential_digest')
                        ->set('last_activity_at', ':replacement_last_activity_at')
                        ->set('idle_expires_at', ':replacement_idle_expires_at')
                        ->set('revision', ':replacement_revision')
                        ->set('revoked', ':replacement_revoked');
                    if ($isRotation) {
                        $builder->set('rotated_at', ':replacement_rotated_at');
                    }
                    $this->applyExpectedState($builder, $expected);
                    $builder
                        ->setParameter('replacement_credential_digest', $replacement->getCredentialDigest())
                        ->setParameter(
                            'replacement_last_activity_at',
                            RefreshSessionRecords::date($replacement->getLastActivityAt())
                        )
                        ->setParameter(
                            'replacement_idle_expires_at',
                            RefreshSessionRecords::date($replacement->getIdleExpiresAt())
                        )
                        ->setParameter('replacement_revision', $replacement->getRevision())
                        ->setParameter(
                            'replacement_revoked',
                            $replacement->isRevoked(),
                            ParameterType::BOOLEAN
                        );
                    if ($isRotation) {
                        $builder->setParameter(
                            'replacement_rotated_at',
                            RefreshSessionRecords::date($replacement->getLastActivityAt())
                        );
                    }

                    if ($builder->executeStatement() !== 1) {
                        return false;
                    }

                    if ($isRotation) {
                        RefreshSessionRecords::appendUsedDigest(
                            $this->connection,
                            $expected->getId()->toString(),
                            $expected->getCredentialDigest()
                        );
                    }

                    return true;
                }
            );
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /**
     * Builds a query for session state and ordered history in one PostgreSQL statement snapshot
     */
    private function sessionSnapshot(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('refresh_sessions.*', <<<'SQL'
                array_to_json(ARRAY(
                    SELECT credential_digest FROM refresh_session_used_credentials
                    WHERE refresh_session_id = refresh_sessions.id
                    ORDER BY sequence
                )) AS used_credential_digests
                SQL)
            ->from('refresh_sessions');
    }

    /**
     * Applies the active-session filter to a query
     */
    private function applyActiveFilter(QueryBuilder $builder, UserId $userId, DateTimeImmutable $at): void
    {
        $builder
            ->where('user_id = :user_id')
            ->andWhere('revoked = FALSE')
            ->andWhere('idle_expires_at > :active_at')
            ->andWhere('absolute_expires_at > :active_at')
            ->setParameter('user_id', $userId->toString())
            ->setParameter('active_at', RefreshSessionRecords::date($at));
    }

    /**
     * Adds expected state conditions to a guarded update
     */
    private function applyExpectedState(QueryBuilder $builder, RefreshSession $expected): void
    {
        $builder
            ->where('id = :expected_id')
            ->andWhere('user_id = :expected_user_id')
            ->andWhere('credential_digest = :expected_credential_digest')
            ->andWhere('created_at = :expected_created_at')
            ->andWhere('last_activity_at = :expected_last_activity_at')
            ->andWhere('idle_expires_at = :expected_idle_expires_at')
            ->andWhere('absolute_expires_at = :expected_absolute_expires_at')
            ->andWhere('authentication_version = :expected_authentication_version')
            ->andWhere('remembered = :expected_remembered')
            ->andWhere('revision = :expected_revision')
            ->andWhere('revoked = :expected_revoked')
            ->setParameter('expected_id', $expected->getId()->toString())
            ->setParameter('expected_user_id', $expected->getUserId()->toString())
            ->setParameter('expected_credential_digest', $expected->getCredentialDigest())
            ->setParameter('expected_created_at', RefreshSessionRecords::date($expected->getCreatedAt()))
            ->setParameter(
                'expected_last_activity_at',
                RefreshSessionRecords::date($expected->getLastActivityAt())
            )
            ->setParameter(
                'expected_idle_expires_at',
                RefreshSessionRecords::date($expected->getIdleExpiresAt())
            )
            ->setParameter(
                'expected_absolute_expires_at',
                RefreshSessionRecords::date($expected->getAbsoluteExpiresAt())
            )
            ->setParameter('expected_authentication_version', $expected->getAuthenticationVersion())
            ->setParameter('expected_remembered', $expected->isRemembered(), ParameterType::BOOLEAN)
            ->setParameter('expected_revision', $expected->getRevision())
            ->setParameter('expected_revoked', $expected->isRevoked(), ParameterType::BOOLEAN);
    }

    /**
     * Checks that a session replacement preserves its invariants
     */
    private function replacementIsValid(RefreshSession $expected, RefreshSession $replacement): bool
    {
        if (
            !$expected->getId()->equals($replacement->getId())
            || $replacement->getRevision() !== $expected->getRevision() + 1
            || !$expected->getUserId()->equals($replacement->getUserId())
            || $expected->getCreatedAt() != $replacement->getCreatedAt()
            || $expected->getAbsoluteExpiresAt() != $replacement->getAbsoluteExpiresAt()
            || $expected->getAuthenticationVersion() !== $replacement->getAuthenticationVersion()
            || $expected->isRemembered() !== $replacement->isRemembered()
        ) {
            return false;
        }

        if ($replacement->getCredentialDigest() !== $expected->getCredentialDigest()) {
            return $replacement->getLastActivityAt() > $replacement->getCreatedAt()
                && $replacement->getIdleExpiresAt() <= $replacement->getAbsoluteExpiresAt()
                && $replacement->getIdleExpiresAt() > $replacement->getLastActivityAt();
        }

        return $expected->getLastActivityAt() == $replacement->getLastActivityAt()
            && $expected->getIdleExpiresAt() == $replacement->getIdleExpiresAt();
    }
}
