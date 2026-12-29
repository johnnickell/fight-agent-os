<?php

declare(strict_types=1);

namespace App\Application\Bootstrap\View;

use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class BootstrapRecordView
 *
 * Identifies a committed bootstrap attempt and its original delivery
 */
final readonly class BootstrapRecordView
{
    /**
     * Constructs BootstrapRecordView
     */
    public function __construct(public UserId $userId, public ActivationDeliveryId $originalDeliveryId)
    {
    }
}
