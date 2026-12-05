<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\CheckoutLinkConfirmationResponder;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkConfirmation;
use Fight\Common\Application\Messaging\Query\QueryBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class GetCheckoutLinkConfirmationAction
 *
 * Retrieves the exact native checkout proposal for the original authorized human
 */
#[RequiresPermission('READ_PROJECTS')]
#[RequiresPermission('LINK_PROJECT_CHECKOUTS')]
final readonly class GetCheckoutLinkConfirmationAction
{
    public const string PATH = '/workspaces/{workspace_id}/projects/{project_id}/checkout-confirmations/{operation_id}';

    /**
     * Constructs GetCheckoutLinkConfirmationAction
     */
    public function __construct(
        private QueryBus $queries,
        private ProjectWorkspaceAdmission $admission,
        private CheckoutLinkConfirmationResponder $responder
    ) {
    }

    /**
     * Returns safe retained evidence and the fingerprint the human must confirm
     */
    #[OA\Get(
        path: '/api/v1'.self::PATH,
        operationId: 'getCheckoutLinkConfirmation',
        summary: 'Read exact signed native evidence before deciding whether to link',
        description: <<<'TEXT'
            Requires READ_PROJECTS, LINK_PROJECT_CHECKOUTS and initial Workspace administrator scope.
            Only the original human can read the proposal. No physical link will start from this route.
            TEXT,
        security: [['AccessBearer' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/WorkspaceScope'),
            new OA\Parameter(
                name: 'project_id',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            ),
            new OA\Parameter(
                name: 'operation_id',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Safe native proposal and its confirmation state',
                content: new OA\JsonContent(ref: '#/components/schemas/CheckoutLinkConfirmationSuccess')
            ),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(
                response: 404,
                description: 'No proposal visible in this scope',
                content: new OA\JsonContent(ref: '#/components/schemas/Error')
            ),
            new OA\Response(
                response: 409,
                description: 'Proposal expired or the evidence no longer matches',
                content: new OA\JsonContent(ref: '#/components/schemas/Error')
            ),
            new OA\Response(ref: '#/components/responses/ProjectRejected', response: 422),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $subject = ProjectInput::checkoutConfirmation($request, $this->admission);

        return $this->responder->show($this->queries->fetch(new GetCheckoutLinkConfirmation($subject)));
    }
}
