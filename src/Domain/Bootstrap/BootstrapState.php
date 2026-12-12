<?php

declare(strict_types=1);

namespace App\Domain\Bootstrap;

/**
 * Class BootstrapState
 *
 * Reports inspected step facts without credentials or an implication of cross-step rollback
 */
final readonly class BootstrapState
{
    /**
     * Constructs BootstrapState
     */
    public function __construct(
        private string $admission,
        private string $invitation = 'unknown',
        private string $assignment = 'unknown',
        private string $audit = 'unconfirmed'
    ) {
    }

    /**
     * Returns the observed admission status
     */
    public function admission(): string
    {
        return $this->admission;
    }

    /**
     * Returns the observed invitation status
     */
    public function invitation(): string
    {
        return $this->invitation;
    }

    /**
     * Returns the observed assignment status
     */
    public function assignment(): string
    {
        return $this->assignment;
    }

    /**
     * Returns the observed audit status
     */
    public function audit(): string
    {
        return $this->audit;
    }

    /**
     * Determines whether all required final evidence was independently established
     */
    public function isComplete(): bool
    {
        return $this->admission === 'admitted' && $this->invitation === 'confirmed'
            && $this->assignment === 'confirmed' && $this->audit === 'confirmed';
    }
}
