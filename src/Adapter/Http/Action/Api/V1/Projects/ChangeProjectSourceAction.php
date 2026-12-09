<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectMutationResponder;
use App\Domain\Workspace\Project\Command\ChangeProjectSource;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ChangeProjectSourceAction
 *
 * Admits the requested Project transition before dispatch
 */
#[RequiresPermission('CHANGE_PROJECT_SOURCE')]
final readonly class ChangeProjectSourceAction
{
    /**
     * Constructs ChangeProjectSourceAction
     *
     * Receives the configured bus and Workspace admission
     */
    public function __construct(
        private CommandBus $commandBus,
        private ProjectWorkspaceAdmission $projectWorkspaceAdmission,
        private ProjectMutationResponder $responder
    ) {
    }

    /**
     * Replaces approved Project source evidence without editing Git or Planning files
     */
    #[OA\Put(
        path: '/api/v1/workspaces/{workspace_id}/projects/{project_id}/source',
        operationId: 'changeProjectSource',
        summary: 'Change Project source evidence',
        description: 'Requires CHANGE_PROJECT_SOURCE and current initial Workspace administrator scope.',
        security: [['AccessBearer' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/CheckoutProjectScope')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            ref: '#/components/schemas/ProjectSourceChangeInput'
        )),
        responses: [
            new OA\Response(ref: '#/components/responses/ProjectTransitionSuccess', response: 200),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/CheckoutProjectNotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ProjectConflict', response: 409),
            new OA\Response(ref: '#/components/responses/ProjectRejected', response: 422),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    #[JsonBody]
    #[Validation(rules: [
        ['field' => 'expected_revision', 'label' => 'Source revision', 'rules' => 'required|type[int]'],
        ['field' => 'expected_lifecycle_revision', 'label' => 'Lifecycle revision', 'rules' => 'required|type[int]'],
        ['field' => 'primary_source', 'label' => 'Primary source', 'rules' => 'type[?object]'],
        ['field' => 'equivalent_sources', 'label' => 'Equivalent sources', 'rules' => 'type[array]'],
        ['field' => 'upstream_source', 'label' => 'Upstream source', 'rules' => 'type[?object]'],
        ['field' => 'reason', 'label' => 'Reason', 'rules' => 'required|type[string]|max_length[32]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $workspaceId = ProjectInput::workspace($request);
        $actorId = $this->projectWorkspaceAdmission->require(ProjectInput::authentication($request), $workspaceId);
        $input = ProjectInput::transitionBody($request);
        $this->commandBus->execute(new ChangeProjectSource(
            $workspaceId,
            ProjectInput::project($request),
            $actorId,
            ProjectInput::revision($input['expected_revision'] ?? null),
            ProjectInput::revision($input['expected_lifecycle_revision'] ?? null),
            ProjectInput::sourceChange($input),
            ProjectInput::sourceChangeReason($input['reason'] ?? null)
        ));

        return $this->responder->acknowledged();
    }
}
