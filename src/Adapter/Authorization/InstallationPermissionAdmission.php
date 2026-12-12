<?php

declare(strict_types=1);

namespace App\Adapter\Authorization;

use App\Domain\Authorization\Permission\Query\GetPermissionByName;
use App\Domain\Authorization\Role\Query\GetRoleByName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryBus;
use UnexpectedValueException;

/**
 * Class InstallationPermissionAdmission
 *
 * Checks current installation-wide human authority before package dispatch
 */
final readonly class InstallationPermissionAdmission
{
    /**
     * Constructs InstallationPermissionAdmission
     */
    public function __construct(private QueryBus $queryBus)
    {
    }

    /**
     * Requires an active actor with the current protected permission and an installed target
     *
     * A target may be pending or disabled for administrative operations. Package handlers own
     * target lifecycle and intrinsic Role/Permission mutation rules; this decision does not
     * replace their actor/target callbacks or an entry adapter's intent-specific check.
     */
    public function assertInstallationPermission(
        UserId $actorId,
        PermissionName $required,
        ?UserId $targetId = null
    ): void {
        $actor = $this->findUser($actorId);
        if ($actor === null || $actor->getState() !== UserState::ACTIVE) {
            throw new PermissionDenied('The current actor cannot administer this installation.');
        }

        $permission = $this->queryBus->fetch(new GetPermissionByName($required));
        if (
            !$permission instanceof PermissionView
            || !$permission->getName()->equals($required)
            || !$permission->isManaged()
            || $permission->getTier() !== PermissionTier::SUPER_ADMIN_ONLY
        ) {
            throw new PermissionDenied('The installation permission is unavailable.');
        }

        $managedRole = $this->queryBus->fetch(new GetRoleByName(RoleName::fromString(Role::SUPER_ADMIN_NAME)));
        if (
            !$managedRole instanceof RoleView
            || !$managedRole->isManaged()
            || $managedRole->getName()->toString() !== Role::SUPER_ADMIN_NAME
            || !array_any($actor->getRoleIds(), static fn(RoleId $id): bool => $id->equals($managedRole->getRoleId()))
            || !array_any(
                $managedRole->getPermissionIds(),
                static fn(PermissionId $id): bool => $id->equals($permission->getPermissionId())
            )
        ) {
            throw new PermissionDenied('The actor lacks the installation permission.');
        }

        if ($targetId !== null && $this->findUser($targetId) === null) {
            throw new PermissionDenied('The target is outside the installation.');
        }
    }

    /**
     * Resolves an exact installed user without disclosing absence or a mismatched lookup
     */
    private function findUser(UserId $userId): ?UserView
    {
        try {
            $user = $this->queryBus->fetch(new GetUserById($userId));
        } catch (ResourceNotFound | UnexpectedValueException) {
            return null;
        }

        return $user instanceof UserView && $user->getUserId()->equals($userId) ? $user : null;
    }
}
