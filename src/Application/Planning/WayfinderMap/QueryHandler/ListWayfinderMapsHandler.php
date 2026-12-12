<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderMap\QueryHandler;

use App\Application\Planning\WayfinderMap\View\WayfinderMapSummary;
use App\Application\Planning\WayfinderViews;
use App\Domain\Planning\WayfinderMap\Query\ListWayfinderMaps;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\ResultSet;
use InvalidArgumentException;

/**
 * Class ListWayfinderMapsHandler
 */
final readonly class ListWayfinderMapsHandler implements QueryHandler
{
    /**
     * Constructs ListWayfinderMapsHandler
     */
    public function __construct(private WayfinderViews $wayfinderViews)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return ListWayfinderMaps::class;
    }

    /**
     * Fetches the required page of scoped map roots
     *
     * @return ResultSet<WayfinderMapSummary>
     */
    public function handle(QueryMessage $queryMessage): ResultSet
    {
        /** @var ListWayfinderMaps $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== ListWayfinderMaps::class) {
            throw new InvalidArgumentException('Unexpected Wayfinder map list query.');
        }

        return $this->wayfinderViews->maps($query) ?? throw new ResourceNotFound();
    }
}
