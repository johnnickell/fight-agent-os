<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Project;

use App\Application\Workspace\Project\ProjectChangeAudit;
use App\Application\Workspace\Project\View\ProjectChange;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectLifecycle;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceChangeReason;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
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
            $change = ['before' => $before->getLifecycle()->value, 'after' => $after->getLifecycle()->value];
            $action = $after->isActive() ? 'project_restored' : 'project_archived';
        } else {
            $change = [
                'before' => $before->getSources()->toArray(),
                'after'  => $after->getSources()->toArray(),
                'reason' => $reason->value
            ];
            $action = 'project_source_changed';
        }
        $this->connection->insert('workspace_audit', [
            'id'                   => MessageId::generate()->toString(),
            'workspace_id'         => $after->getWorkspaceId()->toString(),
            'project_id'           => $after->getId()->toString(),
            'actor_type'           => 'user',
            'actor_id'             => $after->getUpdatedBy()->toString(),
            'action'               => $action,
            'predecessor_revision' => $sourceChanged ? $before->getSourceRevision() : $before->getLifecycleRevision(),
            'result_revision'      => $sourceChanged ? $after->getSourceRevision() : $after->getLifecycleRevision(),
            'result_code'          => 'changed',
            'project_change'       => json_encode($change, JSON_THROW_ON_ERROR),
            'created_at'           => $after->getUpdatedAt()->format('Y-m-d H:i:s.uP')
        ]);
    }

    /**
     * @inheritDoc
     */
    public function slice(WorkspaceId $workspaceId, ProjectId $projectId, int $offset, int $limit): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('action', 'actor_id', 'created_at', 'predecessor_revision', 'result_revision', 'project_change')
            ->from('workspace_audit')
            ->where('workspace_id = :workspace AND project_id = :project')
            ->andWhere("action IN ('project_source_changed', 'project_archived', 'project_restored')")
            ->setParameter('workspace', $workspaceId->toString())->setParameter('project', $projectId->toString())
            ->orderBy('created_at', 'DESC')->addOrderBy('id', 'DESC')->setFirstResult($offset)->setMaxResults($limit)
            ->fetchAllAssociative();

        return array_values(array_map(static function (array $row): ProjectChange {
            $change = json_decode($row['project_change'], true, 32, JSON_THROW_ON_ERROR);
            $sourceChanged = $row['action'] === 'project_source_changed';
            $before = $change['before'];
            $after = $change['after'];

            return new ProjectChange(
                UserId::fromString($row['actor_id']),
                new DateTimeImmutable($row['created_at']),
                (int) $row['predecessor_revision'],
                (int) $row['result_revision'],
                $sourceChanged ? ProjectSources::fromArray($before) : ProjectLifecycle::from($before),
                $sourceChanged ? ProjectSources::fromArray($after) : ProjectLifecycle::from($after),
                $sourceChanged ? SourceChangeReason::from($change['reason']) : null
            );
        }, $rows));
    }
}
