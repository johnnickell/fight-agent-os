<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

use App\Application\Workspace\Checkout\CheckoutLinkWriterBoundary;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use Closure;

/**
 * Class UnavailableCheckoutLinkWriter
 *
 * Refuses physical finalization until the installation has a qualified native writer boundary
 */
final readonly class UnavailableCheckoutLinkWriter implements CheckoutLinkWriterBoundary
{
    /**
     * @inheritDoc
     */
    public function withReadback(CheckoutLinkRequest $request, string $commonDirectory, Closure $finalize): void
    {
        throw new CheckoutLinkConflict();
    }
}
