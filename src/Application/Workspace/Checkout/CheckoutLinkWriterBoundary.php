<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutLinkExecutorId;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use Closure;

/**
 * Interface CheckoutLinkWriterBoundary
 *
 * Supplies native writer exclusion, current admission and exact post-publication evidence
 */
interface CheckoutLinkWriterBoundary
{
    /**
     * Runs finalization synchronously under the exact Host/common-directory lock or refuses without invoking it
     *
     * A qualified native adapter authenticates the narrow executor, re-admits the original human's link
     * permission and scope after observing, and keeps the lock through transaction B. A writer already
     * holding the lock for the same operation must not drop it before this callback. This method reads
     * without publishing, accepts no evidence from clients and verifies that only the owned key changed;
     * approved-root, target identity, config shape and non-marker facts must still describe the same subject.
     * An unavailable Host, unqualified grant or denied authority never yields a callback.
     *
     * @phpstan-param Closure(CheckoutLinkExecutorId, CheckoutEvidence, list<string>, list<string>): void $finalize
     */
    public function withReadback(CheckoutLinkRequest $request, string $commonDirectory, Closure $finalize): void;
}
