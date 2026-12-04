<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Command;

use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class PrepareCheckoutLink
 *
 * Requests explicit private preparation, not link admission
 */
final readonly class PrepareCheckoutLink implements Command
{
    /**
     * Constructs PrepareCheckoutLink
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
