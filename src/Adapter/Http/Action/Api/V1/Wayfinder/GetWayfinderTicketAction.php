<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Wayfinder;

use App\Adapter\Http\Api\V1\Wayfinder\WayfinderAdmission;
use App\Adapter\Http\Api\V1\Wayfinder\WayfinderInput;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Wayfinder\WayfinderResponder;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;
use Fight\Common\Application\Messaging\Query\QueryBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class GetWayfinderTicketAction
 */
#[RequiresPermission('READ_WAYFINDER')]
final readonly class GetWayfinderTicketAction
{
    /**
     * Constructs GetWayfinderTicketAction
     */
    public function __construct(
        private QueryBus $queryBus,
        private WayfinderAdmission $admission,
        private WayfinderResponder $responder
    ) {
    }

    /**
     * Reads the current ticket, immutable reference and semantic history
     */
    #[OA\Get(
        path: WayfinderInput::TICKET_PATH,
        operationId: 'getWayfinderTicket',
        summary: 'Inspect a Wayfinder ticket and history',
        security: [['AccessBearer' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderProject'),
            new OA\Parameter(
                name: 'ticket_id',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            )
        ],
        responses: [
            new OA\Response(response: 200, description: 'Wayfinder ticket detail', content: new OA\JsonContent(
                required: ['status', 'data'],
                properties: [
                    new OA\Property(property: 'status', type: 'string', enum: ['success']),
                    new OA\Property(property: 'data', ref: '#/components/schemas/WayfinderTicketData')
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
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$project] = $this->admission->require($request);

        return $this->responder->ticket($this->queryBus->fetch(new GetWayfinderTicket(
            $project->getWorkspaceId(),
            $project->getProjectId(),
            WayfinderInput::ticketId($request)
        )));
    }
}
