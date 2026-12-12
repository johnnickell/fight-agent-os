<?php

declare(strict_types=1);

namespace App\Application\Invitation\View;

use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class InvitationIssuanceView
 *
 * Reports inspected origin steps without claiming cross-step rollback or email receipt
 */
final readonly class InvitationIssuanceView
{
    /**
     * Constructs InvitationIssuanceView
     */
    public function __construct(
        private ?UserId $userId,
        private string $assignment,
        private bool $auditConfirmed,
        private ?InvitationDeliveryStatusView $delivery
    ) {
    }

    /**
     * Returns the retained User identity, when established
     */
    public function getUserId(): ?UserId
    {
        return $this->userId;
    }

    /**
     * Returns the observed assignment state
     */
    public function getAssignment(): string
    {
        return $this->assignment;
    }

    /**
     * Reports whether separate audit evidence was confirmed
     */
    public function isAuditConfirmed(): bool
    {
        return $this->auditConfirmed;
    }

    /**
     * Returns the safe delivery status, when available
     */
    public function getDelivery(): ?InvitationDeliveryStatusView
    {
        return $this->delivery;
    }
}
