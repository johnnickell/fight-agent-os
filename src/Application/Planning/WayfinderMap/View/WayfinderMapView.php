<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderMap\View;

use App\Application\Planning\WayfinderHistoryEntry;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketSummary;

/**
 * Class WayfinderMapView
 */
final readonly class WayfinderMapView
{
    /**
     * Constructs WayfinderMapView
     *
     * @phpstan-param list<WayfinderTicketSummary> $tickets
     * @phpstan-param list<WayfinderHistoryEntry> $history
     */
    public function __construct(
        public WayfinderMapSummary $map,
        public string $destination,
        public string $doneCondition,
        public array $tickets,
        public ?int $nextOffset,
        public array $history
    ) {
    }
}
