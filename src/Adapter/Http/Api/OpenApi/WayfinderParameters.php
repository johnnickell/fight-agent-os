<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Class WayfinderParameters
 */
#[OA\Parameter(
    parameter: 'WayfinderProject',
    name: 'project_id',
    in: 'path',
    required: true,
    schema: new OA\Schema(type: 'string', format: 'uuid')
)]
#[OA\Parameter(
    parameter: 'WayfinderMapId',
    name: 'map_id',
    in: 'path',
    required: true,
    schema: new OA\Schema(type: 'string', format: 'uuid')
)]
#[OA\Parameter(
    parameter: 'WayfinderOffset',
    name: 'offset',
    in: 'query',
    schema: new OA\Schema(type: 'integer', format: 'int64', default: 0, minimum: 0)
)]
#[OA\RequestBody(request: 'WayfinderMapCreationInput', required: true, content: new OA\JsonContent(
    required: ['slug', 'destination', 'done_condition'],
    properties: [
        new OA\Property(property: 'slug', type: 'string', maxLength: 80, minLength: 1),
        new OA\Property(property: 'destination', type: 'string', maxLength: 16000, minLength: 1),
        new OA\Property(property: 'done_condition', type: 'string', maxLength: 16000, minLength: 1)
    ],
    type: 'object',
    additionalProperties: false
))]
#[OA\RequestBody(request: 'WayfinderTicketCreationInput', required: true, content: new OA\JsonContent(
    required: ['question', 'boundary'],
    properties: [
        new OA\Property(property: 'question', type: 'string', maxLength: 16000, minLength: 1),
        new OA\Property(property: 'boundary', type: 'string', maxLength: 16000, minLength: 1)
    ],
    type: 'object',
    additionalProperties: false
))]
final class WayfinderParameters
{
}
