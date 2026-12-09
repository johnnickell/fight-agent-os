<?php

declare(strict_types=1);

namespace App\Application\Planning;

use App\Domain\Planning\PlanningActor;
use DateTimeImmutable;
use Fight\Common\Domain\Messaging\MessageId;

/**
 * Class WayfinderHistoryEntry
 *
 * Exposes semantic provenance without event payload keys, digests or raw metadata
 */
final readonly class WayfinderHistoryEntry
{
    /**
     * Constructs WayfinderHistoryEntry
     */
    public function __construct(
        public string $name,
        public int $version,
        public int $schemaVersion,
        public MessageId $eventId,
        public MessageId $commandId,
        public MessageId $causationId,
        public ?MessageId $correlationId,
        public DateTimeImmutable $occurredAt,
        public PlanningActor $actor,
        public ?string $requestCorrelationId = null
    ) {
    }
}
