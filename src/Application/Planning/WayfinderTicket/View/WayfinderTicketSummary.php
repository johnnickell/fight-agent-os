<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderTicket\View;

use App\Domain\Planning\WayfinderTicket\WayfinderReference;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;

/**
 * Class WayfinderTicketSummary
 */
final readonly class WayfinderTicketSummary
{
    /**
     * Constructs WayfinderTicketSummary
     */
    public function __construct(
        private WayfinderTicketId $id,
        private WayfinderReference $reference,
        private int $version
    ) {
    }

    /**
     * Returns the ticket ID
     */
    public function getId(): WayfinderTicketId
    {
        return $this->id;
    }

    /**
     * Returns the reference
     */
    public function getReference(): WayfinderReference
    {
        return $this->reference;
    }

    /**
     * Returns the version
     */
    public function getVersion(): int
    {
        return $this->version;
    }
}
