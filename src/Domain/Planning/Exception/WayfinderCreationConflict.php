<?php

declare(strict_types=1);

namespace App\Domain\Planning\Exception;

use DomainException;

/**
 * Class WayfinderCreationConflict
 *
 * Describes a known creation conflict without leaking the conflicting scope or storage details
 */
final class WayfinderCreationConflict extends DomainException
{
}
