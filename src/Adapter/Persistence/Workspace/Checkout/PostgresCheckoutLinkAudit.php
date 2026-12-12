<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Checkout;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\View\CheckoutLinkChange;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class PostgresCheckoutLinkAudit
 *
 * Retains append-only link and designation evidence without Git config or confirmation proofs
 */
final readonly class PostgresCheckoutLinkAudit implements CheckoutLinkAudit
{
    /**
     * Constructs PostgresCheckoutLinkAudit
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function linked(Worktree $worktree, bool $newCheckout, UserId $actorId, DateTimeImmutable $at): void
    {
        if ($newCheckout) {
            $this->record(
                $worktree,
                $actorId,
                $at,
                'checkout_linked',
                $worktree->getCheckout()->getCommonPath(),
                $worktree->getCheckout()->getCommonIdentity()
            );
        }
        $this->record(
            $worktree,
            $actorId,
            $at,
            'worktree_linked',
            $worktree->getWorktreePath(),
            $worktree->getWorktreeIdentity()
        );
    }

    /**
     * @inheritDoc
     */
    public function designated(Worktree $worktree, UserId $actorId, DateTimeImmutable $at): void
    {
        $this->record(
            $worktree,
            $actorId,
            $at,
            'worktree_designated',
            $worktree->getWorktreePath(),
            $worktree->getWorktreeIdentity()
        );
    }

    /**
     * @inheritDoc
     */
    public function relinked(Worktree $worktree, UserId $actorId, DateTimeImmutable $at): void
    {
        $this->record(
            $worktree,
            $actorId,
            $at,
            'checkout_relinked',
            $worktree->getCheckout()->getCommonPath(),
            $worktree->getCheckout()->getCommonIdentity()
        );
        $this->record(
            $worktree,
            $actorId,
            $at,
            'worktree_relinked',
            $worktree->getWorktreePath(),
            $worktree->getWorktreeIdentity()
        );
    }

    /**
     * @inheritDoc
     */
    public function superseded(Worktree $worktree, UserId $actorId, DateTimeImmutable $at): void
    {
        $this->record(
            $worktree,
            $actorId,
            $at,
            'checkout_superseded',
            $worktree->getCheckout()->getCommonPath(),
            $worktree->getCheckout()->getCommonIdentity()
        );
    }

    /**
     * @inheritDoc
     */
    public function recent(ProjectId $projectId): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT w.checkout_id, h.worktree_id, h.actor_id, h.action, h.occurred_at, h.root_locator, h.relative_path
FROM checkout_link_history h JOIN worktrees w ON w.id = h.worktree_id
WHERE w.project_id = ? ORDER BY h.revision_id DESC LIMIT 25
SQL, [$projectId->toString()]);

        return array_map(static fn(array $row): CheckoutLinkChange => new CheckoutLinkChange(
            CheckoutId::fromString($row['checkout_id']),
            WorktreeId::fromString($row['worktree_id']),
            UserId::fromString($row['actor_id']),
            $row['action'],
            new DateTimeImmutable($row['occurred_at']),
            $row['root_locator'],
            $row['relative_path']
        ), $rows);
    }

    /**
     * Appends one change with its private locator and continuity fingerprint
     */
    private function record(
        Worktree $worktree,
        UserId $actorId,
        DateTimeImmutable $at,
        string $action,
        string $locator,
        string $evidence
    ): void {
        $this->connection->insert('checkout_link_history', [
            'worktree_id'     => $worktree->getId()->toString(),
            'actor_id'        => $actorId->toString(),
            'action'          => $action,
            'locator'         => $locator,
            'evidence_digest' => $evidence,
            'root_locator'    => $worktree->getRootLocator(),
            'relative_path'   => $worktree->getRelativePath(),
            'occurred_at'     => $at->format('Y-m-d H:i:s.uP')
        ]);
    }
}
