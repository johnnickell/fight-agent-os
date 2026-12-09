<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderTicket\QueryHandler;

use App\Application\Planning\WayfinderCreationPreview;
use App\Application\Planning\WayfinderViews;
use App\Domain\Planning\WayfinderTicket\Query\PreviewWayfinderTicketCreation;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class PreviewWayfinderTicketCreationHandler
 */
final readonly class PreviewWayfinderTicketCreationHandler implements QueryHandler
{
    /**
     * Constructs PreviewWayfinderTicketCreationHandler
     */
    public function __construct(private WayfinderViews $wayfinderViews)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return PreviewWayfinderTicketCreation::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): WayfinderCreationPreview
    {
        $query = $queryMessage->payload();
        if (!$query instanceof PreviewWayfinderTicketCreation) {
            throw new InvalidArgumentException('Unexpected Wayfinder ticket preview query.');
        }

        return $this->wayfinderViews->previewTicketCreation($query) ?? throw new ResourceNotFound();
    }
}
