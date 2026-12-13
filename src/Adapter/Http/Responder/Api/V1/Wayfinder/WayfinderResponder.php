<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Wayfinder;

use App\Application\Planning\WayfinderCreationPreview;
use App\Application\Planning\WayfinderHistoryEntry;
use App\Application\Planning\WayfinderMap\View\WayfinderMapSummary;
use App\Application\Planning\WayfinderMap\View\WayfinderMapView;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketSummary;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketView;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Fight\Common\Domain\Repository\ResultSet;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

/**
 * Class WayfinderResponder
 */
#[OA\Schema(schema: 'WayfinderMapSummary', required: ['id', 'slug', 'version'], properties: [
    new OA\Property(property: 'id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'slug', type: 'string'),
    new OA\Property(property: 'version', type: 'integer', minimum: 1)
], type: 'object', additionalProperties: false)]
#[OA\Schema(schema: 'WayfinderTicketSummary', required: ['id', 'reference', 'version'], properties: [
    new OA\Property(property: 'id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'reference', type: 'string', pattern: '^WF-[0-9]{3,}$'),
    new OA\Property(property: 'version', type: 'integer', minimum: 1)
], type: 'object', additionalProperties: false)]
#[OA\Schema(schema: 'WayfinderHistoryEntry', required: [
    'name', 'version', 'schema_version', 'event_id', 'command_id', 'causation_id', 'correlation_id',
    'request_correlation_id', 'occurred_at', 'actor_kind', 'actor_id'
], properties: [
    new OA\Property(property: 'name', type: 'string'),
    new OA\Property(property: 'version', type: 'integer', minimum: 1),
    new OA\Property(property: 'schema_version', type: 'integer', minimum: 1),
    new OA\Property(property: 'event_id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'command_id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'causation_id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'correlation_id', type: 'string', format: 'uuid', nullable: true),
    new OA\Property(property: 'request_correlation_id', type: 'string', pattern: '^[a-f0-9]{32}$', nullable: true),
    new OA\Property(property: 'occurred_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'actor_kind', type: 'string', enum: ['user', 'agent', 'system']),
    new OA\Property(property: 'actor_id', type: 'string', format: 'uuid')
], type: 'object', additionalProperties: false)]
#[OA\Schema(schema: 'WayfinderMapsData', required: [
    'page', 'per_page', 'total_pages', 'total_records', 'records'
], properties: [
    new OA\Property(property: 'page', type: 'integer', format: 'int64', minimum: 1),
    new OA\Property(property: 'per_page', type: 'integer', minimum: 1, maximum: 100),
    new OA\Property(property: 'total_pages', type: 'integer', format: 'int64', minimum: 1),
    new OA\Property(property: 'total_records', type: 'integer', format: 'int64', minimum: 0),
    new OA\Property(
        property: 'records',
        type: 'array',
        maxItems: 100,
        items: new OA\Items(ref: '#/components/schemas/WayfinderMapSummary')
    )
], type: 'object', additionalProperties: false)]
#[OA\Schema(schema: 'WayfinderTicketsData', required: [
    'page', 'per_page', 'total_pages', 'total_records', 'records'
], properties: [
    new OA\Property(property: 'page', type: 'integer', format: 'int64', minimum: 1),
    new OA\Property(property: 'per_page', type: 'integer', minimum: 1, maximum: 100),
    new OA\Property(property: 'total_pages', type: 'integer', format: 'int64', minimum: 1),
    new OA\Property(property: 'total_records', type: 'integer', format: 'int64', minimum: 0),
    new OA\Property(
        property: 'records',
        type: 'array',
        maxItems: 100,
        items: new OA\Items(ref: '#/components/schemas/WayfinderTicketSummary')
    )
], type: 'object', additionalProperties: false)]
#[OA\Schema(schema: 'WayfinderMapData', required: [
    'map', 'destination', 'done_condition', 'tickets', 'history'
], properties: [
    new OA\Property(property: 'map', ref: '#/components/schemas/WayfinderMapSummary'),
    new OA\Property(property: 'destination', type: 'string'),
    new OA\Property(property: 'done_condition', type: 'string'),
    new OA\Property(property: 'tickets', ref: '#/components/schemas/WayfinderTicketsData'),
    new OA\Property(
        property: 'history',
        type: 'array',
        items: new OA\Items(ref: '#/components/schemas/WayfinderHistoryEntry')
    )
], type: 'object', additionalProperties: false)]
#[OA\Schema(schema: 'WayfinderTicketData', required: [
    'ticket', 'map_id', 'question', 'boundary', 'history'
], properties: [
    new OA\Property(property: 'ticket', ref: '#/components/schemas/WayfinderTicketSummary'),
    new OA\Property(property: 'map_id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'question', type: 'string'),
    new OA\Property(property: 'boundary', type: 'string'),
    new OA\Property(
        property: 'history',
        type: 'array',
        items: new OA\Items(ref: '#/components/schemas/WayfinderHistoryEntry')
    )
], type: 'object', additionalProperties: false)]
#[OA\Response(
    response: 'WayfinderUnavailable',
    description: 'Project, map or ticket not available in scope',
    content: new OA\JsonContent(ref: '#/components/schemas/Error')
)]
#[OA\Response(
    response: 'WayfinderRejected',
    description: 'Invalid scoped identity, bounded narrative or pagination range',
    content: new OA\JsonContent(oneOf: [
        new OA\Schema(ref: '#/components/schemas/Error'), new OA\Schema(ref: '#/components/schemas/ValidationFail')
    ])
)]
#[OA\Response(
    response: 'WayfinderConflict',
    description: 'Concurrent or existing conflicting creation',
    content: new OA\JsonContent(ref: '#/components/schemas/Error')
)]
#[OA\Response(
    response: 'WayfinderCreationPreview',
    description: 'Current eligibility only; no identity, slug or reference is reserved',
    content: new OA\JsonContent(
        required: ['status', 'data'],
        properties: [
            new OA\Property(property: 'status', type: 'string', enum: ['success']),
            new OA\Property(property: 'data', required: ['eligible'], properties: [
                new OA\Property(property: 'eligible', type: 'boolean')
            ], type: 'object', additionalProperties: false)
        ],
        type: 'object',
        additionalProperties: false
    )
)]
#[OA\Response(
    response: 'WayfinderCreated',
    description: 'Committed identity known before dispatch',
    content: new OA\JsonContent(
        required: ['status', 'data'],
        properties: [
            new OA\Property(property: 'status', type: 'string', enum: ['success']),
            new OA\Property(property: 'data', required: ['id'], properties: [
                new OA\Property(property: 'id', type: 'string', format: 'uuid')
            ], type: 'object', additionalProperties: false)
        ],
        type: 'object',
        additionalProperties: false
    )
)]
final readonly class WayfinderResponder
{
    /**
     * Constructs WayfinderResponder
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Returns a committed acknowledgement without requiring read permission
     */
    public function created(WayfinderMapId|WayfinderTicketId $id): ResponseInterface
    {
        return $this->respond(['id' => $id->toString()], 201);
    }

    /**
     * Returns only the current eligibility, not allocation or availability guarantees
     */
    public function preview(WayfinderCreationPreview $view): ResponseInterface
    {
        return $this->respond(['eligible' => $view->isEligible()]);
    }

    /**
     * Returns the current map and its immediate hierarchy and history
     */
    public function map(WayfinderMapView $view): ResponseInterface
    {
        return $this->respond([
            'map'            => $this->mapSummary($view->getMap()),
            'destination'    => $view->getDestination(),
            'done_condition' => $view->getDoneCondition(),
            'tickets'        => $this->page($view->getTickets(), $this->ticketSummary(...)),
            'history'        => array_map($this->history(...), $view->getHistory())
        ]);
    }

    /**
     * Returns a bounded page of map roots
     *
     * @phpstan-param ResultSet<WayfinderMapSummary> $view
     */
    public function maps(ResultSet $view): ResponseInterface
    {
        return $this->respond($this->page($view, $this->mapSummary(...)));
    }

    /**
     * Returns a current ticket and safe semantic history
     */
    public function ticket(WayfinderTicketView $view): ResponseInterface
    {
        return $this->respond([
            'ticket'   => $this->ticketSummary($view->getTicket()),
            'map_id'   => $view->getMapId()->toString(),
            'question' => $view->getQuestion(),
            'boundary' => $view->getBoundary(),
            'history'  => array_map($this->history(...), $view->getHistory())
        ]);
    }

    /**
     * Maps only declared public provenance fields
     *
     * @return array<string, int|string|null>
     */
    private function history(WayfinderHistoryEntry $event): array
    {
        return $event->getActor()->toArray() + [
            'name'                   => $event->getName(),
            'version'                => $event->getVersion(),
            'schema_version'         => $event->getSchemaVersion(),
            'event_id'               => $event->getEventId()->toString(),
            'command_id'             => $event->getCommandId()->toString(),
            'causation_id'           => $event->getCausationId()->toString(),
            'correlation_id'         => $event->getCorrelationId()?->toString(),
            'request_correlation_id' => $event->getRequestCorrelationId(),
            'occurred_at'            => $event->getOccurredAt()->format('Y-m-d\TH:i:s.uP')
        ];
    }

    /**
     * Maps the map identity, slug and version
     *
     * @return array{id: string, slug: string, version: int}
     */
    private function mapSummary(WayfinderMapSummary $map): array
    {
        return ['id' => $map->getId()->toString(), 'slug' => $map->getSlug(), 'version' => $map->getVersion()];
    }

    /**
     * Maps the page metadata and only the declared record fields
     *
     * @template T of WayfinderMapSummary|WayfinderTicketSummary
     * @phpstan-param ResultSet<T> $page
     * @phpstan-param callable(T): array<string, int|string> $record
     * @return array{
     *     page: int, per_page: int, total_pages: int, total_records: int, records: list<array<string, int|string>>
     * }
     */
    private function page(ResultSet $page, callable $record): array
    {
        $records = [];
        foreach ($page as $summary) {
            $records[] = $record($summary);
        }

        return [
            'page'          => $page->page(),
            'per_page'      => $page->perPage(),
            'total_pages'   => $page->totalPages(),
            'total_records' => $page->totalRecords(),
            'records'       => $records
        ];
    }

    /**
     * Maps validated View output to a noncacheable JSend response
     *
     * @phpstan-param array<string, mixed> $data
     */
    private function respond(array $data, int $status = 200): ResponseInterface
    {
        return $this->responseFactory->fromEnvelope(JSendEnvelope::success(new WayfinderData($data)), $status, [
            'Cache-Control' => 'no-store'
        ]);
    }

    /**
     * Maps the ticket identity, human reference and version
     *
     * @return array{id: string, reference: string, version: int}
     */
    private function ticketSummary(WayfinderTicketSummary $ticket): array
    {
        return [
            'id'        => $ticket->getId()->toString(),
            'reference' => $ticket->getReference()->toString(),
            'version'   => $ticket->getVersion()
        ];
    }
}
