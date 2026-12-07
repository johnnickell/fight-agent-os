<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\QueryHandler;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\ProjectCheckoutsView;
use App\Domain\Workspace\Checkout\Query\ListProjectCheckouts;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class ListProjectCheckoutsHandler
 *
 * Returns safe physical links without falling back to another path when observation fails
 */
final readonly class ListProjectCheckoutsHandler implements QueryHandler
{
    /**
     * Constructs ListProjectCheckoutsHandler
     */
    public function __construct(
        private ProjectRepository $projectRepository,
        private WorktreeRepository $worktreeRepository,
        private InspectCheckoutLink $inspectCheckoutLink,
        private CheckoutLinkAudit $checkoutLinkAudit
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return ListProjectCheckouts::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): ProjectCheckoutsView
    {
        $query = $queryMessage->payload();
        if (!$query instanceof ListProjectCheckouts) {
            throw new InvalidArgumentException('Unexpected Checkout query.');
        }
        $project = $this->projectRepository->getById($query->workspaceId, $query->projectId);
        if ($project === null) {
            throw new ResourceNotFound();
        }
        $worktrees = [];
        foreach ($this->worktreeRepository->forProject($project->id) as $worktree) {
            $evidence = $this->inspectCheckoutLink->available($worktree);
            $worktrees[] = [
                'checkout_id'   => $worktree->checkout->id->toString(),
                'worktree_id'   => $worktree->id->toString(),
                'host_id'       => $worktree->checkout->hostId->toString(),
                'root_locator'  => $worktree->rootLocator,
                'relative_path' => $worktree->relativePath,
                'availability'  => $evidence === null ? 'unavailable' : 'available',
                'superseded'    => $worktree->checkout->superseded,
                'designated'    => $worktree->designated,
                'head_kind'     => $evidence?->headKind,
                'branch'        => $evidence?->branch
            ];
        }
        $history = $this->checkoutLinkAudit->recent($project->id);
        $current = $this->projectRepository->getById($query->workspaceId, $query->projectId);
        if (
            $current === null || $current->checkoutRevision !== $project->checkoutRevision
            || $current->sourceRevision !== $project->sourceRevision
            || $current->lifecycleRevision !== $project->lifecycleRevision
        ) {
            throw new ProjectConflict('checkout_revision');
        }

        return new ProjectCheckoutsView($project->checkoutRevision, $worktrees, $history);
    }
}
