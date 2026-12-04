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
        public string $locator,
        public bool $mounted,
        public bool $readable,
        public bool $writeGranted,
        public bool $writable,
        public CapabilityReason $reason
    ) {
        if (preg_match('/\Aroot:[a-z][a-z0-9-]{0,31}\z/', $locator) !== 1) {
            throw new InvalidArgumentException('Invalid approved-root locator.');
        }
    }
}
