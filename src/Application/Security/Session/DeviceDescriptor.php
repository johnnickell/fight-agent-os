<?php

declare(strict_types=1);

namespace App\Application\Security\Session;

/**
 * Class DeviceDescriptor
 *
 * Carries closed presentation labels rather than arbitrary request or persistence strings
 */
final readonly class DeviceDescriptor
{
    /**
     * Constructs DeviceDescriptor
     */
    public function __construct(
        private BrowserFamily $browserFamily = BrowserFamily::UNKNOWN,
        private DeviceClass $deviceClass = DeviceClass::UNKNOWN
    ) {
    }

    /**
     * Returns the coarse browser family
     */
    public function browserFamily(): BrowserFamily
    {
        return $this->browserFamily;
    }

    /**
     * Returns the coarse device class
     */
    public function deviceClass(): DeviceClass
    {
        return $this->deviceClass;
    }
}
