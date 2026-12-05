<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Command;

use App\Domain\Workspace\Checkout\CheckoutLinkConfirmationSubject;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class ConfirmCheckoutLink
 *
 * Records explicit approval of the displayed evidence, not permission to start a physical effect
 */
final readonly class ConfirmCheckoutLink implements Command
{
    /**
     * Constructs ConfirmCheckoutLink
     */
    public function __construct(public CheckoutLinkConfirmationSubject $subject, public string $fingerprint)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(CheckoutLinkConfirmationSubject::fromArray($data), $data['fingerprint']);
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return $this->subject->toArray() + ['fingerprint' => $this->fingerprint];
    }
}
