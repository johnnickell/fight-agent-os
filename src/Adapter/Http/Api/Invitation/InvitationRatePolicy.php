<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\Invitation;

use InvalidArgumentException;

/**
 * Class InvitationRatePolicy
 *
 * Bounds fixed-window invitation budgets and retained actor/action keys
 */
final readonly class InvitationRatePolicy
{
    /**
     * Constructs InvitationRatePolicy
     */
    public function __construct(
        private int $windowSeconds = 60,
        private int $issueLimit = 10,
        private int $statusLimit = 60,
        private int $capacity = 10000,
        private int $retryLimit = 5,
        private int $resendLimit = 3,
        private int $correctLimit = 3
    ) {
        if (
            $windowSeconds < 1 || $windowSeconds > 86400 || $issueLimit < 1 || $issueLimit > 1000
            || $statusLimit < 1 || $statusLimit > 10000 || $capacity < 1 || $capacity > 100000
            || $retryLimit < 1 || $retryLimit > 1000 || $resendLimit < 1 || $resendLimit > 1000
            || $correctLimit < 1 || $correctLimit > 1000
        ) {
            throw new InvalidArgumentException('Invalid invitation rate policy.');
        }
    }

    /**
     * Returns the configured window length in seconds
     */
    public function getWindowSeconds(): int
    {
        return $this->windowSeconds;
    }

    /**
     * Returns the maximum number of retained keys
     */
    public function getCapacity(): int
    {
        return $this->capacity;
    }

    /**
     * Returns the configured operation budget
     */
    public function limit(InvitationOperation $operation): int
    {
        return match ($operation) {
            InvitationOperation::ISSUE => $this->issueLimit,
            InvitationOperation::STATUS => $this->statusLimit,
            InvitationOperation::RETRY => $this->retryLimit,
            InvitationOperation::RESEND => $this->resendLimit,
            InvitationOperation::CORRECT => $this->correctLimit
        };
    }
}
