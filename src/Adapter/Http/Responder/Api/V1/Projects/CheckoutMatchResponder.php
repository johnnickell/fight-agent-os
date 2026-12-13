<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Projects;

use App\Application\Workspace\Checkout\View\CheckoutLinkImpact;
use App\Application\Workspace\Checkout\View\CheckoutMatchView;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Fight\Common\Domain\Type\Arrayable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

/**
 * Class CheckoutMatchResponder
 *
 * Presents match decisions using only safe identities, reasons and approved relative locators
 */
#[OA\Schema(
    schema: 'CheckoutMatchInput',
    type: 'object',
    additionalProperties: false,
    required: ['host_id', 'root_locator'],
    properties: [
        new OA\Property(property: 'host_id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'root_locator', type: 'string', maxLength: 37),
        new OA\Property(property: 'relative_path', type: 'string', maxLength: 4096),
        new OA\Property(property: 'worktree_id', type: 'string', format: 'uuid')
    ]
)]
#[OA\Schema(
    schema: 'CheckoutRelinkInput',
    type: 'object',
    additionalProperties: false,
    required: ['host_id', 'root_locator', 'worktree_id', 'expected_revision', 'confirmation', 'confirm'],
    properties: [
        new OA\Property(property: 'host_id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'root_locator', type: 'string', maxLength: 37),
        new OA\Property(property: 'relative_path', type: 'string', maxLength: 4096),
        new OA\Property(property: 'worktree_id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'expected_revision', type: 'integer', minimum: 1, maximum: 2147483647),
        new OA\Property(property: 'confirmation', type: 'string', maxLength: 76),
        new OA\Property(property: 'confirm', type: 'boolean', enum: [true])
    ]
)]
#[OA\Response(
    response: 'CheckoutMatchSuccess',
    description: 'Read-only match and next action; a relink proposal is not permission and expires in ten minutes',
    content: new OA\JsonContent(
        type: 'object',
        additionalProperties: false,
        required: ['status', 'data'],
        properties: [
            new OA\Property(property: 'status', type: 'string', enum: ['success']),
            new OA\Property(
                property: 'data',
                type: 'object',
                additionalProperties: false,
                required: ['outcome', 'reason', 'next_action', 'revision', 'checkout_id', 'worktree_id',
                    'previous_root', 'previous_path', 'candidate_root', 'candidate_path', 'confirmation',
                    'replacement_impact', 'relink_impact'],
                properties: [
                    new OA\Property(
                        property: 'outcome',
                        type: 'string',
                        enum: ['automatic', 'confirmation_required', 'refused']
                    ),
                    new OA\Property(property: 'reason', type: 'string'),
                    new OA\Property(
                        property: 'next_action',
                        description: 'Replacement keeps old links as history and never transfers designation.',
                        type: 'string'
                    ),
                    new OA\Property(property: 'revision', type: 'integer', minimum: 1),
                    new OA\Property(property: 'checkout_id', type: 'string', format: 'uuid', nullable: true),
                    new OA\Property(property: 'worktree_id', type: 'string', format: 'uuid', nullable: true),
                    new OA\Property(property: 'previous_root', type: 'string', nullable: true),
                    new OA\Property(property: 'previous_path', type: 'string', nullable: true),
                    new OA\Property(property: 'candidate_root', type: 'string', nullable: true),
                    new OA\Property(property: 'candidate_path', type: 'string', nullable: true),
                    new OA\Property(property: 'confirmation', type: 'string', nullable: true),
                    new OA\Property(
                        property: 'replacement_impact',
                        description: 'Links retained as unavailable history. Designation stays on the original link.',
                        type: 'array',
                        items: new OA\Items(
                            type: 'object',
                            additionalProperties: false,
                            required: [
                                'worktree_id', 'root_locator', 'relative_path', 'availability_after', 'designated'
                            ],
                            properties: [
                                new OA\Property(property: 'worktree_id', type: 'string', format: 'uuid'),
                                new OA\Property(property: 'root_locator', type: 'string'),
                                new OA\Property(property: 'relative_path', type: 'string'),
                                new OA\Property(property: 'availability_after', type: 'string', enum: ['unavailable']),
                                new OA\Property(property: 'designated', type: 'boolean')
                            ]
                        )
                    ),
                    new OA\Property(
                        property: 'relink_impact',
                        description: 'Affected Worktrees; only the selected link is reconfirmed.',
                        type: 'array',
                        items: new OA\Items(
                            type: 'object',
                            additionalProperties: false,
                            required: [
                                'worktree_id', 'root_locator', 'relative_path', 'availability_after', 'designated'
                            ],
                            properties: [
                                new OA\Property(property: 'worktree_id', type: 'string', format: 'uuid'),
                                new OA\Property(property: 'root_locator', type: 'string'),
                                new OA\Property(property: 'relative_path', type: 'string'),
                                new OA\Property(
                                    property: 'availability_after',
                                    type: 'string',
                                    enum: ['available', 'unavailable', 'unverified']
                                ),
                                new OA\Property(property: 'designated', type: 'boolean')
                            ]
                        )
                    )
                ]
            )
        ]
    )
)]
final readonly class CheckoutMatchResponder
{
    /**
     * Constructs CheckoutMatchResponder
     *
     * Uses the shared JSend factory
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Maps the completed view without fetching or exposing hidden registrations
     */
    public function respond(CheckoutMatchView $view): ResponseInterface
    {
        $data = new readonly class ($view) implements Arrayable {
            /**
             * Receives the authorized safe view
             */
            public function __construct(private CheckoutMatchView $view)
            {
            }

            /**
             * @inheritDoc
             */
            public function toArray(): array
            {
                return [
                    'outcome'            => $this->view->getOutcome(),
                    'reason'             => $this->view->getReason(),
                    'next_action'        => $this->view->getNextAction(),
                    'revision'           => $this->view->getRevision(),
                    'checkout_id'        => $this->view->getCheckoutId()?->toString(),
                    'worktree_id'        => $this->view->getWorktreeId()?->toString(),
                    'previous_root'      => $this->view->getPreviousRoot(),
                    'previous_path'      => $this->view->getPreviousPath(),
                    'candidate_root'     => $this->view->getCandidateRoot(),
                    'candidate_path'     => $this->view->getCandidatePath(),
                    'confirmation'       => $this->view->getConfirmation(),
                    'replacement_impact' => array_map(self::impact(...), $this->view->getReplacementImpact()),
                    'relink_impact'      => array_map(self::impact(...), $this->view->getRelinkImpact())
                ];
            }

            /**
             * Maps safe Worktree facts to the response fields
             *
             * @return array{worktree_id: string, root_locator: string, relative_path: string,
             *     availability_after: string, designated: bool}
             */
            private static function impact(CheckoutLinkImpact $impact): array
            {
                return [
                    'worktree_id'        => $impact->getWorktreeId()->toString(),
                    'root_locator'       => $impact->getRootLocator(),
                    'relative_path'      => $impact->getRelativePath(),
                    'availability_after' => $impact->getAvailabilityAfter(),
                    'designated'         => $impact->isDesignated()
                ];
            }
        };

        return $this->responseFactory->fromEnvelope(
            JSendEnvelope::success($data),
            200,
            ['Cache-Control' => 'no-store']
        );
    }
}
