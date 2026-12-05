<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Projects;

use App\Application\Workspace\Checkout\View\CheckoutLinkConfirmationView;
use Fight\Common\Domain\Type\Arrayable;
use OpenApi\Attributes as OA;

/**
 * Class CheckoutLinkConfirmationData
 *
 * Presents safe native checkout facts and the exact confirmation fingerprint
 */
#[OA\Schema(
    schema: 'CheckoutLinkConfirmationSuccess',
    type: 'object',
    additionalProperties: false,
    required: ['status', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(
            property: 'data',
            type: 'object',
            additionalProperties: false,
            required: ['operation_id', 'host_id', 'fingerprint', 'expires_at', 'confirmed_at', 'root', 'worktree',
                'common_directory', 'head_kind', 'source_match', 'available_linked_worktrees',
                'unavailable_linked_worktrees', 'physical_link'],
            properties: [
                new OA\Property(property: 'operation_id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'host_id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'fingerprint', type: 'string', pattern: '^[0-9a-f]{64}$'),
                new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
                new OA\Property(property: 'confirmed_at', type: 'string', format: 'date-time', nullable: true),
                new OA\Property(property: 'root', type: 'string'),
                new OA\Property(property: 'worktree', type: 'string'),
                new OA\Property(property: 'common_directory', type: 'string'),
                new OA\Property(property: 'head_kind', type: 'string', enum: ['branch', 'detached']),
                new OA\Property(property: 'source_match', type: 'string', enum: [
                    'selected_project_source_match', 'no_approved_source_match'
                ]),
                new OA\Property(property: 'available_linked_worktrees', type: 'integer', minimum: 0),
                new OA\Property(property: 'unavailable_linked_worktrees', type: 'integer', minimum: 0),
                new OA\Property(property: 'physical_link', type: 'string', enum: ['held'])
            ]
        )
    ]
)]
final readonly class CheckoutLinkConfirmationData implements Arrayable
{
    /**
     * Constructs CheckoutLinkConfirmationData
     */
    public function __construct(private CheckoutLinkConfirmationView $view)
    {
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'operation_id'                 => $this->view->operation->toString(),
            'host_id'                      => $this->view->host->toString(),
            'fingerprint'                  => $this->view->fingerprint,
            'expires_at'                   => $this->view->expiresAt->format(DATE_ATOM),
            'confirmed_at'                 => $this->view->confirmedAt?->format(DATE_ATOM),
            'root'                         => $this->view->root,
            'worktree'                     => $this->view->worktree,
            'common_directory'             => $this->view->commonDirectory,
            'head_kind'                    => $this->view->headKind,
            'source_match'                 => $this->view->sourceMatch->value,
            'available_linked_worktrees'   => $this->view->availableLinkedWorktrees,
            'unavailable_linked_worktrees' => $this->view->unavailableLinkedWorktrees,
            'physical_link'                => 'held'
        ];
    }
}
