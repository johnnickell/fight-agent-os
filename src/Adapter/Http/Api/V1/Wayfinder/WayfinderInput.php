<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Wayfinder;

use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\QueryString;
use App\Adapter\Http\Middleware\Api\ApiResponseBoundary;
use App\Domain\Planning\WayfinderMap\Exception\WayfinderMapInputRejected;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\RuleViolation;
use Fight\Common\Domain\Repository\Pagination;
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Routing\RouteContext;

/**
 * Class WayfinderInput
 */
final class WayfinderInput
{
    public const string PROJECT_PATH = '/api/v1/workspaces/{workspace_id}/projects/{project_id}';
    public const string MAPS_PATH = self::PROJECT_PATH.'/wayfinder/maps';
    public const string MAP_PATH = self::MAPS_PATH.'/{map_id}';
    public const string TICKETS_PATH = self::MAP_PATH.'/tickets';
    public const string TICKET_PATH = self::PROJECT_PATH.'/wayfinder/tickets/{ticket_id}';
    public const string MAP_PREVIEW_PATH = self::MAPS_PATH.'/creation-preview';
    public const string TICKET_PREVIEW_PATH = self::TICKETS_PATH.'/creation-preview';
    public const array PAGE_RULES = [
        ['field' => 'page', 'label' => 'Page', 'rules' => 'digits'],
        ['field' => 'per_page', 'label' => 'Per page', 'rules' => 'digits|min_number[1]|max_number[100]'],
        ['field' => 'order', 'label' => 'Order', 'rules' => 'in_list[asc,desc]']
    ];
    public const array MAP_CREATION_RULES = [
        ['field' => 'slug', 'label' => 'Slug', 'rules' => 'required|type[string]|min_length[1]|max_length[80]'],
        [
            'field' => 'destination',
            'label' => 'Destination',
            'rules' => 'required|type[string]|min_length[1]|max_length[16000]'
        ],
        [
            'field' => 'done_condition',
            'label' => 'Done condition',
            'rules' => 'required|type[string]|min_length[1]|max_length[16000]'
        ]
    ];
    public const array TICKET_CREATION_RULES = [
        [
            'field' => 'question',
            'label' => 'Question',
            'rules' => 'required|type[string]|min_length[1]|max_length[16000]'
        ],
        [
            'field' => 'boundary',
            'label' => 'Boundary',
            'rules' => 'required|type[string]|min_length[1]|max_length[16000]'
        ]
    ];

    /**
     * Maps and normalizes the same map input for preview and creation
     *
     * @return array{WayfinderMapSlug, WayfinderMapContent}
     */
    public static function mapCreation(ServerRequestInterface $request): array
    {
        /** @var array{slug: string, destination: string, done_condition: string} $input */
        $input = $request->getAttribute(JsonBody::class);
        try {
            return [
                WayfinderMapSlug::fromString($input['slug']),
                new WayfinderMapContent($input['destination'], $input['done_condition'])
            ];
        } catch (WayfinderMapInputRejected $failure) {
            throw new RuleViolation(previous: $failure);
        }
    }

    /**
     * Maps the same bounded ticket narrative for preview and creation
     */
    public static function ticketCreation(ServerRequestInterface $request): WayfinderTicketContent
    {
        /** @var array{question: string, boundary: string} $input */
        $input = $request->getAttribute(JsonBody::class);
        try {
            return new WayfinderTicketContent($input['question'], $input['boundary']);
        } catch (InvalidArgumentException $failure) {
            throw new RuleViolation(previous: $failure);
        }
    }

    /**
     * Reads the validated transport correlation, never a raw header or identity claim
     */
    public static function requestCorrelationId(ServerRequestInterface $request): ?string
    {
        /** @var ?string $correlationId */
        $correlationId = $request->getAttribute(ApiResponseBoundary::CORRELATION_ATTRIBUTE);

        return $correlationId;
    }

    /**
     * Maps the validated query string to a bounded page without saturating on overflow
     */
    public static function pagination(ServerRequestInterface $request, string $defaultSort): Pagination
    {
        /** @var array{page?: string, per_page?: string, sort?: string, order?: string} $input */
        $input = $request->getAttribute(QueryString::class);
        $perPage = (int) ($input['per_page'] ?? '25');
        $page = filter_var(ltrim($input['page'] ?? '1', '0'), FILTER_VALIDATE_INT);
        if ($page === false || $page - 1 > intdiv(PHP_INT_MAX, $perPage)) {
            throw new RuleViolation();
        }

        return Pagination::strict($page, $perPage, [
            ($input['sort'] ?? $defaultSort) => $input['order'] ?? Pagination::ASC
        ]);
    }

    /**
     * Maps the exact typed parent or detail identifier from the route
     */
    public static function mapId(ServerRequestInterface $request): WayfinderMapId
    {
        return WayfinderMapId::fromString(self::identifier($request, 'map_id'));
    }

    /**
     * Maps the exact typed ticket identifier from the route
     */
    public static function ticketId(ServerRequestInterface $request): WayfinderTicketId
    {
        return WayfinderTicketId::fromString(self::identifier($request, 'ticket_id'));
    }

    /**
     * Rejects malformed or noncanonical resource identifiers as unavailable
     */
    private static function identifier(ServerRequestInterface $request, string $name): string
    {
        $id = (string) RouteContext::fromRequest($request)->getRoute()?->getArgument($name);
        if (!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $id)) {
            throw new ResourceNotFound();
        }

        return $id;
    }
}
