<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderMap\QueryHandler;

use App\Application\Planning\WayfinderMap\View\WayfinderMapView;
use App\Application\Planning\WayfinderViews;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class GetWayfinderMapHandler
 */
final readonly class GetWayfinderMapHandler implements QueryHandler
{
    /**
     * Constructs GetWayfinderMapHandler
     */
    public function __construct(private WayfinderViews $wayfinderViews)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return GetWayfinderMap::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): WayfinderMapView
    {
        /** @var GetWayfinderMap $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== GetWayfinderMap::class) {
            throw new InvalidArgumentException('Unexpected Wayfinder map query.');
        }

        return $this->wayfinderViews->map($query) ?? throw new ResourceNotFound();
    }
}
