<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

/**
 * Class ProjectCheckoutsView
 *
 * Presents linked Worktrees with their shared Checkout IDs and safe location evidence
 */
final readonly class ProjectCheckoutsView
{
    /**
     * Constructs ProjectCheckoutsView
     *
     * Receives a consistent Project link revision and safe observations
     *
     * @phpstan-param list<ProjectWorktreeView> $worktrees
     * @phpstan-param list<CheckoutLinkChange> $recentHistory
     */
    public function __construct(public int $revision, public array $worktrees, public array $recentHistory)
    {
    }
}
