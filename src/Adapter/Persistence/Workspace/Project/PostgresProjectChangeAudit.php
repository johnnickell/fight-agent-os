<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Project;

use App\Application\Workspace\Project\ProjectChangeAudit;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\SourceChangeReason;
use Doctrine\DBAL\Connection;
use Fight\Common\Domain\Messaging\MessageId;
use LogicException;

/**
 * Class PostgresProjectChangeAudit
 *
 * Preserves previous and replacement Project facts without retaining request or Git configuration bytes
 */
final readonly class PostgresProjectChangeAudit implements ProjectChangeAudit
{
    /**
     * Constructs PostgresProjectChangeAudit
     *
     * Uses the owning application's shared transaction connection
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function record(Project $before, Project $after, ?SourceChangeReason $reason = null): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Project change audit requires an enclosing transaction.');
        }
        $sourceChanged = $reason !== null;
        if ($reason === null) {
            $change = ['before' => $before->lifecycle->value, 'after' => $after->lifecycle->value];
            $action = $after->isActive() ? 'project_restored' : 'project_archived';
        } else {
            $change = [
                'before' => $before->sources->toArray(),
                'after'  => $after->sources->toArray(),
                'reason' => $reason->value
            ];
            $action = 'project_source_changed';
        }
        $this->connection->insert('workspace_audit', [
            'id'                   => MessageId::generate()->toString(),
            'workspace_id'         => $after->workspaceId->toString(),
            'project_id'           => $after->id->toString(),
            'actor_type'           => 'user',
            'actor_id'             => $after->updatedBy->toString(),
            'action'               => $action,
            'predecessor_revision' => $sourceChanged ? $before->sourceRevision : $before->lifecycleRevision,
            'result_revision'      => $sourceChanged ? $after->sourceRevision : $after->lifecycleRevision,
            'result_code'          => 'changed',
            'project_change'       => json_encode($change, JSON_THROW_ON_ERROR),
            'created_at'           => $after->updatedAt->format('Y-m-d H:i:s.uP')
        ]);
    }
}
