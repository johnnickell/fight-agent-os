<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use DateTimeImmutable;

/**
 * Class RetainedCheckoutLink
 *
 * Holds a private original proposal and whether it has already admitted intent
 */
final readonly class RetainedCheckoutLink
{
    /**
     * Constructs RetainedCheckoutLink
     *
     * Reconstitutes the original identity and retained private comparison evidence
     */
    public function __construct(
        public CheckoutLinkRequest $request,
        public DateTimeImmutable $issuedAt,
        public DateTimeImmutable $expiresAt,
        private string $binding,
        public bool $pending
    ) {
    }

    /**
     * Rejects a different request under the same Workspace, human and key
     */
    public function requireSameRequest(CheckoutLinkRequest $request): void
    {
        if ($this->request->toArray() !== $request->toArray()) {
            throw new CheckoutLinkConflict();
        }
    }

    /**
     * Checks fresh exact evidence and the original expiry without refreshing consent
     */
    public function accepts(FirstLinkConfirmation $observed, DateTimeImmutable $now): bool
    {
        return !$this->pending && $now >= $this->issuedAt && $now < $this->expiresAt
            && $observed->canonical() === $this->binding;
    }
}
