<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderTicket;

use InvalidArgumentException;

/**
 * Class WayfinderReference
 *
 * Represents a positive, Project-local WF number independent of stream identity
 */
final readonly class WayfinderReference
{
    /**
     * Constructs WayfinderReference
     */
    public function __construct(public int $number)
    {
        if ($number < 1) {
            throw new InvalidArgumentException('A Wayfinder reference must be positive.');
        }
    }

    /**
     * Formats the human reference without truncating higher numbers
     */
    public function toString(): string
    {
        return sprintf('WF-%03d', $this->number);
    }
}
