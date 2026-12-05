<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\View;

use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Host\HostId;
use DateTimeImmutable;

/**
 * Class CheckoutLinkConfirmationView
 *
 * Holds only the evidence the original authorized human needs to decide
 */
final readonly class CheckoutLinkConfirmationView
{
    /**
     * Constructs CheckoutLinkConfirmationView
     */
    public function __construct(
        public CheckoutLinkOperationId $operation,
        public HostId $host,
        public string $fingerprint,
        public DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $confirmedAt,
        public string $root,
        public string $worktree,
        public string $commonDirectory,
        public ?string $headKind,
        public CheckoutSourceMatch $sourceMatch,
        public int $availableLinkedWorktrees,
        public int $unavailableLinkedWorktrees
    ) {
    }
}
