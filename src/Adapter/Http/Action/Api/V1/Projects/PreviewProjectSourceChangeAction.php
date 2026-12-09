<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectReconciliationReadsResponder;
use App\Domain\Workspace\Project\Query\PreviewProjectSourceChange;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Query\QueryBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class PreviewProjectSourceChangeAction
 *
 * Previews normalized replacement claims under the source-change permission
 */
#[RequiresPermission('CHANGE_PROJECT_SOURCE')]
final readonly class PreviewProjectSourceChangeAction
{
    /**
     * Constructs PreviewProjectSourceChangeAction
     *
     * Receives the configured bus and Workspace admission
     */
    public function __construct(
        private QueryBus $queryBus,
        private ProjectWorkspaceAdmission $projectWorkspaceAdmission,
        private ProjectReconciliationReadsResponder $responder
    ) {
    }

    /**
     * Reports advisory conflicts without revealing other registrations or reserving any claim
     */
    #[OA\Post(
        path: '/api/v1/workspaces/{workspace_id}/projects/{project_id}/source-preview',
        operationId: 'previewProjectSourceChange',
        summary: 'Preview proposed Project source evidence and active conflicts',
        description: 'Requires CHANGE_PROJECT_SOURCE and current initial Workspace administrator scope.',
        security: [['AccessBearer' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/CheckoutProjectScope')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            ref: '#/components/schemas/ProjectSourcePreviewInput'
        )),
        responses: [
            new OA\Response(ref: '#/components/responses/ProjectSourcePreviewSuccess', response: 200),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/CheckoutProjectNotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ProjectRejected', response: 422),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    #[JsonBody]
    #[Validation(rules: [
        ['field' => 'primary_source', 'label' => 'Primary source', 'rules' => 'type[?object]'],
        ['field' => 'equivalent_sources', 'label' => 'Equivalent sources', 'rules' => 'type[array]'],
        ['field' => 'upstream_source', 'label' => 'Upstream source', 'rules' => 'type[?object]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $workspaceId = ProjectInput::workspace($request);
        $this->projectWorkspaceAdmission->require(ProjectInput::authentication($request), $workspaceId);
        $preview = $this->queryBus->fetch(new PreviewProjectSourceChange(
            $workspaceId,
            ProjectInput::project($request),
            ProjectInput::sourceChange(ProjectInput::transitionBody($request))
        ));

        return $this->responder->sourcePreview($preview);
    }
}
