<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Projects;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Projects\CheckoutLinkConfirmationResponder;
use App\Domain\Workspace\Checkout\Command\ConfirmCheckoutLink;
use App\Domain\Workspace\Project\ProjectInputRejected;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ConfirmCheckoutLinkAction
 *
 * Accepts a separate authenticated decision on the exact native checkout evidence
 */
#[RequiresPermission('READ_PROJECTS')]
#[RequiresPermission('LINK_PROJECT_CHECKOUTS')]
final readonly class ConfirmCheckoutLinkAction
{
    /**
     * Constructs ConfirmCheckoutLinkAction
     */
    public function __construct(
        private CommandBus $commands,
        private ProjectWorkspaceAdmission $admission,
        private CheckoutLinkConfirmationResponder $responder
    ) {
    }

    /**
     * Records the human's approval without reserving paths or changing Git
     */
    #[OA\Post(
        path: '/api/v1'.GetCheckoutLinkConfirmationAction::PATH,
        operationId: 'confirmCheckoutLink',
        summary: 'Explicitly confirm the exact native checkout proposal',
        description: <<<'TEXT'
            Requires READ_PROJECTS, LINK_PROJECT_CHECKOUTS and initial Workspace administrator scope.
            Confirmation alone does not link the checkout, reserve paths, or write Git configuration.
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
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            type: 'object',
            additionalProperties: false,
            required: ['fingerprint'],
            properties: [new OA\Property(property: 'fingerprint', type: 'string', pattern: '^[0-9a-f]{64}$')]
        )),
        responses: [
            new OA\Response(response: 204, description: 'Consent recorded; no physical link attempted'),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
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
    #[JsonBody]
    #[Validation(rules: [
        ['field' => 'fingerprint', 'label' => 'Fingerprint', 'rules' => 'required|type[string]|max_length[64]']
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $subject = ProjectInput::checkoutConfirmation($request, $this->admission);
        /** @var array{fingerprint: string} $body */
        $body = $request->getAttribute(JsonBody::class);
        if (preg_match('/\A[a-f0-9]{64}\z/', $body['fingerprint']) !== 1) {
            throw new ProjectInputRejected();
        }
        $this->commands->execute(new ConfirmCheckoutLink($subject, $body['fingerprint']));

        return $this->responder->confirmed();
    }
}
