<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project;

/**
 * Enum SourceChangeReason
 *
 * Records a safe reason for an explicit source change without storing arbitrary input
 */
enum SourceChangeReason: string
{
    case LOCATOR_CHANGED = 'locator_changed';
    case EQUIVALENCE_CHANGED = 'equivalence_changed';
    case UPSTREAM_CHANGED = 'upstream_changed';
    case CORRECTION = 'correction';
}
