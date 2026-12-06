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
     * @param list<array{checkout_id: string, worktree_id: string, host_id: string, root_locator: string,
     *                   relative_path: string, availability: string, designated: bool, head_kind: ?string,
     *                   branch: ?string}> $worktrees
     */
    public function __construct(public int $revision, public array $worktrees)
    {
    }
}
