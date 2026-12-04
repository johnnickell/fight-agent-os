<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Command;

use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class FinalizeCheckoutLink
 *
 * Resumes exact-operation finalization without carrying any caller-supplied physical evidence
 */
final readonly class FinalizeCheckoutLink implements Command
{
    /**
     * Constructs FinalizeCheckoutLink
     *
     * Carries the original subject from a trusted and admitted internal entry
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
