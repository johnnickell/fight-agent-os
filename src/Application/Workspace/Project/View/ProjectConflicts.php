<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project\View;

/**
 * Class ProjectConflicts
 *
 * Reveals bounded advisory membership without another Project's identity
 */
final readonly class ProjectConflicts
{
    /**
     * Constructs ProjectConflicts
     */
    public function __construct(private bool $slugClaimed, private bool $sourceClaimed)
    {
    }

    /**
     * Reports whether another Project claims the slug
     */
    public function isSlugClaimed(): bool
    {
        return $this->slugClaimed;
    }

    /**
     * Reports whether another Project claims a source
     */
    public function isSourceClaimed(): bool
    {
        return $this->sourceClaimed;
    }
}
