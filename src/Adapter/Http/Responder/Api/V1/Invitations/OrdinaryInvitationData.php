<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Invitations;

use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Type\Arrayable;

/**
 * Class OrdinaryInvitationData
 *
 * Projects only the recorded invitation identity
 */
final readonly class OrdinaryInvitationData implements Arrayable
{
    /**
     * Constructs OrdinaryInvitationData
     */
    public function __construct(private UserId $userId)
    {
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['user_id' => $this->userId->toString(), 'status' => 'recorded'];
    }
}
