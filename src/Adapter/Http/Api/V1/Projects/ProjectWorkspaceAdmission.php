<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Projects;

use App\Application\Workspace\Workspace\View\WorkspaceView;
use App\Domain\Authorization\InstallationManagedPolicy;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContext;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryBus;

/**
 * Class ProjectWorkspaceAdmission
 *
 * Admits the implemented HTTP Workspace scope after central operation permission admission
 */
final readonly class ProjectWorkspaceAdmission
{
    /**
     * Constructs ProjectWorkspaceAdmission
     */
    public function __construct(private QueryBus $queryBus)
    {
    }

    /**
     * Requires current initial scope and managed administrator membership without a second permission gate
     */
    public function require(AuthenticationContext $authentication, WorkspaceId $workspaceId): UserId
    {
        $initial = $this->queryBus->fetch(new FindInitialWorkspace());
        assert($initial === null || $initial instanceof WorkspaceView);
        $roleId = RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID);
        $userId = $authentication->getUserId();
        try {
            $role = $this->queryBus->fetch(new GetRoleById($roleId));
        } catch (ResourceNotFound) {
            $role = null;
        }
        try {
            $user = $this->queryBus->fetch(new GetUserById($userId));
        } catch (ResourceNotFound) {
            $user = null;
        }
        if (
            $initial === null || !$initial->getId()->equals($workspaceId) || $user === null
            || $role === null || !$role->isManaged() || $role->getName()->toString() !== 'ROLE_SUPER_ADMIN'
        ) {
            throw new PermissionDenied();
        }
        foreach ($user->getRoleIds() as $assignedRole) {
            if ($assignedRole->equals($roleId)) {
                return $userId;
            }
        }

        throw new PermissionDenied();
    }
}
