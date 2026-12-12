<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Worktree;

use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutRepository;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeId;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Class PostgresWorktreeRepository
 *
 * Persists Worktree claims and the one ordinary Dashboard designation
 */
final readonly class PostgresWorktreeRepository implements WorktreeRepository
{
    private const SELECT = <<<'SQL'
SELECT c.*, w.id AS worktree_id, w.root_locator, w.relative_path, w.worktree_path, w.worktree_identity,
       w.approval_identity, w.designated, w.directory_identity
FROM worktrees w JOIN checkouts c ON c.id = w.checkout_id WHERE w.project_id = ?
SQL;

    /**
     * Constructs PostgresWorktreeRepository
     *
     * Receives the shared connection
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function get(ProjectId $projectId, WorktreeId $worktreeId): ?Worktree
    {
        $row = $this->connection->fetchAssociative(self::SELECT.' AND w.id = ?', [
            $projectId->toString(), $worktreeId->toString()
        ]);

        return $row === false ? null : self::restore($row);
    }

    /**
     * @inheritDoc
     */
    public function locationClaimant(HostId $hostId, string $worktreePath): ?WorktreeId
    {
        $id = $this->connection->fetchOne(
            'SELECT id FROM worktrees WHERE host_id = ? AND worktree_path_key = ?',
            [$hostId->toString(), hash('sha256', $worktreePath)]
        );

        return $id === false ? null : WorktreeId::fromString($id);
    }

    /**
     * @inheritDoc
     */
    public function observed(CheckoutId $checkoutId, string $worktreeIdentity): ?WorktreeId
    {
        $id = $this->connection->fetchOne(
            'SELECT id FROM worktrees WHERE checkout_id = ? AND worktree_identity = ?',
            [$checkoutId->toString(), $worktreeIdentity]
        );

        return $id === false ? null : WorktreeId::fromString($id);
    }

    /**
     * @inheritDoc
     */
    public function forProject(ProjectId $projectId): array
    {
        return array_map(self::restore(...), $this->connection->fetchAllAssociative(
            self::SELECT.' ORDER BY w.id',
            [$projectId->toString()]
        ));
    }

    /**
     * @inheritDoc
     */
    public function add(Worktree $worktree): void
    {
        // The Project revision update serializes links before this statement checks existing claims.
        $inserted = $this->connection->executeStatement(<<<'SQL'
INSERT INTO worktrees (id, project_id, host_id, checkout_id, root_locator, relative_path,
                       worktree_path, worktree_path_key, worktree_identity, approval_identity, directory_identity)
SELECT ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
WHERE NOT EXISTS (SELECT 1 FROM worktrees WHERE checkout_id = ? AND worktree_identity = ?)
ON CONFLICT ON CONSTRAINT uq_worktree_host_location DO NOTHING
SQL, [
            $worktree->getId()->toString(),
            $worktree->getCheckout()->getProjectId()->toString(),
            $worktree->getCheckout()->getHostId()->toString(),
            $worktree->getCheckout()->getId()->toString(),
            $worktree->getRootLocator(),
            $worktree->getRelativePath(),
            $worktree->getWorktreePath(),
            hash('sha256', $worktree->getWorktreePath()),
            $worktree->getWorktreeIdentity(),
            $worktree->getApprovalIdentity(),
            $worktree->getDirectoryIdentity(),
            $worktree->getCheckout()->getId()->toString(),
            $worktree->getWorktreeIdentity()
        ]);
        if ($inserted !== 1) {
            throw new ProjectConflict('worktree_claim');
        }
    }

    /**
     * @inheritDoc
     */
    public function designate(Worktree $worktree): void
    {
        $projectId = $worktree->getCheckout()->getProjectId()->toString();
        $this->connection->executeStatement(
            'UPDATE worktrees SET designated = FALSE WHERE project_id = ? AND designated',
            [$projectId]
        );
        $selected = $this->connection->executeStatement(
            'UPDATE worktrees SET designated = TRUE WHERE project_id = ? AND id = ?',
            [$projectId, $worktree->getId()->toString()]
        );
        if ($selected !== 1) {
            throw new ProjectConflict('worktree_unavailable');
        }
    }

    /**
     * @inheritDoc
     */
    public function relink(Worktree $worktree): void
    {
        try {
            $updated = $this->connection->executeStatement(<<<'SQL'
UPDATE worktrees SET root_locator = ?, relative_path = ?, worktree_path = ?, worktree_path_key = ?,
    worktree_identity = ?, approval_identity = ?, directory_identity = ?
WHERE id = ? AND checkout_id = ? AND NOT EXISTS (
    SELECT 1 FROM worktrees WHERE checkout_id = ? AND id <> ? AND worktree_identity = ?
)
SQL, [
                $worktree->getRootLocator(), $worktree->getRelativePath(), $worktree->getWorktreePath(),
                hash('sha256', $worktree->getWorktreePath()),
                $worktree->getWorktreeIdentity(),
                $worktree->getApprovalIdentity(),
                $worktree->getDirectoryIdentity(),
                $worktree->getId()->toString(),
                $worktree->getCheckout()->getId()->toString(),
                $worktree->getCheckout()->getId()->toString(),
                $worktree->getId()->toString(),
                $worktree->getWorktreeIdentity()
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new ProjectConflict('worktree_claim');
        }
        if ($updated !== 1) {
            throw new ProjectConflict('worktree_claim');
        }
    }

    /**
     * @inheritDoc
     */
    public function releaseLocations(CheckoutId $checkoutId): void
    {
        $this->connection->update(
            'worktrees',
            ['worktree_path_key' => null],
            ['checkout_id' => $checkoutId->toString()]
        );
    }

    /**
     * Restores a linked Worktree and the Checkout it shares
     *
     * @param array<string, mixed> $row
     */
    private static function restore(array $row): Worktree
    {
        return new Worktree(
            WorktreeId::fromString($row['worktree_id']),
            PostgresCheckoutRepository::restore($row),
            $row['root_locator'],
            $row['relative_path'],
            $row['worktree_path'],
            $row['worktree_identity'],
            $row['approval_identity'],
            (bool) $row['designated'],
            $row['directory_identity']
        );
    }
}
