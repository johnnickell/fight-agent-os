<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\FirstLinkConfirmation;
use App\Domain\Workspace\Checkout\RetainedCheckoutLink;
use DateTimeImmutable;

/**
 * Class ReadCheckoutLinkConfirmation
 *
 * Validates consent against retained native evidence and current registration, not the mounted filesystem
 */
final readonly class ReadCheckoutLinkConfirmation
{
    /**
     * Constructs ReadCheckoutLinkConfirmation
     */
    public function __construct(private InspectCheckoutLink $inspection)
    {
    }

    /**
     * Rejects stale or consumed evidence without refreshing the operation or its expiry
     */
    public function verify(RetainedCheckoutLink $proposal, DateTimeImmutable $now): FirstLinkConfirmation
    {
        if ($proposal->request->native === null || $now < $proposal->issuedAt || $now >= $proposal->expiresAt) {
            throw new CheckoutLinkConflict();
        }
        $binding = $this->inspection->observeRequest($proposal->request);
        if ($binding === null || !$proposal->accepts($binding, $now)) {
            throw new CheckoutLinkConflict();
        }

        return $binding;
    }
}
