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
    schema: new OA\Schema(type: 'integer', default: 0, maximum: 100000, minimum: 0)
)]
final class WayfinderParameters
{
}
