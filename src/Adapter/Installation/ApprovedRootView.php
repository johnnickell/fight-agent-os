<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

use JsonSerializable;

/**
 * Class ApprovedRootView
 *
 * Describes one configured root without exposing host paths or contents
 */
final readonly class ApprovedRootView implements JsonSerializable
{
    /**
     * Constructs ApprovedRootView
     */
    public function __construct(
        private string $locator,
        private bool $configured,
        private bool $mounted,
        private bool $readable,
        private bool $writeGranted,
        private bool $writable,
        private ?string $reason
    ) {
    }

    /**
     * Checks whether this is the requested readable root without a write grant
     */
    public function matchesReadOnlyLocator(string $locator): bool
    {
        return $this->locator === $locator && $this->readable && !$this->writeGranted;
    }

    /**
     * Returns the safe worker projection without relying on property visibility
     *
     * @return array{locator: string, configured: bool, mounted: bool, readable: bool,
     *     writeGranted: bool, writable: bool, reason: ?string}
     */
    public function jsonSerialize(): array
    {
        return [
            'locator'      => $this->locator,
            'configured'   => $this->configured,
            'mounted'      => $this->mounted,
            'readable'     => $this->readable,
            'writeGranted' => $this->writeGranted,
            'writable'     => $this->writable,
            'reason'       => $this->reason
        ];
    }
}
