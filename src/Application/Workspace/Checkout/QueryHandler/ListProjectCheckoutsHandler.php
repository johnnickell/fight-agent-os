<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\QueryHandler;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\View\ProjectCheckoutsView;
use App\Application\Workspace\Worktree\View\ProjectWorktreeView;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\Query\ListProjectCheckouts;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Worktree\Worktree;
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
        private HostRepository $hostRepository,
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
        /** @var ListProjectCheckouts $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== ListProjectCheckouts::class) {
            throw new InvalidArgumentException('Unexpected Checkout query.');
        }
        $project = $this->projectRepository->getById($query->getWorkspaceId(), $query->getProjectId());
        if ($project === null) {
            throw new ResourceNotFound();
        }
        $worktrees = [];
        foreach ($this->worktreeRepository->forProject($project->getId()) as $worktree) {
            $evidence = $worktree->getCheckout()->isSuperseded() ? null : $this->eligibleEvidence($project, $worktree);
            $evidence = $worktree->matches($evidence) ? $evidence : null;
            $worktrees[] = new ProjectWorktreeView(
                $worktree->getCheckout()->getId(),
                $worktree->getId(),
                $worktree->getCheckout()->getHostId(),
                $worktree->getRootLocator(),
                $worktree->getRelativePath(),
                $evidence !== null,
                $worktree->getCheckout()->isSuperseded(),
                $worktree->isDesignated(),
                $evidence?->getHeadKind(),
                $evidence?->getBranch()
            );
        }
        $history = $this->checkoutLinkAudit->recent($project->getId());
        $current = $this->projectRepository->getById($query->getWorkspaceId(), $query->getProjectId());
        if (
            $current === null || $current->getCheckoutRevision() !== $project->getCheckoutRevision()
            || $current->getSourceRevision() !== $project->getSourceRevision()
            || $current->getLifecycleRevision() !== $project->getLifecycleRevision()
        ) {
            throw new ProjectConflict('checkout_revision');
        }

        return new ProjectCheckoutsView($project->getCheckoutRevision(), $worktrees, $history);
    }

    /**
     * Reads fresh evidence and checks it against active source claims
     */
    private function eligibleEvidence(Project $project, Worktree $worktree): ?CheckoutEvidence
    {
        [$reason, $evidence] = $this->inspectCheckoutLink->observe(
            $project,
            $project->isActive() ? $this->hostRepository->findInitial() : null,
            $worktree->getCheckout()->getHostId(),
            $worktree->getRootLocator(),
            $worktree->getRelativePath()
        );
        if ($reason !== null) {
            return null;
        }

        return CheckoutSourceMatch::decide(
            $project,
            $evidence->getSources(),
            $this->projectRepository->countActiveSourceOwners(
                $project->getWorkspaceId(),
                CheckoutSourceMatch::unclaimedSources($project, $evidence->getSources())
            ) > 0
        )->allowsLinkSelection() ? $evidence : null;
    }
}
