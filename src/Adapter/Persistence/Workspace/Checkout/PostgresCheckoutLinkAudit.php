<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Checkout;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Domain\Workspace\Worktree\Worktree;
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
                $worktree->checkout->commonPath,
                $worktree->checkout->commonIdentity
            );
        }
        $this->record(
            $worktree,
            $actorId,
            $at,
            'worktree_linked',
            $worktree->worktreePath,
            $worktree->worktreeIdentity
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
            $worktree->worktreePath,
            $worktree->worktreeIdentity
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
            $worktree->checkout->commonPath,
            $worktree->checkout->commonIdentity
        );
        $this->record(
            $worktree,
            $actorId,
            $at,
            'worktree_relinked',
            $worktree->worktreePath,
            $worktree->worktreeIdentity
        );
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
            'worktree_id'     => $worktree->id->toString(),
            'actor_id'        => $actorId->toString(),
            'action'          => $action,
            'locator'         => $locator,
            'evidence_digest' => $evidence,
            'occurred_at'     => $at->format('Y-m-d H:i:s.uP')
        ]);
    }
}
