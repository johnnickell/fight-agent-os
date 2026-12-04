<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Command;

use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class LinkCheckout
 *
 * Carries an explicitly confirmed, server-retained request after fresh phase admission
 */
final readonly class LinkCheckout implements Command
{
    /**
     * Constructs LinkCheckout
     */
    public function __construct(public CheckoutLinkRequest $request)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(CheckoutLinkRequest::fromArray($data));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return $this->request->toArray();
    }
}
