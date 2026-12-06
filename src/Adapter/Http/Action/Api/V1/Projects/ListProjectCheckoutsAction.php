<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectCheckoutsResponder;
use App\Domain\Workspace\Checkout\Query\ListProjectCheckouts;
use Fight\Common\Application\Messaging\Query\QueryBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ListProjectCheckoutsAction
 *
 * Admits independent reads of a Project's physical links
 */
#[RequiresPermission('READ_PROJECTS')]
#[RequiresPermission('READ_PROJECT_CHECKOUTS')]
#[OA\Parameter(
    parameter: 'CheckoutProjectScope',
    name: 'project_id',
    in: 'path',
    required: true,
    schema: new OA\Schema(type: 'string', format: 'uuid')
)]
#[OA\Response(
    response: 'CheckoutProjectNotFound',
    description: 'Project or Worktree absent in admitted scope',
    content: new OA\JsonContent(ref: '#/components/schemas/Error')
)]
#[OA\Response(
    response: 'CheckoutConflict',
    description: 'Stale proposal or revision, conflicting claim, or unavailable Worktree',
    content: new OA\JsonContent(ref: '#/components/schemas/Error')
)]
final readonly class ListProjectCheckoutsAction
{
    /**
     * Constructs ListProjectCheckoutsAction
     *
     * Receives the shared query bus and scope admission
     */
    public function __construct(
        private QueryBus $queryBus,
        private ProjectWorkspaceAdmission $projectWorkspaceAdmission,
        private ProjectCheckoutsResponder $responder
    ) {
    }

    /**
     * Lists safe current observations and designation through the approved mount
     */
    #[OA\Get(
        path: '/api/v1/workspaces/{workspace_id}/projects/{project_id}/checkouts',
        operationId: 'listProjectCheckouts',
        summary: 'List confirmed Checkout and Worktree links',
        description: 'Requires READ_PROJECTS, READ_PROJECT_CHECKOUTS and initial Workspace administrator scope.',
        security: [['AccessBearer' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/CheckoutProjectScope')],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Current links and observations',
                content: new OA\JsonContent(ref: '#/components/schemas/ProjectCheckoutsSuccess')
            ),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/CheckoutProjectNotFound', response: 404),
            new OA\Response(ref: '#/components/responses/CheckoutConflict', response: 409),
            new OA\Response(ref: '#/components/responses/ProjectRejected', response: 422),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $workspaceId = ProjectInput::workspace($request);
        $this->projectWorkspaceAdmission->require(ProjectInput::authentication($request), $workspaceId);

        return $this->responder->respond($this->queryBus->fetch(new ListProjectCheckouts(
            $workspaceId,
            ProjectInput::project($request)
        )));
    }
}
