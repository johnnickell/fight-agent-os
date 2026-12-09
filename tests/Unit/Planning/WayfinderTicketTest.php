<?php

declare(strict_types=1);

namespace Tests\Unit\Planning;

use App\Domain\Planning\WayfinderMap\WayfinderMap;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Planning\WayfinderTicket\Event\WayfinderTicketCreated;
use App\Domain\Planning\WayfinderTicket\WayfinderReference;
use App\Domain\Planning\WayfinderTicket\WayfinderTicket;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Workspace\Project\ProjectId;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Class WayfinderTicketTest
 */
final class WayfinderTicketTest extends TestCase
{
    /**
     * Derives scope from the parent and replays the initial ticket from its separated payload
     */
    public function testCreatesAndReplaysTicket(): void
    {
        $ticket = self::ticket();
        $event = $ticket->creation;
        self::assertSame([
            'ticket_id'        => $event->ticketId->toString(),
            'project_id'       => $event->projectId->toString(),
            'map_id'           => $event->mapId->toString(),
            'reference_number' => 1,
            'content_digest'   => hash('sha256', '{"question":"Question?\n- marker","boundary":"Boundary"}')
        ], $event->toArray());
        $replayed = WayfinderTicket::replay(
            WayfinderTicketCreated::fromArray($event->toArray()),
            new WayfinderTicketContent("Question?\n- marker", 'Boundary')
        );
        self::assertEquals($ticket, $replayed);
        self::assertSame('wayfinder-ticket/'.$event->ticketId->toString().'/1', $event->contentKey());
        self::assertSame('WF-001', $event->reference->toString());
        self::assertSame('WF-1000', (new WayfinderReference(1000))->toString());
    }

    /**
     * Rejects unallocated references
     */
    public function testRejectsNonpositiveReferences(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WayfinderReference(0);
    }

    /**
     * Rejects an altered content payload
     */
    public function testRejectsReplayWithAlteredContent(): void
    {
        $this->expectException(UnexpectedValueException::class);
        WayfinderTicket::replay(self::ticket()->creation, new WayfinderTicketContent('Changed', 'Boundary'));
    }

    /**
     * Rejects a malformed digest in a creation event
     */
    public function testRejectsMalformedDigest(): void
    {
        $event = self::ticket()->creation->toArray();
        $event['content_digest'] = 'bad';
        $this->expectException(UnexpectedValueException::class);
        WayfinderTicketCreated::fromArray($event);
    }

    /**
     * Rejects blank ticket input
     */
    public function testRejectsBlankContent(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WayfinderTicketContent('Question?', "\t\r\n");
    }

    /**
     * Creates a ticket in the Project of its actual parent
     */
    private static function ticket(): WayfinderTicket
    {
        $projectId = ProjectId::generate();
        $mapId = WayfinderMapId::generate();
        $ticketId = WayfinderTicketId::generate();
        $map = WayfinderMap::create(
            $mapId,
            $projectId,
            new WayfinderMapSlug('map'),
            new WayfinderMapContent('Go', 'Done')
        );
        $ticket = WayfinderTicket::create(
            $ticketId,
            $map,
            new WayfinderReference(1),
            new WayfinderTicketContent(" Question?\r\n- marker ", ' Boundary ')
        );
        self::assertSame($ticketId, $ticket->creation->ticketId);
        self::assertSame($projectId, $ticket->creation->projectId);
        self::assertSame($mapId, $ticket->creation->mapId);

        return $ticket;
    }
}
