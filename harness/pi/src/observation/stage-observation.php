<?php

declare(strict_types=1);

namespace Fight\Harness\Observation;

/**
 * Interface StageObservation
 */
interface StageObservation
{
    /**
     * Sends the latest stage progress and lifecycle state
     */
    public function publish(string $text, string $lifecycle, ?int $code): void;

    /**
     * Processes queued observation traffic without waiting for a reader
     */
    public function poll(): void;

    /**
     * Releases the observation resources
     */
    public function close(): void;
}
