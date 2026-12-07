<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project;

/**
 * Enum ProjectLifecycle
 *
 * Identifies whether a registration can admit new Project-scoped work
 */
enum ProjectLifecycle: string
{
    case ACTIVE = 'active';
    case ARCHIVED = 'archived';
}
