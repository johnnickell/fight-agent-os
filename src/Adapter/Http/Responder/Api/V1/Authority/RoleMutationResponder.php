<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Authority;

use App\Adapter\Persistence\PersistenceConflict;
use Fight\AccessControl\Domain\AccessControl\Role\Exception\CustomRoleException;
use Fight\AccessControl\Domain\AccessControl\Role\Exception\RoleConflictException;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\PreconditionFailed;
use Fight\Common\Application\Error\Exception\RuleViolation;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

/**
 * Class RoleMutationResponder
 */
#[OA\Schema(
    schema: 'RoleRemovalSuccess',
    required: ['status', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(property: 'data', type: 'object', nullable: true)
    ],
    type: 'object',
    additionalProperties: false
)]
final readonly class RoleMutationResponder
{
    /**
     * Constructs RoleMutationResponder
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Maps only known atomic conflicts without rendering package or storage diagnostics
     *
     * @param callable(): (RoleId|RoleRevision|RoleView|null) $operation
     */
    public function respond(callable $operation, int $status = 200): ResponseInterface
    {
        try {
            $view = $operation();
        } catch (CustomRoleException | PersistenceConflict | RuleViolation $failure) {
            throw new StateConflict(previous: $failure);
        } catch (PreconditionFailed $failure) {
            // The expected Role revision is a JSON field with an existing 409 contract, not an If-Match header.
            if (!$failure->getPrevious() instanceof RoleConflictException) {
                throw $failure;
            }
            throw new StateConflict(previous: $failure);
        }

        return $this->responseFactory->fromEnvelope(
            JSendEnvelope::success(match (true) {
                $view instanceof RoleId => new RoleCreatedData($view),
                $view instanceof RoleRevision => new RolePermissionData($view),
                $view instanceof RoleView => new CatalogData($view),
                default => null
            }),
            $status,
            ['Cache-Control' => 'no-store']
        );
    }
}
