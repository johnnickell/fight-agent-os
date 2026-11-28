<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Authority;

use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\Common\Domain\Type\Arrayable;
use OpenApi\Attributes as OA;

/**
 * Class RoleMembershipData
 *
 * Projects an admitted role membership read into its safe HTTP fields
 */
#[OA\Schema(
    schema: 'RoleMembershipSuccess',
    required: ['status', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(
            property: 'data',
            required: ['role_id', 'revision', 'permissions'],
            properties: [
                new OA\Property(property: 'role_id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'revision', ref: '#/components/schemas/RoleRevision'),
                new OA\Property(
                    property: 'permissions',
                    type: 'array',
                    items: new OA\Items(ref: '#/components/schemas/CatalogPermission')
                )
            ],
            type: 'object',
            additionalProperties: false
        )
    ],
    type: 'object',
    additionalProperties: false
)]
final readonly class RoleMembershipData implements Arrayable
{
    /**
     * Constructs RoleMembershipData
     *
     * @phpstan-param list<PermissionView> $assigned
     */
    public function __construct(private RoleView $role, private array $assigned)
    {
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'role_id'     => $this->role->getRoleId()->toString(),
            'revision'    => $this->role->getRevision()->toString(),
            'permissions' => array_map(CatalogData::permission(...), $this->assigned)
        ];
    }
}
