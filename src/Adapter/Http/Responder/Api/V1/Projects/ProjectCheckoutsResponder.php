<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Projects;

use App\Application\Workspace\Checkout\View\CheckoutLinkChange;
use App\Application\Workspace\Checkout\View\ProjectCheckoutsView;
use App\Application\Workspace\Worktree\View\ProjectWorktreeView;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Fight\Common\Domain\Type\Arrayable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

/**
 * Class ProjectCheckoutsResponder
 *
 * Presents only admitted physical link facts or a void command acknowledgement
 */
#[OA\Schema(
    schema: 'ProjectCheckoutsSuccess',
    type: 'object',
    required: ['status', 'data'],
    additionalProperties: false,
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(
            property: 'data',
            type: 'object',
            required: ['revision', 'worktrees', 'recent_history'],
            additionalProperties: false,
            properties: [
            new OA\Property(property: 'revision', type: 'integer', minimum: 1),
            new OA\Property(property: 'recent_history', type: 'array', maxItems: 25, items: new OA\Items(
                type: 'object',
                additionalProperties: false,
                required: [
                    'checkout_id', 'worktree_id', 'actor_id', 'action', 'occurred_at', 'root_locator', 'relative_path'
                ],
                properties: [
                    new OA\Property(property: 'checkout_id', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'worktree_id', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'actor_id', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'action', type: 'string'),
                    new OA\Property(property: 'occurred_at', type: 'string', format: 'date-time'),
                    new OA\Property(property: 'root_locator', type: 'string', nullable: true),
                    new OA\Property(property: 'relative_path', type: 'string', nullable: true)
                ]
            )),
            new OA\Property(property: 'worktrees', type: 'array', items: new OA\Items(
                type: 'object',
                additionalProperties: false,
                required: ['checkout_id', 'worktree_id', 'host_id', 'root_locator', 'relative_path',
                    'availability', 'superseded', 'designated', 'head_kind', 'branch'],
                properties: [
                    new OA\Property(property: 'checkout_id', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'worktree_id', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'host_id', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'root_locator', type: 'string'),
                    new OA\Property(property: 'relative_path', type: 'string'),
                    new OA\Property(property: 'availability', type: 'string', enum: ['available', 'unavailable']),
                    new OA\Property(
                        property: 'superseded',
                        description: 'The original link is retained for history but can no longer be used.',
                        type: 'boolean'
                    ),
                    new OA\Property(property: 'designated', type: 'boolean'),
                    new OA\Property(
                        property: 'head_kind',
                        type: 'string',
                        enum: ['branch', 'detached'],
                        nullable: true
                    ),
                    new OA\Property(
                        property: 'branch',
                        description: 'Observed branch label, null for detached or unavailable worktrees.',
                        type: 'string',
                        maxLength: 255,
                        pattern: '^[A-Za-z0-9._/-]+$',
                        nullable: true
                    )
                ]
            ))
            ]
        )
    ]
)]
#[OA\Schema(
    schema: 'CheckoutMutationSuccess',
    type: 'object',
    required: ['status', 'data'],
    additionalProperties: false,
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(property: 'data', type: 'object', nullable: true, enum: [null])
    ]
)]
final readonly class ProjectCheckoutsResponder
{
    /**
     * Constructs ProjectCheckoutsResponder
     *
     * Receives the shared JSend response factory
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Returns safe observations and disallows caching
     */
    public function respond(ProjectCheckoutsView $view): ResponseInterface
    {
        $data = new readonly class ($view) implements Arrayable {
            /**
             * Constructs ProjectCheckoutsData
             */
            public function __construct(private ProjectCheckoutsView $view)
            {
            }

            /**
             * @inheritDoc
             */
            public function toArray(): array
            {
                return [
                    'revision'       => $this->view->getRevision(),
                    'worktrees'      => array_map(static fn(ProjectWorktreeView $worktree): array => [
                        'checkout_id'   => $worktree->getCheckoutId()->toString(),
                        'worktree_id'   => $worktree->getWorktreeId()->toString(),
                        'host_id'       => $worktree->getHostId()->toString(),
                        'root_locator'  => $worktree->getRootLocator(),
                        'relative_path' => $worktree->getRelativePath(),
                        'availability'  => $worktree->isAvailable() ? 'available' : 'unavailable',
                        'superseded'    => $worktree->isSuperseded(),
                        'designated'    => $worktree->isDesignated(),
                        'head_kind'     => $worktree->getHeadKind(),
                        'branch'        => $worktree->getBranch()
                    ], $this->view->getWorktrees()),
                    'recent_history' => array_map(static fn(CheckoutLinkChange $change): array => [
                        'checkout_id'   => $change->getCheckoutId()->toString(),
                        'worktree_id'   => $change->getWorktreeId()->toString(),
                        'actor_id'      => $change->getActorId()->toString(),
                        'action'        => $change->getAction(),
                        'occurred_at'   => $change->getOccurredAt()->format(DATE_ATOM),
                        'root_locator'  => $change->getRootLocator(),
                        'relative_path' => $change->getRelativePath()
                    ], $this->view->getRecentHistory())
                ];
            }
        };

        return $this->responseFactory->fromEnvelope(
            JSendEnvelope::success($data),
            200,
            ['Cache-Control' => 'no-store']
        );
    }

    /**
     * Returns an acknowledgement for a finished command without returning independently protected data
     */
    public function acknowledged(): ResponseInterface
    {
        return $this->responseFactory->fromEnvelope(JSendEnvelope::success(null), 200, ['Cache-Control' => 'no-store']);
    }
}
