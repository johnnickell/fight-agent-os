<?php

declare(strict_types=1);

namespace App\Domain\Authorization;

use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class MembershipState
 *
 * Reports safe facts observed independently of the success of the write
 */
final readonly class MembershipState
{
    /**
     * Constructs MembershipState
     *
     * @phpstan-param 'confirmed'|'missing'|'unknown' $assignment
     * @phpstan-param 'confirmed'|'unconfirmed' $audit
     */
    public function __construct(
        private ?UserId $knownUserId = null,
        private string $assignment = 'unknown',
        private string $audit = 'unconfirmed'
    ) {
    }

    /**
     * Returns the observed user identity, if known
     */
    public function knownUserId(): ?UserId
    {
        return $this->knownUserId;
    }

    /**
     * Returns the observed assignment status
     *
     * @return 'confirmed'|'missing'|'unknown'
     */
    public function assignment(): string
    {
        return $this->assignment;
    }

    /**
     * Returns the observed audit status
     *
     * @return 'confirmed'|'unconfirmed'
     */
    public function audit(): string
    {
        return $this->audit;
    }

    /**
     * Requires known membership and evidence from the same invocation
     */
    public function isComplete(): bool
    {
        return $this->knownUserId !== null && $this->assignment === 'confirmed' && $this->audit === 'confirmed';
    }
}
