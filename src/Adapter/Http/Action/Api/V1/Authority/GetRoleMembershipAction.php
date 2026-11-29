<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Authority;

use App\Adapter\Authorization\InstallationPermissionAdmission;
use App\Adapter\Http\Api\V1\Authority\CatalogInput;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Authority\CatalogResponder;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Validation\Exception\ValidationException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Routing\RouteContext;
use Throwable;

/**
 * Class GetRoleMembershipAction
 *
 * Reads the permission definitions actually assigned to one role
 */
#[RequiresPermission('READ_ROLES')]
#[RequiresPermission('READ_PERMISSIONS')]
final readonly class GetRoleMembershipAction
{
    /**
     * Constructs GetRoleMembershipAction
     */
    public function __construct(
        private QueryBus $queryBus,
        private InstallationPermissionAdmission $installationAuthority,
        private CatalogResponder $responder
    ) {
    }

    /**
     * Reads the role and its assigned definitions after authorization
     */
    #[OA\Get(
        path: '/api/v1/roles/{roleId}/permissions',
        operationId: 'getRoleMembership',
        summary: 'Read the assigned permissions of one role',
        description: 'Requires current protected READ_ROLES and READ_PERMISSIONS. Responses are no-store.',
        security: [['AccessBearer' => []]],
        parameters: [new OA\Parameter(
            name: 'roleId',
            in: 'path',
            required: true,
            schema: new OA\Schema(type: 'string', format: 'uuid')
        )],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Current assigned permission definitions',
                content: new OA\JsonContent(ref: '#/components/schemas/RoleMembershipSuccess')
            ),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(
                response: 404,
                description: 'Authorized role or assigned permission not found',
                content: new OA\JsonContent(ref: '#/components/schemas/NotFoundError')
            ),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = CatalogInput::authentication($request)->getUserId();
        foreach (['READ_ROLES', 'READ_PERMISSIONS'] as $permission) {
            $this->installationAuthority->assertInstallationPermission($actor, PermissionName::fromString($permission));
        }
        try {
            $id = RoleId::fromString((string) RouteContext::fromRequest($request)->getRoute()?->getArgument('roleId'));
        } catch (Throwable) {
            throw new ValidationException(['role_id' => ['Invalid value.']]);
        }

        /** @var RoleView $role */
        $role = $this->queryBus->fetch(new GetRoleById($id));
        $assigned = [];
        foreach ($role->getPermissionIds() as $permissionId) {
            /** @var PermissionView $definition */
            $definition = $this->queryBus->fetch(new GetPermissionById($permissionId));
            $assigned[] = $definition;
        }

        return $this->responder->respondMembership($role, $assigned);
    }
}
