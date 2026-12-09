<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderTicket\View;

use App\Application\Planning\WayfinderHistoryEntry;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;

/**
 * Class WayfinderTicketView
 */
final readonly class WayfinderTicketView
{
    /**
     * Constructs WayfinderTicketView
     *
     * @phpstan-param list<WayfinderHistoryEntry> $history
     */
    public function __construct(
        public WayfinderTicketSummary $ticket,
        public WayfinderMapId $mapId,
        public string $question,
        public string $boundary,
        public array $history
    ) {
    }
}
