<?php

declare(strict_types=1);

namespace App\Application\Installation;

/**
 * Enum Capability
 *
 * Defines the finite Planning installation inventory
 */
enum Capability: string
{
    case APPLICATION = 'application';
    case POSTGRESQL = 'postgresql';
    case MIGRATIONS = 'migrations';
    case HTTPS_INGRESS = 'https_ingress';
    case APPROVED_ROOTS = 'approved_roots';
    case PLANNING_STORAGE = 'planning_storage';
    case MAILPIT = 'mailpit';
    case PERSISTENCE = 'persistence';
}
