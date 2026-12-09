<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderTicket;

use App\Domain\Planning\WayfinderMap\WayfinderMap;
use App\Domain\Planning\WayfinderTicket\Event\WayfinderTicketCreated;
use UnexpectedValueException;

/**
 * Class WayfinderTicket
 *
 * Owns the initial state of an independent Wayfinder ticket stream
 */
final readonly class WayfinderTicket
{
    /**
     * Constructs WayfinderTicket
     */
    private function __construct(public WayfinderTicketCreated $creation, public WayfinderTicketContent $content)
    {
    }

    /**
     * Creates a ticket under the Project of its resolved map parent
     */
    public static function create(
        WayfinderTicketId $ticketId,
        WayfinderMap $parent,
        WayfinderReference $reference,
        WayfinderTicketContent $content
    ): self {
        return new self(new WayfinderTicketCreated(
            $ticketId,
            $parent->creation->projectId,
            $parent->creation->mapId,
            $reference,
            $content->digest()
        ), $content);
    }

    /**
     * Restores initial state only from the creation fact and its matching payload
     */
    public static function replay(WayfinderTicketCreated $creation, WayfinderTicketContent $content): self
    {
        if (!hash_equals($creation->contentDigest, $content->digest())) {
            throw new UnexpectedValueException('Wayfinder ticket creation payload does not match its digest.');
        }

        return new self($creation, $content);
    }
}
