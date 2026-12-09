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
    public function __construct(public WayfinderTicketId $id, public WayfinderReference $reference, public int $version)
    {
    }
}
