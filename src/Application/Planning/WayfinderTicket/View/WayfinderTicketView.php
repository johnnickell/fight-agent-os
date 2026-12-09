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
        private WayfinderTicketSummary $ticket,
        private WayfinderMapId $mapId,
        private string $question,
        private string $boundary,
        private array $history
    ) {
    }

    /**
     * Returns the ticket
     */
    public function getTicket(): WayfinderTicketSummary
    {
        return $this->ticket;
    }

    /**
     * Returns the map ID
     */
    public function getMapId(): WayfinderMapId
    {
        return $this->mapId;
    }

    /**
     * Returns the question
     */
    public function getQuestion(): string
    {
        return $this->question;
    }

    /**
     * Returns the boundary
     */
    public function getBoundary(): string
    {
        return $this->boundary;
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
