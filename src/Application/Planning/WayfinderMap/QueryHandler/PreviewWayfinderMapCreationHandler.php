<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderMap\QueryHandler;

use App\Application\Planning\WayfinderCreationPreview;
use App\Application\Planning\WayfinderViews;
use App\Domain\Planning\WayfinderMap\Query\PreviewWayfinderMapCreation;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class PreviewWayfinderMapCreationHandler
 */
final readonly class PreviewWayfinderMapCreationHandler implements QueryHandler
{
    /**
     * Constructs PreviewWayfinderMapCreationHandler
     */
    public function __construct(private WayfinderViews $wayfinderViews)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return PreviewWayfinderMapCreation::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): WayfinderCreationPreview
    {
        /** @var PreviewWayfinderMapCreation $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== PreviewWayfinderMapCreation::class) {
            throw new InvalidArgumentException('Unexpected Wayfinder map preview query.');
        }

        return $this->wayfinderViews->previewMapCreation($query) ?? throw new ResourceNotFound();
    }
}
