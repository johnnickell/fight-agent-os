<?php

declare(strict_types=1);

namespace App\Application\Planning;

use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderMap\Event\WayfinderMapCreated;
use App\Domain\Planning\WayfinderTicket\Event\WayfinderTicketCreated;
use DateTimeImmutable;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;

/**
 * Class WayfinderCreationMessage
 *
 * Builds the exact envelope shared by persisted history and post-commit dispatch
 */
final class WayfinderCreationMessage
{
    /**
     * Creates an envelope attributed to the admitted command that directly caused it
     */
    public static function create(
        WayfinderMapCreated|WayfinderTicketCreated $event,
        PlanningActor $actor,
        MessageId $commandId,
        DateTimeImmutable $occurredAt,
        ?MessageId $correlationId,
        ?string $requestCorrelationId
    ): EventMessage {
        $metadata = $actor->toArray() + [
            'command_id'   => $commandId->toString(),
            'causation_id' => $commandId->toString(),
            'content_key'  => $event->contentKey()
        ];
        if ($correlationId !== null) {
            $metadata['correlation_id'] = $correlationId->toString();
        }

        if ($requestCorrelationId !== null) {
            $metadata['request_correlation_id'] = $requestCorrelationId;
        }

        return new EventMessage(MessageId::generate(), $occurredAt, $event, Meta::create($metadata));
    }
}
