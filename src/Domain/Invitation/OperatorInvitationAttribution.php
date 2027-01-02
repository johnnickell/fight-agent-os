<?php

declare(strict_types=1);

namespace App\Domain\Invitation;

use App\Domain\Authorization\TrustedOperator;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Identifier\Uuid;

/**
 * Class OperatorInvitationAttribution
 *
 * Identifies the trusted invocation without asserting any membership facts
 */
final readonly class OperatorInvitationAttribution
{
    /**
     * Constructs OperatorInvitationAttribution
     */
    public function __construct(
        private TrustedOperator $operator,
        private UserId $userId,
        private Uuid $invocationId
    ) {
    }

    /**
     * Returns the audit actor attribution
     */
    public function actorId(): string
    {
        return $this->operator->auditActorId();
    }

    /**
     * Returns the invited User identity
     */
    public function userId(): UserId
    {
        return $this->userId;
    }

    /**
     * Returns the invocation that issued the invitation
     */
    public function invocationId(): Uuid
    {
        return $this->invocationId;
    }
}
