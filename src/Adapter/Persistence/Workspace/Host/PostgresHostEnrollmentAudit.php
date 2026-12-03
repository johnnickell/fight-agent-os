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
            'workspace_id'         => $host->workspaceId->toString(),
            'host_id'              => $host->id->toString(),
            'actor_type'           => 'installation_operator',
            'actor_id'             => $operatorId->toString(),
            'action'               => 'host_enrolled',
            'predecessor_revision' => 0,
            'result_revision'      => $host->revision,
            'result_code'          => 'created',
            'created_at'           => $host->enrolledAt->format('Y-m-d H:i:s.uP')
        ]);
    }
}
