<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Invitations;

use App\Application\Invitation\View\InvitationIssuanceView;
use Fight\Common\Domain\Type\Arrayable;

/**
 * Class InvitationIssuanceData
 *
 * Projects only inspected step evidence and the package-safe delivery View
 */
final readonly class InvitationIssuanceData implements Arrayable
{
    /**
     * Constructs InvitationIssuanceData
     */
    public function __construct(private InvitationIssuanceView $outcome)
    {
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        $delivery = $this->outcome->getDelivery();

        return [
            'user_id'    => $this->outcome->getUserId()?->toString(),
            'assignment' => $this->outcome->getAssignment(),
            'audit'      => $this->outcome->isAuditConfirmed() ? 'confirmed' : 'unconfirmed',
            'delivery'   => $delivery === null ? null : (new InvitationDeliveryData($delivery))->toArray()
        ];
    }
}
