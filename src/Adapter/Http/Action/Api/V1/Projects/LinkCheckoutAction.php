<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectCheckoutsResponder;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class LinkCheckoutAction
 *
 * Admits a human's explicit confirmation for a database-only link
 */
#[RequiresPermission('LINK_PROJECT_CHECKOUTS')]
final readonly class LinkCheckoutAction
{
    /**
     * Constructs LinkCheckoutAction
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
     * Creates a database link for the explicitly confirmed location
     */
    #[OA\Post(
        path: '/api/v1/workspaces/{workspace_id}/projects/{project_id}/checkouts',
        operationId: 'linkProjectCheckout',
        summary: 'Confirm and link the selected checkout and worktree',
        description: 'Requires LINK_PROJECT_CHECKOUTS and initial Workspace administrator scope.',
        security: [['AccessBearer' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/CheckoutProjectScope')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            type: 'object',
            additionalProperties: false,
            required: ['host_id', 'root_locator', 'confirmation', 'confirm'],
            properties: [
                new OA\Property(property: 'host_id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'root_locator', type: 'string', maxLength: 37),
                new OA\Property(property: 'relative_path', type: 'string', maxLength: 4096),
                new OA\Property(property: 'confirmation', type: 'string', maxLength: 76),
                new OA\Property(property: 'confirm', type: 'boolean', enum: [true])
            ]
        )),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Link committed',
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
        ['field' => 'host_id', 'label' => 'Host', 'rules' => 'required|type[string]|max_length[36]'],
        ['field' => 'root_locator', 'label' => 'Approved root', 'rules' => 'required|type[string]|max_length[37]'],
        ['field' => 'relative_path', 'label' => 'Relative path', 'rules' => 'type[string]|max_length[4096]'],
        ['field' => 'confirmation', 'label' => 'Proposal', 'rules' => 'required|type[string]|max_length[76]'],
        ['field' => 'confirm', 'label' => 'Confirmation', 'rules' => 'required|type[bool]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $authentication = ProjectInput::authentication($request);
        $workspaceId = ProjectInput::workspace($request);
        $this->projectWorkspaceAdmission->require($authentication, $workspaceId);
        /**
         * @var array{host_id: string, root_locator: string, relative_path?: string,
         *            confirmation: string, confirm: bool} $input
         */
        $input = $request->getAttribute(JsonBody::class);
        if (!$input['confirm']) {
            throw new ProjectInputRejected();
        }
        $this->commandBus->execute(new LinkCheckout(
            $workspaceId,
            ProjectInput::project($request),
            ProjectInput::host($input['host_id']),
            CheckoutId::generate(),
            WorktreeId::generate(),
            $authentication->getUserId(),
            $input['root_locator'],
            $input['relative_path'] ?? '',
            $input['confirmation']
        ));

        return $this->responder->acknowledged();
    }
}
