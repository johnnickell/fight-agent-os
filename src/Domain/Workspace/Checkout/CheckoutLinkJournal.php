<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Interface CheckoutLinkJournal
 *
 * Collects retained checkout-link proposals, reservations and original operation state
 */
interface CheckoutLinkJournal
{
    /**
     * Finds the original proposal or pending result under its verified human and key
     */
    public function find(CheckoutLinkRequest $request): ?RetainedCheckoutLink;

    /**
     * Resolves an admitted operation only within the original human's Workspace
     */
    public function findAdmittedOperation(
        WorkspaceId $workspaceId,
        UserId $actorId,
        CheckoutLinkOperationId $operationId
    ): ?RetainedCheckoutLink;

    /**
     * Resolves a native preparation by its original scoped operation, before physical admission
     */
    public function findNativeProposal(CheckoutLinkConfirmationSubject $subject): ?RetainedCheckoutLink;

    /**
     * Records the first explicit human approval without reserving a path or admitting intent
     */
    public function recordConfirmation(CheckoutLinkProposalId $proposalId, DateTimeImmutable $now): void;

    /**
     * Acquires the Workspace fence and locks the participating Host and Project
     */
    public function lockSubjects(CheckoutLinkRequest $request): void;

    /**
     * Adds a bounded proposal without claiming paths or recording intent
     */
    public function addProposal(
        CheckoutLinkRequest $request,
        FirstLinkConfirmation $confirmation,
        DateTimeImmutable $now
    ): void;

    /**
     * Records pending intent and claims the exact paths and identities in the caller's transaction
     */
    public function addIntent(
        CheckoutLinkRequest $request,
        CheckoutEvidence $evidence,
        CheckoutLinkMarker $marker,
        DateTimeImmutable $now
    ): void;

    /**
     * Records the immutable original result of transaction B on the caller's transaction
     */
    public function recordResult(CheckoutLinkResult $result): void;
}
