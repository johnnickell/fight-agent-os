<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Query;

use App\Domain\Workspace\Checkout\CheckoutLinkConfirmationSubject;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class GetCheckoutLinkConfirmation
 *
 * Requests a safe, exact proposal for its currently admitted human
 */
final readonly class GetCheckoutLinkConfirmation implements Query
{
    /**
     * Constructs GetCheckoutLinkConfirmation
     */
    public function __construct(public CheckoutLinkConfirmationSubject $subject)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(CheckoutLinkConfirmationSubject::fromArray($data));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return $this->subject->toArray();
    }
}
