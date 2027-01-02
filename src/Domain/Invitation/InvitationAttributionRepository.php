<?php

declare(strict_types=1);

namespace App\Domain\Invitation;

/**
 * Interface InvitationAttributionRepository
 *
 * Appends trusted operator attribution independently of the package origin audit
 */
interface InvitationAttributionRepository
{
    /**
     * Appends attribution within the caller's transaction
     */
    public function add(OperatorInvitationAttribution $evidence): void;
}
