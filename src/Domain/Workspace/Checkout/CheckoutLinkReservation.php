<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Worktree\WorktreeId;

/**
 * Class CheckoutLinkReservation
 *
 * Holds the reserved first-link subject and expected marker, not permission to write
 */
final readonly class CheckoutLinkReservation
{
    /**
     * Constructs CheckoutLinkReservation
     *
     * Restores the exact committed reservation
     */
    public function __construct(
        public CheckoutLinkOperationId $operationId,
        public CheckoutId $checkoutId,
        public WorktreeId $worktreeId,
        public string $commonDirectory,
        public string $worktreePath,
        public int $generation,
        public string $intendedMarker
    ) {
    }

    /**
     * Checks exact reserved identities, marker bytes and paths
     *
     * @phpstan-param list<string> $commonValues
     * @phpstan-param list<string> $worktreeValues
     */
    public function matches(
        CheckoutLinkRequest $request,
        CheckoutEvidence $evidence,
        array $commonValues,
        array $worktreeValues
    ): bool {
        $marker = new CheckoutLinkMarker(
            $request->workspaceId,
            $request->projectId,
            $request->hostId,
            $request->checkoutId,
            1,
            $request->operationId
        );

        return $this->operationId->equals($request->operationId) && $this->checkoutId->equals($request->checkoutId)
            && $this->worktreeId->equals($request->worktreeId) && $this->generation === 1
            && $this->intendedMarker === $marker->value()
            && $evidence->canonicalCommonDirectory === $this->commonDirectory
            && $evidence->canonicalWorktree === $this->worktreePath && $evidence->hasMarker
            && $marker->observeFirstLink($commonValues, $worktreeValues) === FirstLinkMarkerState::INTENDED;
    }
}
