<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\PreviewCheckoutLinkResponder;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Query\QueryBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class PreviewCheckoutLinkAction
 */
#[RequiresPermission('READ_PROJECTS')]
#[RequiresPermission('PREVIEW_PROJECT_CHECKOUTS')]
final readonly class PreviewCheckoutLinkAction
{
    /**
     * Constructs PreviewCheckoutLinkAction
     */
    public function __construct(
        private QueryBus $queryBus,
        private ProjectWorkspaceAdmission $projectWorkspaceAdmission,
        private PreviewCheckoutLinkResponder $responder
    ) {
    }

    /**
     * Returns evidence for the selected Project and offers a proposal only when the mount proves object identity
     */
    #[OA\Post(
        path: '/api/v1/workspaces/{workspace_id}/projects/{project_id}/checkout-preview',
        operationId: 'previewCheckoutLink',
        summary: 'Observe a proposed checkout without changing or linking it',
        description: 'Requires READ_PROJECTS, PREVIEW_PROJECT_CHECKOUTS and initial Workspace administrator scope.',
        security: [['AccessBearer' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(
                name: 'project_id',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                type: 'object',
                additionalProperties: false,
                required: ['host_id', 'root_locator'],
                properties: [
                    new OA\Property(property: 'host_id', type: 'string', format: 'uuid'),
                    new OA\Property(
                        property: 'root_locator',
                        description: 'Operator-approved root:NAME',
                        type: 'string',
                        maxLength: 37
                    ),
                    new OA\Property(
                        property: 'relative_path',
                        description: 'Path under the approved root, or omitted to inspect exactly the root',
                        type: 'string',
                        maxLength: 4096
                    )
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Safe evidence and, when qualified, an expiring proposal for explicit confirmation',
                content: new OA\JsonContent(ref: '#/components/schemas/CheckoutLinkPreviewSuccess')
            ),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(
                response: 404,
                description: 'Project absent in admitted scope',
                content: new OA\JsonContent(ref: '#/components/schemas/Error')
            ),
            new OA\Response(ref: '#/components/responses/ProjectRejected', response: 422),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    #[JsonBody]
    #[Validation(rules: [
        ['field' => 'host_id', 'label' => 'Host', 'rules' => 'required|type[string]|max_length[36]'],
        ['field' => 'root_locator', 'label' => 'Approved root', 'rules' => 'required|type[string]|max_length[37]'],
        ['field' => 'relative_path', 'label' => 'Relative path', 'rules' => 'type[string]|max_length[4096]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $authentication = ProjectInput::authentication($request);
        $workspaceId = ProjectInput::workspace($request);
        // Until per-Project grants exist, current initial Workspace administrator scope covers its registered Projects.
        $this->projectWorkspaceAdmission->require($authentication, $workspaceId);
        /** @var array{host_id: string, root_locator: string, relative_path?: string} $input */
        $input = $request->getAttribute(JsonBody::class);

        return $this->responder->respond($this->queryBus->fetch(new PreviewCheckoutLink(
            $workspaceId,
            ProjectInput::project($request),
            ProjectInput::host($input['host_id']),
            $input['root_locator'],
            $input['relative_path'] ?? '',
            $authentication->getUserId()
        )));
    }
}
