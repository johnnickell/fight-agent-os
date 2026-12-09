<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap;

use App\Domain\Workspace\Project\ProjectId;
use Fight\Common\Domain\Messaging\Event\EventMessage;

/**
 * Interface WayfinderMapRepository
 */
interface WayfinderMapRepository
{
    /**
     * Adds the map stream and required current state in the existing transaction
     */
    public function addMap(WayfinderMap $map, EventMessage $creation): void;

    /**
     * Loads the authoritative map after locking its active parent constraint in the same Project
     */
    public function lockActiveMap(ProjectId $projectId, WayfinderMapId $mapId): ?WayfinderMap;
}
