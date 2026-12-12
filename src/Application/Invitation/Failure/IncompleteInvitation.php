<?php

declare(strict_types=1);

namespace App\Application\Invitation\Failure;

use App\Application\Invitation\View\InvitationIssuanceView;
use Fight\Common\Application\Error\Exception\ServiceUnavailable;

/**
 * Class IncompleteInvitation
 *
 * Retains only safe inspected state after a possibly committed invitation step
 */
final class IncompleteInvitation extends ServiceUnavailable
{
    /**
     * Constructs IncompleteInvitation
     */
    public function __construct(private readonly InvitationIssuanceView $outcome)
    {
        parent::__construct('Invitation completion is unconfirmed. Do not reinvite automatically.');
    }

    /**
     * Returns the safely observed partial outcome
     */
    public function getOutcome(): InvitationIssuanceView
    {
        return $this->outcome;
    }
}
