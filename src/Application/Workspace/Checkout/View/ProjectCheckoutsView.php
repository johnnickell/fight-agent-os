<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\View;

use App\Application\Workspace\Worktree\View\ProjectWorktreeView;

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
    public function __construct(private int $revision, private array $worktrees, private array $recentHistory)
    {
    }

    /**
     * Returns the revision
     */
    public function getRevision(): int
    {
        return $this->revision;
    }

    /**
     * Returns the worktrees
     *
     * @return list<ProjectWorktreeView>
     */
    public function getWorktrees(): array
    {
        return $this->worktrees;
    }

    /**
     * Returns the recent history
     *
     * @return list<CheckoutLinkChange>
     */
    public function getRecentHistory(): array
    {
        return $this->recentHistory;
    }
}
