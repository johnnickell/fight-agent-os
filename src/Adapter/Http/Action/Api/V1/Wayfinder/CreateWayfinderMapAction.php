<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Wayfinder;

use App\Adapter\Http\Api\V1\Wayfinder\WayfinderAdmission;
use App\Adapter\Http\Api\V1\Wayfinder\WayfinderInput;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Wayfinder\WayfinderResponder;
use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderMap\Command\CreateWayfinderMap;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class CreateWayfinderMapAction
 */
#[RequiresPermission('CREATE_WAYFINDER_MAPS')]
final readonly class CreateWayfinderMapAction
{
    /**
     * Constructs CreateWayfinderMapAction
     */
    public function __construct(
        private CommandBus $commandBus,
        private WayfinderAdmission $admission,
        private WayfinderResponder $responder
    ) {
    }

    /**
     * Creates a map and acknowledges its entry-generated identity after dispatch
     */
    #[OA\Post(
        path: WayfinderInput::MAPS_PATH,
        operationId: 'createWayfinderMap',
        summary: 'Create a Wayfinder map in an active Project',
        security: [['AccessBearer' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderProject')
        ],
        requestBody: new OA\RequestBody(ref: '#/components/requestBodies/WayfinderMapCreationInput'),
        responses: [
            new OA\Response(ref: '#/components/responses/WayfinderCreated', response: 201),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/WayfinderUnavailable', response: 404),
            new OA\Response(ref: '#/components/responses/WayfinderConflict', response: 409),
            new OA\Response(ref: '#/components/responses/WayfinderRejected', response: 422),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    #[JsonBody]
    #[Validation(rules: WayfinderInput::MAP_CREATION_RULES)]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$project, $actor] = $this->admission->require($request);
        [$slug, $content] = WayfinderInput::mapCreation($request);
        $mapId = WayfinderMapId::generate();
        $this->commandBus->execute(new CreateWayfinderMap(
            $project->getWorkspaceId(),
            $project->getProjectId(),
            $mapId,
            new PlanningActor($actor),
            $slug,
            $content,
            requestCorrelationId: WayfinderInput::requestCorrelationId($request)
        ));

        return $this->responder->created($mapId);
    }
}
