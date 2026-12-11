<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Wayfinder;

use App\Adapter\Http\Api\V1\Wayfinder\WayfinderAdmission;
use App\Adapter\Http\Api\V1\Wayfinder\WayfinderInput;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Wayfinder\WayfinderResponder;
use App\Domain\Planning\WayfinderTicket\Query\PreviewWayfinderTicketCreation;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Query\QueryBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class PreviewWayfinderTicketCreationAction
 */
#[RequiresPermission('CREATE_WAYFINDER_TICKETS')]
final readonly class PreviewWayfinderTicketCreationAction
{
    /**
     * Constructs PreviewWayfinderTicketCreationAction
     */
    public function __construct(
        private QueryBus $queryBus,
        private WayfinderAdmission $admission,
        private WayfinderResponder $responder
    ) {
    }

    /**
     * Checks the active same-Project parent, allocator capacity and initial content
     */
    #[OA\Post(
        path: WayfinderInput::TICKET_PREVIEW_PATH,
        operationId: 'previewWayfinderTicketCreation',
        summary: 'Check ticket creation eligibility without allocating a WF reference',
        security: [['AccessBearer' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderProject'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderMapId')
        ],
        requestBody: new OA\RequestBody(ref: '#/components/requestBodies/WayfinderTicketCreationInput'),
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
    #[Validation(rules: WayfinderInput::TICKET_CREATION_RULES)]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$project] = $this->admission->require($request);

        return $this->responder->preview($this->queryBus->fetch(new PreviewWayfinderTicketCreation(
            $project->getWorkspaceId(),
            $project->getProjectId(),
            WayfinderInput::mapId($request),
            WayfinderInput::ticketCreation($request)
        )));
    }
}
