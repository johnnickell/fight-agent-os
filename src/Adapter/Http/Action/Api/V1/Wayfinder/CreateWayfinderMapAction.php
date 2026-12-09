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
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapInputRejected;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\RuleViolation;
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
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['slug', 'destination', 'done_condition'],
            properties: [
                new OA\Property(property: 'slug', type: 'string', maxLength: 80, minLength: 1),
                new OA\Property(property: 'destination', type: 'string', maxLength: 16000, minLength: 1),
                new OA\Property(property: 'done_condition', type: 'string', maxLength: 16000, minLength: 1)
            ],
            type: 'object',
            additionalProperties: false
        )),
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
    #[Validation(rules: [
        ['field' => 'slug', 'label' => 'Slug', 'rules' => 'required|type[string]|min_length[1]|max_length[80]'],
        [
            'field' => 'destination',
            'label' => 'Destination',
            'rules' => 'required|type[string]|min_length[1]|max_length[16000]'
        ],
        [
            'field' => 'done_condition',
            'label' => 'Done condition',
            'rules' => 'required|type[string]|min_length[1]|max_length[16000]'
        ]
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$project, $actor] = $this->admission->require($request);
        /** @var array{slug: string, destination: string, done_condition: string} $input */
        $input = $request->getAttribute(JsonBody::class);
        try {
            $slug = new WayfinderMapSlug($input['slug']);
            $content = new WayfinderMapContent($input['destination'], $input['done_condition']);
        } catch (WayfinderMapInputRejected $failure) {
            throw new RuleViolation(previous: $failure);
        }
        $mapId = WayfinderMapId::generate();
        $this->commandBus->execute(new CreateWayfinderMap(
            $project->workspaceId,
            $project->id,
            $mapId,
            new PlanningActor($actor),
            $slug,
            $content
        ));

        return $this->responder->created($mapId);
    }
}
