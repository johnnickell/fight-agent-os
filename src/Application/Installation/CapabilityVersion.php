<?php

declare(strict_types=1);

namespace App\Application\Installation;

/**
 * Class CapabilityVersion
 *
 * Retains only a bounded numeric release identifier, not a supplier banner
 */
final readonly class CapabilityVersion
{
    /**
     * Constructs CapabilityVersion
     */
    private function __construct(private string $number)
    {
    }

    /**
     * Reads two or three short numeric release components
     */
    public static function read(string $value): ?self
    {
        return preg_match('/\A[0-9]{1,4}(?:\.[0-9]{1,4}){1,2}\z/', $value) === 1 ? new self($value) : null;
    }

    /**
     * Returns the validated version number
     */
    public function number(): string
    {
        return $this->number;
    }
}
