<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Wayfinder;

use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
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
