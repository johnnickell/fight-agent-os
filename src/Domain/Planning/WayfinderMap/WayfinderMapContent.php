<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap;

use App\Domain\Planning\PlanningNarrative;
use App\Domain\Planning\WayfinderMap\Exception\WayfinderMapInputRejected;
use InvalidArgumentException;

/**
 * Class WayfinderMapContent
 *
 * Retains the normalized narrative separately from the semantic event envelope
 */
final readonly class WayfinderMapContent
{
    private string $destination;
    private string $doneCondition;

    /**
     * Constructs WayfinderMapContent
     *
     * Rejects blank, oversized or malformed narrative sections
     */
    public function __construct(string $destination, string $doneCondition)
    {
        try {
            $this->destination = PlanningNarrative::normalize($destination);
            $this->doneCondition = PlanningNarrative::normalize($doneCondition);
        } catch (InvalidArgumentException $exception) {
            throw new WayfinderMapInputRejected('Invalid Wayfinder map content.', previous: $exception);
        }
    }

    /**
     * Computes the digest of the version-one canonical payload bytes
     */
    public function digest(): string
    {
        return hash('sha256', json_encode(
            ['destination' => $this->destination, 'done_condition' => $this->doneCondition],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
    }

    /**
     * Returns the destination
     */
    public function getDestination(): string
    {
        return $this->destination;
    }

    /**
     * Returns the done condition
     */
    public function getDoneCondition(): string
    {
        return $this->doneCondition;
    }
}
