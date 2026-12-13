<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Bootstrap;

use App\Domain\Authorization\InstallationManagedPolicy;
use App\Domain\Authorization\TrustedOperator;
use App\Domain\Bootstrap\BootstrapProgress;
use App\Domain\Bootstrap\BootstrapState;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;

/**
 * Class PostgresBootstrapProgress
 *
 * Reads committed step facts without claims or locks
 */
final readonly class PostgresBootstrapProgress implements BootstrapProgress
{
    /**
     * Constructs PostgresBootstrapProgress
     */
    public function __construct(private Connection $inspection)
    {
    }

    /**
     * @inheritDoc
     */
    public function inspect(UserId $userId, EmailAddress $email, TrustedOperator $operator): BootstrapState
    {
        // A separate read-only snapshot survives a rollback or closed write manager.
        return $this->inspection->transactional(function () use ($userId, $email, $operator): BootstrapState {
            $this->inspection->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');

            return $this->inspectSnapshot($userId, $email, $operator);
        });
    }

    /**
     * Reads the target, exact membership and completion evidence in one committed snapshot
     */
    private function inspectSnapshot(UserId $userId, EmailAddress $email, TrustedOperator $operator): BootstrapState
    {
        $user = $this->inspection->fetchAssociative('SELECT email, state FROM users WHERE id = ?', [
            $userId->toString()
        ]);
        if ($user === false) {
            return new BootstrapState('unknown', 'missing', 'missing');
        }
        if ($user['email'] !== $email->toString() || $user['state'] !== 'pending_activation') {
            return new BootstrapState('unknown');
        }
        $roles = $this->inspection->fetchFirstColumn('SELECT role_id FROM user_role_assignments WHERE user_id = ?', [
            $userId->toString()
        ]);
        $completed = $this->inspection->fetchOne(
            <<<'SQL'
SELECT 1 FROM audit_evidence WHERE actor_id = ? AND subject_id = ? AND subject_type = 'user' AND action = ?
SQL,
            [$operator->auditActorId(), $userId->toString(), 'user.bootstrap_completed']
        ) !== false;

        // Target state alone cannot show that the handler passed its presence check.
        return new BootstrapState(
            $completed ? 'admitted' : 'unknown',
            'confirmed',
            $roles === [InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID] ? 'confirmed' : 'missing',
            $completed ? 'confirmed' : 'unconfirmed'
        );
    }
}
