<?php

declare(strict_types=1);

namespace App\Application\Planning\WayfinderMap\View;

use App\Domain\Planning\WayfinderMap\WayfinderMapId;

/**
 * Class WayfinderMapSummary
 */
final readonly class WayfinderMapSummary
{
    /**
     * Constructs WayfinderMapSummary
     */
    public function __construct(public WayfinderMapId $id, public string $slug, public int $version)
    {
    }
}
