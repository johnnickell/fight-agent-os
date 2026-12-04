<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use Fight\Common\Domain\Identity\UniqueId;

/**
 * Class CheckoutLinkExecutorId
 *
 * Identifies the authenticated native executor for link audit, not the initiating human
 */
final readonly class CheckoutLinkExecutorId extends UniqueId
{
}
