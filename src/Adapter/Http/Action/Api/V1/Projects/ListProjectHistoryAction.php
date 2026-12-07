<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\QueryString;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectReconciliationReadsResponder;
use App\Domain\Workspace\Project\Query\ListProjectHistory;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Query\QueryBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ListProjectHistoryAction
 *
 * Lists safe, retained Project source and lifecycle facts
 */
#[RequiresPermission('READ_PROJECTS')]
final readonly class ListProjectHistoryAction
{
    /**
     * Constructs ListProjectHistoryAction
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
     * Returns a scoped page even when the Project is archived
     */
    #[OA\Get(
        path: '/api/v1/workspaces/{workspace_id}/projects/{project_id}/history',
        operationId: 'listProjectHistory',
        summary: 'List recorded Project source and lifecycle transitions',
        description: <<<'TEXT'
            Requires READ_PROJECTS and current initial Workspace administrator scope.
            Most recent entries first; separate page requests do not share a snapshot.
            TEXT,
        security: [['AccessBearer' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(ref: '#/components/parameters/CheckoutProjectScope'),
            new OA\Parameter(name: 'offset', in: 'query', schema: new OA\Schema(
                type: 'integer',
                minimum: 0,
                maximum: 100000,
                default: 0
            )),
            new OA\Parameter(name: 'limit', in: 'query', schema: new OA\Schema(
                type: 'integer',
                minimum: 1,
                maximum: 100,
                default: 25
            ))
        ],
        responses: [
            new OA\Response(ref: '#/components/responses/ProjectHistorySuccess', response: 200),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/CheckoutProjectNotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ProjectRejected', response: 422),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    #[QueryString]
    #[Validation(rules: [
        ['field' => 'offset', 'label' => 'Offset', 'rules' => 'digits|min_number[0]|max_number[100000]'],
        ['field' => 'limit', 'label' => 'Limit', 'rules' => 'digits|min_number[1]|max_number[100]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{offset?: string, limit?: string} $input */
        $input = $request->getAttribute(QueryString::class);
        $workspaceId = ProjectInput::workspace($request);
        $this->projectWorkspaceAdmission->require(ProjectInput::authentication($request), $workspaceId);
        $page = $this->queryBus->fetch(new ListProjectHistory(
            $workspaceId,
            ProjectInput::project($request),
            (int) ($input['offset'] ?? '0'),
            (int) ($input['limit'] ?? '25')
        ));

        return $this->responder->history($page);
    }
}
