<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Invitations;

use App\Adapter\Http\Api\Invitation\InvitationOperation;
use App\Adapter\Http\Api\Invitation\InvitationRateLimiter;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Invitations\IssueOrdinaryInvitationResponder;
use App\Application\Invitation\Failure\IncompleteInvitation;
use App\Application\Invitation\View\InvitationIssuanceView;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContext;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\Exception\DuplicateEmailException;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Class IssueOrdinaryInvitationAction
 *
 * Issues one email-only invitation through the atomic package command
 */
#[RequiresPermission('INVITE_USERS')]
final readonly class IssueOrdinaryInvitationAction
{
    /**
     * Constructs IssueOrdinaryInvitationAction
     */
    public function __construct(
        private InvitationRateLimiter $invitationRateLimiter,
        private CommandBus $commandBus,
        private IssueOrdinaryInvitationResponder $responder
    ) {
    }

    /**
     * Records an ordinary invitation without delivery readback
     */
    #[OA\Post(
        path: '/api/v1/invitations',
        operationId: 'issueInvitation',
        summary: 'Issue an ordinary invitation with managed ROLE_USER',
        description: <<<'TEXT'
            Requires INVITE_USERS. Actor/action fixed-window limits default to 10 issuances per 60 seconds.
            A lost response is uncertain even without a User ID; seek authorized assistance and do not resubmit.
            TEXT,
        security: [['AccessBearer' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['email'],
            properties: [new OA\Property(
                property: 'email',
                type: 'string',
                format: 'email',
                maxLength: 254,
                minLength: 3
            )],
            type: 'object',
            additionalProperties: false
        )),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Invitation recorded; not proof of delivery or inbox receipt',
                content: new OA\JsonContent(ref: '#/components/schemas/OrdinaryInvitationRecorded')
            ),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(
                response: 409,
                description: 'Canonical email already claimed',
                content: new OA\JsonContent(ref: '#/components/schemas/Error')
            ),
            new OA\Response(ref: '#/components/responses/InvitationThrottled', response: 429),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500),
            new OA\Response(
                response: 503,
                description: 'Uncertain outcome with original User ID. Inspect only with READ_USERS or trusted help.',
                content: new OA\JsonContent(ref: '#/components/schemas/InvitationIncomplete')
            )
        ]
    )]
    #[JsonBody]
    #[Validation(rules: [[
        'field' => 'email',
        'label' => 'Email',
        'rules' => 'required|type[string]|min_length[3]|max_length[254]|email'
    ]])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $authentication = $request->getAttribute(AuthenticationContext::class);
        if (!$authentication instanceof AuthenticationContext) {
            throw new AuthenticationRequired();
        }
        /** @var array{email: string} $input */
        $input = $request->getAttribute(JsonBody::class);
        $actorId = $authentication->getUserId();
        $this->invitationRateLimiter->consume($actorId, InvitationOperation::ISSUE);
        $email = EmailAddress::fromString(EmailAddress::fromString($input['email'])->canonical());
        $userId = UserId::generate();
        try {
            $this->commandBus->execute(new InvitePendingUser($actorId, $userId, $email));
        } catch (Throwable $failure) {
            if ($failure instanceof StateConflict && $failure->getPrevious() instanceof DuplicateEmailException) {
                throw new StateConflict();
            }
            throw new IncompleteInvitation(new InvitationIssuanceView($userId, 'unknown', false, null));
        }

        return $this->responder->respond($userId);
    }
}
