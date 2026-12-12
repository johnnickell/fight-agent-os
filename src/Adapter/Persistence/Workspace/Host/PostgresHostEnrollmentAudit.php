<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Host;

use App\Application\Workspace\Host\HostEnrollmentAudit;
use App\Domain\Workspace\Host\Host;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\MessageId;
use LogicException;

/**
 * Class PostgresHostEnrollmentAudit
 */
final readonly class PostgresHostEnrollmentAudit implements HostEnrollmentAudit
{
    /**
     * Constructs PostgresHostEnrollmentAudit
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function record(Host $host, UserId $operatorId): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Host enrollment audit requires an enclosing transaction.');
        }
        $this->connection->insert('host_enrollment_audit', [
            'id'                   => MessageId::generate()->toString(),
            'workspace_id'         => $host->getWorkspaceId()->toString(),
            'host_id'              => $host->getId()->toString(),
            'actor_type'           => 'installation_operator',
            'actor_id'             => $operatorId->toString(),
            'action'               => 'host_enrolled',
            'predecessor_revision' => 0,
            'result_revision'      => $host->getRevision(),
            'result_code'          => 'created',
            'created_at'           => $host->getEnrolledAt()->format('Y-m-d H:i:s.uP')
        ]);
    }
}
