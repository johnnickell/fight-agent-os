<?php

declare(strict_types=1);

namespace App\Application\Planning;

use App\Application\Planning\WayfinderMap\View\WayfinderMapPage;
use App\Application\Planning\WayfinderMap\View\WayfinderMapView;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketView;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use App\Domain\Planning\WayfinderMap\Query\ListWayfinderMaps;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;

/**
 * Interface WayfinderViews
 *
 * Reads current scoped state and semantic history without mutation capability
 */
interface WayfinderViews
{
    /**
     * Lists a page of available roots or returns null for an unavailable Project
     */
    public function maps(ListWayfinderMaps $query): ?WayfinderMapPage;

    /**
     * Finds the map and one page of its ticket hierarchy within the declared scope
     */
    public function map(GetWayfinderMap $query): ?WayfinderMapView;

    /**
     * Finds a ticket within the declared scope
     */
    public function ticket(GetWayfinderTicket $query): ?WayfinderTicketView;
}
