<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project\View;

use App\Domain\Workspace\Project\ProjectLifecycle;
use App\Domain\Workspace\Project\ProjectSources;

/**
 * Class ProjectSourceChangePreview
 *
 * Reports advisory conflict status without identifying another Project
 */
final readonly class ProjectSourceChangePreview
{
    /**
     * Constructs ProjectSourceChangePreview
     *
     * Carries the proposed set and the revisions the actor would have to confirm
     */
    public function __construct(
        private ProjectSources $sources,
        private ProjectLifecycle $lifecycle,
        private int $sourceRevision,
        private int $lifecycleRevision,
        private bool $sourceClaimed
    ) {
    }

    /**
     * Returns the sources
     */
    public function getSources(): ProjectSources
    {
        return $this->sources;
    }

    /**
     * Returns the lifecycle
     */
    public function getLifecycle(): ProjectLifecycle
    {
        return $this->lifecycle;
    }

    /**
     * Returns the source revision
     */
    public function getSourceRevision(): int
    {
        return $this->sourceRevision;
    }

    /**
     * Returns the lifecycle revision
     */
    public function getLifecycleRevision(): int
    {
        return $this->lifecycleRevision;
    }

    /**
     * Reports whether another Project claims a source
     */
    public function isSourceClaimed(): bool
    {
        return $this->sourceClaimed;
    }
}
