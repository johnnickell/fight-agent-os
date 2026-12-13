<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Projects;

use App\Application\Workspace\Project\View\ProjectChange;
use App\Application\Workspace\Project\View\ProjectHistoryPage;
use App\Application\Workspace\Project\View\ProjectSourceChangePreview;
use App\Domain\Workspace\Project\ProjectLifecycle;
use App\Domain\Workspace\Project\ProjectSources;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Fight\Common\Domain\Type\Arrayable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

/**
 * Class ProjectReconciliationReadsResponder
 *
 * Presents the normalized proposals and retained Project facts without storage details
 */
#[OA\Schema(
    schema: 'ProjectSourcePreviewInput',
    type: 'object',
    required: ['primary_source'],
    additionalProperties: false,
    properties: [
        new OA\Property(property: 'primary_source', nullable: true, allOf: [
            new OA\Schema(ref: '#/components/schemas/ProjectSourceInput')
        ]),
        new OA\Property(
            property: 'equivalent_sources',
            type: 'array',
            maxItems: 7,
            items: new OA\Items(ref: '#/components/schemas/ProjectSourceInput')
        ),
        new OA\Property(property: 'upstream_source', nullable: true, allOf: [
            new OA\Schema(ref: '#/components/schemas/ProjectSourceInput')
        ])
    ]
)]
#[OA\Schema(
    schema: 'ProjectSourceSet',
    type: 'object',
    required: ['primary', 'equivalent', 'upstream'],
    additionalProperties: false,
    properties: [
        new OA\Property(property: 'primary', nullable: true, allOf: [
            new OA\Schema(ref: '#/components/schemas/ProjectSource')
        ]),
        new OA\Property(
            property: 'equivalent',
            type: 'array',
            maxItems: 7,
            items: new OA\Items(ref: '#/components/schemas/ProjectSource')
        ),
        new OA\Property(property: 'upstream', nullable: true, allOf: [
            new OA\Schema(ref: '#/components/schemas/ProjectSource')
        ])
    ]
)]
#[OA\Response(
    response: 'ProjectSourcePreviewSuccess',
    description: 'Advisory snapshot, not a reservation or confirmation',
    content: new OA\JsonContent(type: 'object', required: ['status', 'data'], additionalProperties: false, properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(
            property: 'data',
            type: 'object',
            required: ['sources', 'lifecycle', 'source_revision', 'lifecycle_revision', 'source_claimed'],
            additionalProperties: false,
            properties: [
                new OA\Property(property: 'sources', ref: '#/components/schemas/ProjectSourceSet'),
                new OA\Property(property: 'lifecycle', type: 'string', enum: ['active', 'archived']),
                new OA\Property(property: 'source_revision', type: 'integer', minimum: 1),
                new OA\Property(property: 'lifecycle_revision', type: 'integer', minimum: 1),
                new OA\Property(property: 'source_claimed', type: 'boolean')
            ]
        )
    ])
)]
#[OA\Schema(
    schema: 'ProjectHistoryItem',
    type: 'object',
    required: ['kind', 'actor_id', 'at', 'before_revision', 'after_revision', 'before', 'after', 'reason'],
    additionalProperties: false,
    properties: [
        new OA\Property(property: 'kind', type: 'string', enum: ['source_changed', 'archived', 'restored']),
        new OA\Property(property: 'actor_id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'before_revision', type: 'integer', minimum: 1),
        new OA\Property(property: 'after_revision', type: 'integer', minimum: 1),
        new OA\Property(property: 'before', oneOf: [
            new OA\Schema(ref: '#/components/schemas/ProjectSourceSet'),
            new OA\Schema(type: 'string', enum: ['active', 'archived'])
        ]),
        new OA\Property(property: 'after', oneOf: [
            new OA\Schema(ref: '#/components/schemas/ProjectSourceSet'),
            new OA\Schema(type: 'string', enum: ['active', 'archived'])
        ]),
        new OA\Property(property: 'reason', type: 'string', nullable: true)
    ]
)]
#[OA\Response(
    response: 'ProjectHistorySuccess',
    description: 'Bounded page of source and lifecycle transitions',
    content: new OA\JsonContent(type: 'object', required: ['status', 'data'], additionalProperties: false, properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(
            property: 'data',
            type: 'object',
            required: ['items', 'offset', 'limit', 'has_more'],
            additionalProperties: false,
            properties: [
                new OA\Property(
                    property: 'items',
                    type: 'array',
                    maxItems: 100,
                    items: new OA\Items(ref: '#/components/schemas/ProjectHistoryItem')
                ),
                new OA\Property(property: 'offset', type: 'integer', minimum: 0),
                new OA\Property(property: 'limit', type: 'integer', minimum: 1, maximum: 100),
                new OA\Property(property: 'has_more', type: 'boolean')
            ]
        )
    ])
)]
final readonly class ProjectReconciliationReadsResponder
{
    /**
     * Constructs ProjectReconciliationReadsResponder
     *
     * Uses the shared private JSend response factory
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Returns proposed sources separately from current revisions and conflict status
     */
    public function sourcePreview(ProjectSourceChangePreview $preview): ResponseInterface
    {
        return $this->respond([
            'sources'            => $preview->getSources()->toArray(),
            'lifecycle'          => $preview->getLifecycle()->value,
            'source_revision'    => $preview->getSourceRevision(),
            'lifecycle_revision' => $preview->getLifecycleRevision(),
            'source_claimed'     => $preview->isSourceClaimed()
        ]);
    }

    /**
     * Maps only typed audit facts from the selected Project
     */
    public function history(ProjectHistoryPage $page): ResponseInterface
    {
        return $this->respond([
            'items'    => array_map(static fn (ProjectChange $item): array => [
                'kind'            => match ($item->getAfter()) {
                    ProjectLifecycle::ACTIVE => 'restored',
                    ProjectLifecycle::ARCHIVED => 'archived',
                    default => 'source_changed'
                },
                'actor_id'        => $item->getActorId()->toString(),
                'at'              => $item->getAt()->format('Y-m-d\TH:i:s.uP'),
                'before_revision' => $item->getBeforeRevision(),
                'after_revision'  => $item->getAfterRevision(),
                'before'          => self::state($item->getBefore()),
                'after'           => self::state($item->getAfter()),
                'reason'          => $item->getReason()?->value
            ], $page->getItems()),
            'offset'   => $page->getOffset(),
            'limit'    => $page->getLimit(),
            'has_more' => $page->hasMore()
        ]);
    }

    /**
     * Maps a source set or lifecycle without leaking storage fields
     *
     * @return array<string, mixed>|string
     */
    private static function state(ProjectSources|ProjectLifecycle $state): array|string
    {
        return $state instanceof ProjectSources ? $state->toArray() : $state->value;
    }

    /**
     * Returns a private success response
     *
     * @param array<string, mixed> $payload
     */
    private function respond(array $payload): ResponseInterface
    {
        $data = new readonly class ($payload) implements Arrayable {
            /**
             * @param array<string, mixed> $payload
             */
            public function __construct(private array $payload)
            {
            }

            /**
             * @inheritDoc
             */
            public function toArray(): array
            {
                return $this->payload;
            }
        };

        return $this->responseFactory->fromEnvelope(
            JSendEnvelope::success($data),
            200,
            ['Cache-Control' => 'no-store']
        );
    }
}
