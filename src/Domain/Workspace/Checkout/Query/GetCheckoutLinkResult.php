<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Query;

use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class GetCheckoutLinkResult
 *
 * Reads exact operation outcome after independent admission to view the initiating human's operation
 */
final readonly class GetCheckoutLinkResult implements Query
{
    /**
     * Constructs GetCheckoutLinkResult
     *
     * Carries the original server-owned subject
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
