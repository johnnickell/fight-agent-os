<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Host;

use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Host\InitialHostAlreadyExists;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use LogicException;

/**
 * Class PostgresHostRepository
 */
final readonly class PostgresHostRepository implements HostRepository
{
    /**
     * Constructs PostgresHostRepository
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function findInitial(): ?Host
    {
        $row = $this->connection->fetchAssociative(
            "SELECT id, workspace_id, enrolled_at, revision FROM hosts WHERE installation_slot = 'initial'"
        );

        return $row === false ? null : new Host(
            HostId::fromString($row['id']),
            WorkspaceId::fromString($row['workspace_id']),
            new DateTimeImmutable($row['enrolled_at']),
            (int) $row['revision']
        );
    }

    /**
     * @inheritDoc
     */
    public function addInitial(Host $host): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Host persistence requires an enclosing transaction.');
        }
        $inserted = $this->connection->executeStatement(<<<'SQL'
INSERT INTO hosts (id, workspace_id, installation_slot, enrolled_at, revision)
VALUES (?, ?, 'initial', ?, ?)
ON CONFLICT ON CONSTRAINT uq_hosts_installation_slot DO NOTHING
SQL, [
            $host->getId()->toString(),
            $host->getWorkspaceId()->toString(),
            $host->getEnrolledAt()->format('Y-m-d H:i:s.uP'),
            $host->getRevision()
        ]);
        if ((int) $inserted === 0) {
            throw new InitialHostAlreadyExists();
        }
    }
}
