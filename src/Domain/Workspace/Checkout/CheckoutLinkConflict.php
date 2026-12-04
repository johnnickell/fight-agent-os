<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use DomainException;

/**
 * Class CheckoutLinkConflict
 *
 * Reports a link refusal without exposing private evidence or another operation
 */
final class CheckoutLinkConflict extends DomainException
{
    /**
     * Constructs CheckoutLinkConflict
     *
     * Constructs a safe conflict
     */
    public function __construct()
    {
        parent::__construct('The checkout link cannot be prepared or confirmed.');
    }
}
