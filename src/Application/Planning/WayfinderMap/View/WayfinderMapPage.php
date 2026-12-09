<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderMap\View;

/**
 * Class WayfinderMapPage
 */
final readonly class WayfinderMapPage
{
    /**
     * Constructs WayfinderMapPage
     *
     * @phpstan-param list<WayfinderMapSummary> $maps
     */
    public function __construct(public array $maps, public ?int $nextOffset)
    {
    }
}
