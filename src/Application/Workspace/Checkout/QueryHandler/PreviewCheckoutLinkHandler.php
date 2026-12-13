<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\QueryHandler;

use App\Application\Workspace\Checkout\CheckoutLinkConfirmation;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\View\CheckoutLinkPreview;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class PreviewCheckoutLinkHandler
 */
final readonly class PreviewCheckoutLinkHandler implements QueryHandler
{
    /**
     * Constructs PreviewCheckoutLinkHandler
     */
    public function __construct(
        private InspectCheckoutLink $inspectCheckoutLink,
        private ProjectRepository $projectRepository,
        private HostRepository $hostRepository,
        private CheckoutLinkConfirmation $checkoutLinkConfirmation,
        private CheckoutRepository $checkoutRepository,
        private WorktreeRepository $worktreeRepository
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return PreviewCheckoutLink::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): CheckoutLinkPreview
    {
        /** @var PreviewCheckoutLink $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== PreviewCheckoutLink::class) {
            throw new InvalidArgumentException('Unexpected checkout preview query.');
        }

        $project = $this->projectRepository->getById(
            $query->getWorkspaceId(),
            $query->getProjectId()
        ) ?? throw new ResourceNotFound();
        $host = $project->isActive() ? $this->hostRepository->findInitial() : null;
        [$reason, $evidence] = $this->inspectCheckoutLink->observe(
            $project,
            $host,
            $query->getHostId(),
            $query->getRootLocator(),
            $query->getRelativePath()
        );
        $reason ??= CheckoutSourceMatch::decide(
            $project,
            $evidence->getSources(),
            $this->projectRepository->countActiveSourceOwners(
                $project->getWorkspaceId(),
                CheckoutSourceMatch::unclaimedSources($project, $evidence->getSources())
            ) > 0
        )->value;
        $token = null;
        if (CheckoutSourceMatch::allowsLink($reason) && $evidence?->getContinuity() !== null && $host !== null) {
            $continuity = $evidence->getContinuity();
            $claimed = $this->checkoutRepository->at($host->getId(), $continuity->getCommonPath());
            try {
                $claimed?->requireMatches($project->getId(), $continuity);
            } catch (ProjectConflict) {
                return new CheckoutLinkPreview('physical_claim_conflict');
            }
            if ($this->worktreeRepository->locationClaimant($host->getId(), $continuity->getWorktreePath()) !== null) {
                return new CheckoutLinkPreview('physical_claim_conflict');
            }
            $observed = $claimed === null ? $this->checkoutRepository->observed(
                $host->getId(),
                $continuity->getCommonIdentity()
            ) : $this->worktreeRepository->observed($claimed->getId(), $continuity->getWorktreeIdentity());
            if ($observed !== null) {
                return new CheckoutLinkPreview('physical_claim_conflict');
            }
            if ($query->getActorId() !== null) {
                $token = $this->checkoutLinkConfirmation->issue($query->getActorId(), $project, $host, $evidence);
            }
        }

        if (CheckoutSourceMatch::allowsLink($reason) && $query->getActorId() !== null && $token === null) {
            $reason = 'identity_unverified';
        }

        return new CheckoutLinkPreview(
            $reason,
            $evidence?->getRootLocator(),
            $evidence?->getWorktree(),
            $evidence?->getCommonDirectory(),
            $evidence?->getAvailableLinkedWorktrees() ?? 0,
            $evidence?->getUnavailableLinkedWorktrees() ?? 0,
            $evidence?->getHeadKind(),
            $token
        );
    }
}
