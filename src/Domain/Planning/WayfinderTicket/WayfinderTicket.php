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
    private function __construct(private WayfinderTicketCreated $creation, private WayfinderTicketContent $content)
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
            $parent->getCreation()->getProjectId(),
            $parent->getCreation()->getMapId(),
            $reference,
            $content->digest()
        ), $content);
    }

    /**
     * Restores initial state only from the creation fact and its matching payload
     */
    public static function replay(WayfinderTicketCreated $creation, WayfinderTicketContent $content): self
    {
        if (!hash_equals($creation->getContentDigest(), $content->digest())) {
            throw new UnexpectedValueException('Wayfinder ticket creation payload does not match its digest.');
        }

        return new self($creation, $content);
    }

    /**
     * Returns the creation
     */
    public function getCreation(): WayfinderTicketCreated
    {
        return $this->creation;
    }

    /**
     * Returns the content
     */
    public function getContent(): WayfinderTicketContent
    {
        return $this->content;
    }
}
