<?php

declare(strict_types=1);

namespace App\Domain\Authorization;

use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Identifier\Uuid;

/**
 * Class OperatorMembershipEvidence
 *
 * Records observed membership rather than claiming a new or crash-atomic assignment
 */
final readonly class OperatorMembershipEvidence
{
    /**
     * Constructs OperatorMembershipEvidence
     *
     * Captures the operator and observed membership
     */
    private function __construct(
        private string $actorId,
        private UserId $userId,
        private RoleId $roleId,
        private Uuid $invocationId,
        private string $action
    ) {
    }

    /**
     * Records membership observed after an approved additive invocation
     */
    public static function membershipConfirmed(
        TrustedOperator $operator,
        UserId $userId,
        RoleId $roleId,
        Uuid $invocationId
    ): self {
        return new self($operator->auditActorId(), $userId, $roleId, $invocationId, 'user.console_role_assigned');
    }

    /**
     * Records trusted operator attribution for an ordinary invitation
     */
    public static function invitationRecorded(TrustedOperator $operator, UserId $userId, Uuid $invocationId): self
    {
        return new self(
            $operator->auditActorId(),
            $userId,
            RoleId::fromString(InstallationManagedPolicy::USER_ROLE_ID),
            $invocationId,
            'user.console_invitation_recorded'
        );
    }

    /**
     * Returns the operator action recorded by this evidence
     */
    public function action(): string
    {
        return $this->action;
    }

    /**
     * Returns the audit actor attribution
     */
    public function actorId(): string
    {
        return $this->actorId;
    }

    /**
     * Returns the observed member identity
     */
    public function userId(): UserId
    {
        return $this->userId;
    }

    /**
     * Returns the observed role identity
     */
    public function roleId(): RoleId
    {
        return $this->roleId;
    }

    /**
     * Returns the invocation that observed membership
     */
    public function invocationId(): Uuid
    {
        return $this->invocationId;
    }
}
