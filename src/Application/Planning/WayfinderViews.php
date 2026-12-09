<?php

declare(strict_types=1);

namespace App\Application\Planning;

use App\Application\Planning\WayfinderMap\View\WayfinderMapSummary;
use App\Application\Planning\WayfinderMap\View\WayfinderMapView;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketView;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use App\Domain\Planning\WayfinderMap\Query\ListWayfinderMaps;
use App\Domain\Planning\WayfinderMap\Query\PreviewWayfinderMapCreation;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Query\PreviewWayfinderTicketCreation;
use Fight\Common\Domain\Repository\ResultSet;

/**
 * Interface WayfinderViews
 *
 * Reads current scoped state and semantic history without mutation capability
 */
interface WayfinderViews
{
    /**
     * Lists a page of available roots or returns null for an unavailable Project
     *
     * @return ResultSet<WayfinderMapSummary>|null
     */
    public function maps(ListWayfinderMaps $query): ?ResultSet;

    /**
     * Finds the map and one page of its ticket hierarchy within the declared scope
     */
    public function map(GetWayfinderMap $query): ?WayfinderMapView;

    /**
     * Finds a ticket within the declared scope
     */
    public function ticket(GetWayfinderTicket $query): ?WayfinderTicketView;

    /**
     * Checks current slug availability or returns null for an unavailable Project
     */
    public function previewMapCreation(PreviewWayfinderMapCreation $query): ?WayfinderCreationPreview;

    /**
     * Checks current reference capacity or returns null for an unavailable Project or map
     */
    public function previewTicketCreation(PreviewWayfinderTicketCreation $query): ?WayfinderCreationPreview;
}
