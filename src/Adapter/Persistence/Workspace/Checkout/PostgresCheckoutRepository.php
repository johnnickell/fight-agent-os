<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Checkout;

use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Class PostgresCheckoutRepository
 *
 * Persists Checkout claims on the shared PostgreSQL connection
 */
final readonly class PostgresCheckoutRepository implements CheckoutRepository
{
    /**
     * Constructs PostgresCheckoutRepository
     *
     * Receives the shared connection
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * Restores shared Checkout facts from a repository row
     *
     * @param array<string, mixed> $row
     */
    public static function restore(array $row): Checkout
    {
        return new Checkout(
            CheckoutId::fromString($row['id']),
            WorkspaceId::fromString($row['workspace_id']),
            ProjectId::fromString($row['project_id']),
            HostId::fromString($row['host_id']),
            $row['common_path'],
            $row['common_identity'],
            $row['common_path_key'] === null,
            $row['common_directory_identity']
        );
    }

    /**
     * @inheritDoc
     */
    public function at(HostId $hostId, string $commonPath): ?Checkout
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM checkouts WHERE host_id = ? AND common_path_key = ?',
            [$hostId->toString(), hash('sha256', $commonPath)]
        );

        return $row === false ? null : self::restore($row);
    }

    /**
     * @inheritDoc
     */
    public function observed(HostId $hostId, string $commonIdentity): ?Checkout
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM checkouts WHERE host_id = ? AND common_identity = ?',
            [$hostId->toString(), $commonIdentity]
        );

        return $row === false ? null : self::restore($row);
    }

    /**
     * @inheritDoc
     */
    public function add(Checkout $checkout): void
    {
        try {
            $inserted = $this->connection->executeStatement(<<<'SQL'
INSERT INTO checkouts (id, workspace_id, project_id, host_id, common_path, common_path_key,
                       common_identity, common_directory_identity)
VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT ON CONSTRAINT uq_checkout_host_location DO NOTHING
SQL, [
                $checkout->getId()->toString(),
                $checkout->getWorkspaceId()->toString(),
                $checkout->getProjectId()->toString(),
                $checkout->getHostId()->toString(),
                $checkout->getCommonPath(),
                hash('sha256', $checkout->getCommonPath()),
                $checkout->getCommonIdentity(), $checkout->getCommonDirectoryIdentity()
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'unique constraint "uq_checkout_host_observation"')) {
                throw new ProjectConflict('checkout_claim');
            }
            throw $exception;
        }
        if ($inserted !== 1) {
            throw new ProjectConflict('checkout_claim');
        }
    }

    /**
     * @inheritDoc
     */
    public function relink(Checkout $checkout): void
    {
        try {
            $updated = $this->connection->update('checkouts', [
                'common_path'               => $checkout->getCommonPath(),
                'common_path_key'           => hash('sha256', $checkout->getCommonPath()),
                'common_identity'           => $checkout->getCommonIdentity(),
                'common_directory_identity' => $checkout->getCommonDirectoryIdentity()
            ], ['id' => $checkout->getId()->toString(), 'project_id' => $checkout->getProjectId()->toString()]);
        } catch (UniqueConstraintViolationException) {
            throw new ProjectConflict('checkout_claim');
        }
        if ($updated !== 1) {
            throw new ProjectConflict('checkout_claim');
        }
    }

    /**
     * @inheritDoc
     */
    public function supersede(Checkout $checkout): void
    {
        $updated = $this->connection->executeStatement(
            'UPDATE checkouts SET common_path_key = NULL WHERE id = ? AND common_path_key IS NOT NULL',
            [$checkout->getId()->toString()]
        );
        if ($updated !== 1) {
            throw new ProjectConflict('checkout_claim');
        }
    }

    /**
     * @inheritDoc
     */
    public function advanceProjectRevision(Project $project): void
    {
        $updated = $this->connection->executeStatement(<<<'SQL'
UPDATE projects SET checkout_revision = checkout_revision + 1
WHERE workspace_id = ? AND id = ? AND lifecycle = 'active' AND checkout_revision = ?
  AND metadata_revision = ? AND source_revision = ? AND lifecycle_revision = ?
SQL, [
            $project->getWorkspaceId()->toString(), $project->getId()->toString(), $project->getCheckoutRevision(),
            $project->getMetadataRevision(), $project->getSourceRevision(), $project->getLifecycleRevision()
        ]);
        if ($updated !== 1) {
            throw new ProjectConflict('checkout_revision');
        }
    }
}
