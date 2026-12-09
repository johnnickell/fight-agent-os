<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderTicket\Event;

use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderTicket\WayfinderReference;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Workspace\Project\ProjectId;
use Fight\Common\Domain\Messaging\Event\Event;
use UnexpectedValueException;

/**
 * Class WayfinderTicketCreated
 *
 * Records ownership, parentage, reference and the immutable creation payload digest
 */
final readonly class WayfinderTicketCreated implements Event
{
    /**
     * Constructs WayfinderTicketCreated
     */
    public function __construct(
        private WayfinderTicketId $ticketId,
        private ProjectId $projectId,
        private WayfinderMapId $mapId,
        private WayfinderReference $reference,
        private string $contentDigest
    ) {
        if (preg_match('/\A[0-9a-f]{64}\z/D', $contentDigest) !== 1) {
            throw new UnexpectedValueException('Invalid Wayfinder ticket content digest.');
        }
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(
            WayfinderTicketId::fromString($data['ticket_id']),
            ProjectId::fromString($data['project_id']),
            WayfinderMapId::fromString($data['map_id']),
            new WayfinderReference($data['reference_number']),
            $data['content_digest']
        );
    }

    /**
     * Identifies the payload owned by this creation event
     */
    public function contentKey(): string
    {
        return 'wayfinder-ticket/'.$this->ticketId->toString().'/1';
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'ticket_id'        => $this->ticketId->toString(),
            'project_id'       => $this->projectId->toString(),
            'map_id'           => $this->mapId->toString(),
            'reference_number' => $this->reference->getNumber(),
            'content_digest'   => $this->getContentDigest()
        ];
    }

    /**
     * Returns the ticket ID
     */
    public function getTicketId(): WayfinderTicketId
    {
        return $this->ticketId;
    }

    /**
     * Returns the project ID
     */
    public function getProjectId(): ProjectId
    {
        return $this->projectId;
    }

    /**
     * Returns the map ID
     */
    public function getMapId(): WayfinderMapId
    {
        return $this->mapId;
    }

    /**
     * Returns the reference
     */
    public function getReference(): WayfinderReference
    {
        return $this->reference;
    }

    /**
     * Returns the content digest
     */
    public function getContentDigest(): string
    {
        return $this->contentDigest;
    }
}
