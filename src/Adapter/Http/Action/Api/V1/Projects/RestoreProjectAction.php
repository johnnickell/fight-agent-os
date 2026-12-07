<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectMutationResponder;
use App\Domain\Workspace\Project\Command\RestoreProject;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class RestoreProjectAction
 *
 * Admits the requested Project transition before dispatch
 */
#[RequiresPermission('RESTORE_PROJECTS')]
final readonly class RestoreProjectAction
{
    /**
     * Constructs RestoreProjectAction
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
     * Restores a Project without changing Git or Planning files
     */
    #[OA\Post(
        path: '/api/v1/workspaces/{workspace_id}/projects/{project_id}/restores',
        operationId: 'restoreProject',
        summary: 'Restore a Project',
        description: 'Requires RESTORE_PROJECTS and current initial Workspace administrator scope.',
        security: [['AccessBearer' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/CheckoutProjectScope')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            ref: '#/components/schemas/ProjectRestoreInput'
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
        ['field' => 'expected_revision', 'label' => 'Lifecycle revision', 'rules' => 'required|type[int]'],
        ['field' => 'expected_source_revision', 'label' => 'Source revision', 'rules' => 'required|type[int]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $workspaceId = ProjectInput::workspace($request);
        $actorId = $this->projectWorkspaceAdmission->require(ProjectInput::authentication($request), $workspaceId);
        $input = ProjectInput::transitionBody($request);
        $this->commandBus->execute(new RestoreProject(
            $workspaceId,
            ProjectInput::project($request),
            $actorId,
            ProjectInput::revision($input['expected_revision'] ?? null),
            ProjectInput::revision($input['expected_source_revision'] ?? null)
        ));

        return $this->responder->acknowledged();
    }
}
