<?php

declare(strict_types=1);

namespace App\Domain\Invitation\Query;

use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;

/**
 * Class IsInvitationEmailInUse
 *
 * Asks whether an invitation address already identifies a User
 */
final readonly class IsInvitationEmailInUse implements Query
{
    /**
     * Constructs IsInvitationEmailInUse
     */
    public function __construct(private EmailAddress $email)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        if (!is_string($data['email'] ?? null)) {
            throw new InvalidArgumentException('Invalid invitation email lookup.');
        }

        return new self(EmailAddress::fromString($data['email']));
    }

    /**
     * Returns the address to check
     */
    public function getEmail(): EmailAddress
    {
        return $this->email;
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['email' => $this->email->toString()];
    }
}
