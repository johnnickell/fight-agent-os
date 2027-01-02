<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Invitations;

use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

/**
 * Class IssueOrdinaryInvitationResponder
 *
 * Presents the retained ID without promising delivery
 */
#[OA\Schema(
    schema: 'OrdinaryInvitationRecorded',
    required: ['status', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(
            property: 'data',
            required: ['user_id', 'status'],
            properties: [
                new OA\Property(property: 'user_id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'status', type: 'string', enum: ['recorded'])
            ],
            type: 'object',
            additionalProperties: false
        )
    ],
    type: 'object',
    additionalProperties: false
)]
final readonly class IssueOrdinaryInvitationResponder
{
    /**
     * Constructs IssueOrdinaryInvitationResponder
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Returns the original User ID and recorded status
     */
    public function respond(UserId $userId): ResponseInterface
    {
        return $this->responseFactory->fromEnvelope(
            JSendEnvelope::success(new OrdinaryInvitationData($userId)),
            201,
            ['Cache-Control' => 'no-store']
        );
    }
}
