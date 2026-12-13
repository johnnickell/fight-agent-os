<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Projects;

use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

/**
 * Class ProjectMutationResponder
 *
 * Acknowledges a Project mutation without returning independently protected facts
 */
#[OA\Schema(
    schema: 'ProjectArchiveInput',
    type: 'object',
    required: ['expected_revision'],
    additionalProperties: false,
    properties: [new OA\Property(property: 'expected_revision', type: 'integer', minimum: 1, maximum: 2147483647)]
)]
#[OA\Schema(
    schema: 'ProjectRestoreInput',
    type: 'object',
    required: ['expected_revision', 'expected_source_revision'],
    additionalProperties: false,
    properties: [
        new OA\Property(property: 'expected_revision', type: 'integer', minimum: 1, maximum: 2147483647),
        new OA\Property(property: 'expected_source_revision', type: 'integer', minimum: 1, maximum: 2147483647)
    ]
)]
#[OA\Schema(
    schema: 'ProjectSourceChangeInput',
    type: 'object',
    required: ['expected_revision', 'expected_lifecycle_revision', 'reason', 'primary_source'],
    additionalProperties: false,
    properties: [
        new OA\Property(property: 'expected_revision', type: 'integer', minimum: 1, maximum: 2147483647),
        new OA\Property(property: 'expected_lifecycle_revision', type: 'integer', minimum: 1, maximum: 2147483647),
        new OA\Property(
            property: 'reason',
            type: 'string',
            enum: ['locator_changed', 'equivalence_changed', 'upstream_changed', 'correction']
        ),
        new OA\Property(
            property: 'primary_source',
            type: 'object',
            nullable: true,
            allOf: [new OA\Schema(ref: '#/components/schemas/ProjectSourceInput')]
        ),
        new OA\Property(
            property: 'equivalent_sources',
            type: 'array',
            maxItems: 7,
            items: new OA\Items(ref: '#/components/schemas/ProjectSourceInput')
        ),
        new OA\Property(
            property: 'upstream_source',
            type: 'object',
            nullable: true,
            allOf: [new OA\Schema(ref: '#/components/schemas/ProjectSourceInput')]
        )
    ]
)]
#[OA\Response(
    response: 'ProjectTransitionSuccess',
    description: 'Committed Project change; read current state separately before retrying an uncertain response',
    content: new OA\JsonContent(ref: '#/components/schemas/CheckoutMutationSuccess')
)]
final readonly class ProjectMutationResponder
{
    /**
     * Constructs ProjectMutationResponder
     *
     * Receives the shared JSend response factory
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Returns an acknowledgement, not an authoritative read of Project state
     */
    public function acknowledged(): ResponseInterface
    {
        return $this->responseFactory->fromEnvelope(JSendEnvelope::success(null), 200, ['Cache-Control' => 'no-store']);
    }
}
