<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

/**
 * Enum FirstLinkMarkerState
 *
 * Distinguishes the first-link marker observations without granting write or recovery authority
 */
enum FirstLinkMarkerState
{
    case ABSENT;
    case INTENDED;
    case CONFLICT;
}
