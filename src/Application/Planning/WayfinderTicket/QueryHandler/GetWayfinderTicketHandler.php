<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderTicket\QueryHandler;

use App\Application\Planning\WayfinderTicket\View\WayfinderTicketView;
use App\Application\Planning\WayfinderViews;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class GetWayfinderTicketHandler
 */
final readonly class GetWayfinderTicketHandler implements QueryHandler
{
    /**
     * Constructs GetWayfinderTicketHandler
     */
    public function __construct(private WayfinderViews $wayfinderViews)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return GetWayfinderTicket::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): WayfinderTicketView
    {
        /** @var GetWayfinderTicket $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== GetWayfinderTicket::class) {
            throw new InvalidArgumentException('Unexpected Wayfinder ticket query.');
        }

        return $this->wayfinderViews->ticket($query) ?? throw new ResourceNotFound();
    }
}
