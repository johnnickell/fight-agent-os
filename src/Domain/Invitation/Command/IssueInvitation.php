<?php

declare(strict_types=1);

namespace App\Domain\Invitation\Command;

use App\Domain\Invitation\InvitationMode;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;

/**
 * Class IssueInvitation
 *
 * Requests an admitted managed invitation and separate membership confirmation
 */
final readonly class IssueInvitation implements Command
{
    /**
     * Constructs IssueInvitation
     */
    public function __construct(
        private UserId $actorId,
        private UserId $userId,
        private EmailAddress $email,
        private InvitationMode $mode
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        if (
            !is_string($data['actor_id'] ?? null) || !is_string($data['user_id'] ?? null)
            || !is_string($data['email'] ?? null) || !is_string($data['mode'] ?? null)
        ) {
            throw new InvalidArgumentException('Invalid invitation intent.');
        }

        return new self(
            UserId::fromString($data['actor_id']),
            UserId::fromString($data['user_id']),
            EmailAddress::fromString($data['email']),
            InvitationMode::from($data['mode'])
        );
    }

    /**
     * Returns the admitted actor
     */
    public function getActorId(): UserId
    {
        return $this->actorId;
    }

    /**
     * Returns the intended User identity
     */
    public function getUserId(): UserId
    {
        return $this->userId;
    }

    /**
     * Returns the canonical invitation address
     */
    public function getEmail(): EmailAddress
    {
        return $this->email;
    }

    /**
     * Returns the selected invitation mode
     */
    public function getMode(): InvitationMode
    {
        return $this->mode;
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'actor_id' => $this->actorId->toString(),
            'user_id'  => $this->userId->toString(),
            'email'    => $this->email->toString(),
            'mode'     => $this->mode->value
        ];
    }
}
