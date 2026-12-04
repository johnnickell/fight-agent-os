<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use DateTimeImmutable;

/**
 * Interface CheckoutLinkIntentAudit
 *
 * Records the required first-link admission audit alongside the pending intent
 */
interface CheckoutLinkIntentAudit
{
    /**
     * Appends the private intent fact without physical evidence or credentials
     */
    public function recordIntentAudit(CheckoutLinkRequest $request, DateTimeImmutable $now): void;
}
