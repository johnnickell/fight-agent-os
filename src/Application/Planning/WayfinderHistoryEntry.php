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
        private string $name,
        private int $version,
        private int $schemaVersion,
        private MessageId $eventId,
        private MessageId $commandId,
        private MessageId $causationId,
        private ?MessageId $correlationId,
        private DateTimeImmutable $occurredAt,
        private PlanningActor $actor,
        private ?string $requestCorrelationId = null
    ) {
    }

    /**
     * Returns the name
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns the version
     */
    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * Returns the schema version
     */
    public function getSchemaVersion(): int
    {
        return $this->schemaVersion;
    }

    /**
     * Returns the event ID
     */
    public function getEventId(): MessageId
    {
        return $this->eventId;
    }

    /**
     * Returns the command ID
     */
    public function getCommandId(): MessageId
    {
        return $this->commandId;
    }

    /**
     * Returns the causation ID
     */
    public function getCausationId(): MessageId
    {
        return $this->causationId;
    }

    /**
     * Returns the correlation ID
     */
    public function getCorrelationId(): ?MessageId
    {
        return $this->correlationId;
    }

    /**
     * Returns the occurred at
     */
    public function getOccurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /**
     * Returns the actor
     */
    public function getActor(): PlanningActor
    {
        return $this->actor;
    }

    /**
     * Returns the request correlation ID
     */
    public function getRequestCorrelationId(): ?string
    {
        return $this->requestCorrelationId;
    }
}
