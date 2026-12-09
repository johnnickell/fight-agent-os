<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderTicket;

use App\Domain\Workspace\Project\ProjectId;
use Fight\Common\Domain\Messaging\Event\EventMessage;

/**
 * Interface WayfinderTicketRepository
 */
interface WayfinderTicketRepository
{
    /**
     * Returns a tentative number in the caller's transaction for commit with the ticket
     */
    public function nextReference(ProjectId $projectId): WayfinderReference;

    /**
     * Adds the ticket stream and required current state in the existing transaction
     */
    public function addTicket(WayfinderTicket $ticket, EventMessage $creation): void;
}
