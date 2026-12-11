<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Project;

use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\ProjectLifecycle;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;

/**
 * Class PostgresProjectRepository
 *
 * Persists aggregate state and authoritative canonical claims on the shared connection
 */
final readonly class PostgresProjectRepository implements ProjectRepository
{
    private const SOURCE_SNAPSHOT = <<<'SQL'
COALESCE((SELECT json_agg(s ORDER BY s.source_key) FROM (
    SELECT source_key, source_role FROM project_sources
    WHERE workspace_id = projects.workspace_id AND project_id = projects.id
) s), '[]'::json) AS source_snapshot
SQL;

    /**
     * Constructs PostgresProjectRepository
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function add(Project $project): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Project persistence requires an enclosing transaction.');
        }
        try {
            $this->connection->insert('projects', [
                'id'                 => $project->getId()->toString(),
                'workspace_id'       => $project->getWorkspaceId()->toString(),
                'display_name'       => $project->getDisplayName(),
                'canonical_slug'     => $project->getSlug(),
                'lifecycle'          => 'active',
                'metadata_revision'  => $project->getMetadataRevision(),
                'source_revision'    => $project->getSourceRevision(),
                'lifecycle_revision' => $project->getLifecycleRevision(),
                'created_by'         => $project->getCreatedBy()->toString(),
                'updated_by'         => $project->getUpdatedBy()->toString(),
                'created_at'         => $project->getCreatedAt()->format('Y-m-d H:i:s.uP'),
                'updated_at'         => $project->getUpdatedAt()->format('Y-m-d H:i:s.uP')
            ]);
            $this->addSources($project);
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowClaimConflict($exception);
        }
    }

    /**
     * @inheritDoc
     */
    public function getById(WorkspaceId $workspaceId, ProjectId $projectId): ?Project
    {
        $row = $this->connection->fetchAssociative(
            'SELECT projects.*, '.self::SOURCE_SNAPSHOT.' FROM projects WHERE workspace_id = ? AND id = ?',
            [$workspaceId->toString(), $projectId->toString()]
        );

        return $row === false ? null : $this->restoreSnapshot($row);
    }

    /**
     * @inheritDoc
     */
    public function lock(WorkspaceId $workspaceId, ProjectId $projectId): ?Project
    {
        $this->requireTransaction();
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM projects WHERE workspace_id = ? AND id = ? FOR UPDATE',
            [$workspaceId->toString(), $projectId->toString()]
        );

        return $row === false ? null : $this->restore($row, $this->connection->fetchAllAssociative(
            'SELECT source_key, source_role FROM project_sources WHERE workspace_id = ? AND project_id = ?',
            [$workspaceId->toString(), $projectId->toString()]
        ));
    }

    /**
     * @inheritDoc
     */
    public function saveTransition(Project $before, Project $after): void
    {
        $this->requireTransaction();
        $scope = [
            'workspace_id' => $before->getWorkspaceId()->toString(),
            'project_id'   => $before->getId()->toString()
        ];
        try {
            $updated = $this->connection->update('projects', [
                'lifecycle'          => $after->getLifecycle()->value,
                'source_revision'    => $after->getSourceRevision(),
                'lifecycle_revision' => $after->getLifecycleRevision(),
                'updated_by'         => $after->getUpdatedBy()->toString(),
                'updated_at'         => $after->getUpdatedAt()->format('Y-m-d H:i:s.uP')
            ], [
                'workspace_id'       => $scope['workspace_id'],
                'id'                 => $scope['project_id'],
                'source_revision'    => $before->getSourceRevision(),
                'lifecycle_revision' => $before->getLifecycleRevision(),
                'metadata_revision'  => $before->getMetadataRevision()
            ]);
            if ($updated !== 1) {
                throw new ProjectConflict('project_revision');
            }
            if ($before->getSourceRevision() !== $after->getSourceRevision()) {
                $this->connection->delete('project_sources', $scope);
                $this->addSources($after);
            } else {
                $this->connection->executeStatement(
                    <<<'SQL'
UPDATE project_sources SET active = ? WHERE workspace_id = ? AND project_id = ? AND source_role <> 'upstream'
SQL,
                    [$after->isActive(), $scope['workspace_id'], $scope['project_id']],
                    [ParameterType::BOOLEAN, ParameterType::STRING, ParameterType::STRING]
                );
            }
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowClaimConflict($exception);
        }
    }

    /**
     * @inheritDoc
     */
    public function slice(WorkspaceId $workspaceId, int $offset, int $limit): array
    {
        $rows = $this->connection->createQueryBuilder()->select('projects.*', self::SOURCE_SNAPSHOT)->from('projects')
            ->where('workspace_id = :workspace')->setParameter('workspace', $workspaceId->toString())
            ->orderBy('created_at')->addOrderBy('id')->setFirstResult($offset)->setMaxResults($limit)
            ->fetchAllAssociative();

        return array_values(array_map($this->restoreSnapshot(...), $rows));
    }

    /**
     * @inheritDoc
     */
    public function hasActiveSlug(WorkspaceId $workspaceId, string $slug): bool
    {
        return $this->connection->fetchOne(
            "SELECT 1 FROM projects WHERE workspace_id = ? AND canonical_slug = ? AND lifecycle = 'active'",
            [$workspaceId->toString(), $slug]
        ) !== false;
    }

    /**
     * @inheritDoc
     */
    public function hasActiveSource(WorkspaceId $workspaceId, SourceDescriptor $source): bool
    {
        return $this->connection->fetchOne(
            <<<'SQL'
SELECT 1 FROM project_sources WHERE workspace_id = ? AND descriptor_version = 1 AND source_key = ? AND active
SQL,
            [$workspaceId->toString(), $source->key()]
        ) !== false;
    }

    /**
     * @inheritDoc
     */
    public function countActiveSourceOwners(
        WorkspaceId $workspaceId,
        array $sources,
        ?ProjectId $excludeProject = null
    ): int {
        if ($sources === []) {
            return 0;
        }
        $statement = <<<'SQL'
SELECT COUNT(DISTINCT project_id) FROM project_sources
WHERE workspace_id = ? AND descriptor_version = 1 AND active AND source_key IN (?)
SQL;
        $parameters = [
            $workspaceId->toString(), array_map(static fn(SourceDescriptor $source): string => $source->key(), $sources)
        ];
        $types = [ParameterType::STRING, ArrayParameterType::STRING];
        if ($excludeProject !== null) {
            $statement .= ' AND project_id <> ?';
            $parameters[] = $excludeProject->toString();
            $types[] = ParameterType::STRING;
        }

        return (int) $this->connection->fetchOne($statement, $parameters, $types);
    }

    /**
     * Restores Project and source facts from the same statement snapshot
     *
     * @param array<string, mixed> $row
     */
    private function restoreSnapshot(array $row): Project
    {
        return $this->restore($row, json_decode($row['source_snapshot'], true, 32, JSON_THROW_ON_ERROR));
    }

    /**
     * Restores declared aggregate facts without original-response data
     *
     * @param array<string, mixed> $row
     * @param list<array<string, mixed>> $sourceRows
     */
    private function restore(array $row, array $sourceRows): Project
    {
        $lifecycle = ProjectLifecycle::tryFrom($row['lifecycle']);
        if ($lifecycle === null) {
            throw new LogicException('Unsupported Project lifecycle.');
        }
        $primary = null;
        $equivalent = [];
        $upstream = null;
        try {
            foreach ($sourceRows as $sourceRow) {
                $source = SourceDescriptor::reconstitute(json_decode(
                    $sourceRow['source_key'],
                    true,
                    32,
                    JSON_THROW_ON_ERROR
                ));
                if ($sourceRow['source_role'] === 'primary') {
                    $primary = $source;
                } elseif ($sourceRow['source_role'] === 'upstream') {
                    $upstream = $source;
                } else {
                    $equivalent[] = $source;
                }
            }

            return Project::reconstitute(
                ProjectId::fromString($row['id']),
                WorkspaceId::fromString($row['workspace_id']),
                new ProjectMetadata($row['display_name'], $row['canonical_slug']),
                new ProjectSources($primary, $equivalent, $upstream),
                UserId::fromString($row['created_by']),
                UserId::fromString($row['updated_by']),
                new DateTimeImmutable($row['created_at']),
                new DateTimeImmutable($row['updated_at']),
                (int) $row['metadata_revision'],
                (int) $row['source_revision'],
                (int) $row['lifecycle_revision'],
                (int) $row['checkout_revision'],
                $lifecycle
            );
        } catch (ProjectInputRejected) {
            throw new LogicException('Invalid persisted Project facts.');
        }
    }

    /**
     * Persists the current source set with claims only for live registrations
     */
    private function addSources(Project $project): void
    {
        $sources = $project->getSources();
        foreach ($sources->all() as $index => $source) {
            $this->addSource($project, $source, $index === 0 ? 'primary' : 'equivalent');
        }
        $upstream = $sources->getUpstream();
        if ($upstream !== null) {
            $this->addSource($project, $upstream, 'upstream');
        }
    }

    /**
     * Stores one descriptor, never claiming the upstream of a fork
     */
    private function addSource(Project $project, SourceDescriptor $source, string $role): void
    {
        $this->connection->insert('project_sources', [
            'workspace_id'       => $project->getWorkspaceId()->toString(),
            'project_id'         => $project->getId()->toString(),
            'descriptor_version' => 1,
            'source_key'         => $source->key(),
            'source_role'        => $role,
            'active'             => $role !== 'upstream' && $project->isActive() ? 1 : 0
        ]);
    }

    /**
     * Requires the owning transaction before locking or writing
     */
    private function requireTransaction(): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Project persistence requires an enclosing transaction.');
        }
    }

    /**
     * Translates only the exact recognized PostgreSQL claim conflicts
     */
    private function rethrowClaimConflict(UniqueConstraintViolationException $exception): never
    {
        foreach (
            [
            'uq_workspace_project_active_slug'   => 'slug',
            'uq_workspace_project_active_source' => 'source'
            ] as $constraint => $reason
        ) {
            if (str_contains($exception->getMessage(), 'unique constraint "'.$constraint.'"')) {
                throw new ProjectConflict($reason);
            }
        }
        throw $exception;
    }
}
