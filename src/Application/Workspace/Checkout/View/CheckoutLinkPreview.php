<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\View;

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
        private string $reason,
        private ?string $root = null,
        private ?string $worktree = null,
        private ?string $commonDirectory = null,
        private int $availableLinkedWorktrees = 0,
        private int $unavailableLinkedWorktrees = 0,
        private ?string $headKind = null,
        private ?string $confirmation = null
    ) {
    }

    /**
     * Returns the reason
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * Returns the root
     */
    public function getRoot(): ?string
    {
        return $this->root;
    }

    /**
     * Returns the worktree
     */
    public function getWorktree(): ?string
    {
        return $this->worktree;
    }

    /**
     * Returns the common directory
     */
    public function getCommonDirectory(): ?string
    {
        return $this->commonDirectory;
    }

    /**
     * Returns the available linked worktrees
     */
    public function getAvailableLinkedWorktrees(): int
    {
        return $this->availableLinkedWorktrees;
    }

    /**
     * Returns the unavailable linked worktrees
     */
    public function getUnavailableLinkedWorktrees(): int
    {
        return $this->unavailableLinkedWorktrees;
    }

    /**
     * Returns the head kind
     */
    public function getHeadKind(): ?string
    {
        return $this->headKind;
    }

    /**
     * Returns the confirmation
     */
    public function getConfirmation(): ?string
    {
        return $this->confirmation;
    }
}
