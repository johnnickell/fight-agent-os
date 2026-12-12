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
    public function __construct(private WayfinderMapId $id, private string $slug, private int $version)
    {
    }

    /**
     * Returns the map ID
     */
    public function getId(): WayfinderMapId
    {
        return $this->id;
    }

    /**
     * Returns the slug
     */
    public function getSlug(): string
    {
        return $this->slug;
    }

    /**
     * Returns the version
     */
    public function getVersion(): int
    {
        return $this->version;
    }
}
