<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\CheckoutMatchResponder;
use App\Domain\Workspace\Checkout\Query\ExplainCheckoutMatch;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Query\QueryBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ExplainCheckoutMatchAction
 *
 * Admits the independently permissioned reconciliation interaction
 */
#[RequiresPermission('EXPLAIN_CHECKOUT_MATCH')]
final readonly class ExplainCheckoutMatchAction
{
    /**
     * Constructs ExplainCheckoutMatchAction
     *
     * Receives the shared bus and current scope admission
     */
    public function __construct(
        private QueryBus $queryBus,
        private ProjectWorkspaceAdmission $projectWorkspaceAdmission,
        private CheckoutMatchResponder $responder
    ) {
    }

    /**
     * Returns the match for an approved Git location without changing Git
     */
    #[OA\Post(
        path: '/api/v1/workspaces/{workspace_id}/projects/{project_id}/checkout-match',
        operationId: 'explainCheckoutMatch',
        summary: 'Explain the match for an approved Git location',
        description: 'Requires EXPLAIN_CHECKOUT_MATCH and current initial Workspace administrator scope.',
        security: [['AccessBearer' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/CheckoutProjectScope')],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/CheckoutMatchInput')
        ),
        responses: [
            new OA\Response(ref: '#/components/responses/CheckoutMatchSuccess', response: 200),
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
        ['field' => 'worktree_id', 'label' => 'Existing Worktree', 'rules' => 'type[string]|max_length[36]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $workspaceId = ProjectInput::workspace($request);
        $actorId = $this->projectWorkspaceAdmission->require(ProjectInput::authentication($request), $workspaceId);
        /** @var array{host_id: string, root_locator: string, relative_path?: string, worktree_id?: string} $input */
        $input = $request->getAttribute(JsonBody::class);

        return $this->responder->respond($this->queryBus->fetch(new ExplainCheckoutMatch(
            $workspaceId,
            ProjectInput::project($request),
            ProjectInput::host($input['host_id']),
            $input['root_locator'],
            $input['relative_path'] ?? '',
            $actorId,
            isset($input['worktree_id']) ? ProjectInput::worktree($input['worktree_id']) : null
        )));
    }
}
