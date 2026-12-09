<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderTicket;

use App\Domain\Planning\PlanningNarrative;

/**
 * Class WayfinderTicketContent
 *
 * Retains the normalized initial question and boundary separately from the event
 */
final readonly class WayfinderTicketContent
{
    private string $question;
    private string $boundary;

    /**
     * Constructs WayfinderTicketContent
     */
    public function __construct(string $question, string $boundary)
    {
        $this->question = PlanningNarrative::normalize($question);
        $this->boundary = PlanningNarrative::normalize($boundary);
    }

    /**
     * Computes the digest of the version-one canonical payload bytes
     */
    public function digest(): string
    {
        return hash('sha256', json_encode(
            ['question' => $this->question, 'boundary' => $this->boundary],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
    }

    /**
     * Returns the question
     */
    public function getQuestion(): string
    {
        return $this->question;
    }

    /**
     * Returns the boundary
     */
    public function getBoundary(): string
    {
        return $this->boundary;
    }
}
