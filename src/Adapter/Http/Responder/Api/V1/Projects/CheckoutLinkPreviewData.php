<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Projects;

use App\Application\Workspace\Checkout\View\CheckoutLinkPreview;
use Fight\Common\Domain\Type\Arrayable;
use OpenApi\Attributes as OA;

/**
 * Class CheckoutLinkPreviewData
 */
#[OA\Schema(
    schema: 'CheckoutLinkPreviewSuccess',
    type: 'object',
    additionalProperties: false,
    required: ['status', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(
            property: 'data',
            type: 'object',
            additionalProperties: false,
            required: ['reason', 'root', 'worktree', 'common_directory', 'available_linked_worktrees',
                'unavailable_linked_worktrees', 'head_kind', 'confirmation'],
            properties: [
                new OA\Property(property: 'reason', type: 'string', enum: [
                    'host_unavailable', 'invalid_location', 'unsupported_evidence', 'observation_unavailable',
                    'existing_marker_requires_reconciliation', 'selected_project_source_match', 'identity_unverified',
                    'no_approved_source_match', 'other_project_source_requires_resolution',
                    'project_archived', 'fork_upstream_requires_resolution', 'source_free_explicit_selection',
                    'physical_claim_conflict'
                ]),
                new OA\Property(property: 'root', type: 'string', nullable: true),
                new OA\Property(property: 'worktree', type: 'string', nullable: true),
                new OA\Property(property: 'common_directory', type: 'string', nullable: true),
                new OA\Property(property: 'available_linked_worktrees', type: 'integer', minimum: 0),
                new OA\Property(property: 'unavailable_linked_worktrees', type: 'integer', minimum: 0),
                new OA\Property(property: 'head_kind', type: 'string', enum: ['branch', 'detached'], nullable: true),
                new OA\Property(
                    property: 'confirmation',
                    description: 'Ten-minute proposal; null if not confirmable',
                    type: 'string',
                    nullable: true
                )
            ]
        )
    ]
)]
final readonly class CheckoutLinkPreviewData implements Arrayable
{
    /**
     * Constructs CheckoutLinkPreviewData
     */
    public function __construct(private CheckoutLinkPreview $preview)
    {
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'reason'                       => $this->preview->getReason(),
            'root'                         => $this->preview->getRoot(),
            'worktree'                     => $this->preview->getWorktree(),
            'common_directory'             => $this->preview->getCommonDirectory(),
            'available_linked_worktrees'   => $this->preview->getAvailableLinkedWorktrees(),
            'unavailable_linked_worktrees' => $this->preview->getUnavailableLinkedWorktrees(),
            'head_kind'                    => $this->preview->getHeadKind(),
            'confirmation'                 => $this->preview->getConfirmation()
        ];
    }
}
