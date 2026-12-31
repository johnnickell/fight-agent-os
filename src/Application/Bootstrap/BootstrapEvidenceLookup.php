<?php

declare(strict_types=1);

namespace App\Application\Bootstrap;

use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Interface BootstrapEvidenceLookup
 *
 * Reads durable bootstrap evidence independently of the current User and invitation
 */
interface BootstrapEvidenceLookup
{
    /**
     * Finds the original delivery under the bootstrap guard
     */
    public function findOriginalDelivery(UserId $userId): ?ActivationDeliveryId;
}
