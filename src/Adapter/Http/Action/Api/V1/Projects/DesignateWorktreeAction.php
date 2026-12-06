<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectCheckoutsResponder;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Worktree\Command\DesignateWorktree;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class DesignateWorktreeAction
 *
 * Admits a revision-bound choice of the ordinary Dashboard Worktree
 */
#[RequiresPermission('DESIGNATE_PROJECT_WORKTREES')]
final readonly class DesignateWorktreeAction
{
    /**
     * Constructs DesignateWorktreeAction
     *
     * Receives the shared bus and scope admission
     */
    public function __construct(
        private CommandBus $commandBus,
        private ProjectWorkspaceAdmission $projectWorkspaceAdmission,
        private ProjectCheckoutsResponder $responder
    ) {
    }

    /**
     * Changes the Dashboard selection, not the branch or working files
     */
    #[OA\Put(
        path: '/api/v1/workspaces/{workspace_id}/projects/{project_id}/designated-worktree',
        operationId: 'designateProjectWorktree',
        summary: 'Designate an available linked Worktree',
        description: 'Requires DESIGNATE_PROJECT_WORKTREES and initial Workspace administrator scope.',
        security: [['AccessBearer' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/CheckoutProjectScope')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            type: 'object',
            additionalProperties: false,
            required: ['worktree_id', 'expected_revision'],
            properties: [
                new OA\Property(property: 'worktree_id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'expected_revision', type: 'integer', minimum: 1, maximum: 2147483647)
            ]
        )),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Designation committed',
                content: new OA\JsonContent(ref: '#/components/schemas/CheckoutMutationSuccess')
            ),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/CheckoutProjectNotFound', response: 404),
            new OA\Response(ref: '#/components/responses/CheckoutConflict', response: 409),
            new OA\Response(ref: '#/components/responses/ProjectRejected', response: 422),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    #[JsonBody]
    #[Validation(rules: [
        ['field' => 'worktree_id', 'label' => 'Worktree', 'rules' => 'required|type[string]|max_length[36]'],
        ['field' => 'expected_revision', 'label' => 'Checkout revision', 'rules' => 'required|type[int]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $authentication = ProjectInput::authentication($request);
        $workspaceId = ProjectInput::workspace($request);
        $this->projectWorkspaceAdmission->require($authentication, $workspaceId);
        /** @var array{worktree_id: string, expected_revision: int} $input */
        $input = $request->getAttribute(JsonBody::class);
        if ($input['expected_revision'] < 1 || $input['expected_revision'] > 2147483647) {
            throw new ProjectInputRejected();
        }
        $this->commandBus->execute(new DesignateWorktree(
            $workspaceId,
            ProjectInput::project($request),
            ProjectInput::worktree($input['worktree_id']),
            $authentication->getUserId(),
            $input['expected_revision']
        ));

        return $this->responder->acknowledged();
    }
}
