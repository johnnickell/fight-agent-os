<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

/**
 * Class CheckoutLinkPreview
 *
 * Presents safe checkout evidence and, when qualified, a short-lived proposal for explicit confirmation
 */
final readonly class CheckoutLinkPreview
{
    /**
     * Constructs CheckoutLinkPreview
     */
    public function __construct(
        public string $reason,
        public ?string $root = null,
        public ?string $worktree = null,
        public ?string $commonDirectory = null,
        public int $availableLinkedWorktrees = 0,
        public int $unavailableLinkedWorktrees = 0,
        public ?string $headKind = null,
        public ?string $confirmation = null
    ) {
    }
}
