<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Wayfinder;

use App\Adapter\Http\Api\V1\Wayfinder\WayfinderAdmission;
use App\Adapter\Http\Api\V1\Wayfinder\WayfinderInput;
use App\Adapter\Http\Attribute\QueryString;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Wayfinder\WayfinderResponder;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Query\QueryBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class GetWayfinderMapAction
 */
#[RequiresPermission('READ_WAYFINDER')]
final readonly class GetWayfinderMapAction
{
    /**
     * Constructs GetWayfinderMapAction
     */
    public function __construct(
        private QueryBus $queryBus,
        private WayfinderAdmission $admission,
        private WayfinderResponder $responder
    ) {
    }

    /**
     * Reads current map details, immediate child hierarchy and semantic history
     */
    #[OA\Get(
        path: WayfinderInput::MAP_PATH,
        operationId: 'getWayfinderMap',
        summary: 'Inspect a Wayfinder map, its tickets and history',
        security: [['AccessBearer' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderProject'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderMapId'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderPage'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderPerPage'),
            new OA\Parameter(
                name: 'sort',
                in: 'query',
                schema: new OA\Schema(type: 'string', enum: ['ID', 'Reference'], default: 'Reference')
            ),
            new OA\Parameter(ref: '#/components/parameters/CatalogOrder')
        ],
        responses: [
            new OA\Response(response: 200, description: 'Map detail and hierarchy', content: new OA\JsonContent(
                required: ['status', 'data'],
                properties: [
                    new OA\Property(property: 'status', type: 'string', enum: ['success']),
                    new OA\Property(property: 'data', ref: '#/components/schemas/WayfinderMapData')
                ],
                type: 'object',
                additionalProperties: false
            )),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/WayfinderUnavailable', response: 404),
            new OA\Response(ref: '#/components/responses/WayfinderRejected', response: 422),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    #[QueryString]
    #[Validation(rules: [
        ...WayfinderInput::PAGE_RULES,
        ['field' => 'sort', 'label' => 'Sort', 'rules' => 'in_list[ID,Reference]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$project] = $this->admission->require($request);

        return $this->responder->map($this->queryBus->fetch(new GetWayfinderMap(
            $project->getWorkspaceId(),
            $project->getProjectId(),
            WayfinderInput::mapId($request),
            WayfinderInput::pagination($request, 'Reference')
        )));
    }
}
