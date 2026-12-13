<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Invitations;

use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\CredentialDeliveryAbsent;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

/**
 * Class ReadInvitationStatusResponder
 *
 * Presents the HTTP invitation delivery status contract
 */
#[OA\Schema(
    schema: 'InvitationDelivery',
    required: ['user_id', 'status', 'expires_at', 'activation_delivery_id', 'origin'],
    properties: [
        new OA\Property(property: 'user_id', type: 'string', format: 'uuid'),
        new OA\Property(
            property: 'status',
            type: 'string',
            enum: ['pending', 'claimed', 'retry_pending', 'delivered', 'permanent_failure', 'expired', 'invalidated']
        ),
        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'activation_delivery_id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'origin', type: 'string', enum: ['private_invitation', 'registration'])
    ],
    type: 'object',
    additionalProperties: false
)]
#[OA\Schema(
    schema: 'InvitationStatusSuccess',
    required: ['status', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(property: 'data', ref: '#/components/schemas/InvitationDelivery', nullable: true)
    ],
    type: 'object',
    additionalProperties: false
)]
final readonly class ReadInvitationStatusResponder
{
    /**
     * Constructs ReadInvitationStatusResponder
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Returns no provider diagnostics, credential material or inferred receipt
     */
    public function respond(InvitationDeliveryStatusView|CredentialDeliveryAbsent $status): ResponseInterface
    {
        return $this->responseFactory->fromEnvelope(
            JSendEnvelope::success(
                $status instanceof CredentialDeliveryAbsent ? null : new InvitationDeliveryData($status)
            ),
            200,
            ['Cache-Control' => 'no-store']
        );
    }
}
