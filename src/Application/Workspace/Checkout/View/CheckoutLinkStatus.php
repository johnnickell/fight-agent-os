<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\View;

use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkResult;

/**
 * Class CheckoutLinkStatus
 *
 * Reports the exact admitted operation as pending, or with its original committed result
 */
final readonly class CheckoutLinkStatus
{
    /**
     * Constructs CheckoutLinkStatus
     *
     * Carries only a safe operation reference and its durable result, if committed
     */
    public function __construct(public CheckoutLinkOperationId $operationId, public ?CheckoutLinkResult $result)
    {
    }
}
