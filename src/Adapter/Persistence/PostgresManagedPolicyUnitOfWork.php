<?php

declare(strict_types=1);

namespace App\Adapter\Persistence;

use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\ManagedPolicy\ManagedPolicyUnitOfWork;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use SensitiveParameter;

/**
 * Class PostgresManagedPolicyUnitOfWork
 *
 * Fences a complete managed policy apply, even when its inventory is empty
 */
final readonly class PostgresManagedPolicyUnitOfWork implements ManagedPolicyUnitOfWork
{
    /**
     * Constructs PostgresManagedPolicyUnitOfWork
     */
    public function __construct(
        private Connection $connection,
        private TransactionalUnitOfWork $transactionalUnitOfWork
    ) {
    }

    /**
     * @inheritDoc
     */
    public function commitManagedPolicy(#[SensitiveParameter] callable $operation): mixed
    {
        return $this->transactionalUnitOfWork->commitTransactional(function () use ($operation): mixed {
            $this->connection->executeStatement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            if (!$this->connection->fetchOne('SELECT pg_try_advisory_xact_lock(24130, 3)')) {
                throw new StateConflict('A managed policy apply is already in progress.');
            }

            return $operation();
        });
    }
}
