<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

/**
 * Interface CheckoutRepository
 *
 * Collects linked Checkouts in the caller's transaction
 */
interface CheckoutRepository
{
    /**
     * Adds a Checkout at the exact reserved generation
     */
    public function addCheckout(Checkout $checkout, CheckoutLinkOperationId $operationId, int $generation): void;
}
