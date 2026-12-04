<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use DateTimeImmutable;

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
