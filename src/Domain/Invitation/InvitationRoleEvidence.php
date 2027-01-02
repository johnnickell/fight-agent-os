<?php

declare(strict_types=1);

namespace App\Domain\Invitation;

use App\Domain\Authorization\InstallationManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class InvitationRoleEvidence
 *
 * Attributes observed managed membership to the authenticated actor and target
 */
final readonly class InvitationRoleEvidence
{
    /**
     * Constructs InvitationRoleEvidence
     *
     * Captures the authenticated actor and observed membership
     */
    private function __construct(private UserId $actorId, private UserId $userId, private RoleId $roleId)
    {
    }

    /**
     * Records current membership without claiming atomic assignment and audit
     */
    public static function confirmed(UserId $actor, UserId $target): self
    {
        return new self($actor, $target, RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID));
    }

    /**
     * Returns the actor who requested the assignment
     */
    public function getActorId(): UserId
    {
        return $this->actorId;
    }

    /**
     * Returns the User whose assignment was confirmed
     */
    public function getUserId(): UserId
    {
        return $this->userId;
    }

    /**
     * Returns the confirmed Role
     */
    public function getRoleId(): RoleId
    {
        return $this->roleId;
    }
}
