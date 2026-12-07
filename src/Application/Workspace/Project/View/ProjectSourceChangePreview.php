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
        public ProjectSources $sources,
        public ProjectLifecycle $lifecycle,
        public int $sourceRevision,
        public int $lifecycleRevision,
        public bool $sourceClaimed
    ) {
    }
}
