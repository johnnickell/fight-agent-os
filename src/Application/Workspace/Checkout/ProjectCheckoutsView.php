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
     * @phpstan-param list<array{checkout_id: string, worktree_id: string, host_id: string, root_locator: string,
     *                       relative_path: string, availability: string, superseded: bool, designated: bool,
     *                       head_kind: ?string, branch: ?string}> $worktrees
     * @phpstan-param list<CheckoutLinkChange> $recentHistory
     */
    public function __construct(public int $revision, public array $worktrees, public array $recentHistory)
    {
    }
}
