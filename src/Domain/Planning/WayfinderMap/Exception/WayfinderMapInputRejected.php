<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap\Exception;

use DomainException;

/**
 * Class WayfinderMapInputRejected
 *
 * Rejects invalid map input without carrying the submitted value
 */
final class WayfinderMapInputRejected extends DomainException
{
}
