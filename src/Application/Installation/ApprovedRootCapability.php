<?php

declare(strict_types=1);

namespace App\Application\Installation;

use InvalidArgumentException;

/**
 * Class ApprovedRootCapability
 *
 * Reports only the configured alias and metadata access facts for one approved root
 */
final readonly class ApprovedRootCapability
{
    /**
     * Constructs ApprovedRootCapability
     */
    public function __construct(
        private string $locator,
        private bool $mounted,
        private bool $readable,
        private bool $writeGranted,
        private bool $writable,
        private CapabilityReason $reason
    ) {
        if (preg_match('/\Aroot:[a-z][a-z0-9-]{0,31}\z/', $locator) !== 1) {
            throw new InvalidArgumentException('Invalid approved-root locator.');
        }
    }

    /**
     * Returns the safe root locator
     */
    public function locator(): string
    {
        return $this->locator;
    }

    /**
     * Reports whether a mount was observed
     */
    public function mounted(): bool
    {
        return $this->mounted;
    }

    /**
     * Reports whether the mount was readable
     */
    public function readable(): bool
    {
        return $this->readable;
    }

    /**
     * Reports whether configuration grants write access
     */
    public function writeGranted(): bool
    {
        return $this->writeGranted;
    }

    /**
     * Reports whether the mount was writable
     */
    public function writable(): bool
    {
        return $this->writable;
    }

    /**
     * Returns the reason for the observed root state
     */
    public function reason(): CapabilityReason
    {
        return $this->reason;
    }
}
