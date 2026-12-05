<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\FirstLinkConfirmation;
use App\Domain\Workspace\Checkout\RetainedCheckoutLink;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;

/**
 * Class InspectCheckoutLink
 *
 * Inspects first-link evidence and re-observes private confirmation bindings for admitted entries
 */
final readonly class InspectCheckoutLink
{
    /**
     * Constructs InspectCheckoutLink
     */
    public function __construct(
        private ProjectRepository $projectRepository,
        private HostRepository $hostRepository,
        private CheckoutObserver $checkoutObserver
    ) {
    }

    /**
     * Returns observed evidence without issuing a confirmation or reserving a checkout
     */
    public function preview(
        WorkspaceId $workspaceId,
        ProjectId $projectId,
        HostId $hostId,
        string $rootLocator,
        string $relativePath
    ): CheckoutLinkPreview {
        $observation = $this->inspect($workspaceId, $projectId, $hostId, $rootLocator, $relativePath);
        if ($observation instanceof CheckoutLinkPreview) {
            return $observation;
        }
        $evidence = $observation['evidence'];

        return new CheckoutLinkPreview(
            $evidence->hasMarker ? 'existing_marker_requires_reconciliation' : $observation['sourceMatch']->value,
            $evidence->rootLocator,
            $evidence->worktree,
            $evidence->commonDirectory,
            $evidence->availableLinkedWorktrees,
            $evidence->unavailableLinkedWorktrees,
            $evidence->headKind
        );
    }

    /**
     * Builds a private comparison value, not a token, retained proposal or approval
     *
     * The future preparation entry owns fresh link admission, bounded persistence and safe presentation.
     * No caller can start the effect or reserve paths through this method.
     */
    public function prepareBinding(
        WorkspaceId $workspaceId,
        ProjectId $projectId,
        HostId $hostId,
        string $rootLocator,
        string $relativePath,
        UserId $actorId,
        CheckoutLinkOperationId $operationId,
        CheckoutId $checkoutId,
        WorktreeId $worktreeId,
        string $idempotencyKey,
        DateTimeImmutable $now,
        ?CheckoutEvidence $nativeEvidence = null
    ): ?FirstLinkConfirmation {
        $observation = $this->inspect($workspaceId, $projectId, $hostId, $rootLocator, $relativePath, $nativeEvidence);
        if (
            $observation instanceof CheckoutLinkPreview || $observation['evidence']->hasMarker
            || $observation['sourceMatch'] === CheckoutSourceMatch::OTHER_PROJECT
        ) {
            return null;
        }

        return new FirstLinkConfirmation(
            $operationId,
            $checkoutId,
            $worktreeId,
            $idempotencyKey,
            $actorId,
            $observation['project'],
            $observation['host'],
            $observation['evidence'],
            $observation['sourceMatch'],
            $now
        );
    }

    /**
     * Checks a retained binding against fresh observations after admission of the human and target
     *
     * Matching is not authority to reserve paths or publish a marker; it cannot refresh or replace a binding.
     */
    public function matchesBinding(
        FirstLinkConfirmation $confirmation,
        WorkspaceId $workspaceId,
        ProjectId $projectId,
        HostId $hostId,
        string $rootLocator,
        string $relativePath,
        UserId $actorId,
        string $idempotencyKey,
        DateTimeImmutable $now
    ): bool {
        $observation = $this->inspect($workspaceId, $projectId, $hostId, $rootLocator, $relativePath);

        return !$observation instanceof CheckoutLinkPreview && $confirmation->matches(
            $actorId,
            $observation['project'],
            $observation['host'],
            $observation['evidence'],
            $observation['sourceMatch'],
            $idempotencyKey,
            $now
        );
    }

    /**
     * Checks the command subject using the original issuance time, outside any transaction
     */
    public function observeRequest(CheckoutLinkRequest $request): ?FirstLinkConfirmation
    {
        return $this->prepareBinding(
            $request->workspaceId,
            $request->projectId,
            $request->hostId,
            $request->rootLocator,
            $request->relativePath,
            $request->actorId,
            $request->operationId,
            $request->checkoutId,
            $request->worktreeId,
            $request->idempotencyKey,
            $request->issuedAt,
            $request->native?->evidence
        );
    }

    /**
     * Checks registered revisions and source claims under the Workspace fence without opening Git
     */
    public function matchesRegistration(CheckoutLinkRequest $request, FirstLinkConfirmation $observation): bool
    {
        $project = $this->projectRepository->getById($request->workspaceId, $request->projectId);
        $host = $this->hostRepository->findInitial();

        return $project !== null && $host !== null && $observation->matchesRegistration($project, $host)
            && $this->matchSources($project, $observation->evidence) !== CheckoutSourceMatch::OTHER_PROJECT;
    }

    /**
     * Checks the admitted binding against exact readback and current registration under the fence
     */
    public function matchesReadback(RetainedCheckoutLink $retained, CheckoutEvidence $evidence): bool
    {
        $request = $retained->request;
        $project = $this->projectRepository->getById($request->workspaceId, $request->projectId);
        $host = $this->hostRepository->findInitial();
        if ($project === null || $host === null) {
            return false;
        }

        return $retained->matchesBinding(FirstLinkConfirmation::binding(
            $request->actorId,
            $project,
            $host,
            $evidence->firstLinkPredecessor(),
            $this->matchSources($project, $evidence)
        ));
    }

    /**
     * Loads scoped subjects before opening physical evidence and checks sources without disclosing other Projects
     *
     * @return CheckoutLinkPreview|array{
     *     project: Project, host: Host, evidence: CheckoutEvidence, sourceMatch: CheckoutSourceMatch
     * }
     */
    private function inspect(
        WorkspaceId $workspaceId,
        ProjectId $projectId,
        HostId $hostId,
        string $rootLocator,
        string $relativePath,
        ?CheckoutEvidence $nativeEvidence = null
    ): array|CheckoutLinkPreview {
        $project = $this->projectRepository->getById($workspaceId, $projectId);
        if ($project === null) {
            throw new ResourceNotFound();
        }
        $host = $this->hostRepository->findInitial();
        if ($host === null || !$host->id->equals($hostId) || !$host->workspaceId->equals($workspaceId)) {
            return new CheckoutLinkPreview('host_unavailable');
        }
        if (
            !preg_match('/\Aroot:[a-z][a-z0-9-]{0,31}\z/', $rootLocator) || strlen($relativePath) > 4096
            || preg_match('/[\p{C}\\\\]/u', $relativePath) !== 0
            || ($relativePath !== '' && array_intersect(explode('/', $relativePath), ['', '.', '..']) !== [])
        ) {
            return new CheckoutLinkPreview('invalid_location');
        }
        try {
            $evidence = $nativeEvidence ?? $this->checkoutObserver->observe($hostId, $rootLocator, $relativePath);
        } catch (ProjectInputRejected) {
            return new CheckoutLinkPreview('unsupported_evidence');
        }
        if ($evidence === null || $evidence->rootLocator !== $rootLocator || $evidence->worktree !== $relativePath) {
            return new CheckoutLinkPreview('observation_unavailable');
        }

        $sourceMatch = $evidence->hasMarker ? CheckoutSourceMatch::NO_MATCH : $this->matchSources($project, $evidence);

        return ['project' => $project, 'host' => $host, 'evidence' => $evidence, 'sourceMatch' => $sourceMatch];
    }

    /**
     * Checks current source claims without exposing the other claimant
     */
    private function matchSources(Project $project, CheckoutEvidence $evidence): CheckoutSourceMatch
    {
        $sourceMatch = CheckoutSourceMatch::NO_MATCH;
        $selectedSources = array_map(
            static fn(SourceDescriptor $source): string => $source->key(),
            $project->sources->all()
        );
        foreach ($evidence->sources as $source) {
            if (in_array($source->key(), $selectedSources, true)) {
                $sourceMatch = CheckoutSourceMatch::SELECTED_PROJECT;
            } elseif ($this->projectRepository->hasActiveSource($project->workspaceId, $source)) {
                return CheckoutSourceMatch::OTHER_PROJECT;
            }
        }

        return $sourceMatch;
    }
}
