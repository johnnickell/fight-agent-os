<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Checkout;

use App\Application\Workspace\Checkout\CheckoutLinkCompletionAudit;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutLinkExecutorId;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkResult;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class PostgresCheckoutLinks
 *
 * Stores first linked identities and history on the owning PostgreSQL connection
 */
final readonly class PostgresCheckoutLinks implements
    CheckoutRepository,
    WorktreeRepository,
    CheckoutLinkCompletionAudit
{
    /**
     * Constructs PostgresCheckoutLinks
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function addCheckout(Checkout $checkout, CheckoutLinkOperationId $operationId, int $generation): void
    {
        $this->connection->insert('checkouts', [
            'id'               => $checkout->id->toString(),
            'workspace_id'     => $checkout->workspaceId->toString(),
            'project_id'       => $checkout->projectId->toString(),
            'host_id'          => $checkout->hostId->toString(),
            'operation_id'     => $operationId->toString(),
            'root_locator'     => $checkout->rootLocator,
            'common_directory' => $checkout->commonDirectory,
            'generation'       => $generation,
            'revision'         => Checkout::INITIAL_REVISION
        ]);
    }

    /**
     * @inheritDoc
     */
    public function addWorktree(Worktree $worktree, CheckoutLinkOperationId $operationId): void
    {
        $this->connection->insert('worktrees', [
            'id'              => $worktree->id->toString(),
            'checkout_id'     => $worktree->checkoutId->toString(),
            'operation_id'    => $operationId->toString(),
            'worktree_path'   => $worktree->canonicalPath,
            'admin_directory' => $worktree->adminDirectory,
            'revision'        => Worktree::INITIAL_REVISION
        ]);
    }

    /**
     * @inheritDoc
     */
    public function recordCompletion(
        CheckoutLinkResult $result,
        UserId $humanId,
        CheckoutLinkExecutorId $executorId,
        Checkout $checkout,
        Worktree $worktree,
        DateTimeImmutable $now
    ): void {
        $this->connection->insert('checkout_link_completion_audit', [
            'operation_id'      => $result->operationId->toString(),
            'actor_id'          => $humanId->toString(),
            'executor_id'       => $executorId->toString(),
            'recorded_at'       => $now->format('Y-m-d H:i:s.uP'),
            'root_locator'      => $checkout->rootLocator,
            'common_directory'  => $checkout->commonDirectory,
            'worktree_path'     => $worktree->canonicalPath,
            'admin_directory'   => $worktree->adminDirectory,
            'checkout_revision' => Checkout::INITIAL_REVISION,
            'worktree_revision' => Worktree::INITIAL_REVISION
        ]);
    }
}
