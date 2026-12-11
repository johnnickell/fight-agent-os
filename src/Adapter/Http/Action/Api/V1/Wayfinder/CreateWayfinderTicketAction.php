<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Wayfinder;

use App\Adapter\Http\Api\V1\Wayfinder\WayfinderAdmission;
use App\Adapter\Http\Api\V1\Wayfinder\WayfinderInput;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Wayfinder\WayfinderResponder;
use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderTicket\Command\CreateWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class CreateWayfinderTicketAction
 */
#[RequiresPermission('CREATE_WAYFINDER_TICKETS')]
final readonly class CreateWayfinderTicketAction
{
    /**
     * Constructs CreateWayfinderTicketAction
     */
    public function __construct(
        private CommandBus $commandBus,
        private WayfinderAdmission $admission,
        private WayfinderResponder $responder
    ) {
    }

    /**
     * Creates a ticket under an active map without accepting a client reference
     */
    #[OA\Post(
        path: WayfinderInput::TICKETS_PATH,
        operationId: 'createWayfinderTicket',
        summary: 'Create a ticket under an active Wayfinder map',
        security: [['AccessBearer' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderProject'),
            new OA\Parameter(ref: '#/components/parameters/WayfinderMapId')
        ],
        requestBody: new OA\RequestBody(ref: '#/components/requestBodies/WayfinderTicketCreationInput'),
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
    #[Validation(rules: WayfinderInput::TICKET_CREATION_RULES)]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$project, $actor] = $this->admission->require($request);
        $content = WayfinderInput::ticketCreation($request);
        $ticketId = WayfinderTicketId::generate();
        $this->commandBus->execute(new CreateWayfinderTicket(
            $project->getWorkspaceId(),
            $project->getProjectId(),
            WayfinderInput::mapId($request),
            $ticketId,
            new PlanningActor($actor),
            $content,
            requestCorrelationId: WayfinderInput::requestCorrelationId($request)
        ));

        return $this->responder->created($ticketId);
    }
}
