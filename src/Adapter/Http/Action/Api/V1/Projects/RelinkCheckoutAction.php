<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectMutationResponder;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\Command\RelinkCheckout;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class RelinkCheckoutAction
 *
 * Admits the independently permissioned reconciliation interaction
 */
#[RequiresPermission('RELINK_PROJECT_CHECKOUTS')]
final readonly class RelinkCheckoutAction
{
    /**
     * Constructs RelinkCheckoutAction
     *
     * Receives the shared bus and current scope admission
     */
    public function __construct(
        private CommandBus $commandBus,
        private ProjectWorkspaceAdmission $projectWorkspaceAdmission,
        private ProjectMutationResponder $responder
    ) {
    }

    /**
     * Records explicit consent for a checkout move, remount or replacement without changing Git
     */
    #[OA\Post(
        path: '/api/v1/workspaces/{workspace_id}/projects/{project_id}/checkout-relinks',
        operationId: 'relinkCheckout',
        summary: 'Confirm a Project checkout move, remount or replacement',
        description: 'Requires RELINK_PROJECT_CHECKOUTS and initial Workspace administrator scope.',
        security: [['AccessBearer' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/CheckoutProjectScope')],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/CheckoutRelinkInput')
        ),
        responses: [
            new OA\Response(ref: '#/components/responses/ProjectTransitionSuccess', response: 200),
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
        ['field' => 'host_id', 'label' => 'Host', 'rules' => 'required|type[string]|max_length[36]'],
        ['field' => 'root_locator', 'label' => 'Approved root', 'rules' => 'required|type[string]|max_length[37]'],
        ['field' => 'relative_path', 'label' => 'Relative path', 'rules' => 'type[string]|max_length[4096]'],
        ['field' => 'worktree_id', 'label' => 'Existing Worktree', 'rules' => 'required|type[string]|max_length[36]'],
        ['field' => 'expected_revision', 'label' => 'Checkout revision', 'rules' => 'required|type[int]'],
        ['field' => 'confirmation', 'label' => 'Confirmation', 'rules' => 'required|type[string]|max_length[76]'],
        ['field' => 'confirm', 'label' => 'Confirm relink', 'rules' => 'required|type[bool]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $workspaceId = ProjectInput::workspace($request);
        $actorId = $this->projectWorkspaceAdmission->require(ProjectInput::authentication($request), $workspaceId);
        /** @var array{host_id: string, root_locator: string, relative_path?: string, worktree_id: string,
         * confirmation: string, expected_revision: int, confirm: bool} $input */
        $input = $request->getAttribute(JsonBody::class);

        if (!$input['confirm']) {
            throw new ProjectInputRejected();
        }
        $this->commandBus->execute(new RelinkCheckout(
            $workspaceId,
            ProjectInput::project($request),
            ProjectInput::host($input['host_id']),
            ProjectInput::worktree($input['worktree_id']),
            $actorId,
            $input['root_locator'],
            $input['relative_path'] ?? '',
            $input['confirmation'],
            ProjectInput::revision($input['expected_revision']),
            CheckoutId::generate(),
            WorktreeId::generate()
        ));

        return $this->responder->acknowledged();
    }
}
