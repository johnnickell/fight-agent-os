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
        public bool $pending,
        public ?CheckoutLinkReservation $reservation = null,
        public ?CheckoutLinkResult $result = null,
        public ?DateTimeImmutable $confirmedAt = null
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
        return !$this->admitted() && $now >= $this->issuedAt && $now < $this->expiresAt
            && $this->matchesBinding($observed->canonical());
    }

    /**
     * Returns a fingerprint of the operation, actor, expiry and binding without exposing private evidence
     */
    public function fingerprint(): string
    {
        return hash('sha256', serialize([
            $this->request->toArray(), $this->expiresAt->format('U.u'), $this->binding
        ]));
    }

    /**
     * Reports consumption even after finalization
     */
    public function admitted(): bool
    {
        return $this->pending || $this->result !== null;
    }

    /**
     * Checks exact retained evidence without reopening the expiry of consumed consent
     */
    public function matchesBinding(string $binding): bool
    {
        return $binding === $this->binding;
    }
}
