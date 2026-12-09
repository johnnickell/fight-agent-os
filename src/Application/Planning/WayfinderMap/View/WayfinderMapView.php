<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderMap\View;

use App\Application\Planning\WayfinderHistoryEntry;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketSummary;
use Fight\Common\Domain\Repository\ResultSet;

/**
 * Class WayfinderMapView
 */
final readonly class WayfinderMapView
{
    /**
     * Constructs WayfinderMapView
     *
     * @phpstan-param ResultSet<WayfinderTicketSummary> $tickets
     * @phpstan-param list<WayfinderHistoryEntry> $history
     */
    public function __construct(
        private WayfinderMapSummary $map,
        private string $destination,
        private string $doneCondition,
        private ResultSet $tickets,
        private array $history
    ) {
    }

    /**
     * Returns the map
     */
    public function getMap(): WayfinderMapSummary
    {
        return $this->map;
    }

    /**
     * Returns the destination
     */
    public function getDestination(): string
    {
        return $this->destination;
    }

    /**
     * Returns the done condition
     */
    public function getDoneCondition(): string
    {
        return $this->doneCondition;
    }

    /**
     * Returns the tickets
     *
     * @return ResultSet<WayfinderTicketSummary>
     */
    public function getTickets(): ResultSet
    {
        return $this->tickets;
    }

    /**
     * Returns the history
     *
     * @return list<WayfinderHistoryEntry>
     */
    public function getHistory(): array
    {
        return $this->history;
    }
}
