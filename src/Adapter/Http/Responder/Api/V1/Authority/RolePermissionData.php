<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Authority;

use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\Common\Domain\Type\Arrayable;
use OpenApi\Attributes as OA;

/**
 * Class RolePermissionData
 *
 * Presents the exact settled Role revision of a membership request
 */
#[OA\Schema(
    schema: 'RolePermissionSuccess',
    type: 'object',
    additionalProperties: false,
    required: ['status', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(
            property: 'data',
            type: 'object',
            additionalProperties: false,
            required: ['revision'],
            properties: [new OA\Property(property: 'revision', ref: '#/components/schemas/RoleRevision')]
        )
    ]
)]
final readonly class RolePermissionData implements Arrayable
{
    /**
     * Constructs RolePermissionData
     */
    public function __construct(private RoleRevision $revision)
    {
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['revision' => $this->revision->toString()];
    }
}
