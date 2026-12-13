<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Sessions;

use App\Adapter\Http\Api\Failure\CurrentSessionRevocation;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\RuleViolation;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Class SessionRevocationResponder
 *
 * Collapses unsafe target outcomes without copying package or persistence diagnostics
 */
#[OA\Schema(
    schema: 'SessionRevocationSuccess',
    required: ['status', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(property: 'data', type: 'object', nullable: true, enum: [null])
    ],
    type: 'object',
    additionalProperties: false
)]
#[OA\Schema(
    schema: 'CurrentSessionRevocationConflict',
    required: ['status', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['fail']),
        new OA\Property(property: 'data', required: ['message', 'intent'], properties: [
            new OA\Property(property: 'message', type: 'string', enum: ['Use Logout for the current session.']),
            new OA\Property(property: 'intent', type: 'string', enum: ['use_logout'])
        ], type: 'object', additionalProperties: false)
    ],
    type: 'object',
    additionalProperties: false
)]
final readonly class SessionRevocationResponder
{
    /**
     * Constructs SessionRevocationResponder
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Maps only observed commit or allowlisted conflicts and leaves unexpected failures sanitized upstream
     *
     * @param callable(): void $operation
     */
    public function respond(callable $operation): ResponseInterface
    {
        try {
            $operation();
        } catch (Throwable $failure) {
            // Access Control exposes these refusals through shared exception classes.
            // Keep the match narrow so, for example, an entry permission denial remains 403.
            $refusal = [$failure::class, $failure->getMessage()];
            $currentSession = [
                RuleViolation::class,
                'The current refresh session cannot be revoked through self-service session management.'
            ];
            if ($refusal === $currentSession) {
                throw new CurrentSessionRevocation(previous: $failure);
            }
            $conflicts = [
                [ResourceNotFound::class, 'The refresh session is not authoritative.'],
                [PermissionDenied::class, 'Session administration rejected.'],
                [InvalidInput::class, 'Administrative session revocation requires a reason.']
            ];
            if (in_array($refusal, $conflicts, true)) {
                throw new StateConflict(previous: $failure);
            }

            throw $failure;
        }

        return $this->responseFactory->fromEnvelope(JSendEnvelope::success(), 200, ['Cache-Control' => 'no-store']);
    }
}
