<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderTicket;

use Fight\Common\Domain\Value\ValueObject;
use InvalidArgumentException;

/**
 * Class WayfinderReference
 *
 * Represents a positive, Project-local WF number independent of stream identity
 */
final readonly class WayfinderReference extends ValueObject
{
    /**
     * Constructs WayfinderReference
     */
    public function __construct(private int $number)
    {
        if ($number < 1) {
            throw new InvalidArgumentException('A Wayfinder reference must be positive.');
        }
    }

    /**
     * @inheritDoc
     */
    public static function fromString(string $value): static
    {
        if (!preg_match('/\AWF-([0-9]{3,19})\z/', $value, $parts)) {
            throw new InvalidArgumentException('Invalid Wayfinder reference.');
        }
        $number = filter_var(ltrim($parts[1], '0'), FILTER_VALIDATE_INT);
        if ($number === false || sprintf('WF-%03d', $number) !== $value) {
            throw new InvalidArgumentException('Invalid Wayfinder reference.');
        }

        return new self($number);
    }

    /**
     * Formats the human reference without truncating higher numbers
     */
    public function toString(): string
    {
        return sprintf('WF-%03d', $this->number);
    }

    /**
     * Returns the number
     */
    public function getNumber(): int
    {
        return $this->number;
    }
}
