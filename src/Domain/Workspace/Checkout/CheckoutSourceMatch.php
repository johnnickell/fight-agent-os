<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

/**
 * Enum CheckoutSourceMatch
 *
 * Describes advisory claims for the human's selected Project, not link authority
 */
enum CheckoutSourceMatch: string
{
    case SELECTED_PROJECT = 'selected_project_source_match';
    case NO_MATCH = 'no_approved_source_match';
    case OTHER_PROJECT = 'other_project_source_requires_resolution';
}
