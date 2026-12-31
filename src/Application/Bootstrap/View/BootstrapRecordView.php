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
    public function __construct(private UserId $userId, private ActivationDeliveryId $originalDeliveryId)
    {
    }

    /**
     * Returns the User associated with the committed attempt
     */
    public function getUserId(): UserId
    {
        return $this->userId;
    }

    /**
     * Returns the original delivery identity
     */
    public function getOriginalDeliveryId(): ActivationDeliveryId
    {
        return $this->originalDeliveryId;
    }
}
