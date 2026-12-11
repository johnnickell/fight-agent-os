<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Wayfinder;

use App\Adapter\Http\Api\V1\Wayfinder\WayfinderAdmission;
use App\Adapter\Http\Api\V1\Wayfinder\WayfinderInput;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Wayfinder\WayfinderResponder;
use App\Domain\Planning\WayfinderMap\Query\PreviewWayfinderMapCreation;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Query\QueryBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class PreviewWayfinderMapCreationAction
 */
#[RequiresPermission('CREATE_WAYFINDER_MAPS')]
final readonly class PreviewWayfinderMapCreationAction
{
    /**
     * Constructs PreviewWayfinderMapCreationAction
     */
    public function __construct(
        private QueryBus $queryBus,
        private WayfinderAdmission $admission,
        private WayfinderResponder $responder
    ) {
    }

    /**
     * Checks the active Project, slug and initial map content
     */
    #[OA\Post(
        path: WayfinderInput::MAP_PREVIEW_PATH,
        operationId: 'previewWayfinderMapCreation',
        summary: 'Check map creation eligibility without reserving the slug',
        security: [['AccessBearer' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderProject')
        ],
        requestBody: new OA\RequestBody(ref: '#/components/requestBodies/WayfinderMapCreationInput'),
        responses: [
            new OA\Response(ref: '#/components/responses/WayfinderCreationPreview', response: 200),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/WayfinderUnavailable', response: 404),
            new OA\Response(ref: '#/components/responses/WayfinderRejected', response: 422),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    #[JsonBody]
    #[Validation(rules: WayfinderInput::MAP_CREATION_RULES)]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$project] = $this->admission->require($request);
        [$slug, $content] = WayfinderInput::mapCreation($request);

        return $this->responder->preview($this->queryBus->fetch(new PreviewWayfinderMapCreation(
            $project->getWorkspaceId(),
            $project->getProjectId(),
            $slug,
            $content
        )));
    }
}
